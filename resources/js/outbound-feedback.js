const readCalls = new Set(['selectOrderStatus', 'removeTableFilters', 'resetTableSearch', '$refresh', 'gotoPage', 'nextPage', 'previousPage', 'setTableRecordsPerPage']);
const readUpdate = key => /^(tableSearch|tableFilters|tableSortColumn|tableSortDirection|tableRecordsPerPage|paginators)(\.|$)/.test(key);

class OutboundFeedback extends HTMLElement {
    connectedCallback() {
        if (this.cleanup) return;
        this.start = () => {
            if (this.cleanup || !this.isConnected || !window.Livewire) return;
            this.componentId = this.dataset.componentId || this.closest('[wire\\:id]')?.getAttribute('wire:id');
            this.retryHandler = event => {
                const button = event.target.closest?.('[data-outbound-retry]');
                if (button?.closest('outbound-read-feedback') === this) this.retry();
            };
            this.addEventListener('click', this.retryHandler);
            this.cleanup = Livewire.hook('commit', ({ component, commit, succeed, fail }) => {
                if (component.id !== this.componentId) return;
                const updates = Object.entries(commit.updates || {});
                const calls = commit.calls || [];
                const readable = calls.every(call => readCalls.has(call.method)) && updates.every(([key]) => readUpdate(key));
                if (!readable || (this.dataset.mode === 'data' && !calls.length && !updates.length)) return;
                const request = { updates, calls };
                this.setState('loading');
                succeed(() => requestAnimationFrame(() => {
                    if (!this.isConnected) return;
                    this.pendingRetry = null;
                    this.setState('ready');
                    this.updateTime();
                }));
                fail(() => {
                    if (!this.isConnected) return;
                    this.pendingRetry = request;
                    this.setState('failed');
                });
            });
            this.updateTime();
        };
        document.addEventListener('livewire:initialized', this.start, { once: true });
        this.start();
    }

    setState(state) {
        this.dataset.readState = state;
        const failed = state === 'failed';
        const notice = this.querySelector('[data-outbound-read-error]');
        if (notice) notice.hidden = !failed;
        const retry = this.querySelector('[data-outbound-retry]');
        if (retry) retry.disabled = state === 'loading';
        // Keep filters usable; only old result rows/actions are unavailable until a successful read.
        const rows = this.querySelector(this.dataset.mode === 'data' ? '.fi-ta-content' : '[data-outbound-task-list]');
        if (rows) rows.inert = state !== 'ready';
    }

    updateTime() {
        const label = this.querySelector('[data-outbound-updated]');
        if (!label) return;
        const date = new Date(this.querySelector('[data-outbound-tasks]')?.dataset.updatedAt || Date.now());
        label.textContent = 'Diperbarui ' + new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', second: '2-digit' }).format(date) + ' WIB';
    }

    retry() {
        if (!this.pendingRetry || this.dataset.readState === 'loading') return;
        const component = Livewire.find(this.componentId);
        if (!component) return;
        const { updates, calls } = this.pendingRetry;
        for (const [key, value] of updates) component.$set(key, value, false);
        if (calls.length) {
            for (const call of calls) component[call.method](...call.params);
        } else component.$commit();
    }

    disconnectedCallback() {
        this.cleanup?.();
        this.cleanup = null;
        this.removeEventListener('click', this.retryHandler);
        document.removeEventListener('livewire:initialized', this.start);
    }
}

if (!customElements.get('outbound-read-feedback')) customElements.define('outbound-read-feedback', OutboundFeedback);

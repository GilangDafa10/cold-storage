// Scoped read feedback: retry only invoice queries, never exports or business actions.
export function installInvoiceFeedback(win) {
    if (win.__wmsInvoiceFeedback) return win.__wmsInvoiceFeedback;
    const state = { installed: false, root: null, entries: new Map() };
    win.__wmsInvoiceFeedback = state;
    const methods = new Set(['$refresh', '$commit', 'gotoPage', 'setPage', 'nextPage', 'previousPage', 'removeTableFilters', 'removeTableFilter', 'resetTableSearch', 'openCustomerPreview', 'closeCustomerPreview', 'resetPreviewFilters']);
    const readable = commit => (commit.calls ?? []).every(call => methods.has(call.method))
        && Object.keys(commit.updates ?? {}).every(key => /^(bulan|customerId|invoiceId|previewSearch|previewStatus|activeTab|tableSearch|tableFilters|tableRecordsPerPage|tableSortColumn|tableSortDirection|toggledTableColumns|paginators)(\.|$)/.test(key));
    const sync = () => {
        const root = win.document.querySelector('body.wms-invoice-screen invoice-read-feedback');
        if (root !== state.root) {
            state.root = root;
            state.entries.clear();
        }
        return root;
    };
    const owns = component => {
        const root = sync();
        return root && (root.contains(component.el) || component.el.contains(root));
    };
    const paint = () => {
        const root = sync();
        if (!root) return;
        const failed = [...state.entries.values()].some(item => item.failed);
        const pending = [...state.entries.values()].some(item => item.pending);
        root.dataset.readState = pending ? 'loading' : failed ? 'failed' : 'ready';
        const notice = root.querySelector('[data-invoice-read-error]');
        if (notice) notice.hidden = !failed;
        const retry = root.querySelector('[data-invoice-retry]');
        if (retry) retry.disabled = pending || win.navigator.onLine === false;
        // Filters remain usable; stale results and document links wait for a valid read.
        const owner = root.closest?.('[wire\\:id]');
        const results = [...root.querySelectorAll('.fi-ta-content,.fi-pagination,.kent-billing-review-scroll,.kent-invoicing-preview-detail,.kent-charge-invoice-context'), ...(owner?.querySelectorAll('.fi-header .fi-ac') ?? [])];
        for (const element of results) {
            element.inert = failed || pending;
            element.setAttribute('aria-busy', pending ? 'true' : 'false');
        }
        root.setAttribute('aria-busy', pending ? 'true' : 'false');
    };
    const register = () => {
        if (state.installed || !win.Livewire) return;
        state.installed = true;
        win.Livewire.hook('commit', ({ component, commit, succeed, fail }) => {
            if (!owns(component) || !readable(commit)) return;
            const root = state.root;
            const previous = state.entries.get(component.id);
            const item = { pending: true, failed: previous?.failed ?? false, version: (previous?.version ?? 0) + 1,
                updates: structuredClone(commit.updates ?? {}), calls: structuredClone(commit.calls ?? []) };
            state.entries.set(component.id, item);
            paint();
            const current = () => sync() === root && state.entries.get(component.id) === item;
            succeed(() => win.requestAnimationFrame(() => {
                if (!current()) return;
                item.pending = false;
                item.failed = false;
                paint();
                if ([...state.entries.values()].some(entry => entry.failed || entry.pending)) return;
                const label = root.querySelector('[data-invoice-updated]');
                if (label) label.textContent = 'Diperbarui ' + new Intl.DateTimeFormat('id-ID', {
                    timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
                }).format(new Date()) + ' WIB';
            }));
            fail(() => {
                if (!current()) return;
                item.pending = false;
                item.failed = true;
                paint();
            });
        });
        win.Livewire.hook('request', ({ payload, fail }) => {
            let data;
            try { data = typeof payload === 'string' ? JSON.parse(payload) : payload; } catch { return; }
            const invoicesOnly = data?.components?.length && data.components.every(commit => {
                let id;
                try { id = JSON.parse(commit.snapshot).memo.id; } catch { return false; }
                const component = win.Livewire.find(id)?.__instance;
                return component && owns(component) && readable(commit);
            });
            if (invoicesOnly) fail(({ status, preventDefault }) => {
                if (status === 0 || status >= 500) preventDefault();
            });
        });
    };
    win.document.addEventListener('click', event => {
        const button = event.target.closest?.('[data-invoice-retry]');
        if (!button || button.disabled || !sync()?.contains(button)) return;
        for (const [id, item] of state.entries) {
            if (!item.failed || item.pending) continue;
            const component = win.Livewire?.find(id);
            if (!component) continue;
            for (const [key, value] of Object.entries(item.updates)) component.$set(key, value, false);
            if (item.calls.length) for (const call of item.calls) component.$call(call.method, ...(call.params ?? []));
            else component.$commit();
        }
    });
    win.addEventListener('offline', () => {
        if (!sync()) return;
        // A fresh read is required before offline results can be used again.
        for (const element of [state.root.closest('[wire\\:id]'), ...state.root.querySelectorAll('[wire\\:id]')]) {
            const id = element?.getAttribute('wire:id');
            if (id) state.entries.set(id, { failed: true, pending: false, calls: [{ method: '$refresh', params: [] }], updates: {} });
        }
        paint();
    });
    win.addEventListener('online', paint);
    win.document.addEventListener('livewire:init', register, { once: true });
    win.document.addEventListener('livewire:navigated', paint);
    register();
    return state;
}

if (typeof window !== 'undefined') installInvoiceFeedback(window);

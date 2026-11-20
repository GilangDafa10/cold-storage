// Home-only read refresh feedback. Never retries a business action.
export function installHomeRefresh(win) {
    if (win.__wmsHomeRefresh) return win.__wmsHomeRefresh;
    const state = { installed: false, root: null, widgets: new Map() };
    win.__wmsHomeRefresh = state;

    const sync = () => {
        const root = win.document.querySelector('.wms-dashboard');
        if (root !== state.root) {
            state.root = root;
            state.widgets.clear();
        }
        const present = new Set();
        for (const element of root?.querySelectorAll('[data-home-refresh]') ?? []) {
            const id = element.getAttribute('wire:id');
            if (!id) continue;
            present.add(id);
            if (!state.widgets.has(id)) state.widgets.set(id, {
                element, failed: false, pending: false, version: 0,
                lastSuccess: element.dataset.homeUpdatedAt,
            });
            state.widgets.get(id).element = element;
        }
        for (const id of state.widgets.keys()) if (!present.has(id)) state.widgets.delete(id);
        return root;
    };
    const paint = () => {
        const root = sync();
        const notice = root?.querySelector('[data-home-refresh-notice]');
        if (!notice) return;
        const failed = [...state.widgets.values()].filter(item => item.failed);
        notice.hidden = failed.length === 0;
        if (!failed.length) return;
        root.querySelector('[data-home-refresh-message]').textContent = win.navigator.onLine === false
            ? 'Koneksi terputus. Data Home belum diperbarui.'
            : 'Sebagian data Home gagal diperbarui.';
        const dates = failed.map(item => Date.parse(item.lastSuccess)).filter(Number.isFinite);
        const time = dates.length ? new Date(Math.min(...dates)).toLocaleString('id-ID', {
            timeZone: 'Asia/Jakarta', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
        }) : null;
        root.querySelector('[data-home-refresh-time]').textContent = time ? `Data terakhir: ${time} WIB.` : 'Data yang terlihat mungkin belum terbaru.';
        const button = root.querySelector('[data-home-refresh-retry]');
        button.disabled = win.navigator.onLine === false || failed.every(item => item.pending);
    };
    const register = () => {
        if (state.installed || !win.Livewire) return;
        state.installed = true;
        win.Livewire.hook('request', ({ payload, succeed, fail }) => {
            const root = sync();
            if (!root) return;
            let data;
            try { data = typeof payload === 'string' ? JSON.parse(payload) : payload; } catch { return; }
            const requests = [];
            for (const component of data?.components ?? []) {
                let id;
                try { id = JSON.parse(component.snapshot).memo.id; } catch { continue; }
                const item = state.widgets.get(id);
                if (!item) continue;
                item.pending = true;
                requests.push({ id, item, version: ++item.version });
            }
            if (!requests.length) return;
            paint();
            const finish = (failed) => {
                if (root !== win.document.querySelector('.wms-dashboard')) return;
                for (const { item, version } of requests) {
                    if (item.version !== version) continue;
                    item.pending = false;
                    item.failed = failed;
                    if (!failed) item.lastSuccess = new Date().toISOString();
                }
                paint();
            };
            succeed(() => finish(false));
            fail(({ status, preventDefault }) => {
                finish(true);
                // Session/auth failures retain the existing recovery and access handling.
                if (status === 0 || status >= 500) preventDefault();
            });
        });
    };
    win.document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-home-refresh-retry]');
        if (!button || button.disabled || !sync()?.contains(button)) return;
        for (const [id, item] of state.widgets) {
            if (!item.failed || item.pending) continue;
            const method = item.element.dataset.homeRefresh;
            if (!['$refresh', 'refreshSnapshot'].includes(method)) continue;
            const component = win.Livewire?.find(id);
            if (component) component.$call(method);
        }
    });
    win.addEventListener('offline', () => {
        sync();
        for (const item of state.widgets.values()) item.failed = true;
        paint();
    });
    win.addEventListener('online', paint);
    win.document.addEventListener('livewire:init', register, { once: true });
    win.document.addEventListener('livewire:navigated', () => {
        sync();
        if (win.navigator.onLine === false) for (const item of state.widgets.values()) item.failed = true;
        paint();
    });
    register();
    return state;
}

if (typeof window !== 'undefined') installHomeRefresh(window);

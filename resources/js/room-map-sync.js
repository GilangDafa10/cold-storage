// Local feedback for this map only. Retry sends a read refresh, never a previous action.
export function watchRoomMapUpdates(map, win = window) {
    const root = map.closest('[wire\\:id]');
    const id = root?.getAttribute('wire:id');
    const line = map.querySelector('[data-map-sync]');
    const status = map.querySelector('[data-map-sync-status]');
    const time = map.querySelector('[data-map-sync-time]');
    const retry = map.querySelector('[data-map-refresh]');
    if (!line || !status || !time || !retry) return { sourceUpdated() {}, failed() {}, dispose() {} };
    let active = true, cleanup, version = 0, confirmedStamp = null, stale = false, busy = false;
    const render = () => {
        if (!active || !line) return;
        line.dataset.stale = String(stale);
        status.textContent = busy ? 'Memperbarui data…' : stale ? 'Data belum diperbarui' : 'Data tersinkron';
        retry.hidden = !stale;
        retry.disabled = busy;
    };
    const failed = () => { if (!active) return; stale = true; busy = false; render(); };
    const sourceUpdated = (force = false) => {
        if (!active) return;
        const stamp = map.source?.dataset.refreshedAt;
        const date = new Date(stamp);
        if (!stamp || Number.isNaN(date.getTime())) return;
        if (stamp === confirmedStamp && !force) return;
        confirmedStamp = stamp; stale = false; busy = false;
        time.dateTime = stamp;
        time.textContent = `Terakhir berhasil ${new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit', timeZone: 'Asia/Jakarta' }).format(date)} WIB`;
        time.title = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'medium', timeZone: 'Asia/Jakarta' }).format(date);
        render();
    };
    const register = () => {
        if (!active || cleanup || !id || !win.Livewire) return;
        cleanup = win.Livewire.hook('commit', ({ component, succeed, fail }) => {
            if (component.id !== id) return;
            const requestVersion = ++version;
            busy = true; render();
            succeed(() => queueMicrotask(() => {
                if (!active || requestVersion !== version) return;
                sourceUpdated(true);
                busy = false; render();
            }));
            fail(() => { if (active && requestVersion === version) failed(); });
        });
    };
    const refresh = () => {
        if (!active || busy) return;
        busy = true; render();
        try {
            const component = id && win.Livewire?.find(id);
            if (!component?.$refresh) { failed(); return; }
            Promise.resolve(component.$refresh()).catch(failed);
        } catch { failed(); }
    };
    retry?.addEventListener('click', refresh);
    win.document.addEventListener('livewire:init', register);
    register(); sourceUpdated();
    return {
        sourceUpdated, failed,
        dispose() {
            active = false; cleanup?.();
            retry?.removeEventListener('click', refresh);
            win.document.removeEventListener('livewire:init', register);
        },
    };
}

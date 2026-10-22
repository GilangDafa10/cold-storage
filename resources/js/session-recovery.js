// One hook per document, including repeated Filament SPA navigations.
export function installSessionRecovery(win) {
    if (win.__wmsSessionRecovery) return win.__wmsSessionRecovery;

    const state = { installed: false, expired: false, unavailable: false };
    win.__wmsSessionRecovery = state;
    const show = () => {
        if (state.unavailable) {
            const notice = win.document.getElementById('wms-request-unavailable');
            if (notice) notice.hidden = false;
        }
        const banner = win.document.getElementById('wms-session-expired');
        if (!state.expired || !banner) return;
        const newlyVisible = banner.hidden;
        banner.hidden = false;
        if (newlyVisible) banner.focus({ preventScroll: true });
    };
    const register = () => {
        if (state.installed || !win.Livewire) return;
        state.installed = true;
        win.Livewire.hook('request', ({ fail, succeed }) => {
            succeed?.(() => {
                if (!state.unavailable) return;
                state.unavailable = false;
                const notice = win.document.getElementById('wms-request-unavailable');
                if (notice) notice.hidden = true;
            });
            fail(({ status, preventDefault }) => {
                if ([502, 503, 504].includes(status)) {
                    preventDefault();
                    state.unavailable = true;
                    show();
                    return;
                }
                if (status !== 419) return;
                // Must happen before displaying UI: suppress both native
                // page-expired confirm and the HTML failure modal.
                preventDefault();
                state.expired = true;
                show();
            });
        });
    };
    win.document.addEventListener('livewire:init', register, { once: true });
    win.document.addEventListener('livewire:navigated', show);
    register();
    return state;
}

if (typeof window !== 'undefined') installSessionRecovery(window);

// One hook per document, including repeated Filament SPA navigations.
export function installSessionRecovery(win) {
    if (win.__wmsSessionRecovery) return win.__wmsSessionRecovery;

    const state = { installed: false, expired: false };
    win.__wmsSessionRecovery = state;
    const show = () => {
        const banner = win.document.getElementById('wms-session-expired');
        if (!state.expired || !banner) return;
        const newlyVisible = banner.hidden;
        banner.hidden = false;
        if (newlyVisible) banner.focus({ preventScroll: true });
    };
    const register = () => {
        if (state.installed || !win.Livewire) return;
        state.installed = true;
        win.Livewire.hook('request', ({ fail }) => {
            fail(({ status, preventDefault }) => {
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

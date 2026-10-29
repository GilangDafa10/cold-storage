// One hook per document, including repeated Filament SPA navigations.
export function installSessionRecovery(win) {
    if (win.__wmsSessionRecovery) return win.__wmsSessionRecovery;

    const state = { installed: false, expired: false, unavailable: false, mode: null, pending: null };
    win.__wmsSessionRecovery = state;
    const panel = () => win.document.getElementById('wms-session-expired');
    const messages = {
        checking: 'Memeriksa sesi. Isian formulir tetap ada di halaman ini.',
        expired: 'Sesi Anda telah berakhir. Masuk kembali di tab baru, lalu kembali ke halaman ini. Isian formulir tetap ada. Permintaan ini tidak akan dikirim ulang otomatis.',
        recovered: 'Sesi tersambung kembali. Isian formulir tetap ada. Silakan ulangi tindakan terakhir.',
        updated: 'Halaman telah diperbarui. Muat ulang sebelum melanjutkan. Salin isian yang belum disimpan terlebih dahulu.',
        changed: 'Akun login telah berubah. Muat ulang halaman sebelum melanjutkan. Salin isian yang belum disimpan terlebih dahulu.',
        unverified: 'Sesi belum dapat diperiksa. Isian formulir tetap ada. Periksa koneksi lalu coba periksa sesi lagi.',
    };
    const show = () => {
        if (state.unavailable) {
            const notice = win.document.getElementById('wms-request-unavailable');
            if (notice) notice.hidden = false;
        }
        const banner = panel();
        if (!banner) return;
        // Keep the notice in normal page flow, outside the Livewire component.
        const main = win.document.querySelector?.('.fi-main');
        if (main && banner.parentElement !== main) main.prepend(banner);
        const newlyVisible = banner.hidden;
        banner.hidden = !state.mode;
        if (!state.mode) return;
        if (banner.dataset) banner.dataset.state = state.mode;
        const message = banner.querySelector?.('[data-session-message]');
        if (message) message.textContent = messages[state.mode];
        for (const [selector, visible] of [
            ['[data-session-login]', state.mode === 'expired'],
            ['[data-session-reload]', ['changed', 'updated'].includes(state.mode)],
            ['[data-session-retry]', state.mode === 'unverified'],
            ['[data-session-dismiss]', state.mode === 'recovered'],
        ]) {
            const button = banner.querySelector?.(selector);
            if (button) button.hidden = !visible;
        }
        if (newlyVisible && state.mode === 'expired') banner.focus({ preventScroll: true });
    };
    const syncToken = (token) => {
        win.document.querySelector?.('meta[name="csrf-token"]')?.setAttribute('content', token);
        for (const element of win.document.querySelectorAll?.('[data-csrf]') ?? []) element.setAttribute('data-csrf', token);
        if (win.livewireScriptConfig) win.livewireScriptConfig.csrf = token;
    };
    const checkSession = () => {
        if (state.pending) return state.pending;
        const banner = panel();
        const url = banner?.dataset?.sessionCheckUrl;
        const expectedUser = banner?.dataset?.sessionUser;
        // Older cached markup can still safely offer a normal login link.
        if (!url || !expectedUser) {
            state.mode = 'expired';
            show();
            return Promise.resolve();
        }
        state.mode = 'checking';
        show();
        state.pending = (async () => {
            try {
                const response = await win.fetch(url, {
                    method: 'GET', credentials: 'same-origin', cache: 'no-store',
                    headers: { Accept: 'application/json' },
                });
                if (response.status === 401) {
                    state.mode = 'expired';
                    return;
                }
                if (!response.ok) throw new Error('Session check unavailable');
                const session = await response.json();
                if (!session.authenticated || session.user_id == null || typeof session.csrf_token !== 'string' || !session.csrf_token) {
                    throw new Error('Invalid session response');
                }
                if (String(session.user_id) !== expectedUser) {
                    state.expired = false;
                    state.mode = 'changed';
                    return;
                }
                syncToken(session.csrf_token);
                state.expired = false;
                state.mode = 'recovered';
            } catch {
                state.mode = 'unverified';
            } finally {
                state.pending = null;
                show();
            }
        })();
        return state.pending;
    };
    const register = () => {
        if (state.installed || !win.Livewire) return;
        state.installed = true;
        win.Livewire.hook('request', ({ fail, succeed, respond }) => {
            let requiresReload = false;
            respond?.(({ response }) => {
                requiresReload = response.headers?.get('X-WMS-Recovery') === 'reload';
            });
            succeed?.(() => {
                state.unavailable = false;
                const notice = win.document.getElementById('wms-request-unavailable');
                if (notice) notice.hidden = true;
                if (state.mode === 'recovered') { state.mode = null; show(); }
            });
            fail(({ status, preventDefault }) => {
                if ([502, 503, 504].includes(status)) {
                    preventDefault(); state.unavailable = true; show(); return;
                }
                if (status !== 419) return;
                preventDefault();
                if (requiresReload) {
                    state.expired = false;
                    state.mode = 'updated';
                    show();
                    return;
                }
                state.expired = true;
                // Only inspect the session. Never replay a save, print, or scan.
                checkSession();
            });
        });
    };
    win.document.addEventListener('livewire:init', register, { once: true });
    win.document.addEventListener('livewire:navigated', show);
    win.addEventListener?.('focus', () => { if (state.expired) checkSession(); });
    win.document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-session-dismiss], [data-session-reload], [data-session-retry]');
        if (!button || !panel()?.contains(button)) return;
        if (button.hasAttribute('data-session-dismiss')) { state.mode = null; show(); }
        if (button.hasAttribute('data-session-reload')) win.location.reload();
        if (button.hasAttribute('data-session-retry')) checkSession();
    });
    register();
    return state;
}

if (typeof window !== 'undefined') installSessionRecovery(window);

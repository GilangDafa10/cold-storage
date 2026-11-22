import './invoice-feedback.js';
import './activity-feedback.js';
// One hook per document, including repeated Filament SPA navigations.
export function installSessionRecovery(win) {
    if (win.__wmsSessionRecovery) return win.__wmsSessionRecovery;

    const state = { installed: false, expired: false, mode: null, pending: null };
    win.__wmsSessionRecovery = state;
    const panel = () => win.document.getElementById('wms-session-expired');
    const messages = {
        server: 'Terjadi gangguan saat memproses permintaan. Isian formulir tetap ada. Jika baru menyimpan atau memindai, periksa data sebelum mencoba lagi. Salin isian yang belum disimpan sebelum memuat ulang.',
        checking: 'Memeriksa sesi. Isian formulir tetap ada di halaman ini.',
        expired: 'Sesi Anda telah berakhir. Masuk kembali di tab baru, lalu kembali ke halaman ini. Isian formulir tetap ada. Permintaan ini tidak akan dikirim ulang otomatis.',
        recovered: 'Sesi tersambung kembali. Isian formulir tetap ada. Silakan ulangi tindakan terakhir.',
        updated: 'Halaman telah diperbarui. Muat ulang sebelum melanjutkan. Salin isian yang belum disimpan terlebih dahulu.',
        changed: 'Akun login telah berubah. Muat ulang halaman sebelum melanjutkan. Salin isian yang belum disimpan terlebih dahulu.',
        unverified: 'Sesi belum dapat diperiksa. Isian formulir tetap ada. Periksa koneksi lalu coba periksa sesi lagi.',
    };
    const show = () => {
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
            ['[data-session-reload]', ['changed', 'updated', 'server'].includes(state.mode)],
            ['[data-session-retry]', state.mode === 'unverified'],
            ['[data-session-dismiss]', ['recovered', 'server'].includes(state.mode)],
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
    const inlineNotices = new Set();
    const actionVersions = new WeakMap();
    const clearInlineNotices = (root = null) => {
        for (const notice of inlineNotices) {
            if (!root || root.contains(notice)) { notice.remove(); inlineNotices.delete(notice); }
        }
    };
    const actionContext = (payload) => {
        try { if (typeof payload === 'string') payload = JSON.parse(payload); } catch { return null; }
        const changesData = /^(?:save|store|create|update|delete|destroy|submit|move|scan|confirm|generate|finalize|complete|resolve|cancel|callMounted(?:Table|FormComponent)?Action)(?:$|[A-Z])/;
        const opensUserEdit = call => call.method === 'mountTableAction' && call.params?.[0] === 'edit';
        const component = payload?.components?.find(item => item.calls?.some(call => changesData.test(call.method)))
            ?? payload?.components?.find(item => item.calls?.some(opensUserEdit));
        if (!component) return null;
        let id;
        try { id = JSON.parse(component.snapshot).memo.id; } catch { return null; }
        const root = [...win.document.querySelectorAll('[wire\\:id]')].find(element => element.getAttribute('wire:id') === id);
        if (!root) return null;
        const openingUserEdit = component.calls.some(opensUserEdit) && !!root.closest?.('body.kent-users-screen');
        if (!openingUserEdit && !component.calls.some(call => changesData.test(call.method))) return null;
        const methods = component.calls.map(call => call.method);
        const form = [...root.querySelectorAll('form')].find(element => methods.includes(element.getAttribute('wire:submit')?.split('(')[0]));
        const active = win.document.activeElement;
        const button = (root.contains(active) && active?.closest('button')) || form?.querySelector('button[type="submit"]');
        const anchor = openingUserEdit ? root.querySelector('.fi-ta') : button?.closest('.fi-modal-footer-actions, .fi-ac, .wms-intake-submit, .wms-dispatch-submit, .wms-move-confirm') || button || form;
        if (!anchor) return null;
        clearInlineNotices(root);
        const version = Symbol();
        actionVersions.set(root, version);
        return { root, anchor, version, openingUserEdit };
    };
    const showInlineFailure = (context) => {
        if (!context?.anchor.isConnected || actionVersions.get(context.root) !== context.version) return;
        clearInlineNotices(context.root);
        const notice = win.document.createElement('p');
        notice.className = 'wms-inline-request-error';
        notice.setAttribute('role', 'alert');
        notice.textContent = context.openingUserEdit
            ? 'Form Edit User belum berhasil dimuat. Klik Edit User lagi untuk mencoba.'
            : 'Hasil belum terkonfirmasi. Periksa data sebelum mencoba lagi.';
        context.anchor.insertAdjacentElement(context.openingUserEdit ? 'beforebegin' : 'afterend', notice);
        inlineNotices.add(notice);
    };
    const register = () => {
        if (state.installed || !win.Livewire) return;
        state.installed = true;
        win.Livewire.hook('request', ({ payload, fail, succeed, respond }) => {
            const action = actionContext(payload);
            let requiresReload = false;
            respond?.(({ response }) => {
                requiresReload = response.headers?.get('X-WMS-Recovery') === 'reload';
            });
            succeed?.(() => {
                if (action && actionVersions.get(action.root) === action.version) clearInlineNotices(action.root);
                if (state.mode === 'recovered') { state.mode = null; show(); }
            });
            fail(({ status, preventDefault }) => {
                if ((status === 0 || status >= 500) && win.document.querySelector?.('body.kent-activity-screen activity-read-feedback') && win.__wmsActivityFeedback?.installed) {
                    preventDefault();
                    return;
                }
                if ((status === 0 || status >= 500) && win.document.querySelector?.('body.wms-master-screen:not(.kent-users-screen)') && win.__wmsMasterDataFeedback?.installed) {
                    preventDefault();
                    return;
                }
                if (status === 0 && action?.openingUserEdit) {
                    preventDefault(); showInlineFailure(action); return;
                }
                if (status === 500) {
                    preventDefault();
                    if (!action) { state.mode = 'server'; show(); }
                    else showInlineFailure(action);
                    return;
                }
                if ([502, 503, 504].includes(status)) {
                    preventDefault(); showInlineFailure(action); return;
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
    win.document.addEventListener('livewire:navigated', () => { clearInlineNotices(); if (state.mode === 'server') state.mode = null; show(); });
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

if (typeof window !== 'undefined') { installSessionRecovery(window); installMasterDataFeedback(window); }

// Only Master Data owns these notices; failed writes are never replayed.
export function installMasterDataFeedback(win) {
    if (win.__wmsMasterDataFeedback) return win.__wmsMasterDataFeedback;
    const state = { installed: false, entries: new Map() };
    win.__wmsMasterDataFeedback = state;
    const readMethods = new Set(['$refresh', '$commit', 'gotoPage', 'setPage', 'nextPage', 'previousPage', 'removeTableFilters', 'removeTableFilter', 'resetTableSearch', 'resetTableFilters']);
    const readable = commit => (commit.calls ?? []).every(call => readMethods.has(call.method))
        && Object.keys(commit.updates ?? {}).every(key => /^(tableSearch|tableFilters|tableRecordsPerPage|tableSortColumn|tableSortDirection|toggledTableColumns|paginators)(\.|$)/.test(key));
    const owns = component => component?.el?.closest('body.wms-master-screen:not(.kent-users-screen)');
    const clean = entry => {
        entry.notice?.remove();
        for (const element of entry.root.querySelectorAll('.fi-ta-content,.fi-ta-pagination')) element.inert = false;
    };
    const register = () => {
        if (state.installed || !win.Livewire) return;
        state.installed = true;
        win.Livewire.hook('commit', ({ component, commit, succeed, fail }) => {
            if (!owns(component)) return;
            const previous = state.entries.get(component.id);
            const read = readable(commit);
            const writes = (commit.calls ?? []).some(call => /^(?:save|store|create|update|delete|destroy|submit|generate|confirm|callMounted(?:Table|FormComponent)?Action)(?:$|[A-Z])/.test(call.method));
            if (!read && !writes) return;
            // A read response must not dismiss an uncertain save result.
            if (previous?.failed && !previous.read && read) return;
            const entry = { root: component.el, read, failed: false, previous, notice: null,
                calls: structuredClone(commit.calls ?? []), updates: structuredClone(commit.updates ?? {}) };
            state.entries.set(component.id, entry);
            const current = () => entry.root.isConnected && owns(component) && state.entries.get(component.id) === entry;
            succeed(() => win.requestAnimationFrame(() => {
                if (!current()) return;
                if (previous) clean(previous);
                clean(entry);
                state.entries.delete(component.id);
            }));
            fail(() => {
                if (!current()) return;
                if (previous) clean(previous);
                entry.failed = true;
                const notice = win.document.createElement('div');
                notice.className = 'wms-master-request-error';
                notice.setAttribute('role', 'alert');
                const message = win.document.createElement('p');
                message.textContent = read
                    ? 'Data belum berhasil dimuat. Hasil tabel masih memakai data sebelumnya.'
                    : 'Hasil belum terkonfirmasi. Isian tetap ada. Periksa data sebelum mencoba menyimpan kembali.';
                notice.append(message);
                if (read) {
                    const retry = win.document.createElement('button');
                    retry.type = 'button';
                    retry.textContent = 'Muat ulang data';
                    retry.addEventListener('click', () => {
                        if (!current() || !entry.failed) return;
                        retry.disabled = true;
                        const wire = component.$wire;
                        for (const [key, value] of Object.entries(entry.updates)) wire.$set(key, value, false);
                        if (entry.calls.length) for (const call of entry.calls) wire.$call(call.method, ...(call.params ?? []));
                        else wire.$commit();
                    });
                    notice.append(retry);
                    for (const element of entry.root.querySelectorAll('.fi-ta-content,.fi-ta-pagination')) element.inert = true;
                }
                const modal = [...entry.root.querySelectorAll('.fi-modal-window')].find(element => element.getClientRects().length);
                const anchor = !read && modal?.querySelector('.fi-modal-footer-actions, .fi-modal-footer');
                if (anchor) anchor.append(notice);
                else (entry.root.querySelector('.fi-ta') ?? entry.root).prepend(notice);
                entry.notice = notice;
            });
        });
    };
    win.document.addEventListener('livewire:init', register, { once: true });
    win.document.addEventListener('livewire:navigated', () => {
        for (const entry of state.entries.values()) clean(entry);
        state.entries.clear();
    });
    register();
    return state;
}

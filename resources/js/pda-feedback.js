import { dismissOnBackdrop } from './pda-confirm.js';

// Device feedback is optional; inability to vibrate never changes a warehouse operation.
export function vibrateError(device = globalThis.navigator) {
    try { return typeof device?.vibrate === 'function' && device.vibrate([100, 60, 100]); }
    catch { return false; }
}

export function operationalErrorMessage(error) {
    const name = error?.name;
    if (name === 'AbortError' || name === 'TimeoutError') return 'Server belum merespons. Periksa koneksi dan coba kembali; antrean tetap tersimpan.';
    if (['QuotaExceededError', 'SecurityError', 'InvalidStateError', 'ConstraintError', 'UnknownError', 'DataError'].includes(name)) return 'Penyimpanan PDA belum dapat digunakan. Jangan hapus antrean; hubungkan kembali dan coba lagi.';
    if (name === 'SyntaxError') return 'Respons server belum dapat dibaca. Coba sinkronkan kembali; antrean tetap tersimpan.';
    if (name === 'TypeError' || name === 'NetworkError') return 'Tidak dapat terhubung ke server. Periksa koneksi; antrean tetap tersimpan.';
    const message = typeof error === 'string' ? error : error?.message;
    if (/server error|service unavailable/i.test(message || '')) return 'Server sedang mengalami gangguan. Coba sinkronkan kembali; antrean tetap tersimpan.';
    if (/unauthorized|page expired|csrf token mismatch/i.test(message || '')) return 'Sesi login berakhir. Login kembali dengan akun yang sama; antrean tetap tersimpan.';
    if (!message || /failed to fetch|load failed|networkerror|network request failed|unexpected token|is not a function|undefined|not found|request failed/i.test(message)) return 'Proses belum berhasil. Perbarui data dan coba kembali; antrean tetap tersimpan.';
    return message;
}

export function createPdaErrorFeedback(root, device = globalThis.navigator, timers = globalThis) {
    const box = root.querySelector('#pda-error-toast');
    const text = root.querySelector('#pda-error-text');
    const close = root.querySelector('#pda-error-dismiss');
    const title = root.querySelector('#pda-feedback-title');
    const label = root.querySelector('#pda-feedback-label');
    const action = root.querySelector('#pda-feedback-action');
    const later = root.querySelector('#pda-feedback-later');
    let timer = null, retryAction = null;
    const clear = () => {
        timers.clearTimeout(timer); timer = null; retryAction = null;
        box.close?.(); box.hidden = true; text.textContent = '';
    };
    const onClose = () => { if (!box.open) clear(); };
    const act = () => { const retry = retryAction; clear(); retry?.(); };
    close.addEventListener('click', clear);
    action?.addEventListener('click', act);
    later?.addEventListener('click', clear);
    box.addEventListener?.('close', onClose);
    if (box.showModal) dismissOnBackdrop(box);
    return {
        show(message, {repeat = false, error = true, retry = null} = {}) {
            message = error ? operationalErrorMessage(message) : message;
            timers.clearTimeout(timer);
            if (error && (repeat || box.hidden || text.textContent !== message)) vibrateError(device);
            box.setAttribute?.('data-tone', error ? 'error' : 'success');
            text.setAttribute?.('aria-live', error ? 'assertive' : 'polite');
            const synced = !error && message.startsWith('Sinkronisasi selesai.');
            if (title) title.textContent = error ? (retry ? 'Gagal sinkronisasi' : 'Perlu diperiksa') : (synced ? 'Sinkronisasi selesai' : 'Berhasil');
            if (label) label.textContent = error ? (retry ? 'Belum terkirim' : 'Perlu perhatian') : 'Berhasil';
            retryAction = error && typeof retry === 'function' ? retry : null;
            if (later) later.hidden = !retryAction;
            if (action) action.textContent = retryAction ? 'Coba lagi' : error ? 'Mengerti' : 'Oke, lanjutkan';
            text.textContent = synced ? message.replace(/^Sinkronisasi selesai\.\s*/, '') : message;
            box.hidden = false;
            if (box.showModal && !box.open) box.showModal();
            // Keep messages available to read; successful transient feedback still expires.
            if (!error) {
                timer = timers.setTimeout(clear, 4000);
                timer?.unref?.();
            }
        },
        clear,
        destroy() {
            clear(); close.removeEventListener('click', clear);
            action?.removeEventListener('click', act); later?.removeEventListener('click', clear);
            box.removeEventListener?.('close', onClose);
        },
    };
}

export function watchOnlineFormErrors(root, feedback, Observer = globalThis.MutationObserver) {
    if (!Observer) return () => {};
    let previous = '';
    // Inline nodes remain error sources; the Forklift shell presents them once in its banner.
    const publish = () => {
        const messages = [...root.querySelectorAll('.pd-online-menu [role="alert"], .pd-online-menu .fi-fo-field-wrp-error-message')]
            .filter(node => !node.hidden && !node.closest('[hidden]'))
            .map(node => node.textContent.trim()).filter(Boolean);
        const unique = [...new Set(messages)];
        const message = unique.join(' ');
        if (message === previous) return;
        if (message) feedback.show(message);
        else if (previous) feedback.clear();
        previous = message;
    };
    const observer = new Observer(publish);
    observer.observe(root, {childList:true, subtree:true, characterData:true, attributes:true, attributeFilter:['hidden']});
    publish();
    return () => observer.disconnect();
}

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
    let timer = null;
    const clear = () => { timers.clearTimeout(timer); timer = null; box.hidden = true; text.textContent = ''; };
    close.addEventListener('click', clear);
    return {
        show(message, {repeat = false, error = true} = {}) {
            message = error ? operationalErrorMessage(message) : message;
            timers.clearTimeout(timer);
            if (error && (repeat || box.hidden || text.textContent !== message)) vibrateError(device);
            box.setAttribute?.('data-status', error ? 'error' : 'success');
            box.setAttribute?.('role', error ? 'alert' : 'status');
            box.setAttribute?.('aria-live', error ? 'assertive' : 'polite');
            text.textContent = message; box.hidden = false;
            timer = timers.setTimeout(clear, error ? 6000 : 4000);
            timer?.unref?.();
        },
        clear,
        destroy() { clear(); close.removeEventListener('click', clear); },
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

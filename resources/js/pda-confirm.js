// Dismissing a modal is always cancellation, never confirmation.
export function dismissOnBackdrop(dialog) {
    let startedOutside = false;
    const outside = event => {
        if (event.target !== dialog) return false;
        const bounds = dialog.getBoundingClientRect();
        return event.clientX < bounds.left || event.clientX > bounds.right
            || event.clientY < bounds.top || event.clientY > bounds.bottom;
    };
    dialog.addEventListener('pointerdown', event => { startedOutside = event.button === 0 && outside(event); });
    dialog.addEventListener('pointercancel', () => { startedOutside = false; });
    dialog.addEventListener('click', event => {
        const dismiss = startedOutside && outside(event);
        startedOutside = false;
        if (dismiss) dialog.close('cancel');
    });
}

// Shared compact header for informational and confirmation popups.
function popupHeader(dialog, title, label, tone) {
    dialog.className += ' pd-popup';
    dialog.dataset.tone = tone;
    const header = document.createElement('header'); header.className = 'pd-popup-head';
    const icon = document.createElement('span'); icon.className = 'pd-popup-icon';
    icon.setAttribute('aria-hidden', 'true');
    icon.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 3v1"/></svg>';
    const titles = document.createElement('div'); titles.className = 'pd-popup-titles';
    const category = document.createElement('small'); category.textContent = label;
    titles.append(category, title);
    const close = document.createElement('button'); close.type = 'button'; close.className = 'pd-popup-close';
    close.setAttribute('aria-label', 'Tutup popup');
    close.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="m6 6 12 12M6 18 18 6"/></svg>';
    close.onclick = () => dialog.close('cancel');
    header.append(icon, titles, close);
    return header;
}

// The application's confirmation dialog keeps focus inside until dismissed.
export function confirmPdaAction({title: heading, description: message, confirmLabel, danger = false}) {
    const previousFocus = document.activeElement;
    const dialog = document.createElement('dialog');
    dialog.className = 'pd-confirm-dialog';
    dialog.setAttribute('aria-labelledby', 'pd-cancel-title');
    dialog.setAttribute('aria-describedby', 'pd-cancel-description');
    const title = document.createElement('h2');
    title.id = 'pd-cancel-title';
    title.textContent = heading;
    const description = document.createElement('p');
    description.id = 'pd-cancel-description';
    description.textContent = message;
    const actions = document.createElement('div');
    actions.className = 'pd-confirm-actions pd-popup-actions';
    const back = document.createElement('button');
    back.type = 'button';
    back.className = 'pd-secondary';
    back.textContent = 'Kembali';
    back.autofocus = true;
    const confirm = document.createElement('button');
    confirm.type = 'button';
    confirm.className = 'pd-primary'+(danger ? ' pd-confirm-danger' : '');
    confirm.textContent = confirmLabel;
    actions.append(back, confirm);
    description.className = 'pd-popup-content';
    dialog.append(popupHeader(dialog, title, 'Konfirmasi', 'warning'), description, actions);

    return new Promise(resolve => {
        dialog.addEventListener('close', () => {
            const accepted = dialog.returnValue === 'confirm';
            dialog.remove();
            if (previousFocus?.isConnected) previousFocus.focus({preventScroll: true});
            resolve(accepted);
        }, {once: true});
        back.onclick = () => dialog.close('cancel');
        confirm.onclick = () => dialog.close('confirm');
        dialog.addEventListener('cancel', event => {
            event.preventDefault();
            dialog.close('cancel');
        });
        dismissOnBackdrop(dialog);
        document.body.append(dialog);
        dialog.showModal();
        back.focus({preventScroll: true});
    });
}

export function confirmPutawayCancellation() {
    return confirmPdaAction({
        title: 'Batalkan peletakan?',
        description: 'Pastikan cage belum diletakkan dan hasilnya belum tersimpan di Antrean sinkronisasi. Tugas akan dilepas agar dapat disiapkan kembali.',
        confirmLabel: 'Batalkan peletakan',
        danger: true,
    });
}

export function showPutawayGuide() {
    if (document.getElementById('pd-putaway-guide')) return;
    const previousFocus = document.activeElement;
    const dialog = document.createElement('dialog');
    dialog.id = 'pd-putaway-guide';
    dialog.className = 'pd-confirm-dialog pd-putaway-guide';
    dialog.setAttribute('aria-labelledby', 'pd-putaway-guide-title');
    dialog.setAttribute('aria-describedby', 'pd-putaway-guide-description');
    const title = document.createElement('h2');
    title.id = 'pd-putaway-guide-title';
    title.textContent = 'Peletakan cage';
    const header = popupHeader(dialog, title, 'Petunjuk', 'info');
    const description = document.createElement('div');
    description.id = 'pd-putaway-guide-description';
    description.className = 'pd-popup-content';
    description.textContent = 'Siapkan tugas saat online. Taruh cage sesuai lokasi tujuan, lalu tekan SELESAI.';
    const context = document.createElement('div'); context.className = 'pd-popup-context';
    const strong = document.createElement('strong'); strong.textContent = 'Scan cage bersifat opsional';
    const note = document.createElement('span'); note.textContent = 'Hasil tetap tersimpan saat offline.';
    context.append(strong, note); description.append(context);
    const actions = document.createElement('div'); actions.className = 'pd-popup-actions';
    const done = document.createElement('button'); done.type = 'button'; done.className = 'pd-primary'; done.textContent = 'Mengerti';
    done.onclick = () => dialog.close(); actions.append(done);
    dialog.append(header, description, actions);
    dialog.addEventListener('close', () => {
        dialog.remove();
        if (previousFocus?.isConnected) previousFocus.focus({preventScroll: true});
    }, {once: true});
    dismissOnBackdrop(dialog);
    document.body.append(dialog);
    dialog.showModal();
    done.focus({preventScroll: true});
}

// The application's confirmation dialog keeps focus inside until a choice is made.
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
    actions.className = 'pd-confirm-actions';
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
    dialog.append(title, description, actions);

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
    const header = document.createElement('header');
    const title = document.createElement('h2');
    title.id = 'pd-putaway-guide-title';
    title.textContent = 'Petunjuk peletakan';
    const close = document.createElement('button');
    close.type = 'button';
    close.setAttribute('aria-label', 'Tutup petunjuk peletakan');
    const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    icon.setAttribute('viewBox', '0 0 24 24');
    icon.setAttribute('fill', 'none');
    icon.setAttribute('stroke', 'currentColor');
    icon.setAttribute('stroke-width', '1.5');
    icon.setAttribute('aria-hidden', 'true');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', 'M6 18 18 6M6 6l12 12');
    path.setAttribute('stroke-linecap', 'round');
    path.setAttribute('stroke-linejoin', 'round');
    icon.append(path);
    close.append(icon);
    close.onclick = () => dialog.close();
    header.append(title, close);
    const description = document.createElement('p');
    description.id = 'pd-putaway-guide-description';
    description.textContent = 'Siapkan tugas saat online. Taruh sesuai tujuan, lalu tekan SELESAI. Scan cage bersifat opsional; hasil tetap tersimpan saat offline.';
    dialog.append(header, description);
    let timer;
    dialog.addEventListener('close', () => {
        clearTimeout(timer);
        dialog.remove();
        if (previousFocus?.isConnected) previousFocus.focus({preventScroll: true});
    }, {once: true});
    document.body.append(dialog);
    dialog.showModal();
    close.focus({preventScroll: true});
    timer = setTimeout(() => dialog.close(), 6000);
}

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

import { locationCodeNode } from './location-code.js';

const node = (tag, text, className) => {
    const element = document.createElement(tag);
    if (text != null) element.textContent = text;
    if (className) element.className = className;
    return element;
};

export function taskStatus(task) {
    if (task.block_reason) return {label: 'Terkendala', state: 'blocked'};
    if (task.own) return {label: 'Tugas saya', state: 'own'};
    if (task.claimed) return {label: 'Dipegang '+(task.claimed_by_name || 'operator tidak tersedia'), state: 'locked'};
    return {label: 'Tersedia', state: 'available'};
}

export function taskActionReason(task, {ready, clock = true, busy, connected}) {
    if (task.block_reason) return task.block_reason;
    if (task.claimed && !task.own) return 'Tugas ini sedang dikerjakan '+(task.claimed_by_name || 'operator lain')+'.';
    if (busy) return 'Tunggu proses yang sedang berjalan selesai.';
    if (!ready || !clock) return 'Hubungkan untuk menyiapkan PDA dan menyelaraskan jam.';
    if (!task.own && !connected) return 'Hubungkan untuk menyiapkan tugas ini.';
    return '';
}

export function taskHeader(task) {
    const top = node('div', null, 'pd-task-top');
    const status = taskStatus(task);
    const badge = node('span', status.label, 'pd-label');
    badge.dataset.status = status.state;
    top.append(node('h3', task.code), badge);
    return top;
}

/** Shared information order for picking and placement, including older cached tasks. */
export function taskDetails(task, {putaway = false, compact = false} = {}) {
    const details = node('div', null, 'pd-task-details');
    if (compact && putaway) {
        const route = node('div', null, 'pd-putaway-route');
        const source = task.source_location || 'Asal belum tersedia';
        const destination = task.location || 'Belum ditentukan';
        route.setAttribute('aria-label', 'Dari '+source+' ke '+destination);
        route.append(node('span', source, task.source_location ? '' : 'pd-route-unknown'));
        const arrow = node('span', '→', 'pd-route-arrow');
        arrow.setAttribute('aria-hidden', 'true');
        route.append(arrow, node('span', destination, task.location ? '' : 'pd-route-unknown'));
        details.append(route, node('p', task.customer || 'Customer belum tersedia', 'pd-task-customer'));
        details.append(node('p', (task.sku || '—')+' · '+task.quantity+' '+(task.unit || 'dus'), 'pd-task-sku'));
        if (task.returning) details.append(node('small', 'Pengembalian sisa', 'pd-task-meta'));
        return details;
    }
    if (compact && !putaway) {
        details.append(node('p', 'Order '+(task.order_no || 'Belum tersedia'), 'pd-task-order'));
        const row = node('div', null, 'pd-pick-position');
        const location = node(task.location ? 'button' : 'span', null, 'pd-pick-location');
        if (task.location) {
            location.type = 'button';
            location.dataset.taskMapLocation = task.location;
            location.setAttribute('aria-label', 'Lihat lokasi '+task.location+' di peta');
        }
        location.append(locationCodeNode(task.location || 'Belum tersedia'));
        if (task.level != null) location.append(node('span', 'L'+task.level, 'pd-task-level'));
        row.append(location, node('strong', task.planned+' '+(task.unit || 'dus'), 'pd-task-quantity'));
        details.append(row, node('p', task.customer || 'Customer belum tersedia', 'pd-task-customer'));
        const meta = 'SKU '+(task.sku || '—')+(task.remaining != null ? ' · Sisa '+task.remaining+' '+(task.unit || 'dus') : '');
        details.append(node('p', meta, 'pd-task-meta'));
        return details;
    }
    const location = node('div', null, 'pd-task-location');
    location.append(node('small', putaway ? (task.returning ? 'Tujuan pengembalian sisa' : 'Lokasi tujuan') : 'Lokasi asal'));
    const code = node('strong');
    code.append(locationCodeNode(task.location || (putaway ? 'Ditentukan saat persiapan' : 'Belum tersedia')));
    location.append(code);
    if (!putaway && task.level != null) location.append(node('span', 'Level '+task.level, 'pd-task-level'));
    if (task.location) {
        const map = node('button', 'Lihat di peta', 'pd-task-map-link');
        map.type = 'button'; map.dataset.taskMapLocation = task.location;
        location.append(map);
    }
    details.append(location, node('p', task.customer || 'Customer belum tersedia', 'pd-task-customer'), node('p', 'SKU '+(task.sku || '—'), 'pd-task-sku'));
    const quantity = putaway ? task.quantity+' '+(task.unit || 'dus') : 'Rencana '+task.planned+' '+(task.unit || 'dus');
    details.append(node('p', quantity, 'pd-task-quantity'));
    if (!putaway) details.append(node('p', 'Order '+(task.order_no || 'Belum tersedia'), 'pd-task-meta'));
    if (putaway) details.append(node('small', task.returning ? 'Pengembalian sisa' : 'Peletakan baru', 'pd-task-meta'));
    else if (task.remaining != null) details.append(node('small', 'Sisa cage '+task.remaining+' '+(task.unit || 'dus'), 'pd-task-meta'));
    return details;
}

export function updateTaskAction(button, hint, task, state) {
    const reason = taskActionReason(task, state);
    button.disabled = !!reason;
    hint.textContent = reason;
    hint.hidden = !reason;
    if (button.dataset.compactPick === 'true') {
        button.hidden = !!task.block_reason || !!(task.claimed && !task.own);
        // The holder is already named in the status; retain actionable block reasons.
        hint.hidden = !reason || !!(!task.block_reason && task.claimed && !task.own);
    }
    if (hint.id) {
        if (reason) button.setAttribute('aria-describedby', hint.id);
        else button.removeAttribute('aria-describedby');
    }
}

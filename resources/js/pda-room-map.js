const order = new Intl.Collator('id', { numeric: true });
export function roomRows(locations, room) {
    return [...new Set(locations.filter(location => String(location.room) === String(room)).map(location => String(location.row ?? '')))].sort(order.compare);
}
export function rowLocations(locations, room, row) {
    return locations.filter(location => String(location.room) === String(room) && String(location.row ?? '') === row)
        .sort((a, b) => (Number(a.column) || Infinity) - (Number(b.column) || Infinity) || order.compare(a.code, b.code));
}
export function locationState(location) {
    if (location.blocked) return 'blocked';
    if (!location.cages.length) return 'empty';
    return location.capacity != null && location.cages.length >= location.capacity ? 'full' : 'filled';
}
const node = (tag, text, className) => {
    const element = document.createElement(tag);
    if (text !== undefined) element.textContent = text;
    if (className) element.className = className;
    return element;
};
export function initRoomMap(root) {
    const $ = id => root.querySelector('#'+id);
    let locations = [], room = null, row = '', page = 0, selected = null, rows = [];
    const dialog = $('pd-map-dialog');
    function setDialogOpen(open) {
        dialog.hidden=!open;
        document.body.classList.toggle('pd-map-modal-open',open);
    }
    function close() {
        setDialogOpen(false);
        const code = selected;
        [...$('map').querySelectorAll('[data-map-code]')].find(button => button.dataset.mapCode === code)?.focus({ preventScroll: true });
    }
    function markSelection() {
        for(const button of $('map').querySelectorAll('[data-map-code]'))button.setAttribute('aria-pressed',String(button.dataset.mapCode===selected));
        $('pd-map-selected').hidden=!selected;
        $('pd-map-selected').textContent=selected?'Lokasi dipilih: '+selected:'';
    }
    function detail(code) {
        const location = locations.find(item => item.code === code && String(item.room) === String(room));
        if (!location) { selected=null;markSelection();close();return; }
        selected = code; markSelection(); $('pd-map-title').textContent = code;
        const capacity = location.capacity == null ? 'tanpa batas kapasitas' : 'kapasitas '+location.capacity;
        $('pd-map-description').textContent = `Kamar ${room} · ${row ? 'Baris '+row : 'Baris belum dipetakan'} · ${location.cages.length} cage · ${capacity}`;
        const body = $('pd-map-cages'); body.replaceChildren();
        if (location.blocked) body.append(node('p', 'Lokasi diblokir. Periksa kondisi fisik sebelum digunakan.', 'pd-map-warning'));
        if (!location.cages.length) body.append(node('p', 'Belum ada cage tersimpan di lokasi ini.', 'pd-muted'));
        const cages = [...location.cages].sort((a,b) => (Number(b.level)||0)-(Number(a.level)||0));
        cages.forEach((cage, index) => {
            const article = node('article', undefined, 'pd-map-cage');
            const identity = node('span'); identity.append(node('strong', cage.code),node('small', cage.sku || '—'));
            article.append(identity,node('span', 'Level '+(cage.level ?? '—')+(index===0 && Number(cage.level)>0 ? ' · teratas' : ''), 'pd-map-level'));body.append(article);
        });
        const wasHidden = dialog.hidden; setDialogOpen(true);
        if (wasHidden) $('pd-map-close').focus({ preventScroll: true });
    }
    function render(nextLocations = locations) {
        locations = nextLocations;
        const nextRoom = $('room').value;
        if (nextRoom !== room) { room = nextRoom; row = ''; page = 0; selected = null; setDialogOpen(false); }
        rows = roomRows(locations, room);
        if (!rows.includes(row)) { row = rows[0] ?? ''; page = 0; }
        const index = rows.indexOf(row);
        $('pd-map-row-label').textContent = rows.length ? (row ? 'Baris '+row : 'Belum dipetakan') : 'Belum ada baris';
        $('pd-map-prev-row').disabled = index <= 0;
        $('pd-map-next-row').disabled = index < 0 || index >= rows.length-1;
        const all = rowLocations(locations, room, row);
        if (page*8 >= all.length) page = 0;
        const visible = all.slice(page*8,page*8+8);
        $('pd-map-context').textContent = rows.length ? `Kamar ${room} · ${row ? 'Baris '+row : 'Lokasi lama'}` : 'Belum ada lokasi';
        $('map').replaceChildren();
        if (!all.length) $('map').append(node('p', 'Tidak ada lokasi untuk pilihan ini.', 'pd-muted'));
        else {
            const left = node('div', undefined, 'pd-map-bank'), right = node('div', undefined, 'pd-map-bank');
            const gap = node('span');gap.setAttribute('aria-hidden','true');
            visible.forEach((location, index) => {
                const state = locationState(location);
                const button = node('button', undefined, 'pd-map-tile '+state);
                const label=state==='blocked'?'Diblokir':state==='empty'?'Kosong':state==='full'?'Penuh':'Terisi';
                button.append(node('strong',location.column == null ? location.code : 'Kolom '+String(location.column).padStart(2,'0')),node('small',location.cages.length+' / '+(location.capacity??'∞')+' cage'),node('span',label,'pd-map-tile-state'));
                button.type = 'button'; button.dataset.mapCode = location.code;
                button.setAttribute('aria-label', `${location.code}, ${label}, ${location.cages.length} cage, kapasitas ${location.capacity??'tanpa batas'}`);
                button.setAttribute('aria-pressed',String(location.code===selected));
                button.onclick = () => detail(location.code);
                (index%2===0?left:right).append(button);
            });
            $('map').append(left, gap, right);
        }
        $('pd-map-pagination').hidden = all.length <= 8;
        $('pd-map-page-label').textContent = `${all.length ? page*8+1 : 0}–${Math.min(page*8+8, all.length)} dari ${all.length} lokasi`;
        $('pd-map-prev-page').disabled = page === 0;
        $('pd-map-next-page').disabled = (page+1)*8 >= all.length;
        if(selected&&!locations.some(location=>location.code===selected&&String(location.room)===String(room))){selected=null;setDialogOpen(false);}
        markSelection();
        if (selected && !dialog.hidden) detail(selected);
    }
    function changeRow(delta) {
        const next = rows[rows.indexOf(row)+delta];
        if (next === undefined) return;
        row = next; page = 0; setDialogOpen(false); selected = null; render();
    }
    $('pd-map-prev-row').onclick = () => changeRow(-1);
    $('pd-map-next-row').onclick = () => changeRow(1);
    $('pd-map-prev-page').onclick = () => { page = Math.max(0,page-1); render(); };
    $('pd-map-next-page').onclick = () => { page++; render(); };
    $('pd-map-close').onclick = close;
    dialog.onclick = event => { if (event.target === dialog) close(); };
    dialog.addEventListener('keydown', event => {
        if (event.key === 'Escape') { event.preventDefault(); close(); }
        if (event.key === 'Tab') { event.preventDefault(); $('pd-map-close').focus(); }
    });
    return { render };
}

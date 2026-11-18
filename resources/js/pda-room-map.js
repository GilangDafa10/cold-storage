const order = new Intl.Collator('id', { numeric: true });
export const locationLayout = location => location.block ? 'block' : location.rack_code ? 'rack' : 'legacy';
const groupKey = location => String(location.block || location.rack_code || location.row || '');
export function roomRows(locations, room) {
    return [...new Set(locations.filter(location => String(location.room) === String(room)).map(groupKey))].sort(order.compare);
}
export function rowLocations(locations, room, row) {
    return locations.filter(location => String(location.room) === String(room) && groupKey(location) === row)
        .sort((a, b) => (Number(a.lane ?? a.rack_column ?? a.column) || Infinity) - (Number(b.lane ?? b.rack_column ?? b.column) || Infinity)
            || (Number(a.depth ?? a.rack_level) || 0) - (Number(b.depth ?? b.rack_level) || 0) || order.compare(a.code, b.code));
}
export function locationState(location) {
    if (location.blocked) return 'blocked';
    if (!location.cages.length) return 'empty';
    return location.capacity != null && location.cages.length >= location.capacity ? 'full' : 'filled';
}
export function findCages(locations, query) {
    const code = query.trim().toLocaleUpperCase('id-ID');
    return code ? locations.flatMap(location => location.cages
        .filter(cage => cage.code.toLocaleUpperCase('id-ID').includes(code))
        .map(cage => ({location, cage}))).slice(0, 5) : [];
}
export function filterLocations(locations, filter) {
    return locations.filter(location => filter === 'all'
        || filter === 'filled' && location.cages.length > 0
        || filter === 'empty' && locationState(location) === 'empty');
}
const node = (tag, text, className) => {
    const element = document.createElement(tag);
    if (text !== undefined) element.textContent = text;
    if (className) element.className = className;
    return element;
};
const displayNumber = value => /^\d+$/.test(String(value)) ? String(Number(value)) : String(value);
const rowLabel = (value, layout = 'legacy') => value ? (layout === 'block' ? 'Blok ' : layout === 'rack' ? 'Rak ' : 'Baris ')+displayNumber(value) : 'Baris belum dipetakan';
export const columnLabel = location => location.block ? `Lajur ${location.lane} · Kedalaman ${location.depth}`
    : location.rack_code ? `Kolom ${location.rack_column} · Level ${location.rack_level}`
    : location.column == null ? 'Lokasi '+location.code : 'Kolom '+displayNumber(location.column);
export const locationLabel = location => `Kamar ${location.room} · ${rowLabel(groupKey(location), locationLayout(location))} · ${columnLabel(location)}`;
export function initRoomMap(root) {
    const $ = id => root.querySelector('#'+id);
    let locations = [], room = null, row = '', page = 0, selected = null, rows = [], filter = 'all', layout = 'block', lane = '';
    const layouts = {block:'Denah blok', legacy:'Lokasi lama', rack:'Posisi rak existing'};
    const options = (select, entries, value) => {
        select.replaceChildren(...entries.map(([key,label]) => { const option=node('option',label); option.value=key; return option; }));
        select.value=value;
    };
    const inLayout = () => locations.filter(location => String(location.room) === String(room) && locationLayout(location) === layout);
    const inRow = () => rowLocations(inLayout(), room, row).filter(location => !lane || String(location.lane) === lane);
    const dialog = $('pd-map-dialog');
    function setDialogOpen(open) {
        dialog.hidden = !open;
        document.body.classList.toggle('pd-map-modal-open', open);
    }
    function close(restoreFocus = true) {
        setDialogOpen(false);
        if (restoreFocus) ([...$('map').querySelectorAll('[data-map-code]')].find(button => button.dataset.mapCode === selected)
            ?? $('pd-map-search')).focus({preventScroll: true});
    }
    function markSelection() {
        for (const button of $('map').querySelectorAll('[data-map-code]')) button.setAttribute('aria-pressed', String(button.dataset.mapCode === selected));
        const location = locations.find(item => item.code === selected && String(item.room) === String(room));
        $('pd-map-selected').hidden = !location;
        $('pd-map-selected').textContent = location ? 'Lokasi dipilih: '+locationLabel(location) : '';
    }
    function detail(code) {
        const location = locations.find(item => item.code === code && String(item.room) === String(room));
        if (!location) { selected = null; markSelection(); setDialogOpen(false); return; }
        selected = code; markSelection();
        $('pd-map-title').textContent = columnLabel(location);
        $('pd-map-description').textContent = locationLabel(location)+' · '+location.code;
        const meta = $('pd-map-detail-meta'); meta.replaceChildren();
        meta.append(node('span', 'Terisi '+location.cages.length+' cage'), node('span', 'Kapasitas '+(location.capacity ?? 'tanpa batas')));
        const body = $('pd-map-cages'); body.replaceChildren();
        if (location.blocked) body.append(node('p', 'Lokasi diblokir. Jangan digunakan untuk peletakan.', 'pd-map-warning'));
        if (!location.cages.length) body.append(node('p', 'Belum ada cage tersimpan di lokasi ini.', 'pd-muted'));
        const cages = [...location.cages].sort((a, b) => (Number(b.level) || 0) - (Number(a.level) || 0));
        cages.forEach((cage, index) => {
            const top = index === 0 && Number(cage.level) > 0;
            const article = node('article', undefined, 'pd-map-cage'+(top ? ' pd-map-cage--top' : ''));
            const identity = node('span', undefined, 'pd-map-cage-identity');
            identity.append(node('strong', cage.code), node('small', cage.sku || '—'));
            const level = node('span', cage.level ?? '—', 'pd-map-level');
            level.setAttribute('aria-label', 'Tingkat '+(cage.level ?? 'belum tercatat'));
            article.append(level, identity);
            if (top) article.append(node('span', 'Paling atas', 'pd-map-top-label'));
            body.append(article);
        });
        const wasHidden = dialog.hidden; setDialogOpen(true);
        if (wasHidden) $('pd-map-close').focus({preventScroll: true});
    }
    function render(nextLocations = locations) {
        locations = nextLocations;
        const nextRoom = $('room').value;
        if (nextRoom !== room) { room = nextRoom; row = ''; lane = ''; layout='block'; page = 0; selected = null; setDialogOpen(false); }
        const availableLayouts = Object.keys(layouts).filter(key => locations.some(location => String(location.room) === String(room) && locationLayout(location) === key));
        if (!availableLayouts.includes(layout)) layout = availableLayouts[0] || 'legacy';
        options($('pd-map-layout'), availableLayouts.map(key => [key,layouts[key]]),layout);
        rows = roomRows(inLayout(), room);
        if (!rows.includes(row)) { row = rows[0] ?? ''; page = 0; }
        options($('pd-map-group'), rows.map(key => [key,rowLabel(key,layout)]),row);
        $('pd-map-group-label').textContent=layout==='block'?'Blok':layout==='rack'?'Rak':'Baris';
        const lanes=[...new Set(rowLocations(inLayout(),room,row).map(location=>String(location.lane ?? '')).filter(Boolean))].sort(order.compare);
        if (!lanes.includes(lane)) lane='';
        options($('pd-map-lane'),[['','Semua lajur'],...lanes.map(key=>[key,'Lajur '+key])],lane);
        $('pd-map-lane-field').hidden=layout!=='block';
        const index = rows.indexOf(row);
        $('pd-map-row-label').textContent = rows.length ? rowLabel(row,layout) : 'Belum ada lokasi';
        $('pd-map-row-position').textContent = rows.length ? `${index+1} dari ${rows.length} ${layout==='block'?'blok':layout==='rack'?'rak':'baris'}` : '';
        for (const [id,word] of [['pd-map-prev-row','sebelumnya'],['pd-map-next-row','berikutnya']]) $(id).setAttribute('aria-label',(layout==='block'?'Blok':layout==='rack'?'Rak':'Baris')+' '+word);
        $('pd-map-room-count').textContent = locations.filter(location => String(location.room) === String(room)).length;
        $('pd-map-prev-row').disabled = index <= 0;
        $('pd-map-next-row').disabled = index < 0 || index >= rows.length-1;
        const all = filterLocations(inRow(), filter);
        if (page*8 >= all.length) page = 0;
        const visible = all.slice(page*8, page*8+8);
        $('pd-map-context').textContent = rows.length ? `Kamar ${room} · ${rowLabel(row,layout)}`+(lane?' · Lajur '+lane:'') : 'Belum ada lokasi';
        $('pd-map-scheme-note').textContent=layout==='block'?'Kedalaman 1 = depan; 2 = belakang. Level cage adalah tingkat tumpukan. Skema bukan denah fisik berskala.':'Urutan lokasi membantu pencarian. Bukan denah fisik berskala.';
        $('map').replaceChildren();
        if (!all.length) $('map').append(node('p', 'Tidak ada lokasi untuk pilihan ini.', 'pd-map-empty'));
        for (const location of visible) {
            const state = locationState(location);
            const label = {blocked: 'Diblokir', empty: 'Kosong', full: 'Penuh', filled: 'Terisi'}[state];
            const button = node('button', undefined, 'pd-map-tile '+state);
            const heading = node('span', undefined, 'pd-map-tile-heading');
            const symbol = $(state === 'blocked' ? 'pd-lock-icon' : 'pd-box-icon').content.cloneNode(true);
            heading.append(node('strong', columnLabel(location)), symbol);
            const summary = node('span', undefined, 'pd-map-tile-summary');
            summary.append(node('small', location.cages.length+' cage · '+(location.capacity == null ? 'tanpa batas' : 'maks. '+location.capacity)), node('span', label, 'pd-map-tile-state'));
            button.append(heading, node('span', location.code, 'pd-map-tile-code'), summary);
            button.type = 'button'; button.dataset.mapCode = location.code;
            button.setAttribute('aria-label', `${locationLabel(location)}, ${label}, ${location.cages.length} cage, kapasitas ${location.capacity ?? 'tanpa batas'}`);
            button.setAttribute('aria-pressed', String(location.code === selected));
            button.onclick = () => detail(location.code);
            $('map').append(button);
        }
        $('pd-map-pagination').hidden = all.length <= 8;
        $('pd-map-page-label').textContent = `${all.length ? page*8+1 : 0}–${Math.min(page*8+8, all.length)} dari ${all.length} lokasi`;
        $('pd-map-prev-page').disabled = page === 0;
        $('pd-map-next-page').disabled = (page+1)*8 >= all.length;
        if (selected && !locations.some(location => location.code === selected && String(location.room) === String(room))) { selected = null; setDialogOpen(false); }
        markSelection();
        if (selected && !dialog.hidden) detail(selected);
        if (!$('pd-map-search-results').hidden) search();
    }
    function setFilter() {
        for (const button of root.querySelectorAll('[data-map-filter]')) button.setAttribute('aria-pressed', String(button.dataset.mapFilter === filter));
    }
    function focusLocation(code) {
        const location=locations.find(location=>location.code===code || location.legacy_code===code);
        if (!location) return false;
        room=String(location.room); layout=locationLayout(location); row=groupKey(location); lane=''; selected=location.code; filter='all';
        $('room').value=room; setFilter();
        page=Math.floor(rowLocations(inLayout(),room,row).findIndex(item=>item.code===selected)/8);
        $('pd-map-search').value=''; $('pd-map-search-results').hidden=true; $('pd-map-search-clear').hidden=true;
        setDialogOpen(false); render(); return true;
    }
    function search() {
        const query = $('pd-map-search').value.trim();
        $('pd-map-search-clear').hidden = !query;
        const results = $('pd-map-search-results'); results.hidden = !query; results.replaceChildren();
        if (!query) return;
        const hits = findCages(locations, query);
        if (!hits.length) results.append(node('p', 'Cage tidak ditemukan pada data peta tersimpan.', 'pd-map-empty'));
        for (const {location, cage} of hits) {
            const button = node('button', undefined, 'pd-map-search-result'); button.type = 'button';
            const identity = node('span'); identity.append(node('strong', cage.code), node('small', locationLabel(location)));
            button.append(identity, $('pd-arrow-icon').content.cloneNode(true));
            button.onclick = () => {
                focusLocation(location.code); detail(location.code);
            };
            results.append(button);
        }
    }
    function changeRow(delta) {
        const next = rows[rows.indexOf(row)+delta];
        if (next === undefined) return;
        row = next; lane=''; page = 0; setDialogOpen(false); selected = null; render();
    }
    $('pd-map-search').oninput = search;
    $('pd-map-search-clear').onclick = () => { $('pd-map-search').value = ''; selected = null; search(); render(); $('pd-map-search').focus(); };
    for (const button of root.querySelectorAll('[data-map-filter]')) button.onclick = () => { filter = button.dataset.mapFilter; page = 0; setFilter(); selected = null; setDialogOpen(false); render(); };
    $('pd-map-prev-row').onclick = () => changeRow(-1);
    $('pd-map-next-row').onclick = () => changeRow(1);
    $('pd-map-layout').onchange=()=>{layout=$('pd-map-layout').value; row=''; lane=''; page=0; selected=null; setDialogOpen(false); render();};
    $('pd-map-group').onchange=()=>{row=$('pd-map-group').value; lane=''; page=0; selected=null; setDialogOpen(false); render();};
    $('pd-map-lane').onchange=()=>{lane=$('pd-map-lane').value; page=0; selected=null; setDialogOpen(false); render();};
    $('pd-map-prev-page').onclick = () => { page = Math.max(0, page-1); render(); };
    $('pd-map-next-page').onclick = () => { page++; render(); };
    $('pd-map-close').onclick = $('pd-map-done').onclick = close;
    dialog.onclick = event => { if (event.target === dialog) close(); };
    dialog.addEventListener('keydown', event => {
        if (event.key === 'Escape') { event.preventDefault(); close(); }
        if (event.key === 'Tab') {
            const first = $('pd-map-close'), last = $('pd-map-done');
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
    return {render, focusLocation, close};
}

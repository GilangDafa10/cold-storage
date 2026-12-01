import { setOptionalText } from './optional-text.js';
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
    const stackHeight = location.cages.reduce((height, cage) => Math.max(height, Number(cage.level) || 0), location.cages.length);
    return location.capacity != null && stackHeight >= location.capacity ? 'full' : 'filled';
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
    let locations = [], room = null, row = '', selected = null, rows = [], filter = 'all', layout = 'block', lane = '';
    const options = (select, entries, value) => {
        select.replaceChildren(...entries.map(([key,label]) => { const option=node('option',label); option.value=key; return option; }));
        select.value=value;
        syncChoice(select);
    };
    const inLayout = () => locations.filter(location => String(location.room) === String(room) && locationLayout(location) === layout);
    const inRow = () => rowLocations(inLayout(), room, row).filter(location => !lane || String(location.lane) === lane);
    const dialog = $('pd-map-dialog'), areaDialog = $('pd-map-area-dialog');
    const lockBody = () => document.body.classList.toggle('pd-map-modal-open', !dialog.hidden || !areaDialog.hidden);
    function setDialogOpen(open) {
        dialog.hidden = !open;
        lockBody();
    }
    function close(restoreFocus = true) {
        closeChoices(false);
        areaDialog.hidden = true;
        setDialogOpen(false);
        if (restoreFocus) ([...$('map').querySelectorAll('[data-map-code]')].find(button => button.dataset.mapCode === selected)
            ?? $('pd-map-search')).focus({preventScroll: true});
    }
    function markSelection() {
        for (const button of $('map').querySelectorAll('[data-map-code]')) button.setAttribute('aria-pressed', String(button.dataset.mapCode === selected));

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
            identity.append(node('strong', cage.code), setOptionalText(node('small'), cage.sku));
            const level = setOptionalText(node('span', undefined, 'pd-map-level'), cage.level);
            level.setAttribute('aria-label', 'Tingkat '+(cage.level ?? 'belum tercatat'));
            article.append(level, identity);
            if (top) article.append(node('span', 'Paling atas', 'pd-map-top-label'));
            body.append(article);
        });
        const wasHidden = dialog.hidden; setDialogOpen(true);
        if (wasHidden) $('pd-map-close').focus({preventScroll: true});
    }
    const viewport = $('pd-map-viewport');
    let columns = [], geometry = '', pendingScroll = false;
    function scrollInfo() {
        const first = Math.min(columns.length - 1, Math.max(0, Math.floor(viewport.scrollLeft / 112)));
        const last = Math.min(columns.length - 1, first + Math.max(1, Math.floor((viewport.clientWidth - 56) / 112)) - 1);
        $('pd-map-range').textContent = columns.length ? `${layout === 'block' ? 'Lajur' : 'Kolom'} ${columns[first]}${last > first ? '–'+columns[last] : ''}` : '';
        $('pd-map-scroll-hint').textContent = [viewport.scrollWidth > viewport.clientWidth ? '↔ Geser' : '', viewport.scrollHeight > viewport.clientHeight ? '↕ Geser' : ''].filter(Boolean).join(' · ');
    }
    function positionMap() {
        if (!viewport.clientWidth) return;
        if (pendingScroll) {
            viewport.scrollLeft = 0; viewport.scrollTop = viewport.scrollHeight;
            const tile = [...$('map').querySelectorAll('[data-map-code]')].find(button => button.dataset.mapCode === selected);
            if (tile) { viewport.scrollLeft = Math.max(0, tile.offsetLeft - 56); viewport.scrollTop = Math.max(0, tile.offsetTop - 38); }
            pendingScroll = false;
        }
        scrollInfo();
    }
    function render(nextLocations = locations) {
        locations = nextLocations;
        const nextRoom = $('room').value;
        if (nextRoom !== room) { room = nextRoom; row = ''; lane = ''; layout = 'block'; selected = null; setDialogOpen(false); }
        const availableLayouts = ['block','rack','legacy'].filter(key => locations.some(location => String(location.room) === String(room) && locationLayout(location) === key));
        if (!availableLayouts.includes(layout)) layout = availableLayouts[0] || 'block';
        rows = roomRows(inLayout(), room);
        if (!rows.includes(row)) row = rows[0] ?? '';
        const availableLanes = rowLocations(inLayout(), room, row).map(location => String(location.lane ?? ''));
        if (!availableLanes.includes(lane)) lane = '';
        const all = inRow();
        const coordinate = loc => layout === 'block' ? [Number(loc.lane), Number(loc.depth)] : [Number(loc.rack_column ?? loc.column), Number(loc.rack_level ?? 1)];
        const spatial = all.length > 0 && all.every(loc => coordinate(loc).every(n => Number.isInteger(n) && n > 0));
        columns = spatial ? [...new Set(all.map(loc => coordinate(loc)[0]))].sort((a,b) => a-b) : [];
        const depths = spatial ? [...new Set(all.map(loc => coordinate(loc)[1]))].sort((a,b) => b-a) : [];
        const nextGeometry = JSON.stringify([room, layout, row, lane, all.map(loc => [loc.code, ...coordinate(loc)])]);
        if (nextGeometry !== geometry) { pendingScroll = true; geometry = nextGeometry; }
        const oldX = viewport.scrollLeft, oldY = viewport.scrollTop;
        $('pd-map-context').textContent = rows.length ? `Kamar ${room} · ${rowLabel(row,layout)}` + (layout === 'block' ? ` · ${lane ? 'Lajur '+lane : 'Semua lajur'}` : '') : 'Pilih kamar · blok · lajur';
        $('pd-map-count').textContent = `${all.length} petak`;
        $('pd-map-dimensions').textContent = spatial ? `${columns.length} ${layout === 'block' ? 'lajur' : 'kolom'} · ${depths.length} ${layout === 'block' ? 'kedalaman' : 'tingkat'}` : '';
        $('pd-map-depth-note').textContent = layout === 'block' ? 'D1 = posisi paling depan.' : 'Urutan mengikuti koordinat lokasi tersimpan.';
        const map = $('map'); map.replaceChildren(); map.classList.toggle('pd-map-grid', spatial);
        map.style.setProperty('--pd-map-columns', columns.length || 2);
        const matching = new Set(filterLocations(all, filter));
        const tile = location => {
            const state = locationState(location), label = {blocked:'Diblokir',empty:'Kosong',full:'Penuh',filled:'Terisi'}[state];
            const button = node('button', undefined, 'pd-map-tile '+state+(matching.has(location) ? '' : ' pd-map-dimmed'));
            button.type = 'button'; button.dataset.mapCode = location.code;
            button.append(node('strong', location.code), node('small', `${location.cages.length} / ${location.capacity ?? '∞'} cage`));
            button.setAttribute('aria-label', `${location.code}, ${locationLabel(location)}, ${label}, ${location.cages.length} cage, kapasitas ${location.capacity ?? 'tanpa batas'}`);
            button.onclick = () => detail(location.code);
            return button;
        };
        if (!all.length) map.append(node('p','Tidak ada lokasi tersimpan untuk pilihan ini.','pd-map-empty'));
        else if (spatial) {
            const positions = new Map();
            for (const loc of all) { const key = coordinate(loc).join(':'); if (!positions.has(key)) positions.set(key, []); positions.get(key).push(loc); }
            map.append(node('span',layout === 'block' ? 'Dalam' : 'Tingkat','pd-map-corner'));
            for (const col of columns) map.append(node('span',`${layout === 'block' ? 'Lajur' : 'Kolom'} ${col}`,'pd-map-column'));
            for (const depth of depths) {
                const label = node('span', undefined, 'pd-map-depth'); label.append(node('strong',(layout === 'block' ? 'D' : 'L')+depth));
                if (depth === 1 && layout === 'block') label.append(node('small','Depan'));
                map.append(label);
                for (const col of columns) {
                    const members = positions.get(col+':'+depth) || [];
                    if (members.length === 1) map.append(tile(members[0]));
                    else if (members.length > 1) { const stack=node('div',undefined,'pd-map-coordinate'); stack.append(...members.map(tile)); map.append(stack); }
                    else map.append(node('span','—','pd-map-hole'));
                }
            }
        } else all.forEach(location => map.append(tile(location)));
        if (selected && !all.some(location => location.code === selected)) { selected = null; setDialogOpen(false); }
        markSelection();
        if (selected && !dialog.hidden) detail(selected);
        viewport.scrollLeft = oldX; viewport.scrollTop = oldY;
        positionMap();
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
        pendingScroll = true;
        $('pd-map-search').value=''; $('pd-map-search-results').hidden=true; $('pd-map-search-clear').hidden=true;
        setDialogOpen(false); render(); return true;
    }
    function search() {
        const query = $('pd-map-search').value.trim();
        $('pd-map-search-clear').hidden = !query;
        const results = $('pd-map-search-results'); results.hidden = !query; results.replaceChildren();
        if (!query) return;
        const hits = findCages(locations, query);
        const codeQuery = query.toLocaleUpperCase('id-ID');
        for (const location of locations) {
            if (hits.length >= 5) break;
            if ([location.code, location.legacy_code].some(code => code?.toLocaleUpperCase('id-ID').includes(codeQuery)) && !hits.some(hit => hit.location === location)) hits.push({location, cage:{code:location.code}});
        }
        if (!hits.length) results.append(node('p', 'Cage atau lokasi tidak ditemukan pada data peta tersimpan.', 'pd-map-empty'));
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
    let draftLayout = 'block';
    function pickLanes(value = '') {
        const pickedRoom = $('pd-map-pick-room').value, pickedRow = $('pd-map-group').value;
        const available = locations.filter(loc => String(loc.room) === pickedRoom && locationLayout(loc) === draftLayout);
        const lanes = [...new Set(rowLocations(available,pickedRoom,pickedRow).map(loc => String(loc.lane ?? '')).filter(Boolean))].sort(order.compare);
        options($('pd-map-lane'), [['','Semua lajur'],...lanes.map(key => [key,'Lajur '+key])], lanes.includes(value) ? value : '');
        $('pd-map-lane-field').hidden = draftLayout !== 'block';
    }
    function pickGroups(value = '', preferredLayout = 'block') {
        const pickedRoom = $('pd-map-pick-room').value;
        const available = locations.filter(loc => String(loc.room) === pickedRoom);
        draftLayout = available.some(loc => locationLayout(loc) === preferredLayout) ? preferredLayout : ['block','rack','legacy'].find(key => available.some(loc => locationLayout(loc) === key)) || 'block';
        const groups = roomRows(available.filter(loc => locationLayout(loc) === draftLayout),pickedRoom);
        options($('pd-map-group'), groups.map(key => [key,rowLabel(key,draftLayout)]),groups.includes(value) ? value : groups[0] ?? '');
        $('pd-map-group-label').textContent = draftLayout === 'block' ? 'Blok' : draftLayout === 'rack' ? 'Rak' : 'Baris';
        $('pd-map-area-apply').disabled = !groups.length;
        pickLanes();
    }
    function closeArea() { closeChoices(false); areaDialog.hidden = true; lockBody(); $('pd-map-area').focus({preventScroll:true}); }
    $('pd-map-area').onclick = () => {
        const rooms = [...new Set(locations.map(loc => String(loc.room)))].sort(order.compare);
        options($('pd-map-pick-room'), rooms.map(key => [key,'Kamar '+key]),room);
        pickGroups(row,layout); pickLanes(lane); setDialogOpen(false); areaDialog.hidden = false; lockBody();
        $('pd-map-area-close').focus({preventScroll:true});
    };
    $('pd-map-pick-room').onchange = () => pickGroups();
    $('pd-map-group').onchange = () => pickLanes();
    $('pd-map-area-close').onclick = closeArea;
    $('pd-map-area-apply').onclick = () => {
        room = $('pd-map-pick-room').value; $('room').value = room;
        layout = draftLayout; row = $('pd-map-group').value; lane = $('pd-map-lane').value;
        selected = null; closeArea(); render();
    };
    areaDialog.onclick = event => { if (event.target === areaDialog) closeArea(); };
    areaDialog.addEventListener('keydown', event => {
        if (event.key === 'Escape') { event.preventDefault(); closeArea(); }
        if (event.key === 'Tab') {
            const first = $('pd-map-area-close'), last = $('pd-map-area-apply').disabled ? first : $('pd-map-area-apply');
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
    const choiceIds = ['pd-map-pick-room','pd-map-group','pd-map-lane'];
    const choicePanel = $('pd-map-options');
    let openChoice = null;
    function syncChoice(select) {
        const id = choiceIds.find(key => $(key) === select);
        if (!id) return;
        const selectedOption = [...select.children].find(option => option.value === select.value);
        $(id+'-value').textContent = selectedOption?.textContent || 'Belum ada pilihan';
        $(id+'-toggle').disabled = !select.children.length;
    }
    function closeChoices(restoreFocus = true) {
        const id = openChoice;
        choicePanel.hidden = true; openChoice = null;
        if (id) { $(id+'-toggle').setAttribute('aria-expanded','false'); if (restoreFocus) $(id+'-toggle').focus({preventScroll:true}); }
    }
    function showChoices(id, edge = null) {
        if (openChoice === id) { closeChoices(); return; }
        closeChoices(false);
        const select = $(id), trigger = $(id+'-toggle');
        if (!select.children.length) return;
        openChoice = id;
        choicePanel.replaceChildren();
        choicePanel.setAttribute('aria-labelledby',id+'-label');
        for (const option of select.children) {
            const button = node('button',undefined,'pd-map-option');
            button.type = 'button'; button.setAttribute('role','option');
            button.setAttribute('aria-selected',String(option.value === select.value));
            button.append(node('span',option.textContent));
            const check = node('span',option.value === select.value ? '✓' : '', 'pd-map-option-check');
            check.setAttribute('aria-hidden','true'); button.append(check);
            button.onclick = () => { select.value = option.value; syncChoice(select); closeChoices(); select.onchange?.(); };
            choicePanel.append(button);
        }
        trigger.setAttribute('aria-expanded','true');
        const anchor = trigger.getBoundingClientRect(), bounds = areaDialog.getBoundingClientRect();
        const below = bounds.bottom-anchor.bottom-12, above = anchor.top-bounds.top-12;
        const upward = below < Math.min(240,select.children.length*44+8) && above > below;
        const height = Math.min(240,Math.max(44,(upward ? above : below)-6));
        choicePanel.style.width = anchor.width+'px'; choicePanel.style.left = (anchor.left-bounds.left)+'px';
        choicePanel.style.maxHeight = height+'px'; choicePanel.hidden = false;
        choicePanel.style.top = (upward ? anchor.top-bounds.top-choicePanel.offsetHeight-6 : anchor.bottom-bounds.top+6)+'px';
        const buttons = [...choicePanel.children];
        const active = edge === 'first' ? buttons[0] : edge === 'last' ? buttons.at(-1) : buttons.find(button => button.getAttribute('aria-selected') === 'true') || buttons[0];
        active.focus({preventScroll:true});
        choicePanel.scrollTop = Math.max(0,active.offsetTop-choicePanel.clientHeight/2+active.offsetHeight/2);
    }
    for (const id of choiceIds) {
        $(id+'-toggle').onclick = () => showChoices(id);
        $(id+'-toggle').addEventListener('keydown',event => {
            if (['ArrowDown','ArrowUp'].includes(event.key)) { event.preventDefault(); showChoices(id,event.key === 'ArrowDown' ? 'first' : 'last'); }
        });
    }
    choicePanel.addEventListener('keydown',event => {
        if (event.key === 'Escape' || event.key === 'Tab') {
            if (event.key === 'Escape') event.preventDefault();
            event.stopPropagation(); closeChoices(); return;
        }
        const buttons = [...choicePanel.children], index = buttons.indexOf(document.activeElement);
        const next = {ArrowDown:Math.min(buttons.length-1,index+1),ArrowUp:Math.max(0,index-1),Home:0,End:buttons.length-1}[event.key];
        if (next !== undefined) { event.preventDefault(); buttons[next].focus({preventScroll:true}); buttons[next].scrollIntoView({block:'nearest'}); }
    });
    areaDialog.addEventListener('pointerdown',event => {
        if (openChoice && !choicePanel.contains(event.target) && !$(openChoice+'-toggle').contains(event.target)) closeChoices(false);
    });
    if (typeof window !== 'undefined') window.addEventListener('resize',() => closeChoices());
    areaDialog.querySelector?.('.pd-map-area-sheet')?.addEventListener('scroll',() => closeChoices());
    $('pd-map-search').oninput = search;
    $('pd-map-search-clear').onclick = () => { $('pd-map-search').value = ''; selected = null; search(); render(); $('pd-map-search').focus(); };
    for (const button of root.querySelectorAll('[data-map-filter]')) button.onclick = () => { filter = button.dataset.mapFilter; setFilter(); selected = null; setDialogOpen(false); render(); };
    viewport.addEventListener('scroll', scrollInfo, {passive:true});
    if (typeof ResizeObserver !== 'undefined') new ResizeObserver(positionMap).observe(viewport);
    $('pd-map-close').onclick = () => close();
    dialog.onclick = event => { if (event.target === dialog) close(); };
    dialog.addEventListener('keydown', event => {
        if (event.key === 'Escape') { event.preventDefault(); close(); }
        if (event.key === 'Tab') {
            const first = $('pd-map-close'), last = first;
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
    return {render, focusLocation, close};
}

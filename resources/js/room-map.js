import '../css/wms/pages/room-map.css';
import { roomColors as ROOM_COLORS, locationCodeNode } from './location-code.js';
import { placeLabel, overlaps } from './room-map-labels';
import { RoomMap2D } from './room-map-2d';
import { searchMap } from './room-map-search';
import { createCageGeometry, CAGE_STYLES } from './room-map-cage';
import { watchRoomMapUpdates } from './room-map-sync';
import { PLAN, displayRooms, roomArea, areaLocations, roomNumber, roomLabel, mapped, placeLocations, sameRoom, isBlockLocation, isRackLocation, locationLayout, roomMapLayout, visibleLayoutLocations, layoutLocations, roomBlueprint, locationGeometryLabel, cellKey } from './room-map-layout';

const TONES = { empty: '#dce5ec', occupied: '#438566', full: '#d7a74d', blocked: '#b9565f' };
const LEVEL_COLORS = ['#1674c8', '#c77510', '#8046c1', '#008a83', '#c43875', '#5465b6'];
const levelColor = level => LEVEL_COLORS[(Math.max(1, Number(level) || 1) - 1) % LEVEL_COLORS.length];
const LABELS = { empty: 'Kosong', occupied: 'Terisi', full: 'Penuh', blocked: 'Diblokir' };
const node = (tag, text, className) => { const el = document.createElement(tag); if (text !== undefined) el.textContent = text; if (className) el.className = className; return el; };

class RoomMap extends HTMLElement {
    connectedCallback() {
        if (this.active) return;
        this.active = true;
        this.abort = new AbortController();
        this.loading3d = false;
        this.failed = false;
        this.lastData = null;
        this.mode = window.matchMedia('(pointer: coarse), (max-width: 767px)').matches ? '2d' : '3d';
        this.selectedRoom = '';
        this.area = 'main';
        this.layout = 'block';
        this.locations = [];
        this.pickables = [];
        this.q = selector => this.querySelector(selector);
        const on = (el, event, fn) => el.addEventListener(event, fn, { signal: this.abort.signal });
        this.floorMap = new RoomMap2D(this.q('[data-grid]'), {onLocation:location => this.selectLocation(location), onRoom:room => this.chooseRoom(room), colors:ROOM_COLORS});
        this.source = this.parentElement.querySelector('[data-room-map-source]');
        this.mapSync = watchRoomMapUpdates(this);
        this.readData();
        this.observer = new MutationObserver(() => this.readData());
        this.observer.observe(this.source, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['data-refreshed-at'] });
        const search = this.q('[data-map-search]'), input = this.q('[data-search-input]');
        on(input, 'input', () => this.updateSearch());
        on(input, 'focus', () => this.updateSearch());
        on(search, 'submit', e => { e.preventDefault(); const match = searchMap(this.locations, input.value)[0]; if (match) this.pickSearchResult(match); else this.updateSearch(); });
        on(search, 'keydown', e => {
            if (e.key === 'Escape') { e.preventDefault(); this.closeSearch(); input.focus(); this.closeSearch(); return; }
            if (!['ArrowDown', 'ArrowUp'].includes(e.key)) return;
            const buttons = [...this.q('[data-search-results]').querySelectorAll('button')];
            if (!buttons.length || this.q('[data-search-results]').hidden) return;
            e.preventDefault();
            const current = buttons.indexOf(document.activeElement);
            const next = current < 0 ? (e.key === 'ArrowDown' ? 0 : buttons.length - 1)
                : (current + (e.key === 'ArrowDown' ? 1 : -1) + buttons.length) % buttons.length;
            buttons[next].focus();
        });
        on(this.q('[data-search-clear]'), 'click', () => { input.value = ''; this.updateSearch(); input.focus(); });
        on(document, 'pointerdown', e => { if (!search.contains(e.target)) this.closeSearch(); });
        on(this.q('[data-room-select]'), 'change', e => this.chooseRoom(e.target.value));
        on(this.q('[data-layout-select]'), 'change', e => this.chooseLayout(e.target.value));
        for (const button of this.querySelectorAll('[data-mode]')) on(button, 'click', () => this.setMode(button.dataset.mode));
        for (const button of this.querySelectorAll('[data-area]')) on(button, 'click', () => this.chooseArea(button.dataset.area));
        for (const button of this.querySelectorAll('[data-zoom]')) on(button, 'click', () => this.zoom(button.dataset.zoom === 'in' ? 1.25 : .8));
        on(this.q('[data-reset]'), 'click', () => this.reset());
        on(this.q('[data-all-rooms]'), 'click', () => this.chooseRoom(''));
        on(this.q('[data-fullscreen]'), 'click', async () => {
            try { if (document.fullscreenElement) await document.exitFullscreen(); else await this.q('.wms-room-panel').requestFullscreen(); } catch { this.status('Perangkat tidak mendukung layar penuh. Gunakan tombol zoom.'); }
        });
        on(this.q('[data-open-detail]'), 'click', () => this.openDetail());
        on(this.q('[data-map-back]'), 'click', () => {
            this.chooseRoom(this.locationFocused ? (this.selected?.room || this.selectedRoom) : '');
            if (this.q('[data-map-back]').hidden) this.q('[data-room-select]').focus({preventScroll:true});
        });
        this.setMode(this.mode);
        const initial = this.locations.find(location => location.id === Number(this.dataset.initialLocation));
        if (initial) {
            this.chooseRoom(initial.room, { layout: locationLayout(initial) });
            this.selectLocation(initial);
            const cageId = Number(this.dataset.initialCage);
            if (cageId) this.selectCage(initial.cages?.some(cage => cage.id === cageId) ? cageId : null);
        }
    }

    closeSearch() {
        this.q('[data-search-results]').hidden = true;
        this.q('[data-search-input]').setAttribute('aria-expanded', 'false');
    }

    updateSearch() {
        const input = this.q('[data-search-input]'), results = this.q('[data-search-results]');
        const matches = searchMap(this.locations, input.value);
        results.replaceChildren();
        this.q('[data-search-clear]').hidden = !input.value;
        if (!input.value.trim()) { this.closeSearch(); this.q('[data-search-status]').textContent = ''; return; }
        for (const match of matches.slice(0,8)) {
            const button = node('button'); button.type = 'button';
            const title = node('strong'); title.append(match.cage ? document.createTextNode(match.code) : locationCodeNode(match.code));
            const description = node('span', `${roomLabel(match.location.room)} · `);
            if (match.cage) description.append(locationCodeNode(match.location.code), document.createTextNode(isRackLocation(match.location) ? ` · Level rak ${match.location.rack_level}` : ` · Level ${match.cage.level || '—'}`));
            else description.append(document.createTextNode('Lokasi'));
            button.append(title, description);
            button.addEventListener('click', () => this.pickSearchResult(match));
            results.append(button);
        }
        if (!matches.length) results.append(node('p', 'Tidak ditemukan di lokasi penyimpanan.'));
        if (matches.length > 8) results.append(node('p', 'Menampilkan 8 hasil. Ketik kode lebih lengkap.'));
        this.q('[data-search-status]').textContent = `${matches.length} hasil ditemukan.`;
        results.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    }

    pickSearchResult(match) {
        const location = this.locations.find(item => item.id === match.location.id);
        if (!location) { this.updateSearch(); return; }
        this.closeSearch();
        this.chooseRoom(location.room, { layout: locationLayout(location) });
        this.selectLocation(location);
        this.q('[data-search-status]').textContent = `${match.code} dipilih di ${location.code}.`;
        if (match.cage) this.selectCage(match.cage.id);
    }

    async openDetail() {
        if (!this.selected?.cages?.length || this.detailBusy) return;
        const cageId = this.selectedCageId;
        this.detailBusy = true;
        this.q('[data-open-detail]').disabled = true;
        try {
            const component = window.Livewire.find(this.closest('[wire\\:id]').getAttribute('wire:id'));
            if (cageId) await component.call('showCage', this.selected.id, cageId);
            else await component.call('showLocation', this.selected.id);
        } catch {
            this.selectCage(null);
            this.status('Detail belum dapat dibuka. Data mungkin sudah berubah; muat ulang peta lalu coba lagi.');
        } finally {
            this.detailBusy = false;
            if (this.isConnected) this.q('[data-open-detail]').disabled = false;
        }
    }

    disconnectedCallback() {
        this.active = false;
        this.abort?.abort();
        this.mapSync?.dispose();
        this.floorMap?.dispose();
        this.observer?.disconnect();
        this.resizeObserver?.disconnect();
        cancelAnimationFrame(this.frame);
        this.frame = 0;
        this.controls?.dispose();
        this.clearScene();
        this.renderer?.dispose();
        this.renderer?.forceContextLoss();
        this.q('[data-canvas]')?.replaceChildren();
        this.renderer = null;
        this.ready = false;
    }

    readData() {
        const json = this.source.textContent.trim();
        if (json === this.lastData && this.source.dataset.occupancy === this.lastOccupancy) { this.mapSync?.sourceUpdated(); return; }
        this.lastOccupancy = this.source.dataset.occupancy;
        try { this.locations = JSON.parse(json); } catch { this.mapSync?.failed(); this.status('Data peta belum tersedia. Muat ulang halaman.'); return; }
        this.mapSync?.sourceUpdated();
        this.lastData = json;
        this.updateOptions();
        this.updateViews();
        if (this.selected) this.selectLocation(this.locations.find(l => l.id === this.selected.id), { focus: false });
        if (this.ready) this.buildScene(false);
        if (!this.q('[data-search-results]').hidden) this.updateSearch();
    }

    updateOptions() {
        const select = this.q('[data-room-select]');
        const values = [...new Set(this.locations.map(l => l.room))].sort((a,b) => a.localeCompare(b, 'id', { numeric: true }));
        for (const room of PLAN) if (!values.some(value => roomNumber(value) === room.number)) values.push(`${room.number}K`);
        select.replaceChildren(new Option(this.area === 'schematic' ? 'Semua area skematis' : 'Semua kamar utama', ''), ...values.map(value => new Option(`${roomLabel(value)}${this.locations.some(l => l.room === value) ? '' : ' · belum ada data'}`, value)));
        if (!values.includes(this.selectedRoom)) this.selectedRoom = '';
        this.q('[data-layout-picker]').hidden = !this.locations.some(location => locationLayout(location) === 'legacy');
        this.q('[data-layout-select]').value = this.layout;
        select.value = this.selectedRoom;
    }

    roomLocations() { return this.selectedRoom ? this.locations.filter(l => sameRoom(l.room, this.selectedRoom)) : areaLocations(this.locations, this.area || 'main'); }

    visibleLocations() { return visibleLayoutLocations(this.roomLocations(), this.layout); }

    rackView() { return !!this.selectedRoom && roomMapLayout(this.roomLocations(), this.layout) === 'rack'; }

    chooseLayout(layout) {
        if (!['block', 'legacy'].includes(layout) || this.layout === layout) return;
        this.layout = layout;
        this.q('[data-layout-select]').value = layout;
        this.selectLocation(null);
        this.updateViews();
        if (this.ready) this.buildScene(true, true);
    }

    chooseArea(area) {
        if (!['main', 'schematic'].includes(area) || this.area === area) return;
        this.area = area;
        this.chooseRoom('');
    }

    chooseRoom(value, { layout } = {}) {
        if (value) this.area = roomArea(value);
        this.selectedRoom = value;
        if (layout) this.layout = layout === 'legacy' ? 'legacy' : 'block';
        this.q('[data-layout-select]').value = this.layout;
        this.updateOptions();
        this.selectLocation(null);
        this.updateViews();
        if (this.mode === '2d') this.viewNeedsFrame = true;
        if (this.ready) this.buildScene(true, true);
        this.updateBackButton();
    }

    updateBackButton() {
        this.q('[data-map-back]').hidden = this.mode !== '3d' || !this.selectedRoom;
        const label = this.locationFocused && (this.selected || this.focusedRow)
            ? `Kembali ke ${roomLabel(this.selected?.room || this.selectedRoom)}` : this.area === 'schematic' ? 'Lihat Area Skematis' : 'Lihat Denah Utama';
        this.q('[data-map-back-label]').textContent = label;
        this.q('[data-map-back]').setAttribute('aria-label', label);
        const overviewLabel = this.area === 'schematic' ? 'Lihat Area Skematis' : 'Lihat Denah Utama';
        this.q('[data-all-rooms]').setAttribute('aria-label', overviewLabel);
        this.q('[data-all-rooms]').title = overviewLabel;
    }

    updateViews() {
        for (const button of this.querySelectorAll('[data-area]')) button.setAttribute('aria-pressed', String(button.dataset.area === this.area));
        const items = this.visibleLocations();
        const missing = items.filter(l => !mapped(l)).length;
        const legacy = this.layout === 'block' ? layoutLocations(this.roomLocations(), 'legacy').length : 0;
        const unknown = !this.selectedRoom && items.some(l => roomNumber(l.room) === null);
        const notice = this.q('[data-unmapped-note]');
        notice.hidden = !missing && !unknown && !legacy;
        notice.textContent = [legacy ? `${legacy} lokasi memakai format lama. Pilih “Lokasi lama” untuk melihat posisi dan isinya.` : '', missing ? `${missing} lokasi belum sesuai koordinat atau denah kamar yang tersedia.` : '', unknown ? 'Denah kamar ini belum tersedia. Lokasi lama dapat dilihat terpisah.' : ''].filter(Boolean).join(' ');
        for (const legend of this.querySelectorAll('[data-block-legend]')) legend.hidden = this.layout !== 'block' || this.rackView();
        this.updateGrid();
        this.updateOverview();
    }

    updateOverview() {
        const items = this.visibleLocations();
        const occupied = items.filter(l => l.count > 0).length;
        const summary = JSON.parse(this.source.dataset.occupancy || 'null');
        const total = this.q('[data-map-totals]');
        if (total) total.textContent = summary
            ? `Seluruh gudang: ${summary.total - summary.kosong} terisi / ${summary.total} lokasi aktif · Tampilan ini: ${occupied} terisi / ${items.length} lokasi`
            : `${items.length} lokasi terdaftar · ${occupied} terisi`;
        this.q('[data-layout-note]').textContent = this.area === 'schematic'
            ? 'Area skematis · Kamar 7–8. Posisi dan ukuran belum mengacu pada denah fisik.'
            : this.rackView()
            ? 'Posisi rak · kolom dan level mengikuti data lokasi. Jarak serta ukuran rak bersifat skematis.'
            : this.layout === 'block' ? 'Denah baru · blok dan rak mengikuti data lokasi. Petak garis putus-putus belum terdaftar. Ukuran rak bersifat skematis.'
            : 'Lokasi lama · posisi mengikuti baris dan kolom yang tersimpan.';

    }

    updateGrid() {
        this.floorMap.update(this.locations,this.selectedRoom,this.selected?.id,this.layout,this.area || 'main');
    }

    selectLocation(location, { focus = true } = {}) {
        const focusedCage = !focus && this.q('[data-stack]').contains(document.activeElement)
            ? Number(document.activeElement.dataset.cageId) : null;
        if (focus) this.focusedRow = null;
        if (location && focus && (roomArea(location.room) !== this.area || (this.mode === '3d' && !sameRoom(this.selectedRoom, location.room)))) {
            this.chooseRoom(location.room, { layout: locationLayout(location) });
            this.selectLocation(location);
            return;
        }
        if (focus || location?.id !== this.selected?.id) this.selectedCageId = null;
        if (!location?.cages?.some(cage => cage.id === this.selectedCageId)) this.selectedCageId = null;
        if (!location) this.locationFocused = false;
        this.selected = location || null;
        this.q('[data-detail-title]').replaceChildren(location ? locationCodeNode(location.code) : document.createTextNode(this.rackView() ? 'Pilih posisi rak' : 'Pilih lokasi'));
        this.q('[data-detail-help]').textContent = location ? `${roomLabel(location.room)}${mapped(location) ? ` · ${locationGeometryLabel(location)}` : ' · Belum dipetakan'}${location.location_type ? ` · ${location.location_type}` : ''}${location.storage_zone ? ` · ${location.storage_zone}` : ''}${location.assigned_customer ? ` · Khusus ${location.assigned_customer}` : ''}` : 'Klik kode atau petak lokasi pada peta untuk melihat detail cage.';
        this.q('[data-detail-content]').hidden = !location;
        const rackCapacity = this.q('[data-rack-capacity]');
        rackCapacity.hidden = !isRackLocation(location || {});
        rackCapacity.textContent = rackCapacity.hidden ? '' : `1 palet per posisi · ${Number(location.max_weight_kg) > 0 ? `Batas beban ${Number(location.max_weight_kg).toLocaleString('id-ID')} kg` : 'Batas beban belum diatur'}`;
        this.q('[data-access-note]').hidden = !location?.access_message;
        this.q('[data-access-note]').textContent = location?.access_message || '';
        if (location) {
            this.q('[data-detail-tone]').textContent = LABELS[location.tone]; this.q('[data-detail-tone]').dataset.tone = location.tone;
            this.q('[data-detail-count]').textContent = `${location.count} / ${location.capacity ?? '∞'} cage`;
            const unknownCount = (location.cages || []).filter(cage => !(cage.level > 0)).length;
            this.q('[data-stack-heading]').replaceChildren(document.createTextNode(isRackLocation(location) ? `Isi posisi · Level rak ${location.rack_level}` : unknownCount ? 'Isi lokasi' : 'Urutan tumpukan cage'), ...(isRackLocation(location) ? [] : [node('span', unknownCount ? `${unknownCount} level belum tercatat` : 'Atas → bawah')]));
            const stack = this.q('[data-stack]'); stack.replaceChildren();
            const entries = [...location.levels].sort((a,b) => b-a).map(level => ({level,cage:location.cages?.find(cage => cage.level === level)}));
            entries.push(...(location.cages || []).filter(cage => !(cage.level > 0)).map(cage => ({level:null,cage})));
            let unknownNotice = false;
            for (const {level,cage} of entries) {
                const unknown = !(level > 0);
                if (unknown && !unknownNotice) { stack.append(node('p', 'Urutan cage berikut belum dapat dipastikan.', 'wms-room-stack-unplaced')); unknownNotice = true; }
                const levelLabel = unknown ? 'Level belum tercatat' : isRackLocation(location) ? `Level rak ${location.rack_level}` : `Level ${level}`;
                const tile = node(cage ? 'button' : 'div', levelLabel, 'wms-room-stack-tile'); tile.dataset.tone = location.tone; tile.style.setProperty('--level-color', unknown ? 'var(--wms-muted)' : levelColor(isRackLocation(location) ? location.rack_level : level));
                if (cage) {
                    tile.replaceChildren(node('strong', `${levelLabel} · ${cage.code || '—'}`), node('span', cage.customer || 'Customer belum tercatat'), node('span', `SKU ${cage.sku || '—'}`));
                    tile.type = 'button';
                    tile.dataset.cageId = cage.id;
                    tile.setAttribute('aria-pressed', String(cage.id === this.selectedCageId));
                    tile.setAttribute('aria-label', `Pilih cage ${cage.code || ''} ${levelLabel}`);
                    tile.addEventListener('click', () => this.selectCage(cage.id));
                }
                stack.append(tile);
            }
        }
        const hasCages = !!location?.cages?.length;
        this.q('[data-open-detail]').hidden = !hasCages;
        this.q('[data-stack-empty]').hidden = !location || hasCages;
        this.q('[data-stack-heading]').hidden = !hasCages;
        this.selectCage(this.selectedCageId ?? [...(location?.cages || [])].sort((a,b) => b.level-a.level)[0]?.id);
        for (const label of this.querySelectorAll('[data-map-location]')) label.setAttribute('aria-pressed', String(Number(label.dataset.mapLocation) === location?.id));
        this.q('.wms-room-detail').classList.toggle('has-selection', !!location);
        this.floorMap.select(location?.id ?? null);
        if (location && focus && this.mode === '2d') this.floorMap.reveal(location.id);
        for (const button of this.querySelectorAll('[data-grid-location]')) button.setAttribute('aria-pressed', String(Number(button.dataset.gridLocation) === location?.id));
        if (this.ready) {
            const point = this.points?.find(point => point.location.id === location?.id);
            if (point) {
                this.showHighlight(point, focus);
                if (focus && this.mode === '3d') this.focusLocation(point);
            } else this.clearHighlight();
            this.updateRoomLabels();
            this.render();
        }
        this.updateBackButton();
        if (focusedCage !== null) {
            const target = this.q(`[data-stack] [data-cage-id="${focusedCage}"]`) || this.q(`[data-stack] [data-cage-id="${this.selectedCageId}"]`) || this.q('[data-detail-title]');
            if (target) { if (!target.matches('button') && !target.hasAttribute('tabindex')) target.tabIndex = -1; target.focus({preventScroll:true}); }
        }
    }

    selectCage(cageId) {
        this.selectedCageId = this.selected?.cages?.some(cage => cage.id === cageId) ? cageId : null;
        for (const button of this.querySelectorAll('[data-cage-id]')) button.setAttribute('aria-pressed', String(Number(button.dataset.cageId) === this.selectedCageId));
        const cage = this.selected?.cages?.find(cage => cage.id === this.selectedCageId);
        this.q('.wms-room-detail').style.setProperty('--level-color', cage && !(cage.level > 0) ? 'var(--wms-muted)' : levelColor(isRackLocation(this.selected || {}) ? this.selected.rack_level : cage?.level));
        this.q('[data-selected-cage]').hidden = !cage;
        this.q('[data-selected-cage-code]').textContent = cage?.code || '';
        this.q('[data-selected-cage-meta]').textContent = cage ? `${!(cage.level > 0) ? 'Level belum tercatat' : isRackLocation(this.selected) ? `Level rak ${this.selected.rack_level}` : `Level ${cage.level}`}${cage.type ? ` · ${cage.type}` : ''}` : '';

        const point = this.points?.find(point => point.location.id === this.selected?.id);
        if (this.ready && point) { this.showHighlight(point); this.render(); }
    }

    clearHighlight() {
        this.highlight?.removeFromParent();
        this.highlight?.traverse(item => { item.geometry?.dispose(); item.material?.dispose(); });
        this.highlight = null;
        this.highlightTween = null;
        this.highlightKey = null;
        if (this.selectionLabel) this.selectionLabel.hidden = true;
        if (this.selectionContour) this.selectionContour.hidden = true;
    }

    showHighlight(point, animate = true) {
        const T = this.THREE, size = point.size;
        const cage = point.location.cages?.find(cage => cage.id === this.selectedCageId && cage.level > 0);
        const key = `${point.location.id}:${cage?.id || ''}:${size}:${point.location.levels.join(',')}`;
        if (this.highlightKey === key) return;
        this.highlightKey = key;
        const fresh = !this.highlight;
        if (fresh) {
            this.highlight = new T.Group();
            const floor = new T.Group(); floor.name = 'location-brackets'; floor.position.y = .3;
            const material = new T.MeshBasicMaterial({color:'#078354',transparent:true,opacity:0});
            for (const x of [-1,1]) for (const z of [-1,1]) {
                const a = new T.Mesh(new T.BoxGeometry(.36,.08,.045),material);
                a.position.set(x*.56,.06,z*.72); floor.add(a);
                const b = new T.Mesh(new T.BoxGeometry(.045,.08,.36),material);
                b.position.set(x*.72,.06,z*.56); floor.add(b);
            }
            this.highlight.add(floor); this.scene.add(this.highlight);
        }
        const floor = this.highlight.getObjectByName('location-brackets');
        floor.visible = !cage;
        const destination = new T.Vector3(point.x,point.y || 0,point.z), floorScale = new T.Vector3(size,1,size);
        this.highlight.userData = {cageId:cage?.id || null,level:cage?.level || null,locationId:point.location.id};
        const color = cage ? levelColor(isRackLocation(point.location) ? point.location.rack_level : cage.level) : '#078354';
        this.createSelectionContour();
        this.selectionFlood.setAttribute('flood-color', color);
        if (!this.selectionLabel) {
            this.selectionLabel = node('span', undefined, 'wms-room-cage-selection');
            this.selectionLabel.setAttribute('role', 'status'); this.selectionLabel.setAttribute('aria-live', 'polite');
            this.q('[data-stage]').append(this.selectionLabel);
        }
        this.selectionLabel.textContent = cage ? `L${isRackLocation(point.location) ? point.location.rack_level : cage.level} · ${cage.code || '—'}` : '';
        this.selectionLabel.style.setProperty('--level-color', color);
        this.selectionLabel.hidden = !cage || this.mode !== '3d';
        if (fresh) { this.highlight.position.copy(destination); floor.scale.copy(floorScale); }
        this.highlightTween = {
            position:this.highlight.position.clone(),destination,floorStart:floor.scale.clone(),floorScale,
            opacity:floor.children[0].material.opacity,start:performance.now(),duration:220,
        };
        if (!animate || window.matchMedia('(prefers-reduced-motion: reduce)').matches) this.animateHighlight(1);
    }

    animateHighlight(progress) {
        const tween = this.highlightTween;
        if (!tween || !this.highlight) return;
        const ease = 1-Math.pow(1-progress,3);
        const floor = this.highlight.getObjectByName('location-brackets');
        this.highlight.position.lerpVectors(tween.position,tween.destination,ease);
        floor.scale.lerpVectors(tween.floorStart,tween.floorScale,ease);
        floor.children[0].material.opacity = tween.opacity+(1-tween.opacity)*ease;
        if (progress >= 1) this.highlightTween = null;
    }

    createSelectionContour() {
        if (this.selectionContour) return;
        const id = `room-cage-contour-${RoomMap.contourId = (RoomMap.contourId || 0) + 1}`;
        this.selectionContour = node('div', undefined, 'wms-room-cage-contour');
        this.selectionContour.setAttribute('aria-hidden', 'true');
        // Union the pallet and load silhouettes before drawing one outside edge.
        this.selectionContour.innerHTML = `<svg><defs><filter id="${id}" filterUnits="userSpaceOnUse" x="0" y="0" color-interpolation-filters="sRGB"><feMorphology in="SourceAlpha" operator="dilate" radius="2.5" result="expanded"/><feComposite in="expanded" in2="SourceAlpha" operator="out" result="edge"/><feFlood result="color"/><feComposite in="color" in2="edge" operator="in"/></filter></defs><path fill="currentColor" filter="url(#${id})"/></svg>`;
        this.selectionSvg = this.selectionContour.querySelector('svg');
        this.selectionFilter = this.selectionContour.querySelector('filter');
        this.selectionFlood = this.selectionContour.querySelector('feFlood');
        this.selectionPath = this.selectionContour.querySelector('path');
        this.selectionContour.hidden = true;
        this.q('[data-stage]').append(this.selectionContour);
    }

    selectedCageSilhouettes(rect) {
        const T = this.THREE, shapes = [], cageId = this.highlight?.userData.cageId;
        if (!cageId) return shapes;
        for (const mesh of this.scene.children) {
            if (!['cage-frame', 'cage-load'].includes(mesh.userData.kind)) continue;
            const index = mesh.userData.cageIds.indexOf(cageId);
            if (index < 0) continue;
            if (!mesh.geometry.boundingBox) mesh.geometry.computeBoundingBox();
            const box = mesh.geometry.boundingBox, matrix = new T.Matrix4(), points = [];
            mesh.getMatrixAt(index, matrix); matrix.premultiply(mesh.matrixWorld);
            for (const x of [box.min.x, box.max.x]) for (const y of [box.min.y, box.max.y]) for (const z of [box.min.z, box.max.z]) {
                const p = new T.Vector3(x, y, z).applyMatrix4(matrix).project(this.camera);
                if (p.z < -1 || p.z > 1) continue;
                points.push({x:(p.x + 1) * rect.width / 2, y:(1 - p.y) * rect.height / 2});
            }
            points.sort((a, b) => a.x - b.x || a.y - b.y);
            const cross = (a, b, c) => (b.x - a.x) * (c.y - a.y) - (b.y - a.y) * (c.x - a.x);
            const half = ordered => {
                const hull = [];
                for (const p of ordered) {
                    while (hull.length > 1 && cross(hull.at(-2), hull.at(-1), p) <= 0) hull.pop();
                    hull.push(p);
                }
                return hull.slice(0, -1);
            };
            const hull = [...half(points), ...half([...points].reverse())];
            if (hull.length > 2) shapes.push(hull);
        }
        return shapes;
    }

    positionSelectionLabel() {
        if (!this.selectionContour || !this.selectionLabel) return;
        const active = this.mode === '3d' && !!this.highlight?.userData.cageId;
        this.selectionContour.hidden = !active; this.selectionLabel.hidden = !active;
        if (!active) return;
        const rect = this.q('[data-canvas]').getBoundingClientRect(), shapes = this.selectedCageSilhouettes(rect);
        if (!shapes.length) { this.selectionContour.hidden = true; this.selectionLabel.hidden = true; return; }
        this.selectionSvg.setAttribute('viewBox', `0 0 ${rect.width} ${rect.height}`);
        this.selectionFilter.setAttribute('width', rect.width); this.selectionFilter.setAttribute('height', rect.height);
        this.selectionPath.setAttribute('d', shapes.map(hull => `M${hull.map(p => `${p.x.toFixed(2)},${p.y.toFixed(2)}`).join('L')}Z`).join(''));
        const points = shapes.flat(), left = Math.min(...points.map(p => p.x)), right = Math.max(...points.map(p => p.x));
        const bottom = Math.max(...points.map(p => p.y)), top = Math.min(...points.map(p => p.y));
        this.selectionBounds = {left, right, top, bottom};
        const y = bottom + 8, x = (left + right) / 2;
        // Keep the label below the object; never clamp it back over the load.
        this.selectionLabel.hidden = right < 0 || left > rect.width || y < 0 || y + this.selectionLabel.offsetHeight > rect.height - 8;
        if (this.selectionLabel.hidden) return;
        this.selectionLabel.style.left = `${Math.max(8, Math.min(rect.width - this.selectionLabel.offsetWidth - 8, x - this.selectionLabel.offsetWidth / 2))}px`;
        this.selectionLabel.style.top = `${y}px`;
    }

    focusLocation(point) {
        const T = this.THREE, radius = Math.max(point.size,2.5);
        const height = Math.max(3,...point.location.levels.map(level => level*point.size*.7+.6));
        const baseY = point.y || 0;
        const bounds = new T.Box3(new T.Vector3(point.x-radius,baseY,point.z-radius),new T.Vector3(point.x+radius,baseY+height,point.z+radius));
        this.locationFocused = true;
        this.fitView(bounds, this.camera.position.clone().sub(this.controls.target).normalize(), true);
    }

    updateRoomLabels() {
        this.scene?.traverse(item => { if (item.isSprite) item.visible = !this.locationFocused; });
    }

    status(text = '') { this.q('[data-status]').textContent = text; this.q('[data-status]').hidden = !text; }

    async load3d() {
        if (this.ready || this.loading3d || this.failed) return;
        this.loading3d = true;
        const lifecycle = this.abort;
        try {
            const [T, { OrbitControls }, { RoundedBoxGeometry }, { mergeGeometries }] = await Promise.all([import('three'), import('three/addons/controls/OrbitControls.js'), import('three/addons/geometries/RoundedBoxGeometry.js'), import('three/addons/utils/BufferGeometryUtils.js')]);
            if (!this.active || this.abort !== lifecycle) return;
            this.THREE = T;
            this.RoundedBoxGeometry = RoundedBoxGeometry;
            this.mergeGeometries = mergeGeometries;
            this.renderer = new T.WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'low-power' });
            this.renderer.setPixelRatio(Math.min(devicePixelRatio || 1, 2));
            this.renderer.setClearColor('#f2f5fa', 1);
            this.renderer.toneMapping = T.ACESFilmicToneMapping; this.renderer.toneMappingExposure = 1.12;
            this.renderer.shadowMap.enabled = true; this.renderer.shadowMap.type = T.PCFSoftShadowMap;
            this.renderer.domElement.setAttribute('aria-label', 'Peta kamar 3D interaktif');
            this.q('[data-canvas]').append(this.renderer.domElement);
            this.scene = new T.Scene();
            this.camera = new T.PerspectiveCamera(38, 1, .1, 2000);
            this.controls = new OrbitControls(this.camera, this.renderer.domElement);
            this.controls.minAzimuthAngle = -Math.PI / 2;
            this.controls.maxAzimuthAngle = Math.PI / 2;
            this.controls.maxPolarAngle = Math.PI * .47;
            this.controls.minDistance = 2; this.controls.maxDistance = 420;
            this.controls.mouseButtons = { LEFT: T.MOUSE.PAN, MIDDLE: T.MOUSE.DOLLY, RIGHT: T.MOUSE.ROTATE };
            this.controls.touches = { ONE: T.TOUCH.PAN, TWO: T.TOUCH.DOLLY_PAN };
            this.controls.screenSpacePanning = true;
            this.controls.panSpeed = 1;
            this.controls.rotateSpeed = .65;
            this.controls.enableDamping = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            this.controls.dampingFactor = .16;
            this.controls.addEventListener('change', () => this.render());
            this.controls.addEventListener('start', () => { this.cameraTween = null; });
            const canvas = this.renderer.domElement;
            canvas.addEventListener('pointerdown', e => {
                this.pointerStart = e.isPrimary && e.button === 0 ? { x:e.clientX,y:e.clientY,moved:false } : null;
                canvas.classList.add('is-dragging');
            }, {signal:this.abort.signal});
            canvas.addEventListener('pointermove', e => { if(this.pointerStart && Math.hypot(e.clientX-this.pointerStart.x,e.clientY-this.pointerStart.y)>6)this.pointerStart.moved=true; }, {signal:this.abort.signal});
            canvas.addEventListener('pointercancel', () => { this.pointerStart=null;canvas.classList.remove('is-dragging'); }, {signal:this.abort.signal});
            canvas.addEventListener('pointerup', e => {
                const gesture=this.pointerStart;this.pointerStart=null;canvas.classList.remove('is-dragging');
                if (!gesture || gesture.moved || !e.isPrimary || e.button!==0 || Math.hypot(e.clientX-gesture.x,e.clientY-gesture.y)>6) return;
                const rect = canvas.getBoundingClientRect(); const ray = new T.Raycaster(); ray.setFromCamera(new T.Vector2((e.clientX-rect.left)/rect.width*2-1,-(e.clientY-rect.top)/rect.height*2+1),this.camera);
                const hit=ray.intersectObjects(this.pickables)[0]; if(!hit)return;
                const target=hit.object.userData.locations?.[hit.instanceId];
                const cageId=hit.object.userData.cageIds?.[hit.instanceId];
                if(target){this.selectLocation(target);if(cageId)this.selectCage(cageId);} else if(hit.object.userData.room)this.chooseRoom(hit.object.userData.room);
            }, {signal:this.abort.signal});
            canvas.addEventListener('webglcontextlost', e => { e.preventDefault(); this.failed=true; this.setMode('2d'); this.status('Tampilan 3D terhenti. Lokasi tetap tersedia dalam mode 2D.'); }, {signal:this.abort.signal});
            this.ready = true;
            this.resizeObserver = new ResizeObserver(() => this.resize());
            this.resizeObserver.observe(this.q('[data-stage]'));
            this.buildScene(true); this.resize(); if (this.mode === '3d') this.status();
        } catch (error) {
            if (!this.active || this.abort !== lifecycle) return;
            this.failed = true;
            this.controls?.dispose(); this.clearScene(); this.renderer?.dispose(); this.renderer = null; this.ready=false;
            this.setMode('2d'); this.status('Perangkat ini belum mendukung 3D. Peta 2D dan detail lokasi tetap tersedia.');
        } finally {
            if (this.abort === lifecycle) this.loading3d = false;
        }
    }

    clearScene() {
        this.cageFrames = [];
        if (this.selectionLabel) this.selectionLabel.hidden = true;
        if (this.selectionContour) this.selectionContour.hidden = true;
        this.highlight = null;
        this.highlightTween = null;
        this.highlightKey = null;
        if (!this.scene) return;
        const geometries=new Set(),materials=new Set(),textures=new Set();
        this.scene.traverse(o => { if(o.geometry)geometries.add(o.geometry); for(const m of (Array.isArray(o.material)?o.material:[o.material]))if(m){materials.add(m);if(m.map)textures.add(m.map);} if(o.isInstancedMesh)o.dispose(); if(o.isLight)o.dispose?.(); });
        geometries.forEach(g=>g.dispose()); materials.forEach(m=>m.dispose()); textures.forEach(t=>t.dispose()); this.scene.clear();
    }

    buildScene(resetView, animate = false) {
        const T=this.THREE; this.clearScene(); this.pickables=[]; this.points=[];
        this.scene.add(new T.HemisphereLight(0xffffff,0x9aafc5,1.8)); const sun=new T.DirectionalLight(0xfff7e8,2.4); sun.position.set(-30,100,60); sun.castShadow=true;sun.shadow.mapSize.set(1024,1024);Object.assign(sun.shadow.camera,{left:-100,right:100,top:100,bottom:-100,near:1,far:300});sun.shadow.normalBias=.035;sun.shadow.bias=-.00015;this.scene.add(sun);
        const box=(x,y,z,w,h,d,color)=>{const mesh=new T.Mesh(new this.RoundedBoxGeometry(w,h,d,3,Math.min(.18,h*.2,w*.04,d*.04)),new T.MeshStandardMaterial({color,roughness:.65}));mesh.position.set(x,y,z);mesh.receiveShadow=true;mesh.castShadow=h>1;this.scene.add(mesh);return mesh;};
        const label=(text,x,y,z,width,color='#07513d',subtitle='')=>{
            const canvas=document.createElement('canvas');canvas.width=512;canvas.height=subtitle?144:96;const c=canvas.getContext('2d');c.fillStyle=color;c.beginPath();c.roundRect(0,0,512,canvas.height,18);c.fill();c.fillStyle='#fff';c.font='600 44px sans-serif';c.textAlign='center';c.textBaseline='middle';c.fillText(text,256,50,490);
            if(subtitle){c.font='400 29px sans-serif';c.fillText(subtitle,256,108,490);}
            const texture=new T.CanvasTexture(canvas);texture.colorSpace=T.SRGBColorSpace;
            const sprite=new T.Sprite(new T.SpriteMaterial({map:texture,depthTest:false}));sprite.position.set(x,y,z);sprite.scale.set(width,width*canvas.height/512,1);sprite.renderOrder=2;this.scene.add(sprite);
        };
        let rooms;
        if(this.selectedRoom){const physical=displayRooms(this.locations).find(r=>r.number===roomNumber(this.selectedRoom));rooms=[{...(physical||{x:0,z:0,width:36,depth:28}),key:this.selectedRoom}];}
        else rooms=displayRooms(this.locations,this.area || 'main').map(r=>({...r,key:this.locations.find(l=>roomNumber(l.room)===r.number)?.room||`${r.number}K`}));
        if (this.selectedRoom) {
            const room = rooms[0], extent = Math.max(room.width,room.depth)*.85;
            sun.target.position.set(room.x,0,room.z);sun.position.set(room.x-30,100,room.z+60);
            Object.assign(sun.shadow.camera,{left:-extent,right:extent,top:extent,bottom:-extent});this.scene.add(sun.target);
        }
        if(!this.selectedRoom && this.area !== 'schematic'){
            box(0,-.7,7,141,1,76,'#d6e1ec'); box(0,-.1,15,48,.3,12,'#eff3f7');
            for(const x of [-16,16]){box(x,.05,3,16,.5,12,'#f8e4b9');label('Ante Room',x,1,3,12,'#a07735');}
            box(0,.05,3,16,.5,12,'#f7edcc');label('Loading Dock',0,1,15,19,'#3f6783');
            for(const x of [-24,-8,8,24])box(x,1.1,3,.4,2,12,'#e4eae6');
            box(0,.6,-24,48,2,6,'#526f88');
            for(const x of [-24,24])box(x,.12,15,.3,.12,12,'#e6ae2d');
            // Front loading bays are architectural markers, not live vehicle data.
            for(let x=-20;x<=20;x+=8){
                box(x,-.02,29,5.5,.12,15,'#f7f9fc');
                box(x-2.8,.07,29,.2,.1,15,'#dca523');box(x+2.8,.07,29,.2,.1,15,'#dca523');
                box(x,.07,36,5.5,.1,.25,'#dca523');
            }
            // Landscaping follows the architectural reference; it carries no stock data.
            const trunkGeometry=new T.CylinderGeometry(.3,.4,1.8,10), canopyGeometry=new T.SphereGeometry(1.7,18,14);
            const trunkMaterial=new T.MeshStandardMaterial({color:'#967454',roughness:.9}), canopyMaterial=new T.MeshStandardMaterial({color:'#3b9b65',roughness:.8});
            for(const [x,z] of [[-69,-14],[-69,14],[-58,39],[58,39],[69,-14],[69,14]]){
                const trunk=new T.Mesh(trunkGeometry,trunkMaterial);trunk.position.set(x,.5,z);trunk.castShadow=true;this.scene.add(trunk);
                const canopy=new T.Mesh(canopyGeometry,canopyMaterial);canopy.position.set(x,2.7,z);canopy.scale.set(1,1.15,1);canopy.castShadow=true;this.scene.add(canopy);
            }
        }
        for(const room of rooms){
            const roomLocations=this.locations.filter(l=>sameRoom(l.room,room.key));
            const format=roomMapLayout(roomLocations,this.layout);
            const locations=layoutLocations(roomLocations,format);
            const blueprint = format === 'block' ? roomBlueprint(room) : null;
            const [floorColor,accent]=ROOM_COLORS[room.number||roomNumber(room.key)]||['#dce5ef','#416b8b'];
            const floor=box(room.x,-.05,room.z,room.width,.3,room.depth,floorColor);floor.userData.room=room.key;this.pickables.push(floor);
            const wallHeight = 5.6;
            const rearWall = box(room.x,.1+wallHeight/2,room.z-room.depth/2,room.width,wallHeight,.45,'#264d63');
            const sideWalls=[];
            if(blueprint?.door.axis==='z'){
                const gap=blueprint.unit*1.8,start=room.z-room.depth/2,end=room.z+room.depth/2;
                for(const [from,to] of [[start,blueprint.door.z-gap/2],[blueprint.door.z+gap/2,end]])if(to>from)
                    sideWalls.push(box(room.x-room.width/2,.1+wallHeight/2,(from+to)/2,.45,wallHeight,to-from,'#305b70'));
            }else sideWalls.push(box(room.x-room.width/2,.1+wallHeight/2,room.z,.45,wallHeight,room.depth,'#305b70'));
            rearWall.userData.kind = 'room-wall';sideWalls.forEach(wall=>wall.userData.kind='room-wall');
            // Front/right walls are cut away so stock remains visible from the default view.
            box(room.x+room.width/2,.7,room.z,.4,1.2,room.depth,'#e0e9f0');
            const front=room.z+room.depth/2;
            if(blueprint?.door.axis==='z')box(room.x,.7,front,room.width,1.2,.4,'#e0e9f0');
            else{box(room.x-room.width*.3,.7,front,room.width*.4,1.2,.4,'#e0e9f0');box(room.x+room.width*.3,.7,front,room.width*.4,1.2,.4,'#e0e9f0');}
            box(room.x,.1+wallHeight,room.z-room.depth/2,room.width,.16,.5,accent);
            label(roomLabel(room.key),room.x,wallHeight+1.2,room.z-room.depth/2+2.5,Math.min(room.width*.7,18),accent,
                this.selectedRoom?'':`${locations.length} lokasi · ${locations.filter(location=>location.count>0).length} terisi`);
            if (blueprint) this.drawBlockPlan(blueprint,locations,label,box,accent);
            this.points.push(...placeLocations(locations,room,format));
            if(!blueprint&&!locations.some(mapped))label(format === 'block' && roomNumber(room.key) === 3 ? 'Rencana rak · menunggu denah' : locations.length ? 'Koordinat belum diisi' : 'Belum ada lokasi',room.x,.4,room.z,Math.min(room.width*.65,17),'#70869c');
        }
        this.drawRacks(box, label);
        this.drawSideAccessMarkers();
        const matrix=new T.Matrix4(),position=new T.Vector3(),rotation=new T.Quaternion(),scale=new T.Vector3();
        for(const [tone,color] of Object.entries(TONES)){
            const points=this.points.filter(p=>p.location.tone===tone);if(!points.length)continue;
            const tileCanvas=document.createElement('canvas');tileCanvas.width=512;tileCanvas.height=512;
            const tile=tileCanvas.getContext('2d');tile.scale(4,4);tile.fillStyle=tone==='empty'?'#e4edf4':color;tile.fillRect(0,0,128,128);
            tile.strokeStyle=tone==='empty'?'#526d83':'#3b5949';tile.lineWidth=9;tile.strokeRect(5,5,118,118);
            if(tone==='empty'){tile.setLineDash([9,7]);tile.lineWidth=3;tile.strokeRect(21,21,86,86);}
            const tileTexture=new T.CanvasTexture(tileCanvas);tileTexture.colorSpace=T.SRGBColorSpace;
            tileTexture.anisotropy=Math.min(8,this.renderer.capabilities.getMaxAnisotropy());
            const floors=new T.InstancedMesh(new T.BoxGeometry(1,1,1),new T.MeshBasicMaterial({map:tileTexture}),points.length);floors.userData.locations=points.map(p=>p.location);
            points.forEach((p,i)=>{matrix.compose(position.set(p.x,(p.y||0)+.2,p.z),rotation,scale.set(p.size*1.15,.18,p.size*1.15));floors.setMatrixAt(i,matrix);});floors.instanceMatrix.needsUpdate=true;floors.receiveShadow=true;this.scene.add(floors);this.pickables.push(floors);
        }
        // Batch by physical type rather than status: the floor alone communicates status.
        const createPalletLoad = () => {
            const boxes = [];
            for (const x of [-.2,.2]) for (const z of [-.2,.2]) for (const y of [-.06,.28]) {
                boxes.push(new this.RoundedBoxGeometry(.37,.32,.37,2,.012).translate(x,y,z));
            }
            const geometry = this.mergeGeometries(boxes);
            boxes.forEach(box => box.dispose());
            return geometry;
        };
        const allStacks = this.points.flatMap(p => [...p.location.levels].sort((a,b)=>b-a).slice(0,12).map(level => {
            const cage = p.location.cages?.find(cage => cage.level === level);
            return { point:p, level, cageId:cage?.id, shape:CAGE_STYLES[cage?.shape] ? cage.shape : 'neutral' };
        }));
        const occupiedPoints = this.points.filter(point => point.location.levels.length);
        if (occupiedPoints.length) {
            const canvas = document.createElement('canvas');canvas.width=64;canvas.height=64;
            const context = canvas.getContext('2d'), gradient=context.createRadialGradient(32,32,5,32,32,32);
            gradient.addColorStop(0,'rgba(18,36,42,.38)');gradient.addColorStop(.55,'rgba(18,36,42,.2)');gradient.addColorStop(1,'rgba(18,36,42,0)');context.fillStyle=gradient;context.fillRect(0,0,64,64);
            const texture = new T.CanvasTexture(canvas);
            const contact = new T.InstancedMesh(new T.PlaneGeometry(1,1).rotateX(-Math.PI/2),new T.MeshBasicMaterial({map:texture,transparent:true,depthWrite:false}),occupiedPoints.length);
            contact.userData.kind = 'contact-shadow';
            occupiedPoints.forEach((p,i)=>{matrix.compose(position.set(p.x,(p.y||0)+.297,p.z),rotation,scale.set(p.size*1.08,1,p.size*1.08));contact.setMatrixAt(i,matrix);});
            contact.instanceMatrix.needsUpdate=true;this.scene.add(contact);
        }
        for (const [shape, style] of Object.entries(CAGE_STYLES)) {
            const stacks = allStacks.filter(stack => stack.shape === shape); if (!stacks.length) continue;
            const frameGeometry = createCageGeometry(T, this.mergeGeometries, shape, this.RoundedBoxGeometry);
            const frames = new T.InstancedMesh(frameGeometry, new T.MeshStandardMaterial({color:'#ffffff',roughness:style.roughness,metalness:style.metalness}), stacks.length);
            frames.userData = { kind:'cage-frame', shape, baseColor:style.color, locations:stacks.map(stack => stack.point.location), cageIds:stacks.map(stack => stack.cageId) };
            const loadGeometry = shape === 'metal'
                ? new this.RoundedBoxGeometry(.72,.53,.72,2,.035).translate(0,-.035,0)
                : createPalletLoad();
            const cages = new T.InstancedMesh(loadGeometry,new T.MeshStandardMaterial({color:'#d8c6a6',roughness:.85}),stacks.length);
            cages.userData = { kind:'cage-load', locations:stacks.map(stack => stack.point.location), cageIds:stacks.map(stack => stack.cageId) };
            stacks.forEach(({point:p,level},i)=>{
                const height=p.size*.7;
                matrix.compose(position.set(p.x,(p.y||0)+.3+(level-1)*height+height*.92/2,p.z),rotation,scale.set(p.size*.85,height*.92,p.size*.85));
                frames.setMatrixAt(i,matrix);frames.setColorAt(i,new T.Color(style.color));cages.setMatrixAt(i,matrix);
            });
            for(const mesh of [frames,cages]){mesh.instanceMatrix.needsUpdate=true;mesh.castShadow=true;mesh.receiveShadow=true;this.scene.add(mesh);this.pickables.push(mesh);}
            this.cageFrames.push(frames);
        }
        this.bounds=new T.Box3();rooms.forEach(r=>{this.bounds.expandByPoint(new T.Vector3(r.x-r.width/2,0,r.z-r.depth/2));this.bounds.expandByPoint(new T.Vector3(r.x+r.width/2,8,r.z+r.depth/2));});
        for(const p of this.points)for(const level of p.location.levels)this.bounds.expandByPoint(new T.Vector3(p.x,(p.y||0)+.4+level*p.size*.7,p.z));
        this.roomBounds = this.bounds.clone();
        if(this.selectedRoom && this.points.length && (this.layout === 'legacy' || this.rackView())){
            const focus = new T.Box3();
            for(const point of this.points){
                const radius=point.size*.65;
                focus.expandByPoint(new T.Vector3(point.x-radius,0,point.z-radius));
                focus.expandByPoint(new T.Vector3(point.x+radius,(point.y||0)+Math.max(4,...point.location.levels.map(level=>level*point.size*.7+.6)),point.z+radius));
            }
            focus.min.x-=1.5;focus.max.x+=1.5;focus.min.z-=1.5;focus.max.z+=1.5;
            this.roomBounds=focus;
        }
        this.createMapLabels();
        if (resetView && this.mode === '2d') this.viewNeedsFrame = true;
        if(resetView)this.reset(animate);else this.render();
        if(this.selected)this.selectLocation(this.selected,{focus:false});
    }

    drawRacks(box, label) {
        const racks = new Map();
        for (const point of this.points.filter(point => isRackLocation(point.location))) {
            const key = `${point.location.room}:${point.location.rack_code}`;
            if (!racks.has(key)) racks.set(key, []);
            racks.get(key).push(point);
        }
        for (const points of racks.values()) {
            const size = points[0].size, z = points[0].z;
            const left = Math.min(...points.map(point => point.x)) - size * .65;
            const right = Math.max(...points.map(point => point.x)) + size * .65;
            const top = Math.max(...points.map(point => point.y)) + size * .9;
            const posts = [...new Set(points.map(point => point.x - size * .65)), right];
            for (const x of posts) for (const dz of [-1, 1]) box(x,top/2,z+dz*size*.65,.14,top,.14,'#496a78');
            for (const y of new Set(points.map(point => point.y))) for (const dz of [-1, 1])
                box((left+right)/2,y+.13,z+dz*size*.65,right-left,.2,.15,'#c3853e');
            label(`Rak ${points[0].location.rack_code}`,(left+right)/2,top+.65,z,Math.min(5,right-left),'#496a78');
        }
    }

    drawBlockPlan(plan, locations, label, box, accent) {
        const T=this.THREE, vertices=[];
        const registered=locations.filter(mapped),keys=new Set(registered.map(cellKey));
        for(const aisle of plan.aisles)box(aisle.x+aisle.width/2,.116,aisle.z+aisle.height/2,aisle.width,.025,aisle.height,'#f3f5ef');
        for(const cell of plan.cells){
            if(keys.has(cellKey(cell)))continue;
            const r=cell.size*.575;
            // Open corners distinguish unregistered reference slots from empty stock locations.
            for(const [sx,sz] of [[-1,-1],[1,-1],[1,1],[-1,1]]){
                const x=cell.x+sx*r,z=cell.z+sz*r;
                vertices.push(x,.16,z,x-sx*r*.4,.16,z,x,.16,z,x,.16,z-sz*r*.4);
            }
        }
        if(vertices.length){
            const geometry=new T.BufferGeometry();geometry.setAttribute('position',new T.Float32BufferAttribute(vertices,3));
            const outlines=new T.LineSegments(geometry,new T.LineBasicMaterial({color:'#8a9ba5',transparent:true,opacity:.75}));
            outlines.userData.kind='reference-slots';this.scene.add(outlines);
        }
        if(this.selectedRoom)for(const block of plan.blocks){
            if(!registered.some(location=>location.block===block.letter))
                label(`${block.letter} ${block.direction}`,block.labelX,.55,block.labelZ,plan.unit*2,accent);
        }
        const door=plan.door;
        box(door.x,.25,door.z,door.axis==='x'?plan.unit*2.2:plan.unit*.2,.22,door.axis==='x'?plan.unit*.2:plan.unit*1.5,'#2874ad');
        if(this.selectedRoom)label('Pintu',door.x+(door.axis==='z'?plan.unit*1.8:0),.6,door.z-plan.unit*.55,plan.unit*2,'#2874ad');
    }

    drawSideAccessMarkers() {
        const T=this.THREE,vertices=[];
        for(const point of this.points.filter(point=>point.location.side_accessible===false)){
            const r=point.size*.6,x=point.x,z=point.z;
            for(const [a,b] of [[[-r,-r],[r,-r]],[[r,-r],[r,r]],[[r,r],[-r,r]],[[-r,r],[-r,-r]]])vertices.push(x+a[0],.31,z+a[1],x+b[0],.31,z+b[1]);
        }
        if(!vertices.length)return;
        const geometry=new T.BufferGeometry();geometry.setAttribute('position',new T.Float32BufferAttribute(vertices,3));
        const markers=new T.LineSegments(geometry,new T.LineBasicMaterial({color:'#c07b12'}));markers.userData.kind='side-access-blocked';this.scene.add(markers);
    }

    rowTitle(row) { return this.layout === 'block' ? `Blok ${row}` : `Baris ${String(row).padStart(2,'0')}`; }

    createMapLabels() {
        const container = this.q('[data-map-labels]');
        this.mapLabels = [];
        if (!container) return;
        container.replaceChildren();
        for (const point of this.points) {
            const button = node('button', undefined, 'wms-room-map-label'); button.type = 'button';
            button.dataset.mapLocation = point.location.id; button.dataset.tone = point.location.tone;
            button.setAttribute('aria-label', `Pilih lokasi ${point.location.code}, ${LABELS[point.location.tone]}, ${point.location.count} cage`);
            button.title = `${point.location.code} · ${LABELS[point.location.tone]} · ${point.location.count} cage`;
            button.addEventListener('focus', () => this.render());
            button.addEventListener('blur', () => this.render());
            const codeLabel = node('strong'); codeLabel.append(locationCodeNode(point.location.code));
            button.append(codeLabel, node('span', point.location.count ? `${point.location.count} cage · ${LABELS[point.location.tone]}` : LABELS[point.location.tone]));
            button.addEventListener('click', () => this.selectLocation(point.location)); container.append(button);
            const leader = node('span', undefined, 'wms-room-label-leader'); leader.hidden = true; container.append(leader);
            this.mapLabels.push({ button, point, leader });
        }
        const rows=this.q('[data-row-labels]');rows.replaceChildren();this.rowLabels=[];
        if (this.rackView()) return;
        const groups=new Map();
        for(const point of this.points.filter(point=>!isRackLocation(point.location))){const key=`${point.location.room}:${point.location.row}`;if(!groups.has(key))groups.set(key,[]);groups.get(key).push(point);}
        for(const points of groups.values()){
            points.sort((a,b)=>a.location.column-b.location.column);
            const first=points[0],last=points[points.length-1],row=this.rowTitle(first.location.row);
            const range=`${isBlockLocation(first.location) ? 'Petak' : 'Kolom'} ${String(first.location.column).padStart(2,'0')}–${String(last.location.column).padStart(2,'0')}`;
            const button=node('button',undefined,'wms-room-row-label');button.type='button';button.dataset.mapRow=first.location.row;
            button.setAttribute('aria-label',`Lihat ${row}, ${range}, ${roomLabel(first.location.room)}`);
            const direction=this.layout==='block'?roomBlueprint({...PLAN.find(item=>item.number===roomNumber(first.location.room)),key:first.location.room})?.blocks.find(block=>block.letter===first.location.block)?.direction:'→';
            button.append(node('strong',`${row} ${direction||''}`),node('span',`${range} · ${points.length} lokasi`));
            button.addEventListener('click',()=>this.focusRow(first.location.room,first.location.row));rows.append(button);
            this.rowLabels.push({button,room:first.location.room,row:first.location.row,points});
        }
    }

    focusRow(room,row) {
        if(this.selectedRoom!==room)this.chooseRoom(room);
        this.selectLocation(null);
        const points=this.points.filter(point=>point.location.room===room&&point.location.row===row);
        if(!this.ready||!points.length)return;
        const T=this.THREE,bounds=new T.Box3();
        for(const point of points){const size=point.size,height=Math.max(2,...point.location.levels.map(level=>level*size*.7+.6));bounds.expandByPoint(new T.Vector3(point.x-size,0,point.z-size));bounds.expandByPoint(new T.Vector3(point.x+size,height,point.z+size));}
        this.focusedRow=row;this.locationFocused=true;this.updateRoomLabels();this.updateBackButton();
        this.q('[data-detail-title]').textContent=this.rowTitle(row);
        this.q('[data-detail-help]').textContent=`${roomLabel(room)} · ${points.length} lokasi. Pilih petak atau kode lokasi untuk melihat detail.`;
        this.fitView(bounds,new T.Vector3(0,1.1,1.05).normalize(),true);
    }

    positionRowLabels(rect,occupied) {
        const container=this.q('[data-row-labels]');
        container.hidden=this.mode!=='3d'||!this.selectedRoom||!!this.selected||this.rackView();
        if(container.hidden)return;
        const markers=[];
        for(const overlay of [this.q('[data-map-back]'),this.q('[data-gesture]')]){
            if(!overlay.hidden){const r=overlay.getBoundingClientRect();markers.push({left:r.left-rect.left,right:r.right-rect.left,top:r.top-rect.top,bottom:r.bottom-rect.top});}
        }
        for(const {button,row,points} of this.rowLabels||[]){
            const first=points[0],block=this.layout==='block'?roomBlueprint({...PLAN.find(r=>r.number===roomNumber(first.location.room)),key:first.location.room})?.blocks.find(block=>block.letter===row):null;
            const anchor=new this.THREE.Vector3(block?.labelX??first.x-first.size*.8,.35,block?.labelZ??first.z).project(this.camera);
            button.hidden=anchor.z<-1||anchor.z>1;
            if(button.hidden)continue;
            button.setAttribute('aria-pressed',String(this.focusedRow===row));
            const x=(anchor.x+1)*rect.width/2,y=(1-anchor.y)*rect.height/2;
            const bounds={left:x-button.offsetWidth/2,right:x+button.offsetWidth/2,top:y-button.offsetHeight/2,bottom:y+button.offsetHeight/2};
            if(bounds.left<6||bounds.right>rect.width-6||bounds.top<6||bounds.bottom>rect.height-6||markers.some(box=>overlaps(bounds,box))){button.hidden=true;continue;}
            button.style.left=`${bounds.left}px`;button.style.top=`${bounds.top}px`;markers.push(bounds);occupied.push(bounds);
        }
    }

    projectedCages(rect) {
        const T=this.THREE,boxes=[];
        for(const point of this.points){
            if(!point.location.levels.length)continue;
            const baseY=point.y||0,radius=point.size*.46,height=baseY+Math.max(...point.location.levels)*point.size*.7+.35;
            const projected=[];
            for(const x of [point.x-radius,point.x+radius])for(const y of [baseY+.3,height])for(const z of [point.z-radius,point.z+radius]){
                const p=new T.Vector3(x,y,z).project(this.camera);
                if(p.z>=-1&&p.z<=1)projected.push({x:(p.x+1)*rect.width/2,y:(1-p.y)*rect.height/2});
            }
            if(projected.length)boxes.push({left:Math.min(...projected.map(p=>p.x)),right:Math.max(...projected.map(p=>p.x)),top:Math.min(...projected.map(p=>p.y)),bottom:Math.max(...projected.map(p=>p.y))});
        }
        return boxes;
    }

    positionMapLabels() {
        const container = this.q('[data-map-labels]');
        if (!container) return;
        const rect = this.q('[data-canvas]').getBoundingClientRect();
        container.hidden = this.mode !== '3d' || !this.selectedRoom;
        container.classList.toggle('is-overview', !this.selectedRoom);
        container.classList.toggle('has-selection', !!this.selected);
        if (container.hidden) {
            this.q('[data-row-labels]').hidden=true;
            for (const {button,leader} of this.mapLabels || []) {button.hidden=true;leader.hidden=true;}
            if(this.mode==='3d')this.q('[data-label-help]').textContent='Pilih kamar untuk melihat kode lokasi. Gunakan pencarian untuk langsung menuju cage atau lokasi.';
            return;
        }
        const occupied = this.projectedCages(rect);
        if (this.selectionLabel && !this.selectionLabel.hidden) {
            const label = this.selectionLabel.getBoundingClientRect();
            occupied.push({left:label.left-rect.left,right:label.right-rect.left,top:label.top-rect.top,bottom:label.bottom-rect.top});
        }
        for (const overlay of [this.q('[data-gesture]'), this.q('[data-map-back]')]) {
            if (!overlay.hidden) {const r=overlay.getBoundingClientRect();occupied.push({left:r.left-rect.left,right:r.right-rect.left,top:r.top-rect.top,bottom:r.bottom-rect.top});}
        }
        // Billboard room names are also protected from code labels.
        this.scene.children.filter(item=>item.isSprite&&item.visible).forEach(sprite=>{
            const position=sprite.position.clone().project(this.camera),depth=-sprite.position.clone().applyMatrix4(this.camera.matrixWorldInverse).z;
            if(depth<=0||position.z<-1||position.z>1)return;
            const scale=rect.height/(2*Math.tan(this.camera.fov*Math.PI/360)*depth),x=(position.x+1)*rect.width/2,y=(1-position.y)*rect.height/2;
            occupied.push({left:x-sprite.scale.x*scale/2,right:x+sprite.scale.x*scale/2,top:y-sprite.scale.y*scale/2,bottom:y+sprite.scale.y*scale/2});
        });
        this.positionRowLabels(rect,occupied);
        let hidden=0;
        const labels = [...(this.mapLabels || [])].sort((a,b) => (Number(b.point.location.id === this.selected?.id)*2+Number(b.button===document.activeElement)) - (Number(a.point.location.id === this.selected?.id)*2+Number(a.button===document.activeElement)));
        for (const { button, point, leader } of labels) {
            const position = new this.THREE.Vector3(point.x, (point.y||0)+.35, point.z + point.size * .7).project(this.camera);
            const anchorX = (position.x + 1) * rect.width / 2, anchorY = (1 - position.y) * rect.height / 2;
            button.hidden = position.z < -1 || position.z > 1 || anchorX < 0 || anchorX > rect.width || anchorY < 0 || anchorY > rect.height;
            const selected=point.location.id===this.selected?.id, focused=button===document.activeElement;
            leader.hidden=true;button.classList.toggle('is-compact',!selected&&!focused);
            if(button.hidden||container.hidden)continue;
            const depth=-new this.THREE.Vector3(point.x,(point.y||0)+.35,point.z).applyMatrix4(this.camera.matrixWorldInverse).z;
            const tilePixels=point.size*rect.height/(2*Math.tan(this.camera.fov*Math.PI/360)*Math.max(depth,.1));
            if(!selected&&!focused&&tilePixels<(this.focusedRow===point.location.row?38:60)){button.hidden=true;hidden++;continue;}
            let bounds=placeLabel({x:anchorX,y:anchorY},button.offsetWidth,button.offsetHeight,rect,occupied,selected||focused?120:48);
            if(!bounds){
                button.classList.add('is-compact');
                bounds=placeLabel({x:anchorX,y:anchorY},button.offsetWidth,button.offsetHeight,rect,occupied,selected||focused?120:48);
            }
            if(!bounds){button.hidden=true;hidden++;continue;}
            occupied.push(bounds);
            const x=(bounds.left+bounds.right)/2,y=bounds.top;
            button.style.left=`${x}px`;button.style.top=`${y}px`;
            const endX=Math.max(bounds.left,Math.min(bounds.right,anchorX)),endY=Math.max(bounds.top,Math.min(bounds.bottom,anchorY));
            const dx=endX-anchorX,dy=endY-anchorY,length=Math.hypot(dx,dy);
            if(length>3){
                leader.hidden=false;leader.style.left=`${anchorX}px`;leader.style.top=`${anchorY}px`;
                leader.style.width=`${length}px`;leader.style.transform=`rotate(${Math.atan2(dy,dx)}rad)`;
            }
        }
        const help=this.q('[data-label-help]');
        if(help){
            const text=this.rackView()?'Klik posisi atau kode rak untuk melihat isi palet. Gunakan zoom untuk memperjelas level.':container.hidden?'Pilih kamar melalui dropdown untuk melihat kode lokasi.':hidden?'Klik penanda baris untuk mendekat, atau perbesar peta untuk melihat kode lokasi. Semua petak tetap dapat dipilih.':'Klik penanda baris untuk mendekat. Klik kode atau petak lokasi untuk melihat detail.';
            if(help.textContent!==text)help.textContent=text;
        }
    }

    reset(animate = false) {
        if (this.mode === '2d') {this.floorMap.reset();return;}
        if(!this.ready||this.failed)return;
        this.locationFocused=false;this.focusedRow=null;this.updateRoomLabels();this.updateBackButton();
        // Frame the warehouse itself; the surrounding yard remains available by panning.
        this.fitView(this.roomBounds || this.bounds, new this.THREE.Vector3(0,1.1,1.05).normalize(), animate, this.selectedRoom ? 1.13 : 1.03);
    }

    fitView(bounds, direction, animate = false, padding = 1.13) {
        const damping=this.controls.enableDamping;this.controls.enableDamping=false;this.controls.update();
        const T=this.THREE,center=bounds.getCenter(new T.Vector3());
        const right=new T.Vector3().crossVectors(new T.Vector3(0,1,0),direction).normalize(),up=new T.Vector3().crossVectors(direction,right);
        const tan=Math.tan(this.camera.fov*Math.PI/360);let distance=8;
        for(const x of [bounds.min.x,bounds.max.x])for(const y of [bounds.min.y,bounds.max.y])for(const z of [bounds.min.z,bounds.max.z]){
            const v=new T.Vector3(x,y,z).sub(center);distance=Math.max(distance,v.dot(direction)+Math.max(Math.abs(v.dot(right))/(tan*this.camera.aspect),Math.abs(v.dot(up))/tan));
        }
        distance*=padding;this.controls.maxDistance=Math.max(420,distance*1.8);
        const destination=center.clone().add(direction.multiplyScalar(distance));
        this.cameraTween=null;
        if(animate && this.sized && !window.matchMedia('(prefers-reduced-motion: reduce)').matches){
            this.cameraTween={position:this.camera.position.clone(),target:this.controls.target.clone(),destination,center,start:performance.now(),duration:300};
        }else{
            this.controls.target.copy(center);this.camera.position.copy(destination);this.controls.update();
        }
        this.controls.enableDamping=damping;this.render();
    }
    zoom(factor){if(this.mode==='2d'){this.floorMap.zoom(factor);return;}if(!this.ready||this.failed||this.mode!=='3d')return;this.cameraTween=null;const offset=this.camera.position.clone().sub(this.controls.target);offset.setLength(Math.max(this.controls.minDistance,Math.min(this.controls.maxDistance,offset.length()/factor)));this.camera.position.copy(this.controls.target).add(offset);this.controls.update();this.render();}
    setMode(mode) {
        if (mode === '3d' && this.failed) return;
        this.mode=mode;
        if (mode === '3d' && !this.ready) { this.status('Memuat peta 3D…'); this.load3d(); }
        else if (mode === '2d' && !this.failed) this.status();
        this.q('[data-canvas]').hidden=mode!=='3d';this.q('[data-grid]').hidden=mode!=='2d';
        this.q('[data-stage]').classList.toggle('is-2d',mode==='2d');
        this.q('[data-gesture]').hidden=false;
        if(mode==='2d')this.floorMap.paintView();
        this.q('[data-map-labels]').hidden=mode!=='3d';
        this.q('[data-row-labels]').hidden=mode!=='3d';
        if (mode !== '3d') {
            if (this.selectionLabel) this.selectionLabel.hidden = true;
            if (this.selectionContour) this.selectionContour.hidden = true;
        }
        this.q('[data-tone-note]').textContent=mode==='2d' ? 'Warna lantai membedakan kamar, sama seperti 3D. Titik warna menunjukkan status lokasi; bar hijau menunjukkan kapasitas terpakai.' : 'Warna lantai membedakan kamar; warna petak menunjukkan status lokasi.';
        this.q('[data-gesture-3d]').hidden=mode!=='3d';this.q('[data-gesture-2d]').hidden=mode!=='2d';
        for (const note of this.querySelectorAll('[data-3d-note]')) note.hidden=mode!=='3d';
        this.q('[data-map-description]').textContent=mode==='2d' ? 'Tampak atas · Pilih kamar untuk memperbesar, lalu klik petak lokasi.' : 'Kotak bergaris adalah titik lokasi. Bentuk cage muncul jika lokasi terisi.';
        if (mode==='2d') this.q('[data-label-help]').textContent='Klik petak terdaftar untuk melihat detail. Angka kecil menandai nomor petak acuan.';
        for (const b of this.querySelectorAll('[data-mode]')) {b.setAttribute('aria-pressed',String(b.dataset.mode===mode));b.disabled=b.dataset.mode==='3d'&&this.failed;}
        for (const b of this.querySelectorAll('[data-zoom],[data-reset]')) b.disabled=false;
        if (mode==='3d') {
            this.resize();
            if (this.viewNeedsFrame && this.ready) { this.viewNeedsFrame = false; this.reset(); }
        }
        this.updateBackButton();
    }

    resize(){if(!this.renderer||!this.active||this.failed)return;const rect=this.q('[data-canvas]').getBoundingClientRect();if(!rect.width||!rect.height)return;const initial=!this.sized||Math.abs(this.camera.aspect-rect.width/rect.height)>.35;this.camera.aspect=rect.width/rect.height;this.camera.updateProjectionMatrix();this.renderer.setSize(rect.width,rect.height,false);this.sized=true;if(initial)this.reset();else this.render();}
    render(){
        if(!this.ready||!this.active||this.failed||this.mode!=='3d'||this.frame)return;
        this.frame=requestAnimationFrame(()=>{
            this.frame=0;
            if(!this.active||!this.renderer||this.failed||this.mode!=='3d')return;
            if(this.cameraTween){
                const tween=this.cameraTween,progress=Math.min(1,(performance.now()-tween.start)/tween.duration),ease=1-Math.pow(1-progress,3);
                this.camera.position.lerpVectors(tween.position,tween.destination,ease);this.controls.target.lerpVectors(tween.target,tween.center,ease);
                if(progress>=1)this.cameraTween=null;
            }
            const moving=this.controls.update();
            if(this.highlightTween)this.animateHighlight(Math.min(1,(performance.now()-this.highlightTween.start)/this.highlightTween.duration));
            this.renderer.render(this.scene,this.camera);this.positionSelectionLabel();this.positionMapLabels();
            if(moving||this.cameraTween||this.highlightTween)this.render();
        });
    }
}
if(!customElements.get('wms-room-map'))customElements.define('wms-room-map',RoomMap);

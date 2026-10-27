import '../css/wms/pages/room-map.css';
import '../css/wms/pages/inbound-work.css';
import { RoomMap2D } from './room-map-2d';
import { roomColors } from './location-code';

class InboundLocationPicker extends HTMLElement {
    connectedCallback() {
        if (this.active) return;
        this.active = true; this.room = ''; this.abort = new AbortController();
        this.source = this.parentElement.querySelector('[data-inbound-location-source]');
        this.choice = this.querySelector('[data-room-choice]');
        this.feedback = this.querySelector('[data-pick-feedback]');
        this.map = new RoomMap2D(this.querySelector('[data-inbound-grid]'), {
            colors: roomColors,
            onRoom: room => this.chooseRoom(room),
            onLocation: location => this.chooseLocation(location),
        });
        this.choice.addEventListener('change', () => this.chooseRoom(this.choice.value), {signal:this.abort.signal});
        this.querySelector('[data-map-reset]').addEventListener('click', () => this.chooseRoom(''), {signal:this.abort.signal});
        this.observer = new MutationObserver(() => this.read());
        this.observer.observe(this.source, {childList:true, characterData:true, subtree:true});
        this.read();
    }
    read() {
        const data = JSON.parse(this.source.textContent);
        this.locations = data.locations; this.selected = data.selected;
        const rooms = [...new Set(this.locations.map(location => location.room))];
        this.choice.replaceChildren(new Option('Semua kamar', ''), ...rooms.map(room => new Option('Kamar '+room, room)));
        if (this.room && !rooms.includes(this.room)) this.room = '';
        this.choice.value = this.room;
        this.map.update(this.locations, this.room, this.selected);
    }
    chooseRoom(room) { this.room = room; this.choice.value = room; this.map.update(this.locations, room, this.selected); }
    async chooseLocation(location) {
        if (['blocked','full'].includes(location.tone) || !location.row || !location.column) {
            this.feedback.textContent = 'Lokasi tidak tersedia. Pilih petak lain.'; return;
        }
        this.feedback.textContent = 'Memilih '+location.code+'…';
        const component = this.closest('inbound-work')?.dataset.componentId;
        try {
            await window.Livewire.find(component).call('chooseLocation', location.id);
            this.feedback.textContent = 'Tujuan label: '+location.code;
        } catch { this.feedback.textContent = 'Lokasi belum dipilih. Periksa ketersediaan lalu coba lagi.'; }
    }
    disconnectedCallback() { this.abort?.abort();this.observer?.disconnect();this.map?.dispose();this.active=false; }
}

class InboundWork extends HTMLElement {
    connectedCallback() {
        if (this.active) return;
        this.active=true; this.abort=new AbortController();this.queue=[];this.printing=false;
        window.addEventListener('inbound-label-requested', event => this.printLabel(event.detail.url), {signal:this.abort.signal});
        window.addEventListener('inbound-focus-cage', () => {
            const field=this.querySelector('input[id$=".cage_asset_kode"]');
            field?.focus({preventScroll:true});
        }, {signal:this.abort.signal});
        this.addEventListener('keydown', event => {
            if(event.key==='Enter'&&event.target.matches('input[id$=".cage_asset_kode"]')) {
                event.preventDefault();event.target.blur();this.querySelector('input[id$=".gross_kg"]')?.focus();
            }
        }, {signal:this.abort.signal});
        this.addEventListener('click', event => { const button=event.target.closest('[data-reprint-url]');if(button){event.preventDefault();this.printLabel(button.dataset.reprintUrl);} }, {signal:this.abort.signal});
    }
    printLabel(url) {
        const target=new URL(url,location.href);
        if(target.origin!==location.origin) return;
        this.queue.push(target.href);this.nextLabel();
    }
    nextLabel() {
        if(this.printing||!this.queue.length||!this.active) return;
        this.printing=true;
        const status=this.querySelector('[data-print-status]'),frame=document.createElement('iframe');
        status.textContent='Penerimaan tersimpan. Menyiapkan dialog cetak label…';
        frame.title='Label penerimaan';frame.setAttribute('aria-hidden','true');frame.tabIndex=-1;
        frame.className='wms-inbound-print-frame';
        let finished=false;
        const finish=()=>{if(finished)return;finished=true;clearTimeout(this.timer);frame.remove();this.printing=false;if(this.active){this.querySelector('input[id$=".cage_asset_kode"]')?.focus({preventScroll:true});this.nextLabel();}};
        this.timer=setTimeout(()=>{status.textContent='Label belum dapat dibuka. Penerimaan tetap tersimpan; gunakan Cetak ulang label atau Unduh label.';finish();},15000);
        frame.onload=async()=>{
            try {
                if(!frame.contentDocument?.getElementById('inbound-intake-label'))throw new Error('Label tidak tersedia');
                await frame.contentDocument.fonts.ready;
                if(!this.active)return;
                clearTimeout(this.timer);
                frame.contentWindow.addEventListener('afterprint',finish,{once:true});
                frame.contentWindow.focus();frame.contentWindow.print();
                status.textContent='Dialog cetak dibuka. Periksa hasil pada printer; gunakan Cetak ulang label jika belum tercetak.';
                if(!finished)this.timer=setTimeout(finish,60000);
            }catch{status.textContent='Dialog cetak belum dapat dibuka. Penerimaan tetap tersimpan; gunakan Cetak ulang label atau Unduh label.';finish();}
        };
        frame.src=this.queue.shift();this.querySelector('[data-label-frame]').appendChild(frame);
    }
    disconnectedCallback(){this.active=false;this.abort?.abort();clearTimeout(this.timer);this.queue=[];}
}
if(!customElements.get('inbound-location-picker'))customElements.define('inbound-location-picker',InboundLocationPicker);
if(!customElements.get('inbound-work'))customElements.define('inbound-work',InboundWork);

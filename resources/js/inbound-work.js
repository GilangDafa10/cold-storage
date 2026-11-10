import '../css/wms/pages/inbound-work.css';

class InboundWork extends HTMLElement {
    connectedCallback() {
        if (this.active) return;
        this.active=true; this.abort=new AbortController();this.queue=[];this.printing=false;
        window.addEventListener('inbound-label-requested', event => this.printLabel(event.detail.url), {signal:this.abort.signal});
        window.addEventListener('inbound-focus-cage', () => {
            const field=this.querySelector('input[id$=".cage_asset_kode"]');
            field?.focus({preventScroll:true});
        }, {signal:this.abort.signal});
        window.addEventListener('inbound-scan-failed', () => {
            const field=this.querySelector('input[id$=".cage_asset_kode"]');
            field?.focus({preventScroll:true}); field?.select();
        }, {signal:this.abort.signal});
        this.addEventListener('keydown', event => {
            if(event.key==='Enter'&&event.target.matches('input[id$=".cage_asset_kode"]')) {
                event.preventDefault();event.target.blur();this.querySelector('input[id$=".gross_kg"]')?.focus();
            }
        }, {signal:this.abort.signal});
        this.addEventListener('click', event => { const button=event.target.closest('[data-reprint-url]');if(button){event.preventDefault();this.printLabel(button.dataset.reprintUrl);} }, {signal:this.abort.signal});
    }
    printLabel(url) {
        let target;
        try { target=new URL(url,location.href); } catch { return; }
        if(target.origin!==location.origin) return;
        // A repeated event/double click while this label is pending is not another copy.
        // A deliberate reprint after completion remains available.
        if(this.currentLabel===target.href||this.queue.includes(target.href)) return;
        this.queue.push(target.href);this.nextLabel();
    }
    nextLabel() {
        if(this.printing||!this.queue.length||!this.active) return;
        this.printing=true;this.currentLabel=this.queue.shift();
        const status=this.querySelector('[data-print-status]'),frame=document.createElement('iframe');
        status.textContent='Penerimaan tersimpan. Menyiapkan cetak label…';
        frame.title='Label penerimaan';frame.setAttribute('aria-hidden','true');frame.tabIndex=-1;
        frame.className='wms-inbound-print-frame';
        let finished=false;
        const finish=()=>{
            if(finished)return;
            finished=true;clearTimeout(this.timer);frame.remove();this.printing=false;this.currentLabel=null;this.cancelPrint=null;
            if(this.active){this.querySelector('input[id$=".cage_asset_kode"]')?.focus({preventScroll:true});this.nextLabel();}
        };
        this.cancelPrint=finish;
        this.timer=setTimeout(()=>{
            status.textContent='Label belum dapat disiapkan. Penerimaan tetap tersimpan; gunakan Cetak ulang label atau Unduh label.';
            finish();
        },15000);
        frame.onload=async()=>{
            if(finished||!this.active)return;
            try {
                if(!frame.contentDocument?.getElementById('inbound-intake-label'))throw new Error('Label tidak tersedia');
                await frame.contentDocument.fonts.ready;
                if(finished||!this.active)return;
                clearTimeout(this.timer);
                // afterprint also fires after cancellation; it cannot confirm physical output.
                frame.contentWindow.addEventListener('afterprint',()=>{
                    if(finished)return;
                    status.textContent='Proses cetak browser selesai. Periksa label pada printer; jika belum keluar, gunakan Cetak ulang label.';
                    finish();
                },{once:true});
                status.textContent='Label dikirim ke proses cetak browser. Pada komputer cetak otomatis, label diteruskan ke printer yang telah dipilih.';
                frame.contentWindow.focus();frame.contentWindow.print();
                if(!finished)this.timer=setTimeout(()=>{
                    status.textContent='Hasil cetak belum terkonfirmasi. Periksa printer sebelum memilih Cetak ulang label.';
                    finish();
                },60000);
            }catch{
                if(finished)return;
                status.textContent='Cetak belum dapat dijalankan. Penerimaan tetap tersimpan; gunakan Cetak ulang label atau Unduh label.';
                finish();
            }
        };
        frame.src=this.currentLabel;this.querySelector('[data-label-frame]').appendChild(frame);
    }
    disconnectedCallback(){this.active=false;this.abort?.abort();this.queue=[];this.cancelPrint?.();clearTimeout(this.timer);}
}
if(!customElements.get('inbound-work'))customElements.define('inbound-work',InboundWork);

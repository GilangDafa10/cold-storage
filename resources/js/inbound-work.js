import '../css/wms/pages/inbound-work.css';
import { createLabelPrinter } from './label-print.js';

class InboundWork extends HTMLElement {
    connectedCallback() {
        if (this.active) return;
        this.active=true; this.abort=new AbortController(); this.pendingScan=null; this.pendingSubmit=null;
        this.printer=createLabelPrinter(this, {eventName:'inbound-label-requested', onFinish:()=>this.focusCage()});
        const owns = event => !event.detail?.componentId || event.detail.componentId === this.dataset.componentId;
        window.addEventListener('inbound-receipt-reset', event => {
            if(owns(event))this.querySelectorAll('.wms-intake-foldable').forEach(section=>section.dispatchEvent(new CustomEvent('expand')));
        }, {signal:this.abort.signal});
        if(typeof MutationObserver!=='undefined') {
            this.validationObserver=new MutationObserver(()=>this.revealValidationErrors());
            this.validationObserver.observe(this,{childList:true,subtree:true});
            this.revealValidationErrors();
        }
        window.addEventListener('inbound-focus-cage', event => {if(owns(event))this.focusCage();}, {signal:this.abort.signal});
        window.addEventListener('inbound-scan-reset', event => {
            if(!owns(event))return;
            this.pendingSubmit=null;
            this.querySelector('presentation-scan')?.reset();this.scanNotice('');
        }, {signal:this.abort.signal});
        window.addEventListener('inbound-scan-result', event => {
            if(!owns(event))return;
            const {status,code,message}=event.detail, field=this.scanField();
            this.scanStatus=status;
            if(field)field.value=code??'';
            this.scanNotice(status==='accepted'&&this.blockedScan?'Cage sebelumnya belum disimpan':(message||''));
            if(status==='weighing')this.querySelector('presentation-scan')?.reset(code??'');
            if(status==='error') {this.querySelector('presentation-scan')?.reset();this.focusCage();}
            if(status==='accepted')this.querySelector('input[id$=".gross_kg"]')?.focus();
        }, {signal:this.abort.signal});
        window.addEventListener('inbound-scan-failed', event => {
            if(!owns(event))return;
            const field=this.scanField();if(field)field.value='';
            this.querySelector('presentation-scan')?.reset();this.focusCage();
        }, {signal:this.abort.signal});
        this.addEventListener('presentation-scan', event => {void this.submitScan(event.detail.value);}, {signal:this.abort.signal});
        this.addEventListener('submit', event => {
            if(this.pendingScan===null)return;
            event.preventDefault();event.stopImmediatePropagation();this.pendingSubmit=event.target;this.scanNotice('Memeriksa cage…');
        }, {capture:true,signal:this.abort.signal});
    }
    scanField(){return this.querySelector('[data-scanner-cage]')||this.querySelector('input[id$=".cage_asset_kode"]');}
    revealValidationErrors(){
        const sections=new Set([...this.querySelectorAll('[data-validation-error], .wms-intake-error')].map(error=>error.closest('.wms-intake-foldable')).filter(Boolean));
        sections.forEach(section=>section.dispatchEvent(new CustomEvent('expand')));
    }
    scanNotice(message){const node=this.querySelector('[data-scan-status]');if(node){node.textContent=message;node.hidden=!message;}}
    async submitScan(value){
        if(this.pendingScan!==null){
            if(value!==this.pendingScan){this.blockedScan=true;this.pendingSubmit=null;this.scanNotice('Cage sebelumnya belum disimpan');}
            return;
        }
        const field=this.scanField(),wire=window.Livewire?.find(this.dataset.componentId);
        if(!field||field.disabled||!wire)return;
        this.pendingScan=value;this.scanStatus=null;this.blockedScan=false;field.value=value;
        try{await wire.scanCage(value);}
        catch{
            if(!this.active)return;
            field.value=wire.$get('data.cage_asset_kode')??'';
            this.querySelector('presentation-scan')?.reset();
            this.scanNotice('Pemeriksaan cage belum berhasil. Periksa koneksi lalu scan ulang.');this.focusCage();
        }finally{
            this.pendingScan=null;
            const form=this.pendingSubmit;this.pendingSubmit=null;
            if(this.active&&form&&!this.blockedScan&&['accepted','duplicate'].includes(this.scanStatus))form.requestSubmit();
        }
    }
    focusCage(){
        const focus=()=>{
            if(!this.active)return;
            const field=this.scanField();
            if(field&&!field.disabled&&(!field.getClientRects||field.getClientRects().length)&&!field.value)field.focus({preventScroll:true});
        };
        if(typeof requestAnimationFrame==='function')requestAnimationFrame(focus);else focus();
    }
    printLabel(url){this.printer.printLabel(url);}
    get printing(){return this.printer.printing;}
    disconnectedCallback(){this.active=false;this.pendingSubmit=null;this.abort?.abort();this.validationObserver?.disconnect();this.printer?.disconnect();}
}
if(!customElements.get('inbound-work'))customElements.define('inbound-work',InboundWork);

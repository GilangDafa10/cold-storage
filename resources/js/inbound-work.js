import { setOptionalText } from './optional-text.js';
import '../css/wms/pages/inbound-work.css';
import { createLabelPrinter } from './label-print.js';

class InboundWork extends HTMLElement {
    connectedCallback() {
        if (this.active) return;
        this.active=true; this.abort=new AbortController(); this.pendingScan=null; this.pendingSubmit=null;
        this.printer = createLabelPrinter(this, {
            eventName: 'inbound-label-requested',
            // Prepare the saved-receipt choice behind the native print dialog.
            // Closing, cancelling or failing print must not suppress this choice.
            onQueued: (summary, url) => requestAnimationFrame(() => {
                if (this.active) this.afterLabelPrint(summary, url);
            }),
            onFinish: (summary, url) => this.afterLabelPrint(summary, url),
        });
        this.addEventListener('click', event => {
            const button = event.target.closest('[data-next-choice]');
            if (button) this.chooseNextCage(button);
        }, {signal: this.abort.signal});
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
        this.addEventListener('keydown', event => this.handleWeighingEnter(event), {signal: this.abort.signal});
        this.addEventListener('submit', event => {
            if(this.pendingScan===null)return;
            event.preventDefault();event.stopImmediatePropagation();this.pendingSubmit=event.target;this.scanNotice('Memeriksa cage…');
        }, {capture:true,signal:this.abort.signal});
    }
    scanField(){return this.querySelector('[data-scanner-cage]')||this.querySelector('input[id$=".cage_asset_kode"]');}
    handleWeighingEnter(event) {
        if (event.key !== 'Enter' || event.defaultPrevented || event.isComposing
            || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        const input = event.target;
        if (event.repeat && input === this.scanField()) {
            event.preventDefault();
            return;
        }
        if (!input.hasAttribute('data-inbound-weight')) return;
        event.preventDefault();
        if (event.repeat || input.readOnly || input.disabled) return;

        const form = input.form;
        const missing = [...form.querySelectorAll('[data-inbound-weight]')].find(field => field.value === '');
        if (missing) {
            missing.focus();
            return;
        }
        form.querySelector('.wms-intake-save-button')?.click();
    }
    afterLabelPrint(summary, url) {
        if (!summary) {
            this.focusCage();
            return;
        }
        const dialog = this.querySelector('[data-next-cage-dialog]');
        const lastLabel = this.querySelector('.wms-inbound-last [data-reprint-url]');
        if (!dialog || this.lastPromptUrl === url || lastLabel?.dataset.reprintUrl !== url) return;

        for (const field of dialog.querySelectorAll('[data-next-cage]')) {
            setOptionalText(field, summary[field.dataset.nextCage]);
        }
        this.promptCageId = Number(lastLabel.dataset.cageId);
        this.lastPromptUrl = url;
        if (!dialog.open) dialog.showModal();
    }
    async chooseNextCage(button) {
        const dialog = button.closest('[data-next-cage-dialog]');
        if (!dialog?.open || dialog.inert) return;
        const choice = button.dataset.nextChoice;
        if (choice === 'close') {
            dialog.close();
            return;
        }
        const wire = window.Livewire.find(this.dataset.componentId);
        const prepared = choice === 'other'
            ? await wire.startDifferentGoods(this.promptCageId)
            : await wire.continueSameGoods(this.promptCageId);
        if (!this.active || !dialog.open) return;
        dialog.close();
        if (!prepared) return;

        if (choice === 'other') {
            const sku = this.querySelector('[id="data.product_id"]');
            sku?.closest('.wms-intake-foldable')?.dispatchEvent(new CustomEvent('expand'));
            requestAnimationFrame(() => {
                if (sku?.isConnected) window.Alpine.$data(sku).select.showDropdown();
            });
        } else {
            const field = this.scanField() ?? this.querySelector('input[id$=".gross_kg"]');
            field?.closest('.wms-intake-foldable')?.dispatchEvent(new CustomEvent('expand'));
            requestAnimationFrame(() => field?.focus());
        }
    }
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
            if(!this.active || this.querySelector('[data-next-cage-dialog]')?.open)return;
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

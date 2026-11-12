import '../css/wms/pages/inbound-work.css';
import { createLabelPrinter } from './label-print.js';

class InboundWork extends HTMLElement {
    connectedCallback() {
        if (this.active) return;
        this.active=true; this.abort=new AbortController();
        this.printer=createLabelPrinter(this, {eventName:'inbound-label-requested', onFinish:()=>this.querySelector('input[id$=".cage_asset_kode"]')?.focus({preventScroll:true})});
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
    }
    printLabel(url){this.printer.printLabel(url);}
    get printing(){return this.printer.printing;}
    disconnectedCallback(){this.active=false;this.abort?.abort();this.printer?.disconnect();}
}
if(!customElements.get('inbound-work'))customElements.define('inbound-work',InboundWork);

import './outbound-feedback.js';
import { createLabelPrinter } from './label-print.js';

class OutboundLabelPrint extends HTMLElement {
    connectedCallback() {
        if (this.printer) return;
        this.printer = createLabelPrinter(this, {eventName: 'outbound-label-requested', oncePerDocument: true});
    }
    printLabel(url) { this.printer.printLabel(url); }
    get printing() { return this.printer.printing; }
    disconnectedCallback() { this.printer?.disconnect(); this.printer = null; }
}
if (!customElements.get('outbound-label-print')) customElements.define('outbound-label-print', OutboundLabelPrint);

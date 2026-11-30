import { createLabelPrinter } from './label-print.js';

const deliveryNote = {
    title: 'Surat jalan',
    name: 'surat jalan',
    recovery: 'Cetak ulang surat jalan',
    sent: 'Surat jalan dikirim ke dialog cetak browser.',
    ready(doc) {
        const copies = doc?.querySelectorAll('img[data-delivery-note-qr]');
        return !!copies?.length && [...copies].every(qr => qr.complete && qr.naturalWidth > 0);
    },
};

class OutboundDeliveryPrint extends HTMLElement {
    connectedCallback() {
        this.printer ??= createLabelPrinter(this, {
            eventName: 'quick-delivery-note-requested',
            documentType: deliveryNote,
            oncePerDocument: true,
        });
    }

    disconnectedCallback() {
        this.printer?.disconnect();
        this.printer = null;
    }
}

if (!customElements.get('outbound-delivery-print')) customElements.define('outbound-delivery-print', OutboundDeliveryPrint);

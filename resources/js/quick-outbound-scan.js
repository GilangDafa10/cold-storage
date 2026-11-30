import { createPresentationCapture } from './presentation-scan.js';

class QuickOutboundScan extends HTMLElement {
    connectedCallback() {
        if (this.capture) return;
        const lifecycle = new AbortController();
        this.lifecycle = lifecycle;
        const input = () => this.querySelector('[data-quick-cage-input]');
        let pending = Promise.resolve();

        this.capture = createPresentationCapture(document, input, code => {
            this.capture.reset();
            input().value = '';
            if (!code) return;

            // A second physical scan can arrive while the first lookup is still rendering.
            pending = pending.then(async () => {
                if (lifecycle.signal.aborted) return;
                try {
                    await window.Livewire.find(this.dataset.componentId).scan(code);
                } catch {
                    if (!lifecycle.signal.aborted) {
                        this.querySelector('[data-quick-scan-status]').textContent =
                            'Pemeriksaan cage gagal. Periksa koneksi lalu scan ulang.';
                    }
                }
            });
        }, {
            minLength: 1,
            submitOnBlur: false,
            backgroundTarget: target => input() && !target.isContentEditable &&
                !document.querySelector('.fi-modal-open, dialog[open]'),
        });

        document.addEventListener('livewire:navigating', () => this.stop(), {signal: lifecycle.signal});
        requestAnimationFrame(() => {
            if (!lifecycle.signal.aborted) input()?.focus();
        });
    }

    stop() {
        this.lifecycle?.abort();
        this.capture?.destroy();
        this.capture = null;
    }

    disconnectedCallback() {
        this.stop();
    }
}

if (!customElements.get('quick-outbound-scan')) customElements.define('quick-outbound-scan', QuickOutboundScan);

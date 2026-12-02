import { createPresentationCapture } from './presentation-scan.js';
import './outbound-delivery-print.js';
import './outbound-label-print.js';

class QuickOutboundScan extends HTMLElement {
    connectedCallback() {
        if (this.capture) return;
        const lifecycle = new AbortController();
        this.lifecycle = lifecycle;
        const input = () => this.querySelector('[data-quick-cage-input]');
        let pending = Promise.resolve();
        let latestScan = 0;
        const setPreviewReady = ready => this.dispatchEvent(new CustomEvent('quick-preview-state', {detail: {ready}}));

        const submit = code => {
            this.capture.reset();
            input().value = '';
            if (!code) return;
            const sequence = ++latestScan;
            const isLatest = () => !lifecycle.signal.aborted && sequence === latestScan;
            setPreviewReady(false);

            // A second physical scan can arrive while the first lookup is still rendering.
            pending = pending.then(async () => {
                if (lifecycle.signal.aborted) return;
                try {
                    await this.lookup(code, lifecycle.signal);
                    // Livewire applies the server HTML in microtasks after the commit response.
                    requestAnimationFrame(() => { if (isLatest()) setPreviewReady(true); });
                } catch {
                    if (isLatest()) {
                        this.querySelector('[data-quick-scan-status]').textContent =
                            'Pemeriksaan cage gagal. Periksa koneksi lalu scan ulang.';
                    }
                }
            });
        };
        this.addEventListener('camera-scan', event => submit(event.detail.value), {signal: lifecycle.signal});
        this.capture = createPresentationCapture(document, input, submit, {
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

    async loadCameraDecoder() {
        if (!window.ZXing) {
            const {default: decoder} = await import('@zxing/library/umd/index.min.js');
            window.ZXing = decoder;
        }
    }

    async lookup(code, signal) {
        const livewire = window.Livewire;
        let unsubscribe, cancel;
        try {
            await new Promise((resolve, reject) => {
                // Livewire 3's action promise stays pending on HTTP or connection failure.
                cancel = () => reject();
                signal.addEventListener('abort', cancel, {once: true});
                unsubscribe = livewire.hook('commit', ({component, commit, fail}) => {
                    if (component.id === this.dataset.componentId && commit.calls.some(call => call.method === 'scan')) {
                        fail(cancel);
                    }
                });
                livewire.find(this.dataset.componentId).scan(code).then(resolve, reject);
            });
        } finally {
            unsubscribe?.();
            signal.removeEventListener('abort', cancel);
        }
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

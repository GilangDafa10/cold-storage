function documentPreview() {
    return {
        title: '', originalUrl: '', zoom: 'fit', loading: false, ready: false, error: '', isLabel: false,
        frame: null, controller: null, timer: null, observer: null, returnFocus: null, root: null, scrollState: null,
        init() {
            this.root = this.$el;
            this.observer = new ResizeObserver(() => { if (this.ready) this.resizeDocument(); });
            this.observer.observe(this.root.querySelector('.wms-document-stage'));
        },
        async openDocument(link) {
            this.resetDocument();
            this.returnFocus = link;
            this.scrollState = {
                x: window.scrollX, y: window.scrollY,
                tables: [...this.root.querySelectorAll('.fi-ta-content')].map(element => ({ element, left: element.scrollLeft, top: element.scrollTop })),
            };
            const url = new URL(link.href, location.href);
            if (url.origin !== location.origin) return;
            this.title = link.dataset.documentTitle;
            this.isLabel = link.hasAttribute('data-document-label');
            this.originalUrl = url.href;
            this.loading = true;
            this.$dispatch('open-modal', { id: 'document-preview' });
            url.searchParams.set('preview', '1');
            const controller = new AbortController();
            this.controller = controller;
            this.timer = setTimeout(() => controller.abort(), 20000);
            try {
                const response = await fetch(url, { signal: controller.signal, credentials: 'same-origin' });
                if (!response.ok || response.redirected || !response.headers.get('content-type')?.includes('text/html')) throw new Error('Document unavailable');
                const html = await response.text();
                if (this.controller !== controller) return;
                const frame = document.createElement('iframe');
                frame.title = this.title;
                frame.className = 'wms-document-frame';
                frame.setAttribute('sandbox', 'allow-same-origin allow-modals');
                frame.onload = async () => {
                    if (this.frame !== frame) return;
                    try {
                        const doc = frame.contentDocument;
                        doc.addEventListener('keydown', event => {
                            if (event.key === 'Escape') this.$dispatch('close-modal', { id: 'document-preview' });
                        });
                        await doc.fonts.ready;
                        await Promise.all([...doc.images].map(img => img.decode().catch(() => {})));
                        if (this.frame !== frame) return;
                        this.ready = true;
                        this.loading = false;
                        this.resizeDocument();
                    } catch { this.failDocument(); }
                };
                this.frame = frame;
                this.root.querySelector('.wms-document-frame-host').replaceChildren(frame);
                frame.srcdoc = html;
            } catch {
                if (this.controller === controller) this.failDocument();
            } finally {
                if (this.controller === controller) clearTimeout(this.timer);
            }
        },
        failDocument() {
            this.loading = false;
            this.ready = false;
            this.error = 'Preview belum dapat dibuka. Coba tutup lalu buka kembali, atau pilih Buka dokumen.';
        },
        resizeDocument() {
            if (!this.ready || !this.frame) return;
            const doc = this.frame.contentDocument;
            const width = Number(doc.querySelector('meta[name="preview-width"]')?.content) || 794;
            const scale = this.zoom === 'fit' ? Math.min(1, Math.max(0.2, (this.root.querySelector('.wms-document-stage').clientWidth - 32) / width)) : Number(this.zoom);
            doc.documentElement.style.zoom = scale;
            this.frame.style.width = `${width * scale}px`;
            this.frame.style.height = `${Math.ceil(Math.max(doc.body.scrollHeight, doc.body.offsetHeight) * scale) + 48}px`;
        },
        printDocument() {
            if (!this.ready || !this.frame) return;
            try { this.frame.contentWindow.focus(); this.frame.contentWindow.print(); }
            catch { this.error = 'Dialog cetak belum dapat dibuka. Pilih Buka dokumen untuk mencetak.'; }
        },
        resetDocument() {
            this.controller?.abort(); this.controller = null;
            clearTimeout(this.timer);
            this.frame?.remove(); this.frame = null;
            this.ready = false; this.loading = false; this.error = ''; this.zoom = 'fit';
            this.returnFocus?.focus({ preventScroll: true }); this.returnFocus = null;
            const scroll = this.scrollState;
            this.scrollState = null;
            if (scroll) setTimeout(() => {
                if (!this.root.isConnected || this.loading || this.ready) return;
                for (const { element, left, top } of scroll.tables) element.scrollTo(left, top);
                window.scrollTo(scroll.x, scroll.y);
            }, 50);
        },
        destroy() { this.resetDocument(); this.observer?.disconnect(); },
    };
}
document.addEventListener('alpine:init', () => window.Alpine.data('documentPreview', documentPreview));
if (window.Alpine) window.Alpine.data('documentPreview', documentPreview);

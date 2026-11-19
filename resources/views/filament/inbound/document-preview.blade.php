@php
    // PDF templates use a filesystem logo path; browsers need an embedded source.
    $logoPath = config('print.company.logo_path');
    if (isset($documentHtml) && $logoPath && is_file($logoPath)) {
        $logoSource = 'data:'.mime_content_type($logoPath).';base64,'.base64_encode(file_get_contents($logoPath));
        $documentHtml = str_replace(e($logoPath), $logoSource, $documentHtml);
    }
@endphp
<div class="wms-inbound-document-preview" x-data="{
    downloading: false,
    downloadError: '',
    async downloadLabel(button) {
        if (this.downloading) return;
        this.downloading = true;
        this.downloadError = '';
        const icon = button.querySelector('.fi-btn-icon');
        const spinner = this.$refs.downloadSpinner.content.firstElementChild.cloneNode(true);
        icon.replaceWith(spinner);
        button.classList.add('wms-label-downloading');
        button.setAttribute('aria-busy', 'true');
        button.setAttribute('aria-disabled', 'true');
        try {
            const response = await fetch(button.href, { credentials: 'same-origin' });
            if (! response.ok || ! response.headers.get('content-type')?.includes('application/pdf')) throw new Error('PDF tidak tersedia');
            const blob = await response.blob();
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = response.headers.get('content-disposition')?.match(/filename=&quot;?([^&quot;;]+)&quot;?/i)?.[1] || 'label.pdf';
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 60000);
        } catch {
            this.downloadError = 'Label belum dapat diunduh. Silakan coba lagi.';
        } finally {
            spinner.replaceWith(icon);
            button.classList.remove('wms-label-downloading');
            button.removeAttribute('aria-busy');
            button.removeAttribute('aria-disabled');
            this.downloading = false;
        }
    },
    fitLabel() {
        if (! @js($fitToWidth ?? false)) return;
        const frame = this.$refs.documentFrame;
        const doc = frame.contentDocument;
        if (! doc?.body) return;
        const width = Number(doc.querySelector('meta[name=preview-width]')?.content) || doc.body.offsetWidth;
        if (! doc.getElementById('label-preview-scrollbars')) {
            const style = doc.createElement('style');
            style.id = 'label-preview-scrollbars';
            style.textContent = 'html,body { scrollbar-width:none; } html::-webkit-scrollbar,body::-webkit-scrollbar { display:none; width:0; height:0; }';
            doc.head.appendChild(style);
        }
        doc.documentElement.style.zoom = Math.min(1, frame.clientWidth / width);
    }
}" x-on:resize.window.debounce.100ms="fitLabel()">
    <template x-ref="downloadSpinner"><x-filament::loading-indicator class="fi-btn-icon h-4 w-4" /></template>
    <p x-cloak x-show="downloadError" x-text="downloadError" role="alert" class="wms-inbound-document-warning"></p>
    @if ($identityWarning ?? false)
        <div class="wms-inbound-document-warning" role="status">
            {{ \App\Filament\Support\CompanyIdentityWarning::modalHeading() }}
            <p>{{ \App\Filament\Support\CompanyIdentityWarning::modalDescription() }}</p>
        </div>
    @endif
    @unless ($footerControls ?? false)
    <div class="wms-inbound-document-actions">
        <x-filament::button color="gray" tag="a" :href="$documentUrl" :spa-mode="false" download icon="heroicon-o-arrow-down-tray">
            Unduh PDF
        </x-filament::button>
        <x-filament::button icon="heroicon-o-printer" x-on:click="$refs.documentFrame.contentWindow.focus(); $refs.documentFrame.contentWindow.print()">
            Cetak
        </x-filament::button>
    </div>
    @endunless
    <iframe
        x-ref="documentFrame"
        class="wms-inbound-document-frame"
        title="{{ $documentTitle }}"
        x-on:load="fitLabel()"
        @isset($documentSrc)
            src="{{ $documentSrc }}"
        @else
            srcdoc="{{ $documentHtml }}"
        @endisset
    ></iframe>
</div>

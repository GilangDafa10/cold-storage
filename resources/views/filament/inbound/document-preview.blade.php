@php
    // PDF templates use a filesystem logo path; browsers need an embedded source.
    $logoPath = config('print.company.logo_path');
    if ($logoPath && is_file($logoPath)) {
        $logoSource = 'data:'.mime_content_type($logoPath).';base64,'.base64_encode(file_get_contents($logoPath));
        $documentHtml = str_replace(e($logoPath), $logoSource, $documentHtml);
    }
@endphp
<div class="wms-inbound-document-preview" x-data>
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
        srcdoc="{{ $documentHtml }}"
    ></iframe>
</div>

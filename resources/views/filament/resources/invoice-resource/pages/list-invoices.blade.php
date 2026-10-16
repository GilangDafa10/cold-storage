<x-filament-panels::page
    @class([
        'fi-resource-list-records-page',
        'fi-resource-'.str_replace('/', '-', $this->getResource()::getSlug()),
    ])
>
    <div class="wms-invoice-stack">
        <x-invoicing-tabs active="invoice" />
        @php($summary = $this->statusSummary)
        <div>
            <dl class="wms-invoice-stats" aria-label="Jumlah seluruh invoice sesuai filter dan pencarian">
                <div class="wms-invoice-stat"><dt>Invoice sesuai pilihan</dt><dd>{{ $summary['total'] }}</dd></div>
                <div class="wms-invoice-stat"><dt>Draft</dt><dd>{{ $summary['draft'] }}</dd></div>
                <div class="wms-invoice-stat"><dt>Terbit</dt><dd>{{ $summary['terbit'] }}</dd></div>
                <div class="wms-invoice-stat"><dt>Lunas</dt><dd>{{ $summary['lunas'] }}</dd></div>
            </dl>
            <p class="wms-invoice-note">Ringkasan mengikuti filter dan pencarian, mencakup seluruh hasil pada semua halaman tabel.</p>
        </div>
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE, scopes: $this->getRenderHookScopes()) }}
        @if ($preview)
            <section class="wms-workspace-panel wms-invoice-stack" data-testid="pratinjau-tagihan">
                <div class="wms-invoice-heading">
                    <div><p class="wms-invoice-eyebrow">Perkiraan, belum disimpan</p><h2 class="wms-invoice-title">Pratinjau Tagihan — {{ $preview['bulan'] }}</h2><p class="wms-invoice-note">{{ $preview['customer'] }}</p></div>
                    <x-filament::button wire:click="tutupPratinjau" color="gray" outlined>Tutup</x-filament::button>
                </div>
                <p class="wms-invoice-note">Perkiraan ini mencakup baris baru yang belum ditagihkan; total invoice yang sudah ada dapat berbeda.</p>
                @if ($preview['blocked'])
                    <div class="wms-invoice-notice" role="status"><x-heroicon-o-exclamation-triangle /><p>{{ $preview['blocked'] }}</p></div>
                @endif
                @foreach ($preview['warnings'] as $warning)
                    <div class="wms-invoice-notice" role="status"><x-heroicon-o-exclamation-triangle /><p>{{ $warning }}</p></div>
                @endforeach
                @if (count($preview['lines']) === 0)
                    <div class="wms-invoice-empty"><x-heroicon-o-document-text /><p class="wms-invoice-title">Tidak ada tagihan untuk bulan ini.</p><p class="wms-invoice-note">Periksa pilihan bulan, tarif pelanggan, dan peringatan yang ditampilkan.</p></div>
                @else
                    @include('filament.partials.invoice-preview-lines', ['lines' => $preview['lines']])
                @endif
                <dl class="wms-invoice-totals">
                    <div><dt>Subtotal</dt><dd>Rp {{ number_format($preview['subtotal'], 0, ',', '.') }}</dd></div>
                    <div><dt>DPP Nilai Lain</dt><dd>Rp {{ number_format($preview['dpp'], 0, ',', '.') }}</dd></div>
                    <div><dt>PPN</dt><dd>Rp {{ number_format($preview['ppn'], 0, ',', '.') }}</dd></div>
                    <div><dt>Total (perkiraan)</dt><dd>Rp {{ number_format($preview['total'], 0, ',', '.') }}</dd></div>
                </dl>
            </section>
        @endif
        <x-filament-panels::resources.tabs />

        {{ $this->table }}
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</x-filament-panels::page>

<x-filament-panels::page
    @class([
        'fi-resource-list-records-page',
        'fi-resource-' . str_replace('/', '-', $this->getResource()::getSlug()),
    ])
>
    <div class="flex flex-col gap-y-6">
        <x-filament-panels::resources.tabs />

        @include('filament.partials.master-data-navigation')

        @php
            $guidance = [
        \App\Filament\Resources\CustomerResource::class => 'Aturan pelanggan menjadi acuan produk yang tidak memiliki override sendiri. Tarif layanan dikelola melalui Master Tarif.',
        \App\Filament\Resources\ProductResource::class => 'Setiap produk dimiliki satu pelanggan. Aturan pengambilan produk dapat mengikuti pelanggan atau menggunakan override.',
        \App\Filament\Resources\LocationResource::class => 'Kode lokasi baru dibentuk dari kamar dan level. Kapasitas kosong berarti tidak dibatasi; lokasi yang diblokir tidak dipakai untuk putaway.',
        \App\Filament\Resources\CageAssetResource::class => 'Kode dan barcode dibuat sekali lalu dipakai ulang. Hanya aset berkondisi Baik dan tersedia yang dapat dipakai untuk inbound baru.',
        \App\Filament\Resources\PalletTypeResource::class => 'Berat tare digunakan saat penimbangan. Kode huruf menjadi awalan identitas Cage Asset yang dibuat dari jenis palet ini.',
        \App\Filament\Resources\PricingTypeResource::class => 'Jenis tarif menentukan cara menghitung layanan. Nominal tarif per pelanggan dan produk diatur melalui Master Tarif.',
        \App\Filament\Resources\RateCardResource::class => 'Tarif tanpa produk berlaku untuk seluruh produk pelanggan. Tarif khusus produk menjadi acuan bagi produk tersebut.',
        \App\Filament\Resources\UserResource::class => 'Peran menentukan halaman dan tindakan yang dapat diakses. Kosongkan password saat mengedit untuk mempertahankan password yang ada.',
            ][$this->getResource()];
        @endphp
        <section class="wms-master-overview" aria-label="Ringkasan master data">
            <div class="wms-master-count">
                <span>Hasil daftar</span>
                <strong data-testid="master-result-count">{{ number_format($this->getAllTableRecordsCount(), 0, ',', '.') }}</strong>
                <p>Seluruh hasil pencarian dan filter, termasuk halaman lainnya.</p>
            </div>
            <div class="wms-master-context">
                <h2>Tentang {{ strtolower($this->getResource()::getPluralModelLabel()) }}</h2>
                <p>{{ $guidance }}</p>
            </div>
        </section>


        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE, scopes: $this->getRenderHookScopes()) }}

        {{ $this->table }}

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</x-filament-panels::page>

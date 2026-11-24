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
        \App\Filament\Resources\LocationResource::class => 'Kode lokasi lantai memakai format seperti 5-B17, dan kode posisi rak seperti 3-A05-2. Kapasitas petak lantai mengikuti Tinggi tumpukan maksimal di Pengaturan. Lokasi yang diblokir tidak dipakai untuk peletakan.',
        \App\Filament\Resources\CageAssetResource::class => 'Kode dan barcode dibuat sekali lalu dipakai ulang. Hanya aset berkondisi Baik dan tersedia yang dapat dipakai untuk inbound baru.',
        \App\Filament\Resources\PalletTypeResource::class => 'Berat tare digunakan saat penimbangan. Kode huruf menjadi awalan identitas Cage Asset yang dibuat dari jenis palet ini.',
        \App\Filament\Resources\PricingTypeResource::class => 'Jenis tarif menentukan cara menghitung layanan. Nominal tarif per pelanggan dan produk diatur melalui Master Tarif.',
        \App\Filament\Resources\RateCardResource::class => 'Tarif tanpa produk berlaku untuk seluruh produk pelanggan. Tarif khusus produk menjadi acuan bagi produk tersebut.',
        \App\Filament\Resources\UserResource::class => 'Peran menentukan halaman dan tindakan yang dapat diakses. Kosongkan password saat mengedit untuk mempertahankan password yang ada.',
            ][$this->getResource()];
        @endphp
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE, scopes: $this->getRenderHookScopes()) }}

        {{ $this->table }}

        <p class="wms-master-note">{{ $guidance }}</p>

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</x-filament-panels::page>

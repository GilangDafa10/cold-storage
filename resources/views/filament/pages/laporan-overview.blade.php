<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Kartu angka (2026-09-03, "halaman lain dibuat eye catching
             juga"): warna SEBELUMNYA Tailwind mentah (blue/amber/green/
             purple) -- purple KHUSUSNYA bukan bagian dari palet resmi
             app sama sekali. Dipetakan ke warna semantik yang sudah
             dipakai konsisten di tempat lain (persis
             App\Filament\Widgets\OperationalOverviewWidget -- Inbound=
             primary, Outbound=success, dst), bukan warna baru yang
             dikarang. Lihat resources/views/components/wms-mini-stat-card.blade.php. --}}
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <x-wms-mini-stat-card
                icon="heroicon-o-cube"
                label="Total Cage Tersimpan"
                :value="$this->cageTersimpan"
                color="primary"
            />
            <x-wms-mini-stat-card
                icon="heroicon-o-chart-pie"
                label="Okupansi"
                :value="$this->occupancyPercentage.'%'"
                color="primary"
            />
            <x-wms-mini-stat-card
                icon="heroicon-o-exclamation-triangle"
                label="Stock Mendekati Expiry"
                :value="$this->nearExpiry"
                color="warning"
            />
            <x-wms-mini-stat-card
                icon="heroicon-o-arrow-down-tray"
                label="Inbound Bulan Ini"
                :value="$this->inboundThisMonth"
                color="primary"
            />
            <x-wms-mini-stat-card
                icon="heroicon-o-arrow-up-tray"
                label="Outbound Bulan Ini"
                :value="$this->outboundThisMonth"
                color="success"
            />
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/stock-by-location-report'"
                icon="heroicon-o-map-pin"
                label="Stock by Location"
            />
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/aging-stock-report'"
                icon="heroicon-o-clock"
                label="Aging Stock"
            />
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/occupancy-report'"
                icon="heroicon-o-chart-pie"
                label="Okupansi"
            />
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/inbound-report'"
                icon="heroicon-o-arrow-down-tray"
                label="Laporan Inbound"
            />
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/outbound-report'"
                icon="heroicon-o-arrow-up-tray"
                label="Laporan Outbound"
            />
            <x-wms-quick-link-card
                :href="\filament()->getUrl().'/movement-log'"
                icon="heroicon-o-arrows-right-left"
                label="Movement Log"
            />
        </div>
    </div>
</x-filament-panels::page>

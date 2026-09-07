<x-filament-panels::page>
    <x-laporan-tabs active="inbound" />

    {{-- Bug ditemukan & diperbaiki (2026-09-02, sweep menyeluruh): ikon &
         judul "DRAFT" di bawah SEBELUMNYA tidak berwarna amber sama
         sekali -- text-warning-500/600 tidak ada di compiled CSS Filament
         (lihat catatan panjang di AdminPanelProvider::renderHook()).
         Diganti inline style. --}}
    <x-filament::section>
        <div class="flex items-start gap-3">
            <x-heroicon-o-exclamation-triangle class="h-6 w-6 shrink-0" style="color: rgb(var(--warning-500));" />
            <div class="text-sm">
                <p class="font-semibold" style="color: rgb(var(--warning-600));">DRAFT — belum dikonfirmasi ke pemilik proyek</p>
                <p class="text-gray-600">
                    prd.md cuma menyebut "Per periode / per order" untuk laporan ini tanpa daftar kolom pasti (beda dengan Stock by Location).
                    Satu baris di bawah = satu Inbound Order. Kalau bentuk yang dimaksud beda, laporan ini perlu direvisi.
                </p>
            </div>
        </div>
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>

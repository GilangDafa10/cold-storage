<x-filament-panels::page>
    <x-filament::section>
        <div class="flex items-start gap-3">
            <x-heroicon-o-exclamation-triangle class="h-6 w-6 shrink-0 text-warning-500" />
            <div class="text-sm">
                <p class="font-semibold text-warning-600 dark:text-warning-400">DRAFT — belum dikonfirmasi ke pemilik proyek</p>
                <p class="text-gray-600 dark:text-gray-400">
                    prd.md cuma menyebut "Per periode / per order" untuk laporan ini tanpa daftar kolom pasti (beda dengan Stock by Location).
                    Satu baris di bawah = satu Inbound Order. Kalau bentuk yang dimaksud beda, laporan ini perlu direvisi.
                </p>
            </div>
        </div>
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>

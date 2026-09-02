<x-filament-widgets::widget class="wms-animate-in">
    <x-filament::section
        heading="Perlu Perhatian"
        description="Cage bermasalah, mendekati expiry, dan invoice terlama belum lunas."
        icon="heroicon-o-exclamation-triangle"
        icon-color="warning"
    >
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div>
                <p class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                    Cage Hold / Damaged ({{ $holdDamagedCages->count() }})
                </p>
                @forelse ($holdDamagedCages as $cage)
                    <div class="flex items-center justify-between border-b border-gray-100 py-1.5 text-sm dark:border-gray-800">
                        <span>
                            <span class="font-mono">{{ $cage->cage_id }}</span>
                            — {{ $cage->customer->nama }}
                        </span>
                        <span class="text-danger-600 dark:text-danger-400">{{ $cage->stock_status }}</span>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada.</p>
                @endforelse
            </div>

            <div>
                <p class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                    Mendekati Expiry ({{ $nearExpiryCages->count() }})
                </p>
                @forelse ($nearExpiryCages as $cage)
                    <div class="flex items-center justify-between border-b border-gray-100 py-1.5 text-sm dark:border-gray-800">
                        <span>
                            <span class="font-mono">{{ $cage->cage_id }}</span>
                            — {{ $cage->customer->nama }}
                        </span>
                        <span class="text-warning-600 dark:text-warning-400">{{ $cage->expiry_date->format('d/m/Y') }}</span>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada.</p>
                @endforelse
            </div>

            <div>
                <p class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                    Invoice Belum Lunas Terlama ({{ $oldestUnpaidInvoices->count() }})
                </p>
                @forelse ($oldestUnpaidInvoices as $invoice)
                    <div class="flex items-center justify-between border-b border-gray-100 py-1.5 text-sm dark:border-gray-800">
                        <span>{{ $invoice->no }} — {{ $invoice->customer->nama }}</span>
                        <span>Rp {{ number_format($invoice->total, 0, ',', '.') }}</span>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada.</p>
                @endforelse
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

<x-filament-widgets::widget class="wms-animate-in">
    <x-filament::section
        heading="Perlu Perhatian"
        description="Cage bermasalah, mendekati expiry, dan invoice terlama belum lunas."
        icon="heroicon-o-exclamation-triangle"
        icon-color="warning"
    >
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div>
                <p class="mb-2 text-sm font-medium text-gray-700">
                    Cage Hold / Damaged ({{ $holdDamagedCages->count() }})
                </p>
                @forelse ($holdDamagedCages as $cage)
                    <div class="flex items-center justify-between border-b border-gray-100 py-1.5 text-sm">
                        <span>
                            <span class="font-mono">{{ $cage->cage_id }}</span>
                            — {{ $cage->customer->nama }}
                        </span>
                        <span class="text-danger-600">{{ $cage->stock_status }}</span>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">Tidak ada.</p>
                @endforelse
            </div>

            <div>
                <p class="mb-2 text-sm font-medium text-gray-700">
                    Mendekati Expiry ({{ $nearExpiryCages->count() }})
                </p>
                @forelse ($nearExpiryCages as $cage)
                    <div class="flex items-center justify-between border-b border-gray-100 py-1.5 text-sm">
                        <span>
                            <span class="font-mono">{{ $cage->cage_id }}</span>
                            — {{ $cage->customer->nama }}
                        </span>
                        <span style="color: rgb(var(--warning-600));">{{ $cage->expiry_date->format('d/m/Y') }}</span>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">Tidak ada.</p>
                @endforelse
            </div>

            <div>
                <p class="mb-2 text-sm font-medium text-gray-700">
                    Invoice Belum Lunas Terlama ({{ $oldestUnpaidInvoices->count() }})
                </p>
                @forelse ($oldestUnpaidInvoices as $invoice)
                    <div class="flex items-center justify-between border-b border-gray-100 py-1.5 text-sm">
                        <span>{{ $invoice->no }} — {{ $invoice->customer->nama }}</span>
                        <span>Rp {{ number_format($invoice->total, 0, ',', '.') }}</span>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">Tidak ada.</p>
                @endforelse
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

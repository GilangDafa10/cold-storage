<x-filament-widgets::widget class="wms-animate-in">
    <x-filament::section
        heading="Perlu Perhatian"
        description="Stok bermasalah, sudah atau mendekati kedaluwarsa, dan invoice belum lunas."
        icon="heroicon-o-exclamation-triangle"
        icon-color="warning"
    >
        {{-- Audit sistematis (2026-09-08): mb-3 (3 label seksi di bawah) TIDAK ADA di compiled CSS -- diganti mb-4. --}}
        <div class="wms-attention-grid">
            <div>
                <p class="mb-4 flex items-center gap-2 text-sm font-semibold text-gray-700">
                    <x-filament::icon icon="heroicon-o-exclamation-circle" class="h-4 w-4" style="color: rgb(var(--danger-700));" />
                    Stok Sudah Expired
                </p>
                @forelse ($expiredCages as $cage)
                    <a href="{{ \App\Filament\Resources\CageResource::getUrl('view', ['record' => $cage]) }}" class="flex items-center justify-between gap-3 rounded-md px-2 text-sm hover:bg-gray-50" style="min-height: 44px;">
                        <span><span class="font-mono wms-operational-code">{{ $cage->cage_id }}</span><br><span class="text-gray-600">{{ $cage->product->kode }} · {{ $cage->jumlah_dus_sisa }} dus</span></span>
                        <span style="color: rgb(var(--danger-700)); white-space: nowrap;">{{ $cage->expiry_date->format('d/m/Y') }}</span>
                    </a>
                @empty
                    <p class="text-sm text-gray-600">Tidak ada stok yang sudah expired.</p>
                @endforelse
                @if ($expiredCages->count() === 5)
                    <p class="text-sm text-gray-600" style="margin-top: 0.5rem;">Menampilkan 5 cage dengan kedaluwarsa terlama.</p>
                @endif
            </div>
            <div>
                <p class="mb-4 flex items-center gap-2 text-sm font-semibold text-gray-700">
                    <x-filament::icon icon="heroicon-o-shield-exclamation" class="h-4 w-4" style="color: rgb(var(--danger-500));" />
                    Cage Hold / Damaged ({{ $holdDamagedCages->count() }})
                </p>
                @forelse ($holdDamagedCages as $cage)
                    <a
                        href="{{ \App\Filament\Resources\CageResource::getUrl('view', ['record' => $cage]) }}"
                        class="-mx-2 flex items-center justify-between gap-3 rounded-md px-2 py-1.5 text-sm hover:bg-gray-50"
                    >
                        <span class="truncate">
                            <span class="font-mono">{{ $cage->cage_id }}</span>
                            — {{ $cage->customer->nama }}
                        </span>
                        <span class="shrink-0 text-danger-600">{{ $cage->stock_status }}</span>
                    </a>
                @empty
                    <div class="flex flex-col items-center gap-1 py-4 text-center">
                        <x-filament::icon icon="heroicon-o-check-circle" class="h-6 w-6" style="color: rgb(var(--success-500));" />
                        <p class="text-sm text-gray-500">Semua cage aman.</p>
                    </div>
                @endforelse
            </div>

            <div>
                <p class="mb-4 flex items-center gap-2 text-sm font-semibold text-gray-700">
                    <x-filament::icon icon="heroicon-o-clock" class="h-4 w-4" style="color: rgb(var(--warning-500));" />
                    Mendekati Expiry ({{ $nearExpiryCages->count() }})
                </p>
                @forelse ($nearExpiryCages as $cage)
                    <a
                        href="{{ \App\Filament\Resources\CageResource::getUrl('view', ['record' => $cage]) }}"
                        class="-mx-2 flex items-center justify-between gap-3 rounded-md px-2 py-1.5 text-sm hover:bg-gray-50"
                    >
                        <span class="truncate">
                            <span class="font-mono">{{ $cage->cage_id }}</span>
                            — {{ $cage->customer->nama }}
                        </span>
                        <span class="shrink-0" style="color: rgb(var(--warning-600));">{{ $cage->expiry_date->format('d/m/Y') }}</span>
                    </a>
                @empty
                    <div class="flex flex-col items-center gap-1 py-4 text-center">
                        <x-filament::icon icon="heroicon-o-check-circle" class="h-6 w-6" style="color: rgb(var(--success-500));" />
                        <p class="text-sm text-gray-500">Tidak ada yang mendekati expiry.</p>
                    </div>
                @endforelse
            </div>

            <div>
                <p class="mb-4 flex items-center gap-2 text-sm font-semibold text-gray-700">
                    <x-filament::icon icon="heroicon-o-banknotes" class="h-4 w-4" style="color: rgb(var(--gray-400));" />
                    Invoice Belum Lunas Terlama ({{ $oldestUnpaidInvoices->count() }})
                </p>
                @forelse ($oldestUnpaidInvoices as $invoice)
                    <a
                        href="{{ \App\Filament\Resources\InvoiceResource::getUrl('edit', ['record' => $invoice]) }}"
                        class="-mx-2 flex items-center justify-between gap-3 rounded-md px-2 py-1.5 text-sm hover:bg-gray-50"
                    >
                        <span class="truncate">{{ $invoice->no }} — {{ $invoice->customer->nama }}</span>
                        <span class="shrink-0">Rp {{ number_format($invoice->total, 0, ',', '.') }}</span>
                    </a>
                @empty
                    <div class="flex flex-col items-center gap-1 py-4 text-center">
                        <x-filament::icon icon="heroicon-o-check-circle" class="h-6 w-6" style="color: rgb(var(--success-500));" />
                        <p class="text-sm text-gray-500">Tidak ada piutang menunggak.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

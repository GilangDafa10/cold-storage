<outbound-label-print class="grid gap-4" data-component-id="{{ $this->getId() }}" data-testid="outbound-process-drawer">
    @if($order = $this->currentOrder)
        <x-filament::section heading="Ringkasan order">
            <dl class="wms-manual-detail-fields grid grid-cols-2 gap-4">
                <div><dt>Pelanggan</dt><dd><x-table-value :value="$order->customer?->nama" /></dd></div>
                <div><dt>Status</dt><dd><x-filament::badge :color="$order->status === 'selesai' ? 'success' : ($order->status === 'proses' ? 'warning' : 'gray')">{{ ucfirst($order->status) }}</x-filament::badge></dd></div>
                <div><dt>Tujuan</dt><dd><x-table-value :value="$order->tujuan" /></dd></div>
                <div><dt>Kendaraan</dt><dd>{{ $order->no_kendaraan ?: 'Belum diisi' }}</dd></div>
            </dl>
            <p class="mt-3 text-sm text-gray-500">Perubahan pada Edit order berlaku setelah disimpan.</p>
        </x-filament::section>
        @if($lastLabel)
            <x-filament::section heading="Label sisa cage">
                <p>{{ $lastLabel['code'] }} · {{ $lastLabel['receipt_number'] }}</p>
                <div class="flex flex-wrap gap-3">
                    <x-filament::button type="button" color="gray" size="sm" data-reprint-url="{{ $lastLabel['url'] }}">Cetak ulang label</x-filament::button>
                    <x-filament::button tag="a" color="gray" size="sm" :href="$lastLabel['pdf_url']" target="_blank">Unduh label</x-filament::button>
                </div>
            </x-filament::section>
        @endif
        <p data-print-status role="status" wire:ignore hidden></p>
        @include('filament.outbound.dispatch-tasks', ['inDrawer' => true])
        @if(! $order->isQuickLoadOpen())
            <x-filament::button tag="a" color="gray" :href="route('outbound-orders.delivery-note', $order)" target="_blank" rel="noopener noreferrer" icon="heroicon-o-document-text">
                {{ $order->picks->whereNotNull('gateout_at')->isEmpty() ? 'Pratinjau Surat Jalan' : 'Cetak Surat Jalan' }}
            </x-filament::button>
        @endif
    @else
        <p>Order sudah tidak tersedia. Tutup drawer dan perbarui daftar transaksi.</p>
    @endif
    <div wire:ignore data-label-frame></div>
</outbound-label-print>

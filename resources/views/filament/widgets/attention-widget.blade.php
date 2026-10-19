<x-filament-widgets::widget class="wms-animate-in wms-attention-kanban">
    <x-filament::section
        heading="Perlu Perhatian"
        description="Pantau stok bermasalah, kedaluwarsa, dan invoice belum lunas."
    >
        @include('filament.partials.pending-gate-outs', ['pending'=>$pendingGateOuts, 'invoiceReviews'=>$invoiceExitReviews])
        @php
            $columns = [
                ['key' => 'expired', 'title' => 'Stok Expired', 'icon' => 'heroicon-o-exclamation-circle', 'tone' => 'danger', 'items' => $expiredCages, 'empty' => 'Tidak ada stok yang sudah expired.', 'hint' => 'Stok aktif yang masih bersaldo', 'url' => \App\Filament\Resources\CageResource::getUrl(), 'link' => 'Buka daftar cage'],
                ['key' => 'hold', 'title' => 'Cage Hold / Damaged', 'icon' => 'heroicon-o-shield-exclamation', 'tone' => 'warning', 'items' => $holdDamagedCages, 'empty' => 'Semua cage aman.', 'hint' => 'Tidak ada cage Hold atau Damaged', 'url' => \App\Filament\Resources\CageResource::getUrl(), 'link' => 'Buka daftar cage'],
                ['key' => 'near', 'title' => 'Mendekati Expiry', 'icon' => 'heroicon-o-clock', 'tone' => 'warning', 'items' => $nearExpiryCages, 'empty' => 'Tidak ada yang mendekati expiry.', 'hint' => 'Dalam 7 hari ke depan', 'url' => \App\Filament\Resources\CageResource::getUrl(), 'link' => 'Buka daftar cage'],
                ['key' => 'invoice', 'title' => 'Invoice Belum Lunas', 'icon' => 'heroicon-o-document-text', 'tone' => 'brand', 'items' => $oldestUnpaidInvoices, 'empty' => 'Tidak ada piutang menunggak.', 'hint' => 'Tidak ada invoice terbit yang belum lunas', 'url' => \App\Filament\Resources\InvoiceResource::getUrl(), 'link' => 'Buka daftar invoice'],
            ];
        @endphp
        <div class="wms-attention-grid wms-kanban-board" role="region" aria-label="Papan Perlu Perhatian" tabindex="0">
            @foreach ($columns as $column)
                <section class="wms-kanban-column" data-category="{{ $column['key'] }}" aria-labelledby="attention-{{ $column['key'] }}-heading">
                    <header class="wms-kanban-heading">
                        <x-filament::icon :icon="$column['icon']" class="wms-kanban-column-icon" data-tone="{{ $column['tone'] }}" />
                        <h3 id="attention-{{ $column['key'] }}-heading">{{ $column['title'] }}</h3>
                        <span class="wms-kanban-count" aria-label="{{ $column['items']->count() }} kartu ditampilkan">{{ $column['items']->count() }}</span>
                    </header>
                    <div class="wms-kanban-cards">
                        @forelse ($column['items'] as $item)
                            @php
                                $isInvoice = $column['key'] === 'invoice';
                                $status = $isInvoice ? 'Belum lunas' : match ($column['key']) {
                                    'expired' => 'Expired',
                                    'near' => 'Segera expiry',
                                    default => $item->stock_status,
                                };
                                $tone = in_array($status, ['Expired', 'Damaged']) ? 'danger' : 'warning';
                                $detailUrl = $isInvoice
                                    ? \App\Filament\Resources\InvoiceResource::getUrl('edit', ['record' => $item])
                                    : \App\Filament\Resources\CageResource::getUrl('view', ['record' => $item]);
                                $date = $isInvoice ? ($item->jatuh_tempo ?? $item->periode_akhir) : ($column['key'] === 'hold' ? $item->tgl_masuk : $item->expiry_date);
                            @endphp
                            <a href="{{ $detailUrl }}" class="wms-kanban-card" aria-label="Lihat detail {{ $isInvoice ? $item->no : $item->cage_id }}">
                                <div class="wms-kanban-card-top">
                                    <span class="wms-kanban-code">{{ $isInvoice ? $item->no : $item->cage_id }}</span>
                                    <span class="wms-kanban-badge" data-tone="{{ $tone }}">{{ $status }}</span>
                                </div>
                                @unless ($isInvoice)
                                    <p class="wms-kanban-product">{{ $item->product?->kode ?? '—' }} · {{ $item->jumlah_dus_sisa }} dus</p>
                                @endunless
                                <p class="wms-kanban-customer">{{ $item->customer?->nama ?? '—' }}</p>
                                @if ($isInvoice)
                                    <p class="wms-kanban-amount">Rp {{ number_format($item->total, 0, ',', '.') }}</p>
                                @endif
                                <div class="wms-kanban-card-footer">
                                    <span><x-filament::icon icon="heroicon-o-calendar-days" />{{ $isInvoice ? ($item->jatuh_tempo ? 'Tempo' : 'Periode akhir') : ($column['key'] === 'hold' ? 'Masuk' : 'Expiry') }} · {{ $date?->format('d/m/Y') ?? '—' }}</span>
                                    <x-filament::icon icon="heroicon-o-arrow-right" class="wms-kanban-arrow" />
                                </div>
                            </a>
                        @empty
                            <div class="wms-kanban-empty">
                                <x-filament::icon icon="heroicon-o-check-circle" />
                                <p>{{ $column['empty'] }}</p>
                                <span>{{ $column['hint'] }}</span>
                            </div>
                        @endforelse
                    </div>
                    <a href="{{ $column['url'] }}" class="wms-kanban-more">{{ $column['link'] }} <x-filament::icon icon="heroicon-o-arrow-right" /></a>
                </section>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

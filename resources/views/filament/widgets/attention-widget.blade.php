<x-filament-widgets::widget class="wms-animate-in wms-attention-kanban" wire:poll.60s="refreshSnapshot">
    @php
        $incompleteSku = $this->incompleteSkuSummary;
    @endphp
    @if($incompleteSku['total'])
        <section class="wms-forklift-attention" aria-label="SKU perlu dilengkapi">
            <header><h2>{{ $incompleteSku['total'] }} cage belum diketahui SKU-nya</h2></header>
            <p>Lengkapi SKU dalam 24 jam sejak penerimaan agar cage dapat dialokasikan ke outbound.</p>
            @if($incompleteSku['overdue'])
                <p><strong>{{ $incompleteSku['overdue'] }} cage lewat 24 jam.</strong></p>
            @endif
            <ul>@foreach($incompleteSku['cages'] as $unknownCage)
                <li><a href="{{ \App\Filament\Pages\InboundWork::getUrl(['cage' => $unknownCage->id]) }}" wire:navigate>{{ $unknownCage->cage_id }} · {{ $unknownCage->customer?->nama }}
                    @include('filament.partials.sku-completion-age', ['cage' => $unknownCage])
                    → Lengkapi SKU</a></li>
            @endforeach</ul>
        </section>
    @endif
    @include('filament.partials.pending-gate-outs', ['pending'=>collect(), 'invoiceReviews'=>$invoiceExitReviews])
    @php
        $forklift = $this->forkliftAttention;
    @endphp
    <section class="wms-forklift-attention" aria-label="Ringkasan tugas Forklift">
        <header>
            <div><h2>Tugas Forklift</h2><p>Belum selesai · seluruh tanggal</p></div>
            <div class="wms-forklift-counts">
                <span><strong>{{ $forklift['total'] }}</strong> Belum selesai</span>
                <span class="is-issue"><strong>{{ $forklift['issues'] }}</strong> Terkendala</span>
                <span><strong>{{ $forklift['claimed'] }}</strong> Dikunci operator</span>
                <x-filament::dropdown placement="bottom-end">
                    <x-slot name="trigger">
                        <x-filament::icon-button icon="heroicon-o-arrow-up-right" color="primary"
                            label="Lihat seluruh tugas Forklift" tooltip="Lihat seluruh tugas Forklift" />
                    </x-slot>
                    <x-filament::dropdown.list>
                        <x-filament::dropdown.list.item tag="a" :href="\App\Filament\Pages\ScanPutaway::getUrl()" wire:navigate>
                            Peletakan & pengembalian
                        </x-filament::dropdown.list.item>
                        <x-filament::dropdown.list.item tag="a" :href="\App\Filament\Resources\OutboundOrderResource::getUrl('index', ['activeTab' => 'proses'])" wire:navigate>
                            Pengambilan & pemuatan
                        </x-filament::dropdown.list.item>
                    </x-filament::dropdown.list>
                </x-filament::dropdown>
            </div>
        </header>
        @if($forklift['total'])
            <ul>
                @foreach($forklift['tasks'] as $task)
                    <li wire:key="forklift-attention-{{ $task['key'] }}"><a href="{{ $task['url'] }}" wire:navigate>
                        <div class="wms-forklift-task-title"><strong>{{ $task['order_no'] }} · {{ $task['code'] }}</strong><span class="{{ $task['has_open_issue'] ? 'is-issue' : '' }}">{{ $task['has_open_issue'] ? 'Kendala' : ($task['claimed'] ? 'Dikunci' : 'Belum diambil') }}</span></div>
                        <p>{{ $task['type'] }} · {{ $task['customer'] ?? 'Customer tidak tersedia' }} · {{ $task['sku'] ?? '—' }}</p>
                        @if($task['has_open_issue'])<p>{{ $task['issue'] }}</p>@endif
                        @if($task['claimed'])
                            <p>{{ $task['operator'] ?? 'Akun operator tidak tersedia' }}
                                @if($task['claimed_at'])
                                    · Sejak {{ $task['claimed_at']->timezone('Asia/Jakarta')->format('d/m H:i') }} WIB
                                @endif
                            </p>
                        @endif
                        <span class="wms-forklift-task-link">{{ $task['link_label'] }} <x-filament::icon icon="heroicon-o-arrow-right" /></span>
                    </a></li>
                @endforeach
            </ul>
            @if($forklift['total'] > 5)<p class="wms-forklift-task-limit">Menampilkan 5 dari {{ $forklift['total'] }} tugas belum selesai.</p>@endif
        @else
            <p class="wms-forklift-task-empty">Tidak ada tugas Forklift yang belum selesai.</p>
        @endif
    </section>
    @php
        $columns = [
            ['key' => 'expired', 'title' => 'Stok Expired', 'items' => $expiredCages, 'empty' => 'Tidak ada stok yang sudah expired.', 'hint' => 'Stok aktif yang masih bersaldo', 'url' => \App\Filament\Resources\CageResource::getUrl('index', ['activeTab' => 'all', 'tableFilters' => ['attention' => ['value' => 'expired']]])],
            ['key' => 'hold', 'title' => 'Cage Hold / Damaged', 'items' => $holdDamagedCages, 'empty' => 'Semua cage aman.', 'hint' => 'Tidak ada cage Hold atau Damaged', 'url' => \App\Filament\Resources\CageResource::getUrl('index', ['activeTab' => 'all', 'tableFilters' => ['attention' => ['value' => 'hold']]])],
            ['key' => 'near', 'title' => 'Mendekati Expiry', 'items' => $nearExpiryCages, 'empty' => 'Tidak ada yang mendekati expiry.', 'hint' => 'Dalam 7 hari ke depan', 'url' => \App\Filament\Resources\CageResource::getUrl('index', ['activeTab' => 'all', 'tableFilters' => ['attention' => ['value' => 'near']]])],
            ['key' => 'invoice', 'title' => 'Invoice Belum Lunas', 'items' => $oldestUnpaidInvoices, 'empty' => 'Tidak ada piutang menunggak.', 'hint' => 'Tidak ada invoice terbit yang belum lunas', 'url' => \App\Filament\Resources\InvoiceResource::getUrl('index', ['activeTab' => 'terbit', 'tableFilters' => ['status' => ['value' => 'terbit']]])],
        ];
    @endphp
    <div class="wms-attention-grid wms-kanban-board" role="region" aria-label="Papan Perlu Perhatian">
        @foreach ($columns as $column)
            <section class="wms-kanban-column" data-category="{{ $column['key'] }}" aria-labelledby="attention-{{ $column['key'] }}-heading">
                <header class="wms-kanban-heading">
                    <h3 id="attention-{{ $column['key'] }}-heading">{{ $column['title'] }}</h3>
                    <span class="wms-kanban-count" aria-label="{{ $totals[$column['key']] }} total catatan">{{ $totals[$column['key']] }}</span>
                </header>
                <div class="wms-kanban-cards" id="attention-{{ $column['key'] }}-cards">
                    @forelse ($column['items'] as $item)
                        @php
                            $isInvoice = $column['key'] === 'invoice';
                            $status = $isInvoice ? 'Belum lunas' : match ($column['key']) {
                                'expired' => 'Expired',
                                'near' => 'Segera expiry',
                                default => $item->stock_status,
                            };
                            $tone = match ($status) {
                                'Expired', 'Damaged' => 'danger',
                                'Segera expiry' => 'expiry',
                                'Belum lunas' => 'info',
                                default => 'warning',
                            };
                            $date = $isInvoice ? ($item->jatuh_tempo ?? $item->periode_akhir) : ($column['key'] === 'hold' ? $item->tgl_masuk : $item->expiry_date);
                            $dateTone = match (true) {
                                $date === null => null,
                                $column['key'] === 'expired', $isInvoice && $date->lt(today()) => 'danger',
                                $column['key'] === 'near', $isInvoice && $date->betweenIncluded(today(), today()->addDays(7)) => 'expiry',
                                default => null,
                            };
                        @endphp
                        <button type="button" x-on:click="$dispatch('open-record-drawer', { kind: @js($isInvoice ? 'invoice' : 'cage'), id: {{ $item->id }} })" class="wms-kanban-card" style="text-align:left;width:100%" aria-label="Lihat detail {{ $isInvoice ? $item->no : $item->cage_id }}">
                            <div class="wms-kanban-card-top">
                                <span class="wms-kanban-code">{{ $isInvoice ? $item->no : $item->cage_id }}</span>
                                <span class="wms-kanban-badge" data-tone="{{ $tone }}">{{ $status }}</span>
                            </div>
                            <p class="wms-kanban-customer">{{ $item->customer?->nama ?? '—' }}</p>
                            @unless ($isInvoice)
                                <p class="wms-kanban-product">{{ $item->product?->kode ?? '—' }} · {{ $item->jumlah_dus_sisa }} dus</p>
                            @endunless
                            @if ($isInvoice)
                                <p class="wms-kanban-amount">Rp {{ number_format($item->total, 0, ',', '.') }}</p>
                            @endif
                            <div class="wms-kanban-card-footer">
                                <span><x-filament::icon icon="heroicon-o-calendar-days" />{{ $isInvoice ? ($item->jatuh_tempo ? 'Tempo' : 'Periode akhir') : ($column['key'] === 'hold' ? 'Masuk' : 'Expiry') }} · @if ($date)<time class="wms-kanban-date" data-tone="{{ $dateTone }}" datetime="{{ $date->toDateString() }}">{{ $date->format('d/m/Y') }}</time>@else — @endif</span>
                                <x-filament::icon icon="heroicon-o-arrow-right" class="wms-kanban-arrow" />
                            </div>
                        </button>
                    @empty
                        <div class="wms-kanban-empty">
                            <x-filament::icon icon="heroicon-o-check-circle" />
                            <p>{{ $column['empty'] }}</p>
                            <span>{{ $column['hint'] }}</span>
                        </div>
                    @endforelse
                </div>
                <a href="{{ $column['url'] }}" class="wms-kanban-more" aria-label="{{ $column['items']->count() }} dari {{ $totals[$column['key']] }}, View More {{ $column['title'] }}" wire:navigate><span>{{ $column['items']->count() }}/{{ $totals[$column['key']] }} View More</span> <x-filament::icon icon="heroicon-o-arrow-right" /></a>
            </section>
        @endforeach
    </div>
</x-filament-widgets::widget>

<x-filament-widgets::widget class="wms-animate-in wms-attention-kanban" wire:poll.60s="refreshSnapshot" data-home-refresh="refreshSnapshot" data-home-updated-at="{{ now()->toIso8601String() }}">
    @php
        $forklift = $this->forkliftAttention;
        $visibleIssues = $forklift['tasks']->where('has_open_issue', true)->count();
        $visibleClaimed = $forklift['tasks']->where('has_open_issue', false)->where('claimed', true)->count();
        $visibleWaiting = $forklift['tasks']->where('has_open_issue', false)->where('claimed', false)->count();
    @endphp
    <section class="wms-forklift-attention wms-forklift-compact" aria-label="Ringkasan tugas Forklift">
        <header>
            <div class="grid gap-y-1">
                <h2>Tugas Forklift <span class="wms-forklift-total">{{ $forklift['total'] }}</span></h2>
                <div class="fi-section-header-description">Tugas yang belum selesai</div>
            </div>
            <div class="wms-forklift-summary" aria-label="Status tugas yang ditampilkan">
                <span data-tone="danger">{{ $visibleIssues }} kendala</span>
                <span data-tone="warning">{{ $visibleClaimed }} dikunci</span>
                <span data-tone="info">{{ $visibleWaiting }} belum diambil</span>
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
            <div class="wms-forklift-table-wrap" role="region" aria-label="Daftar tugas Forklift">
                <table class="wms-forklift-table">
                    <colgroup><col class="wms-forklift-col-order"><col class="wms-forklift-col-cage"><col class="wms-forklift-col-customer"><col class="wms-forklift-col-note"><col class="wms-forklift-col-operator"><col class="wms-forklift-col-status"></colgroup>
                    <thead><tr>
                        <th scope="col">Order</th><th scope="col">Cage</th><th scope="col">Pelanggan</th>
                        <th scope="col">Keterangan</th><th scope="col">Operator</th><th scope="col">Status</th>
                    </tr></thead>
                    <tbody x-data>
                        @foreach($forklift['tasks'] as $task)
                            <tr wire:key="forklift-attention-{{ $task['key'] }}"
                                x-on:click="if (!$event.target.closest('a, button') && !window.getSelection()?.toString()) $el.querySelector('.wms-forklift-order').click()">
                                <td><a class="wms-forklift-order" href="{{ $task['url'] }}" wire:navigate aria-label="{{ $task['link_label'] }} {{ $task['order_no'] }}, cage {{ $task['code'] }}">{{ $task['order_no'] }}</a></td>
                                <td class="wms-forklift-cell-center">{{ $task['code'] }}</td>
                                <td>{{ $task['customer'] ?? 'Customer tidak tersedia' }}</td>
                                <td>
                                    @if($task['has_open_issue'] && filled($task['issue']))
                                        <span class="wms-forklift-issue" x-tooltip="@js($task['issue'])">{{ $task['issue'] }}</span>
                                    @else
                                        {{ $task['type'] }}
                                    @endif
                                </td>
                                <td class="wms-forklift-cell-center">
                                    @if($task['claimed'])
                                        <span>{{ $task['operator'] ?? 'Akun operator tidak tersedia' }}</span>
                                        @if($task['claimed_at'])
                                            <span class="wms-forklift-since">Sejak {{ $task['claimed_at']->timezone('Asia/Jakarta')->format('d/m H:i') }} WIB</span>
                                        @endif
                                    @else
                                        <x-table-empty />
                                    @endif
                                </td>
                                <td class="wms-forklift-cell-center"><span class="wms-forklift-status" data-tone="{{ $task['has_open_issue'] ? 'danger' : ($task['claimed'] ? 'warning' : 'info') }}">{{ $task['has_open_issue'] ? 'Kendala' : ($task['claimed'] ? 'Dikunci' : 'Belum diambil') }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <footer>{{ $forklift['tasks']->count() }} dari {{ $forklift['total'] }} tugas belum selesai</footer>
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
                    <span class="wms-kanban-count" aria-label="{{ $totals[$column['key']] }} catatan dalam kategori {{ $column['title'] }}" title="Jumlah dalam kategori ini; satu cage dapat masuk beberapa kategori">{{ $totals[$column['key']] }}</span>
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
                            $relatedStatus = null;
                            if (! $isInvoice) {
                                if ($column['key'] !== 'hold' && in_array($item->stock_status, ['Hold', 'Damaged'], true)) {
                                    $relatedStatus = $item->stock_status;
                                } elseif ($column['key'] === 'hold' && $item->expiry_date) {
                                    $hasStock = $item->jumlah_dus_sisa > 0 || ($item->jumlah_dus_sisa === null && $item->net_kg > 0);
                                    if ($hasStock && $item->expiry_date->lt(today())) {
                                        $relatedStatus = 'Expired';
                                    } elseif ($item->expiry_date->betweenIncluded(today(), today()->addDays(7))) {
                                        $relatedStatus = 'Segera expiry';
                                    }
                                }
                            }
                            $relatedTone = match ($relatedStatus) {
                                'Expired', 'Damaged' => 'danger',
                                'Segera expiry' => 'expiry',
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
                                @if ($relatedStatus)
                                    <span class="wms-kanban-badge" data-tone="{{ $relatedTone }}">{{ $relatedStatus }}</span>
                                @endif
                            </div>
                            <p class="wms-kanban-customer"><x-table-value :value="$item->customer?->nama" /></p>
                            @unless ($isInvoice)
                                <p class="wms-kanban-product">{{ $item->product?->kode ?? '-' }} · {{ $item->jumlah_dus_sisa }} dus</p>
                            @endunless
                            @if ($isInvoice)
                                <p class="wms-kanban-amount">Rp {{ number_format($item->total, 0, ',', '.') }}</p>
                            @endif
                            <div class="wms-kanban-card-footer">
                                <span><x-filament::icon icon="heroicon-o-calendar-days" />{{ $isInvoice ? ($item->jatuh_tempo ? 'Tempo' : 'Periode akhir') : ($column['key'] === 'hold' ? 'Masuk' : 'Expiry') }} · @if ($date)<time class="wms-kanban-date" data-tone="{{ $dateTone }}" datetime="{{ $date->toDateString() }}">{{ $date->format('d/m/Y') }}</time>@else - @endif</span>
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

<x-filament-panels::page>
    <invoice-read-feedback>
    @include('filament.partials.invoice-feedback')
    <x-invoicing-tabs active="jatuh-tempo-periode" />
    <div class="kent-billing-review">
        <section class="kent-billing-review-metrics" aria-label="Ringkasan pratinjau">
            <button type="button" class="kent-billing-review-metric" wire:click="$set('previewStatus', 'all')" aria-pressed="{{ $previewStatus === 'all' ? 'true' : 'false' }}">
                <span>Perkiraan baris baru</span><strong>Rp {{ number_format($this->summaryRows->sum(fn ($r) => $r['preview']['total']), 0, ',', '.') }}</strong>
            </button>
            <button type="button" class="kent-billing-review-metric" wire:click="$set('previewStatus', 'ready')" aria-pressed="{{ $previewStatus === 'ready' ? 'true' : 'false' }}">
                <span>Siap diproses</span><strong>{{ $this->summaryRows->filter(fn ($r) => blank($r['preview']['blocked']) && count($r['preview']['lines']) > 0)->count() }}</strong><small>pelanggan</small>
            </button>
            <button type="button" class="kent-billing-review-metric kent-billing-review-metric-warning" wire:click="$set('previewStatus', 'issue')" aria-pressed="{{ $previewStatus === 'issue' ? 'true' : 'false' }}">
                <span>Perlu ditinjau</span><strong>{{ $this->summaryRows->filter(fn ($r) => count(\App\Filament\Pages\LaporanJatuhTempoPeriode::previewNotices($r['preview'])) > 0)->count() }}</strong><small>pelanggan</small>
            </button>
        </section>
        @php($summaryColumns = ['customer' => 'Pelanggan', 'status' => 'Status', 'count' => 'Baris Baru', 'subtotal' => 'Subtotal Baru', 'dpp' => 'DPP Perkiraan', 'ppn' => 'PPN Perkiraan', 'total' => 'Perkiraan Baru', 'invoice' => 'Invoice yang Ada', 'invoiceStatus' => 'Status Invoice', 'invoiceTotal' => 'Total Invoice yang Ada', 'notes' => 'Catatan'])
        <div class="kent-billing-review-workbench" x-data="{ columns: @js(array_fill_keys(array_keys($summaryColumns), true)) }">
        <nav class="kent-billing-review-status" aria-label="Filter kesiapan tagihan">
            @foreach(['all' => 'Semua', 'ready' => 'Siap diproses', 'issue' => 'Perlu ditinjau', 'existing' => 'Sudah ada invoice'] as $value => $label)
                <?php $count = $this->summaryRows->filter(fn ($r) => match ($value) {
                    'ready' => blank($r['preview']['blocked']) && count($r['preview']['lines']) > 0,
                    'issue' => filled($r['preview']['blocked']) || count($r['preview']['warnings']) > 0,
                    'existing' => $r['invoice'] !== null,
                    default => true,
                })->count(); ?>
                <button type="button" wire:click="$set('previewStatus', '{{ $value }}')" aria-pressed="{{ $previewStatus === $value ? 'true' : 'false' }}"><span>{{ $label }}</span><span class="kent-billing-review-tab-count">{{ $count }}</span></button>
            @endforeach
        </nav>
        <section class="kent-billing-review-panel" data-testid="pratinjau-rows">
        <div class="kent-billing-review-toolbar">
            <div class="kent-billing-review-select"><select wire:model.live="bulan" aria-label="Bulan tagihan">@foreach($this->bulanOptions as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select><x-heroicon-m-chevron-down aria-hidden="true" /></div>
            <label class="kent-billing-review-search"><x-heroicon-o-magnifying-glass /><input type="search" wire:model.live.debounce.350ms="previewSearch" placeholder="Cari pelanggan atau kode…" aria-label="Cari pelanggan atau kode" /></label>
            <div class="kent-billing-review-select"><select wire:model.live="customerId" aria-label="Pelanggan"><option value="">Semua pelanggan</option>@foreach($this->customers as $customer)<option value="{{ $customer->id }}">{{ $customer->nama }}</option>@endforeach</select><x-heroicon-m-chevron-down aria-hidden="true" /></div>
            <x-filament::icon-button class="kent-billing-review-reset" color="gray" icon="heroicon-o-arrow-path" label="Reset filter" wire:click="resetPreviewFilters" />
            @include('filament.partials.invoicing-column-picker', ['columnOptions' => $summaryColumns])
        </div>
        @error('bulan')<p class="wms-floor-error" role="alert">{{ $message }}</p>@enderror

            <div class="kent-billing-review-scroll"><table class="kent-billing-review-table"><caption class="sr-only">Pratinjau tagihan pelanggan untuk {{ \Illuminate\Support\Carbon::parse($bulan)->translatedFormat('F Y') }}</caption>
                <thead><tr>@foreach($summaryColumns as $key => $label)<th scope="col" x-show="columns['{{ $key }}']">{{ $label }}</th>@endforeach<th scope="col">Aksi</th></tr></thead><tbody>
                @forelse($this->visibleRows as $row)
                    @php($notices = \App\Filament\Pages\LaporanJatuhTempoPeriode::previewNotices($row['preview']))
                    <tr wire:key="billing-review-{{ $row['customer']->id }}" @class(['is-selected' => $previewCustomerId === $row['customer']->id])>
                        <td x-show="columns.customer"><div class="kent-invoice-preview-prose" tabindex="0" title="{{ $row['customer']->nama }}">{{ $row['customer']->nama }}</div><small>{{ $row['customer']->kode }}</small></td>
                        <td x-show="columns.status"><x-filament::badge :color="\App\Filament\Pages\LaporanJatuhTempoPeriode::statusColor($row['status'])">{{ \App\Filament\Pages\LaporanJatuhTempoPeriode::statusLabel($row['status']) }}</x-filament::badge></td>
                        <td x-show="columns.count">{{ count($row['preview']['lines']) }}</td>
                        @foreach(['subtotal', 'dpp', 'ppn', 'total'] as $amount)
                            <td x-show="columns['{{ $amount }}']" class="kent-billing-review-amount">Rp {{ number_format($row['preview'][$amount], 0, ',', '.') }}</td>
                        @endforeach
                        <td x-show="columns.invoice"><x-table-value :value="$row['invoice']?->no" /></td>
                        <td x-show="columns.invoiceStatus"><x-table-value :value="$row['invoice'] ? ucfirst($row['invoice']->status) : null" /></td>
                        <td x-show="columns.invoiceTotal" class="kent-billing-review-amount"><x-table-value :value="isset($row['invoice']->total) ? 'Rp '.number_format($row['invoice']->total, 0, ',', '.') : null" /></td>
                        <td x-show="columns.notes"><div class="kent-invoice-preview-prose" tabindex="0" title="{{ implode(' · ', $notices) }}">{{ $notices ? implode(' · ', $notices) : (count($row['preview']['lines']) ? 'Tidak ada kendala' : 'Tidak ada baris tagihan baru') }}</div></td>
                        <td><div class="kent-invoicing-row-actions">
                            <x-filament::icon-button class="kent-invoice-table-action" icon="heroicon-o-list-bullet" label="Rincian pratinjau" wire:click="openCustomerPreview({{ $row['customer']->id }})" wire:loading.class="wms-table-action-loading" :aria-pressed="$previewCustomerId === $row['customer']->id ? 'true' : 'false'" />
                            <x-filament::icon-button class="kent-invoice-table-action" tag="a" icon="heroicon-o-document-text" label="Buka invoice" :disabled="$row['invoice'] === null" :href="$row['invoice'] ? \App\Filament\Pages\RincianTagihan::getUrl(['invoice' => $row['invoice']->id]) : null" />
                        </div></td>
                    </tr>
                @empty<tr><td colspan="12" class="kent-billing-review-empty">Tidak ada pelanggan sesuai pilihan. Periksa filter atau tarif pelanggan.</td></tr>@endforelse
                </tbody></table></div>
            <p class="kent-billing-review-footnote">Perkiraan baru terpisah dari total invoice yang sudah ada. Generate hanya untuk bulan yang sudah berakhir.</p>
        </section>
        </div>
        @if($row = $this->selectedPreview)
            @php($p = $row['preview'])
            @php($lineColumns = ['cage' => 'Cage', 'description' => 'Deskripsi', 'from' => 'Periode Awal', 'until' => 'Periode Akhir', 'days' => 'Hari', 'kg' => 'Berat (kg)', 'qty' => 'Qty', 'unit' => 'Satuan', 'rate' => 'Tarif', 'amount' => 'Jumlah'])
            <section class="kent-invoicing-preview-detail" aria-label="Komponen tagihan baru" x-init="$nextTick(() => $el.scrollIntoView({ behavior: 'smooth', block: 'start' }))" wire:key="preview-lines-{{ $row['customer']->id }}-{{ $bulan }}" x-data="{ columns: @js(array_fill_keys(array_keys($lineColumns), true)) }">
                <header><div><h2>Komponen tagihan baru</h2><p>{{ $row['customer']->nama }} · {{ \Illuminate\Support\Carbon::parse($bulan)->translatedFormat('F Y') }} · {{ count($p['lines']) }} baris</p></div>
                    <div class="kent-invoicing-row-actions">
                        @include('filament.partials.invoicing-column-picker', ['columnOptions' => $lineColumns])
                        <x-filament::icon-button icon="heroicon-o-x-mark" label="Tutup rincian" wire:click="closeCustomerPreview" />
                    </div>
                </header>
                @foreach(\App\Filament\Pages\LaporanJatuhTempoPeriode::previewNotices($p) as $notice)<p class="kent-invoicing-preview-notice" role="status">{{ $notice }}</p>@endforeach
                <div class="kent-invoicing-preview-totals">
                    @foreach(['subtotal' => 'Subtotal baru', 'dpp' => 'DPP perkiraan', 'ppn' => 'PPN perkiraan', 'total' => 'Total perkiraan baru'] as $key => $label)<div><span>{{ $label }}</span><strong>Rp {{ number_format($p[$key], 0, ',', '.') }}</strong></div>@endforeach
                </div>
                <div class="kent-billing-review-scroll"><table class="kent-billing-review-table kent-invoice-preview-lines"><caption class="sr-only">Komponen tagihan baru {{ $row['customer']->nama }}</caption>
                    <thead><tr>@foreach($lineColumns as $key => $label)<th scope="col" x-show="columns['{{ $key }}']">{{ $label }}</th>@endforeach<th scope="col">Aksi</th></tr></thead>
                    <tbody>@forelse($p['lines'] as $line)
                        @php($cage = $this->previewCages->get($line['cage_id'] ?? null))
                        <tr>
                            <td x-show="columns.cage"><x-table-value :value="$cage?->cage_id" /></td>
                            <td x-show="columns.description"><div class="kent-invoice-preview-prose" tabindex="0" title="{{ $line['deskripsi'] }}">{{ $line['deskripsi'] }}</div></td>
                            @foreach(['periode_awal' => 'from', 'periode_akhir' => 'until'] as $date => $key)<td x-show="columns['{{ $key }}']"><x-table-value :value="filled($line[$date] ?? null) ? \Illuminate\Support\Carbon::parse($line[$date])->format('d/m/Y') : null" /></td>@endforeach
                            <td x-show="columns.days"><x-table-value :value="$line['hari'] ?? null" /></td><td x-show="columns.kg"><x-table-value :value="isset($line['kg']) ? number_format($line['kg'], 2, ',', '.') : null" /></td>
                            <td x-show="columns.qty">{{ number_format($line['qty'], 2, ',', '.') }}</td><td x-show="columns.unit">{{ $line['satuan'] }}</td>
                            <td x-show="columns.rate" class="kent-billing-review-amount">Rp {{ number_format($line['tarif'], 0, ',', '.') }}</td><td x-show="columns.amount" class="kent-billing-review-amount">Rp {{ number_format($line['jumlah'], 0, ',', '.') }}</td>
                            <td><x-filament::icon-button class="kent-invoice-table-action" tag="a" icon="heroicon-o-cube" label="Detail cage" :disabled="$cage === null" :href="$cage ? \App\Filament\Resources\CageResource::getUrl('view', ['record' => $cage, 'fullPage' => 1]) : null" /></td>
                        </tr>
                    @empty<tr><td colspan="11" class="kent-billing-review-empty">Tidak ada baris tagihan baru untuk pilihan ini.</td></tr>@endforelse</tbody>
                </table></div>
                <footer>
                    @if($row['invoice']){{ $this->editInvoiceAction }}
                    @elseif(blank($p['blocked']) && count($p['lines']) && \App\Filament\Resources\InvoiceResource::canCreate())<x-filament::button tag="a" :href="\App\Filament\Resources\InvoiceResource::getUrl('index', ['action' => 'generate', 'customer' => $row['customer']->id, 'month' => $bulan])">Buat invoice</x-filament::button>@endif
                </footer>
            </section>
        @endif
    </div>
    </invoice-read-feedback>
</x-filament-panels::page>

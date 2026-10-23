<x-filament-panels::page>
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
        <div class="kent-billing-review-workbench">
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
            <x-filament::button class="kent-billing-review-reset" color="gray" outlined icon="heroicon-o-arrow-path" wire:click="resetPreviewFilters">Reset</x-filament::button>
        </div>
        @error('bulan')<p class="wms-floor-error" role="alert">{{ $message }}</p>@enderror

            <div class="kent-billing-review-scroll"><table class="kent-billing-review-table"><caption class="sr-only">Pratinjau tagihan pelanggan untuk {{ \Illuminate\Support\Carbon::parse($bulan)->translatedFormat('F Y') }}</caption>
                <thead><tr><th>Pelanggan</th><th>Status</th><th>Baris baru</th><th>Perkiraan baru</th><th>Catatan</th></tr></thead><tbody>
                @forelse($this->visibleRows as $row)
                    <?php $notices = \App\Filament\Pages\LaporanJatuhTempoPeriode::previewNotices($row['preview']); ?>
                    <tr wire:key="billing-review-{{ $row['customer']->id }}" class="kent-billing-review-clickable" wire:click="openCustomerPreview({{ $row['customer']->id }})" tabindex="0" wire:keydown.enter.prevent="openCustomerPreview({{ $row['customer']->id }})" wire:keydown.space.prevent="openCustomerPreview({{ $row['customer']->id }})" aria-label="Lihat rincian tagihan {{ $row['customer']->nama }}">
                        <td><strong>{{ $row['customer']->nama }}</strong><small>{{ $row['customer']->kode }}</small></td>
                        <td><x-filament::badge :color="\App\Filament\Pages\LaporanJatuhTempoPeriode::statusColor($row['status'])">{{ \App\Filament\Pages\LaporanJatuhTempoPeriode::statusLabel($row['status']) }}</x-filament::badge></td>
                        <td>{{ count($row['preview']['lines']) }}</td><td class="kent-billing-review-amount">Rp {{ number_format($row['preview']['total'], 0, ',', '.') }}</td>
                        <td class="kent-billing-review-note">@if($notices)<span>{{ $notices[0] }}</span>@if(count($notices) > 1)<small>+{{ count($notices) - 1 }} catatan lain</small>@endif @elseif($row['invoice'])<span>{{ $row['invoice']->no }} · {{ ucfirst($row['invoice']->status) }}</span>@else<span>{{ count($row['preview']['lines']) ? 'Tidak ada kendala' : 'Tidak ada baris tagihan baru' }}</span>@endif</td>
                    </tr>
                @empty<tr><td colspan="5" class="kent-billing-review-empty">Tidak ada pelanggan sesuai pilihan. Periksa filter atau tarif pelanggan.</td></tr>@endforelse
                </tbody></table></div>
            <p class="kent-billing-review-footnote">Nilai baris baru tidak mencakup nilai invoice yang sudah ada. Generate hanya untuk bulan yang sudah berakhir, berurutan dari bulan sebelumnya.</p>
        </section>
        </div>
    </div>
    <div x-data="{}" x-on:modal-closed.window="if ($event.detail.id === 'billing-customer-preview') $wire.closeCustomerPreview()">
        <x-filament::modal id="billing-customer-preview" slide-over width="xl" sticky-header sticky-footer :extra-modal-window-attribute-bag="new \Illuminate\View\ComponentAttributeBag(['class' => 'wms-record-detail-drawer wms-inbound-detail-drawer kent-inbound-hybrid kent-billing-review-drawer'])">
            <x-slot name="heading">{{ $this->selectedPreview['customer']->nama ?? 'Rincian tagihan' }}</x-slot>
            <x-slot name="description">Pratinjau tagihan · {{ \Illuminate\Support\Carbon::parse($bulan)->translatedFormat('F Y') }}</x-slot>
            @if($row = $this->selectedPreview)
                <?php $p = $row['preview']; ?>
                <div class="kent-billing-drawer-top"><span>{{ $row['customer']->kode }}</span><x-filament::badge :color="\App\Filament\Pages\LaporanJatuhTempoPeriode::statusColor($row['status'])">{{ \App\Filament\Pages\LaporanJatuhTempoPeriode::statusLabel($row['status']) }}</x-filament::badge></div>
                @if($row['invoice'])<section class="kent-billing-existing-invoice"><span>Invoice yang sudah ada</span><strong>{{ $row['invoice']->no }} · {{ ucfirst($row['invoice']->status) }}</strong><p>Rp {{ number_format($row['invoice']->total, 0, ',', '.') }} · terpisah dari perkiraan baris baru.</p></section>@endif
                @foreach(\App\Filament\Pages\LaporanJatuhTempoPeriode::previewNotices($p) as $notice)<div class="kent-billing-review-notice" role="status"><x-heroicon-o-exclamation-triangle /><p>{{ $notice }}</p></div>@endforeach
                <dl class="kent-billing-drawer-totals"><div><dt>Subtotal baru</dt><dd>Rp {{ number_format($p['subtotal'], 0, ',', '.') }}</dd></div><div><dt>PPN perkiraan</dt><dd>Rp {{ number_format($p['ppn'], 0, ',', '.') }}</dd></div><div><dt>Total perkiraan baru</dt><dd>Rp {{ number_format($p['total'], 0, ',', '.') }}</dd></div></dl>
                <h3 class="kent-billing-lines-heading">Komponen tagihan baru <span>{{ count($p['lines']) }} baris</span></h3>
                @if(count($p['lines']))@include('filament.partials.invoice-preview-lines', ['lines' => $p['lines']])@else<p class="kent-billing-review-empty">Tidak ada baris tagihan baru untuk pilihan ini.</p>@endif
            @endif
            <x-slot name="footer"><div class="fi-modal-footer-actions"><x-filament::button color="gray" outlined wire:click="closeCustomerPreview">Tutup</x-filament::button>@if($row = $this->selectedPreview)@if($row['invoice'])<x-filament::button color="primary" x-on:click="$dispatch('open-record-drawer', { kind: 'invoice', id: {{ $row['invoice']->id }} })">Buka invoice</x-filament::button>@elseif(blank($row['preview']['blocked']) && count($row['preview']['lines']) && \App\Filament\Resources\InvoiceResource::canCreate())<x-filament::button tag="a" :href="\App\Filament\Resources\InvoiceResource::getUrl('index', ['action' => 'generate'])">Buka pembuatan invoice</x-filament::button>@endif @endif</div></x-slot>
        </x-filament::modal>
    </div>
</x-filament-panels::page>

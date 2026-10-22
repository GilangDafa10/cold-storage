<x-filament-panels::page>
    <x-invoicing-tabs active="jatuh-tempo-periode" />
    <section class="wms-workspace-panel wms-invoice-stack">
        <div class="wms-invoice-heading">
            <div><p class="wms-invoice-eyebrow">Pratinjau tanpa menyimpan</p><h2 class="wms-invoice-title">Pratinjau Tagihan — {{ \Illuminate\Support\Carbon::parse($bulan)->translatedFormat('F Y') }}</h2><p class="wms-invoice-note">Tinjau perkiraan baris baru dan kendala penagihan setiap pelanggan.</p></div>
            <div><p class="wms-invoice-note">Total perkiraan baris baru</p><p class="wms-invoice-amount">Rp {{ number_format($this->totalPerkiraan(), 0, ',', '.') }}</p></div>
        </div>
        <div class="wms-workspace-toolbar kent-billing-preview-filters">
            <div class="wms-workspace-label"><label for="invoice-preview-month">Bulan Tagihan</label><select id="invoice-preview-month" wire:model.live="bulan" class="wms-workspace-control">@foreach ($this->bulanOptions as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
            <div class="wms-workspace-label"><label for="invoice-preview-customer">Pelanggan</label><select id="invoice-preview-customer" wire:model.live="customerId" class="wms-workspace-control"><option value="">Semua pelanggan</option>@foreach ($this->customers as $customer)<option value="{{ $customer->id }}">{{ $customer->kode }} — {{ $customer->nama }}</option>@endforeach</select></div>
            <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="resetPreviewFilters" wire:loading.attr="disabled">Reset</x-filament::button>
        </div>
        <p class="wms-invoice-note">Tidak ada data yang disimpan. Generate hanya untuk bulan yang sudah berakhir, berurutan dari bulan sebelumnya. Angka di sini mencakup baris baru, bukan keseluruhan nilai invoice yang sudah ada.</p>
    </section>
    @if ($this->rows->isEmpty())
        <section class="wms-invoice-empty"><x-heroicon-o-document-text /><h2 class="wms-invoice-title">Belum ada customer dengan tarif.</h2><p class="wms-invoice-note">Periksa tarif pelanggan pada Master Data agar tagihan dapat dipratinjau.</p></section>
    @else
        <div class="wms-billing-rows" data-testid="pratinjau-rows">
            @foreach ($this->rows as $row)
                @php($p = $row['preview'])
                <section wire:key="row-{{ $row['customer']->id }}" class="wms-workspace-panel wms-invoice-stack">
                    <div class="wms-invoice-heading">
                        <div><p class="wms-invoice-eyebrow">{{ $row['customer']->kode }}</p><h2 class="wms-invoice-title">{{ $row['customer']->nama }}</h2></div>
                        <x-filament::badge :color="\App\Filament\Pages\LaporanJatuhTempoPeriode::statusColor($row['status'])">{{ \App\Filament\Pages\LaporanJatuhTempoPeriode::statusLabel($row['status']) }}</x-filament::badge>
                    </div>
                    @if ($row['invoice'])
                        <div class="wms-invoice-heading"><p class="wms-invoice-note">Invoice bulan ini: {{ $row['invoice']->no }} ({{ ucfirst($row['invoice']->status) }})</p><x-filament::button x-on:click="$dispatch('open-record-drawer', { kind: 'invoice', id: {{ $row['invoice']->id }} })" color="gray" outlined>Buka invoice</x-filament::button></div>
                    @endif
                    @if ($p['blocked'])
                        <div @class(['wms-invoice-notice', 'wms-invoice-blocked' => $row['status'] === 'diblokir']) role="status"><x-heroicon-o-exclamation-triangle /><p>{{ $p['blocked'] }}</p></div>
                    @endif
                    @foreach ($p['warnings'] as $warning)
                        <div class="wms-invoice-notice" role="status"><x-heroicon-o-exclamation-triangle /><p>{{ $warning }}</p></div>
                    @endforeach
                    <dl class="wms-invoice-totals"><div><dt>Subtotal baru</dt><dd>Rp {{ number_format($p['subtotal'], 0, ',', '.') }}</dd></div><div><dt>PPN perkiraan</dt><dd>Rp {{ number_format($p['ppn'], 0, ',', '.') }}</dd></div><div><dt>Total perkiraan</dt><dd>Rp {{ number_format($p['total'], 0, ',', '.') }}</dd></div></dl>
                    @if (count($p['lines']) > 0)
                        <details><summary class="wms-invoice-summary">{{ count($p['lines']) }} baris · subtotal Rp {{ number_format($p['subtotal'], 0, ',', '.') }} · PPN Rp {{ number_format($p['ppn'], 0, ',', '.') }}</summary><div class="wms-invoice-stack">@include('filament.partials.invoice-preview-lines', ['lines' => $p['lines']])</div></details>
                    @else
                        <p class="wms-invoice-note">Tidak ada baris tagihan baru untuk pilihan ini.</p>
                    @endif
                </section>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>

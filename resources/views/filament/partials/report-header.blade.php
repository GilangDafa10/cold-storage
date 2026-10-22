<div class="wms-report-header">
    <x-filament-panels::header :heading="$this->getHeading()" />
    <div class="wms-report-controls">
        @if ($this->hasReportPeriod())
            <div class="wms-report-periods" role="group" aria-label="Periode laporan">
                @foreach (['week' => '7 Hari', 'month' => '1 Bulan', 'quarter' => '90 Hari', 'year' => '1 Tahun'] as $value => $label)
                    <button type="button" wire:click="$set('reportPeriod', '{{ $value }}')"
                        @class(['wms-report-period', 'is-active' => $this->reportPeriod === $value])
                        aria-pressed="{{ $this->reportPeriod === $value ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
        @endif
        <x-filament::dropdown placement="bottom-start">
            <x-slot name="trigger"><x-filament::button icon="heroicon-o-arrow-down-tray">Export</x-filament::button></x-slot>
            <x-filament::dropdown.list>
                <x-filament::dropdown.list.item x-on:click="close()" wire:click="mountTableAction('exportPdf')">PDF</x-filament::dropdown.list.item>
                <x-filament::dropdown.list.item x-on:click="close()" wire:click="mountTableAction('export', null, { format: 'xlsx' })">XLSX</x-filament::dropdown.list.item>
                <x-filament::dropdown.list.item x-on:click="close()" wire:click="mountTableAction('export', null, { format: 'csv' })">CSV</x-filament::dropdown.list.item>
            </x-filament::dropdown.list>
        </x-filament::dropdown>
    </div>
</div>

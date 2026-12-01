<div class="wms-report-header">
    <x-filament-panels::header :heading="$this->getHeading()" :subheading="$this->getSubheading()" />
    <div class="wms-report-controls">
        @if (isset($periodOptions) || $this->hasReportPeriod())
            @php($currentPeriod = $selectedPeriod ?? $this->reportPeriod)
            <div class="wms-report-periods" role="group" aria-label="Periode laporan">
                @foreach (($periodOptions ?? $this->reportPeriodOptions()) as $value => $label)
                    <button type="button" wire:click="$set('{{ $periodStatePath ?? 'reportPeriod' }}', '{{ $value }}')"
                        wire:loading.attr="disabled" wire:target="{{ $periodStatePath ?? 'reportPeriod' }}"
                        @class(['wms-report-period', 'is-active' => $currentPeriod === $value])
                        aria-pressed="{{ $currentPeriod === $value ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
                <span wire:loading.flex wire:target="{{ $periodStatePath ?? 'reportPeriod' }}" class="items-center" role="status" aria-label="Memuat periode laporan">
                    <x-filament::loading-indicator class="h-4 w-4" />
                </span>
            </div>
        @endif
        @if ($showExport ?? true)
        <x-filament::dropdown placement="bottom-start">
            <x-slot name="trigger"><x-filament::button icon="heroicon-o-arrow-down-tray">Export</x-filament::button></x-slot>
            <x-filament::dropdown.list>
                <x-filament::dropdown.list.item x-on:click="close()" wire:click="mountTableAction('exportPdf')">PDF</x-filament::dropdown.list.item>
                <x-filament::dropdown.list.item x-on:click="close()" wire:click="mountTableAction('export', null, { format: 'xlsx' })">XLSX</x-filament::dropdown.list.item>
                <x-filament::dropdown.list.item x-on:click="close()" wire:click="mountTableAction('export', null, { format: 'csv' })">CSV</x-filament::dropdown.list.item>
            </x-filament::dropdown.list>
        </x-filament::dropdown>
        @endif
    </div>
</div>

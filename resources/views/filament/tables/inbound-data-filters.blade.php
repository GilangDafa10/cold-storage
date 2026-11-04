@php
    $table = $this->getTable();
    $kind = $kind ?? 'inbound';
    $statusFilter = $kind === 'outbound' ? 'task_status' : 'cage_status';
    $statusLabel = $kind === 'outbound' ? 'Status tugas' : 'Status cage';
@endphp

<div class="wms-inbound-data-filters" role="group" aria-label="Pencarian dan filter transaksi {{ $kind }}">
    <x-filament-tables::search-field :placeholder="$table->getSearchPlaceholder()" debounce="350ms" />

    <x-filament::input.wrapper>
        <x-filament::input.select wire:model.live="tableFilters.{{ $statusFilter }}.value" :aria-label="$statusLabel">
            <option value="">Semua {{ strtolower($statusLabel) }}</option>
            @foreach ($table->getFilter($statusFilter)->getOptions() as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-filament::input.select>
    </x-filament::input.wrapper>

    <div class="wms-inbound-data-range" role="group" aria-label="Rentang tanggal {{ $kind === 'outbound' ? 'outbound' : 'penerimaan' }}">
        <div class="wms-inbound-data-date">{{ $this->getTableFiltersForm()->getFlatFields()['date.from'] }}</div>
        <div class="wms-inbound-data-date">{{ $this->getTableFiltersForm()->getFlatFields()['date.until'] }}</div>
    </div>

    <x-filament::icon-button icon="heroicon-o-arrow-path" color="gray" label="Reset pencarian dan filter" title="Reset pencarian dan filter"
        wire:click="removeTableFilters" wire:loading.attr="disabled" class="wms-inbound-data-reset" />

    <x-filament-tables::column-toggle.dropdown
        :form="$table->getColumnToggleForm()"
        :max-height="$table->getColumnToggleFormMaxHeight()"
        :trigger-action="$table->getToggleColumnsTriggerAction()"
        :width="$table->getColumnToggleFormWidth()"
    />
</div>

@if($dateError = $this->transactionDateRangeError())
    <p class="wms-inbound-date-error" role="alert">{{ $dateError }}</p>
@endif

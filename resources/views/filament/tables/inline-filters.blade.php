@php
    $fields = $this->getTableFiltersForm()->getFlatFields();
    $isChargePeriod = method_exists($this, 'usesInlinePeriodCalendar') && $this->usesInlinePeriodCalendar();
    $dateFields = (method_exists($this, 'reportPeriodNote') || $isChargePeriod)
        ? collect($fields)->filter(fn ($field) => $field instanceof \Filament\Forms\Components\DatePicker)->values()
        : collect();
    $combineDates = $dateFields->count() === 2;
    $visibleCount = count($fields) - ($combineDates ? 1 : 0);
@endphp

<div class="kent-inline-table-filters" role="group" aria-label="Pencarian dan filter tabel"
    style="--kent-filter-count: {{ $visibleCount }}">
    <x-filament-tables::search-field :placeholder="$this->getTable()->getSearchPlaceholder()" debounce="350ms" />

    @foreach ($fields as $field)
        @continue($combineDates && $field instanceof \Filament\Forms\Components\DatePicker)
        <div class="kent-inline-table-filter" wire:key="{{ $this->getId() }}.inline.{{ $field->getStatePath() }}">
            {{ $field }}
        </div>
    @endforeach

    @if($combineDates)
        <x-filament::dropdown placement="bottom-end" width="xs" :shift="true" :class="'kent-report-calendar'.($isChargePeriod ? ' kent-charge-period-calendar' : '')" wire:key="{{ $this->getId() }}.date-range">
            <x-slot name="trigger">
                <button type="button" class="kent-report-calendar-trigger" aria-label="{{ $isChargePeriod ? 'Periode' : 'Filter rentang tanggal' }}"
                    @if($isChargePeriod) title="Periode{{ $dateFields->contains(fn ($field) => filled($field->getState())) ? ': '.$dateFields->map(fn ($field) => $field->getState() ? date('d/m/Y', strtotime($field->getState())) : '…')->join(' – ') : '' }}" aria-pressed="{{ $dateFields->contains(fn ($field) => filled($field->getState())) ? 'true' : 'false' }}" @endif>
                    @if(!$isChargePeriod)
                    <span>@php($selectedDate = $dateFields->first(fn ($field) => filled($field->getState()))?->getState()){{ $selectedDate && strtotime($selectedDate) !== false ? date('d/m/y', strtotime($selectedDate)) : 'dd/mm/yy' }}@if($dateFields->every(fn ($field) => filled($field->getState()))) · {{ date('d/m/y', strtotime($dateFields->last()->getState())) }}@endif</span>
                    @endif
                    <x-heroicon-o-calendar-days />
                </button>
            </x-slot>
            <div class="kent-report-calendar-body" x-data="{ boundary: 'from' }">
                <div class="kent-report-calendar-switch" role="group" aria-label="Pilih batas rentang tanggal">
                    <button type="button" @click="boundary = 'from'" :aria-pressed="boundary === 'from'">Dari</button>
                    <button type="button" @click="boundary = 'to'" :aria-pressed="boundary === 'to'">Sampai</button>
                </div>
                @foreach($dateFields as $index => $field)
                    <div x-show="boundary === '{{ $index === 0 ? 'from' : 'to' }}'" wire:key="{{ $this->getId() }}.calendar.{{ $field->getStatePath() }}">
                        {{ $field->hiddenLabel()->extraInputAttributes(['aria-label' => $field->getLabel()]) }}
                    </div>
                @endforeach
                <div class="kent-report-calendar-summary">
                    @foreach($dateFields as $index => $field)<p>{{ $index === 0 ? 'Dari' : 'Sampai' }}: {{ $field->getState() ?: 'Belum dipilih' }}</p>@endforeach
                </div>
                <x-filament::button color="gray" outlined x-on:click="close">Selesai</x-filament::button>
            </div>
        </x-filament::dropdown>
    @endif

    <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="removeTableFilters"
        wire:loading.attr="disabled" class="kent-inline-filter-reset">Reset</x-filament::button>
</div>

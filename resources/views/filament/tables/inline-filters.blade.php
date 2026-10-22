@php($fields = $this->getTableFiltersForm()->getFlatFields())

<div class="kent-inline-table-filters" role="group" aria-label="Pencarian dan filter tabel"
    style="--kent-filter-count: {{ count($fields) }}">
    <x-filament-tables::search-field :placeholder="$this->getTable()->getSearchPlaceholder()" debounce="350ms" />

    @foreach ($fields as $field)
        <div class="kent-inline-table-filter" wire:key="{{ $this->getId() }}.inline.{{ $field->getStatePath() }}">
            {{ $field }}
        </div>
    @endforeach

    <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="removeTableFilters"
        wire:loading.attr="disabled" class="kent-inline-filter-reset">Reset</x-filament::button>
</div>

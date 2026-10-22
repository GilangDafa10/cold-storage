<div class="kent-inbound-filters" role="group" aria-label="Filter outbound order">
    <x-filament-tables::search-field placeholder="Cari order, pelanggan, tujuan..." debounce="350ms" />
    <div>
        <label for="outbound-filter-date" class="sr-only">Tanggal outbound</label>
        <x-filament::input.wrapper prefix-icon="heroicon-o-calendar-days">
            <x-filament::input type="date" id="outbound-filter-date" wire:model.live="tableFilters.tanggal.value" aria-label="Tanggal outbound" />
        </x-filament::input.wrapper>
    </div>
    <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="resetOutboundFilters" wire:loading.attr="disabled" class="kent-inbound-reset">Reset</x-filament::button>
</div>

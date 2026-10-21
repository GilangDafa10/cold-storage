<div class="kent-inbound-filters" role="group" aria-label="Filter inbound order">
    <x-filament-tables::search-field placeholder="Cari order, pelanggan, supplier..." debounce="350ms" />
    <div>
        <label for="inbound-filter-date" class="sr-only">Tanggal inbound</label>
        <x-filament::input.wrapper prefix-icon="heroicon-o-calendar-days">
            <x-filament::input type="date" id="inbound-filter-date" wire:model.live="tableFilters.tanggal.value" aria-label="Tanggal inbound" />
        </x-filament::input.wrapper>
    </div>
    <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="resetInboundFilters" wire:loading.attr="disabled" class="kent-inbound-reset">Reset</x-filament::button>
</div>

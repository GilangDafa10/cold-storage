<div class="kent-inbound-filters kent-cage-filters" role="group" aria-label="Filter daftar cage">
    <x-filament-tables::search-field placeholder="Cari cage, Code, pelanggan, SKU, atau lot" debounce="350ms" />
    <div>
        <label for="cage-filter-location" class="sr-only">Lokasi</label>
        <x-filament::input.wrapper>
            <x-filament::input.select id="cage-filter-location" wire:model.live="tableFilters.location_id.value" aria-label="Lokasi">
                <option value="">Semua lokasi</option>
                @foreach ($this->getTable()->getFilter('location_id')->getOptions() as $id => $label)
                    <option value="{{ $id }}">{{ $label }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </div>
    <div>
        <label for="cage-filter-stack" class="sr-only">Level Tumpukan</label>
        <x-filament::input.wrapper>
            <x-filament::input.select id="cage-filter-stack" wire:model.live="tableFilters.stack_position.value" aria-label="Level Tumpukan">
                <option value="">Semua level</option>
                @foreach ($this->getTable()->getFilter('stack_position')->getOptions() as $level => $label)
                    <option value="{{ $level }}">{{ $label }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </div>
    <div>
        <label for="cage-filter-date" class="sr-only">Tanggal Masuk</label>
        <x-filament::input.wrapper prefix-icon="heroicon-o-calendar-days">
            <x-filament::input type="date" id="cage-filter-date" wire:model.live="tableFilters.tgl_masuk.value" aria-label="Tanggal Masuk" />
        </x-filament::input.wrapper>
    </div>
    <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="resetCageFilters" wire:loading.attr="disabled" class="kent-inbound-reset">Reset</x-filament::button>
</div>

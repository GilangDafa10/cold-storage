<div class="kent-charge-column-search fi-ta-search-field" wire:key="{{ $searchId }}-field">
    <label for="{{ $searchId }}" class="sr-only">Cari cage atau layanan</label>
    <x-filament::input.wrapper inline-prefix prefix-icon="heroicon-m-magnifying-glass">
        <x-filament::input :id="$searchId" type="search" autocomplete="off" maxlength="1000"
            placeholder="Cari cage atau layanan" inline-prefix
            wire:model.live.debounce.500ms="tableSearch" x-on:keydown.enter.prevent="$wire.$refresh()" />
    </x-filament::input.wrapper>
</div>

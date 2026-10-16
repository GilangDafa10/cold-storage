{{-- Native Livewire search is retained; Alpine keeps the shortcut bound across persisted SPA navigation. --}}
@php
    $debounce = filament()->getGlobalSearchDebounce();
    $suffix = filament()->getGlobalSearchFieldSuffix();
@endphp

<div
    x-id="['input']"
    {{ $attributes->class(['fi-global-search-field']) }}
>
    <label x-bind:for="$id('input')" class="sr-only">
        {{ __('filament-panels::global-search.field.label') }}
    </label>

    <x-filament::input.wrapper
        prefix-icon="heroicon-m-magnifying-glass"
        prefix-icon-alias="panels::global-search.field"
        inline-prefix
        :suffix="$suffix"
        inline-suffix
        wire:target="search"
    >
        <x-filament::input
            autocomplete="off"
            inline-prefix
            maxlength="1000"
            placeholder="Cari order, pelanggan, atau cage..."
            type="search"
            wire:key="global-search.field.input"
            x-bind:id="$id('input')"
            x-on:keydown.down.prevent.stop="$dispatch('focus-first-global-search-result')"
            x-data="{}"
            x-on:keydown.window="
                if (($event.ctrlKey || $event.metaKey) && $event.key.toLowerCase() === 'k') {
                    const dialog = [...document.querySelectorAll('[aria-modal=true] .fi-modal-window')].find(el => el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden')
                    if (! dialog || dialog.contains($el)) {
                        $event.preventDefault()
                        $el.focus()
                    }
                }
            "
            :attributes="
                \Filament\Support\prepare_inherited_attributes(
                    new \Illuminate\View\ComponentAttributeBag([
                        'wire:model.live.debounce.' . $debounce => 'search',
                    ])
                )
            "
        />
    </x-filament::input.wrapper>
</div>

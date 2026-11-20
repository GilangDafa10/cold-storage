<x-filament::dropdown placement="bottom-start" shift teleport width="wms-intake-info-panel"
    :wire:key="$infoId" x-on:livewire:navigating.window="close()"
    x-on:keydown.escape.window="if ($refs.panel?.contains(document.activeElement)) $refs.fieldInfo?.focus()">
    <x-slot name="trigger">
        <button type="button" class="wms-intake-field-info" x-ref="fieldInfo" x-on:click.stop="toggle($event)"
            aria-label="{{ $infoLabel }}" aria-expanded="false" aria-controls="{{ $infoId }}">
            <x-filament::icon icon="heroicon-o-information-circle" />
        </button>
    </x-slot>
    <p id="{{ $infoId }}" role="note">{{ $message }}</p>
</x-filament::dropdown>

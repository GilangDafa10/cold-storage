{{-- Fixed-height address input uses Livewire directly, including when its tab is hidden. --}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <x-filament::input.wrapper :disabled="$isDisabled()" :valid="! $errors->has($getStatePath())">
        <textarea
            {{ $applyStateBindingModifiers('wire:model') }}="{{ $getStatePath() }}"
            {{
                $getExtraInputAttributeBag()->merge([
                    'id' => $getId(),
                    'rows' => $getRows() ?? 3,
                    'disabled' => $isDisabled(),
                    'readonly' => $isReadOnly(),
                    'required' => $isRequired() && ! $isConcealed(),
                    'maxlength' => $getMaxLength(),
                    'placeholder' => $getPlaceholder(),
                ])->class(['wms-settings-address'])
            }}
        ></textarea>
    </x-filament::input.wrapper>
</x-dynamic-component>

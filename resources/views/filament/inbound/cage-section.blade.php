@php
    [$mode, $body] = $getChildComponentContainer()->getComponents();
@endphp

<x-filament::section :heading="$getHeading()"
    :attributes="\Filament\Support\prepare_inherited_attributes($attributes)->merge(['id' => $getId()], escape: false)->merge($getExtraAttributes(), escape: false)">
    <x-slot name="headerEnd">
        <div class="wms-cage-mode">{{ $mode }}</div>
    </x-slot>

    {{ $body }}
</x-filament::section>

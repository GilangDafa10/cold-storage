<nav class="wms-master-navigation" aria-label="Jenis master data" x-data
    x-init="$nextTick(() => {
        const list = $el.querySelector('.fi-tabs');
        const active = list?.querySelector('[aria-current=page]');
        if (list && active) list.scrollLeft += active.getBoundingClientRect().left - list.getBoundingClientRect().left - 12;
    })">
    <x-filament::tabs contained class="kent-module-tabs">
        @foreach ([
            \App\Filament\Resources\CustomerResource::class,
            \App\Filament\Resources\ProductResource::class,
            \App\Filament\Resources\LocationResource::class,
            \App\Filament\Resources\CageAssetResource::class,
            \App\Filament\Resources\PalletTypeResource::class,
            \App\Filament\Resources\PricingTypeResource::class,
            \App\Filament\Resources\RateCardResource::class,
            \App\Filament\Resources\UserResource::class,
        ] as $resource)
            @if ($resource::canViewAny())
                <x-filament::tabs.item tag="a" :href="$resource::getUrl()"
                    :active="$this->getResource() === $resource"
                    :aria-current="$this->getResource() === $resource ? 'page' : null">
                    {{ $resource::getPluralModelLabel() }}
                </x-filament::tabs.item>
            @endif
        @endforeach
    </x-filament::tabs>
</nav>

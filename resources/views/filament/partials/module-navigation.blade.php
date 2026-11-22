{{-- The page scope survives Livewire updates; request()->route() then points at /livewire/update. --}}
@php
    $page = collect($scopes ?? [])->first(fn ($scope) => is_subclass_of($scope, \Filament\Pages\Page::class));
    $resource = $page && method_exists($page, 'getResource') ? $page::getResource() : null;
    $groupLabel = $resource ? $resource::getNavigationGroup() : ($page ? $page::getNavigationGroup() : null);
    $module = in_array($groupLabel, ['Outbound', 'Master Data', 'Pengaturan'])
        ? collect(filament()->getNavigation())->first(fn ($group) => $group->getLabel() === $groupLabel) : null;
    if ($groupLabel === 'Master Data' && is_subclass_of($page, \Filament\Resources\Pages\ListRecords::class)) $module = null;
    $activeUrl = $resource ? $resource::getUrl('index') : ($page && $module ? $page::getUrl() : null);
    $links = $module ? collect($module->getItems())->map(fn ($item) => ['label' => $item->getLabel(), 'url' => $item->getUrl()]) : collect();
    if ($groupLabel === 'Outbound') {
        if (\App\Filament\Pages\PickList::canAccess()) {
            $links->push(['label' => 'Pick List', 'url' => \App\Filament\Pages\PickList::getUrl()]);
        }
        $order = ['Outbound Order', 'Pick List', 'Konfirmasi Pengambilan', 'Konfirmasi Keluar Gudang'];
        $links = $links->sortBy(fn ($link) => array_search($link['label'], $order));
    }
    if ($groupLabel === 'Outbound') $module = null;
    if ($groupLabel === 'Pengaturan') {
        $order = ['Pengaturan', 'Users'];
        $links = $links->sortBy(fn ($link) => array_search($link['label'], $order));
    }
@endphp
@if ($module)
    <nav class="kent-module-navigation" aria-label="Navigasi {{ $groupLabel }}">
        <x-filament::tabs class="kent-module-tabs">
            @foreach ($links as $link)
                @php($isActive = parse_url($link['url'], PHP_URL_PATH) === parse_url($activeUrl, PHP_URL_PATH))
                <x-filament::tabs.item tag="a" :href="$link['url']" :active="$isActive"
                    :aria-current="$isActive ? 'page' : null" :spa-mode="$groupLabel !== 'Pengaturan'">
                    {{ $link['label'] }}
                </x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
    </nav>
@endif

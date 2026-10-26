@props([
    'navigation',
])

@php
    $openSidebarClasses = 'fi-sidebar-open w-[--sidebar-width] translate-x-0 shadow-xl ring-1 ring-gray-950/5 dark:ring-white/10 rtl:-translate-x-0';
    $isRtl = __('filament-panels::layout.direction') === 'rtl';
@endphp

{{-- format-ignore-start --}}
<aside
    id="kent-main-sidebar"
    x-data="{}"
    @if (filament()->isSidebarCollapsibleOnDesktop() && (! filament()->hasTopNavigation()))
        x-cloak
        x-bind:class="
            $store.sidebar.isOpen
                ? @js($openSidebarClasses . ' ' . 'lg:sticky')
                : '-translate-x-full rtl:translate-x-full lg:sticky lg:translate-x-0 rtl:lg:-translate-x-0'
        "
    @else
        @if (filament()->hasTopNavigation())
            x-cloak
            x-bind:class="$store.sidebar.isOpen ? @js($openSidebarClasses) : '-translate-x-full rtl:translate-x-full'"
        @elseif (filament()->isSidebarFullyCollapsibleOnDesktop())
            x-cloak
            x-bind:class="$store.sidebar.isOpen ? @js($openSidebarClasses . ' ' . 'lg:sticky') : '-translate-x-full rtl:translate-x-full'"
        @else
            x-cloak="-lg"
            x-bind:class="
                $store.sidebar.isOpen
                    ? @js($openSidebarClasses . ' ' . 'lg:sticky')
                    : 'w-[--sidebar-width] -translate-x-full rtl:translate-x-full lg:sticky'
            "
        @endif
    @endif
    {{
        $attributes->class([
            'fi-sidebar fixed inset-y-0 start-0 z-30 flex flex-col h-screen content-start bg-white transition-all dark:bg-gray-900 lg:z-0 lg:bg-transparent lg:shadow-none lg:ring-0 dark:lg:bg-transparent',
            'lg:translate-x-0 rtl:lg:-translate-x-0' => ! (filament()->isSidebarCollapsibleOnDesktop() || filament()->isSidebarFullyCollapsibleOnDesktop() || filament()->hasTopNavigation()),
            'lg:-translate-x-full rtl:lg:translate-x-full' => filament()->hasTopNavigation(),
        ])
    }}
>
    <header class="fi-sidebar-header kent-sidebar-brand">
        <a href="{{ filament()->getHomeUrl() ?? filament()->getUrl() }}" wire:navigate aria-label="PT Kent Coldstorage Jakarta">
            <x-filament-panels::logo />
        </a>
    </header>

    @php
        $settingsGroup = collect($navigation)->first(fn ($group) => $group->getLabel() === 'Pengaturan');
        $shownCategories = [];
    @endphp
    <nav class="fi-sidebar-nav" aria-label="Modul utama">
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::SIDEBAR_NAV_START) }}
        @if (filament()->hasTenancy() && filament()->hasTenantMenu())
            <x-filament-panels::tenant-menu />
        @endif
        <ul class="fi-sidebar-nav-groups">
            @foreach ($navigation as $group)
                @continue($group->getLabel() === 'Pengaturan')
                @php
                    $category = match ($group->getLabel()) {
                        'Inbound', 'Cage', 'Warehouse', 'Outbound', 'Laporan', 'Invoicing' => 'Operasional',
                        'Master Data' => 'Pengelolaan',
                        default => null,
                    };
                @endphp
                @if ($category && ! isset($shownCategories[$category]))
                    @php($shownCategories[$category] = true)
                    <li class="kent-nav-category" role="presentation"><span>{{ $category }}</span></li>
                @endif
                <x-filament-panels::sidebar.group
                    :active="$group->isActive()"
                    :collapsible="$group->isCollapsible()"
                    :icon="$group->getIcon()"
                    :items="$group->getItems()"
                    :label="$group->getLabel()"
                    :attributes="\Filament\Support\prepare_inherited_attributes($group->getExtraSidebarAttributeBag())"
                />
            @endforeach
        </ul>
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::SIDEBAR_NAV_END) }}
    </nav>
    <div class="kent-sidebar-footer">
        @if ($settingsGroup)
            <ul>
                <x-filament-panels::sidebar.group
                    :active="$settingsGroup->isActive()"
                    :icon="$settingsGroup->getIcon()"
                    :items="$settingsGroup->getItems()"
                    :label="$settingsGroup->getLabel()"
                />
            </ul>
        @endif
        <p class="kent-sidebar-caption"><span aria-hidden="true"></span>PT Kent · Jakarta</p>
    </div>

    {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::SIDEBAR_FOOTER) }}
</aside>
{{-- format-ignore-end --}}

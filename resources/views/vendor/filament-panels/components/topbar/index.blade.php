{{--
    Override sitewide (2026-09-03) dari
    vendor/filament/filament/resources/views/components/topbar/index.blade.php
    -- HANYA satu blok baru yang ditambah (ditandai "WMS: judul halaman +
    jam" di bawah), sisanya persis sama dengan aslinya (tombol toggle
    sidebar, search, notifikasi, user-menu -- TIDAK diubah logic-nya sama
    sekali). File view Laravel resmi (resources/views/vendor/{namespace}/...
    otomatis menang dari path package aslinya, sama pola dengan override
    header/pagination/user-menu sebelumnya) -- bukan hack, bukan modif
    vendor/ langsung.

    User minta topbar mirip referensi (Ocean AI Management System, lihat
    screenshot "Port Schedule / Logistik" + jam "10:43 WIB" + tanggal) --
    judul+subjudul halaman & jam berjalan ditambah di topbar. `$this` di
    sini merujuk ke Page/Livewire component yang sedang dirender --
    SUDAH terbukti tersedia di anonymous component sejenis (lihat
    header/index.blade.php override, `$this->getRenderHookScopes()` di
    file ASLI Filament sendiri sudah lebih dulu mengandalkan ini),
    dipakai `$this->getHeading()`/`getSubheading()` yang ada di semua
    Page (custom Page maupun Resource page, base class yang sama).

    App ini pakai sidebar nav (bukan top nav, `hasTopNavigation()` ==
    false) -- blok logo+menu horizontal bawaan Filament di topbar TIDAK
    PERNAH render di app ini sama sekali (cabang `@if` di bawah selalu
    false), jadi ruang tengah topbar SELALU kosong sebelum ini -- aman
    diisi tanpa bentrok elemen lain.

    KOREKSI (dua percobaan gagal sebelum akhirnya benar): `$this` dicoba
    duluan -- GAGAL ("Using $this when not in object context"), karena
    topbar di-render dari `layout/index.blade.php` (LAYOUT LUAR, lewat
    `View::layout()` Livewire -- render pass TERPISAH dari komponen
    Livewire-nya sendiri, beda dari header/index.blade.php yang
    di-include LANGSUNG dari dalam template Page). `\Livewire\Livewire::
    current()` dicoba berikutnya -- JUGA gagal, balik NULL saat full-page
    render (bukan cuma partial update). Solusi yang benar: `layout/
    index.blade.php` SENDIRI sudah punya `$livewire` di scope-nya
    (dipakai buat `layout.base :livewire="$livewire"` & render hook
    scopes bawaan Filament) -- tinggal diteruskan sebagai prop `:livewire`
    ke topbar (lihat override layout/index.blade.php, SATU baris beda
    dari aslinya), bukan ditebak ulang dari dalam topbar.
--}}
@props([
    'navigation',
    'livewire' => null,
])

<div
    {{
        $attributes->class([
            'fi-topbar sticky top-0 z-20 overflow-x-clip',
            'fi-topbar-with-navigation' => filament()->hasTopNavigation(),
        ])
    }}
>
    <nav
        class="flex h-16 items-center gap-x-4 bg-white px-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 md:px-6 lg:px-8"
    >
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::TOPBAR_START) }}

        @if (filament()->hasNavigation())
            <x-filament::icon-button
                color="gray"
                icon="heroicon-o-bars-3"
                icon-alias="panels::topbar.open-sidebar-button"
                icon-size="lg"
                :label="__('filament-panels::layout.actions.sidebar.expand.label')"
                x-cloak
                x-data="{}"
                x-on:click="$store.sidebar.open()"
                x-show="! $store.sidebar.isOpen"
                @class([
                    'fi-topbar-open-sidebar-btn',
                    'lg:hidden' => (! filament()->isSidebarFullyCollapsibleOnDesktop()) || filament()->isSidebarCollapsibleOnDesktop(),
                ])
            />

            <x-filament::icon-button
                color="gray"
                icon="heroicon-o-x-mark"
                icon-alias="panels::topbar.close-sidebar-button"
                icon-size="lg"
                :label="__('filament-panels::layout.actions.sidebar.collapse.label')"
                x-cloak
                x-data="{}"
                x-on:click="$store.sidebar.close()"
                x-show="$store.sidebar.isOpen"
                class="fi-topbar-close-sidebar-btn lg:hidden"
            />
        @endif

        @if (filament()->hasTopNavigation() || (! filament()->hasNavigation()))
            <div class="me-6 hidden lg:flex">
                @if ($homeUrl = filament()->getHomeUrl())
                    <a {{ \Filament\Support\generate_href_html($homeUrl) }}>
                        <x-filament-panels::logo />
                    </a>
                @else
                    <x-filament-panels::logo />
                @endif
            </div>

            @if (filament()->hasTenancy() && filament()->hasTenantMenu())
                <x-filament-panels::tenant-menu class="hidden lg:block" />
            @endif

            @if (filament()->hasNavigation())
                <ul class="me-4 hidden items-center gap-x-4 lg:flex">
                    @foreach ($navigation as $group)
                        @if ($groupLabel = $group->getLabel())
                            <x-filament::dropdown
                                placement="bottom-start"
                                teleport
                                :attributes="\Filament\Support\prepare_inherited_attributes($group->getExtraTopbarAttributeBag())"
                            >
                                <x-slot name="trigger">
                                    <x-filament-panels::topbar.item
                                        :active="$group->isActive()"
                                        :icon="$group->getIcon()"
                                    >
                                        {{ $groupLabel }}
                                    </x-filament-panels::topbar.item>
                                </x-slot>

                                @php
                                    $lists = [];

                                    foreach ($group->getItems() as $item) {
                                        if ($childItems = $item->getChildItems()) {
                                            $lists[] = [
                                                $item,
                                                ...$childItems,
                                            ];
                                            $lists[] = [];

                                            continue;
                                        }

                                        if (empty($lists)) {
                                            $lists[] = [$item];

                                            continue;
                                        }

                                        $lists[count($lists) - 1][] = $item;
                                    }

                                    if (empty($lists[count($lists) - 1])) {
                                        array_pop($lists);
                                    }
                                @endphp

                                @foreach ($lists as $list)
                                    <x-filament::dropdown.list>
                                        @foreach ($list as $item)
                                            @php
                                                $itemIsActive = $item->isActive();
                                            @endphp

                                            <x-filament::dropdown.list.item
                                                :badge="$item->getBadge()"
                                                :badge-color="$item->getBadgeColor()"
                                                :badge-tooltip="$item->getBadgeTooltip()"
                                                :color="$itemIsActive ? 'primary' : 'gray'"
                                                :href="$item->getUrl()"
                                                :icon="$itemIsActive ? ($item->getActiveIcon() ?? $item->getIcon()) : $item->getIcon()"
                                                tag="a"
                                                :target="$item->shouldOpenUrlInNewTab() ? '_blank' : null"
                                            >
                                                {{ $item->getLabel() }}
                                            </x-filament::dropdown.list.item>
                                        @endforeach
                                    </x-filament::dropdown.list>
                                @endforeach
                            </x-filament::dropdown>
                        @else
                            @foreach ($group->getItems() as $item)
                                <x-filament-panels::topbar.item
                                    :active="$item->isActive()"
                                    :active-icon="$item->getActiveIcon()"
                                    :badge="$item->getBadge()"
                                    :badge-color="$item->getBadgeColor()"
                                    :badge-tooltip="$item->getBadgeTooltip()"
                                    :icon="$item->getIcon()"
                                    :should-open-url-in-new-tab="$item->shouldOpenUrlInNewTab()"
                                    :url="$item->getUrl()"
                                >
                                    {{ $item->getLabel() }}
                                </x-filament-panels::topbar.item>
                            @endforeach
                        @endif
                    @endforeach
                </ul>
            @endif
        @endif

        {{-- WMS: judul halaman + jam (2026-09-03) -- lihat docblock di
             atas kenapa \Livewire\Livewire::current() dipakai, bukan
             $this. --}}
        @php
            $wmsHeading = $livewire && method_exists($livewire, 'getHeading') ? $livewire->getHeading() : null;
            $wmsSubheading = $livewire && method_exists($livewire, 'getSubheading') ? $livewire->getSubheading() : null;
        @endphp

        @if (filled($wmsHeading))
            <div class="wms-topbar-heading hidden md:block">
                <p class="wms-topbar-heading__title">{{ $wmsHeading }}</p>
                @if (filled($wmsSubheading))
                    <p class="wms-topbar-heading__subtitle">{{ $wmsSubheading }}</p>
                @endif
            </div>
        @endif

        <div
            class="wms-topbar-clock hidden lg:block"
            x-data="{
                now: new Date(),
                clockTimer: null,
                init() {
                    this.clockTimer = setInterval(() => this.tick(), 1000)
                },
                destroy() {
                    clearInterval(this.clockTimer)
                },
                tick() {
                    this.now = new Date()
                },
            }"
        >
            <p class="wms-topbar-clock__time" x-text="now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', hour12: false }) + ' WIB'"></p>
            <p class="wms-topbar-clock__date" x-text="now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })"></p>
        </div>

        <div
            @if (filament()->hasTenancy())
                x-persist="topbar.end.panel-{{ filament()->getId() }}.tenant-{{ filament()->getTenant()?->getKey() }}"
            @else
                x-persist="topbar.end.panel-{{ filament()->getId() }}"
            @endif
            class="wms-topbar-actions ms-auto flex items-center gap-x-4"
        >
            {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::GLOBAL_SEARCH_BEFORE) }}

            @if (filament()->isGlobalSearchEnabled())
                @livewire(Filament\Livewire\GlobalSearch::class)
            @endif

            {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::GLOBAL_SEARCH_AFTER) }}

            @if (filament()->auth()->check())
                @if (filament()->hasDatabaseNotifications())
                    @livewire(Filament\Livewire\DatabaseNotifications::class, [
                        'lazy' => filament()->hasLazyLoadedDatabaseNotifications(),
                    ])
                @endif

                <x-filament-panels::user-menu />
            @endif
        </div>

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::TOPBAR_END) }}
    </nav>
</div>

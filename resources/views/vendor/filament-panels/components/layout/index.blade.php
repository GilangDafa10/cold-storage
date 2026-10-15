{{--
    2026-10-15: shared shell also closes the mobile drawer on breakpoint
    changes/Escape, removes its listener on SPA teardown, and traps focus
    only while the handheld drawer is open. Filament still owns navigation.

    Override sitewide (2026-09-03) dari
    vendor/filament/filament/resources/views/components/layout/index.blade.php
    -- HANYA SATU baris yang diubah (ditandai di bawah, ":livewire" baru
    di tag <x-filament-panels::topbar>), sisanya persis sama dengan
    aslinya. File view Laravel resmi (resources/views/vendor/{namespace}/...
    otomatis menang dari path package aslinya, sama pola dengan override
    header/pagination/user-menu/topbar sebelumnya) -- bukan hack, bukan
    modif vendor/ langsung.

    Alasan override ini ADA: resources/views/vendor/filament-panels/
    components/topbar/index.blade.php (override lain, untuk nampilin
    judul halaman + jam) butuh tahu Page/Livewire component mana yang
    lagi aktif -- `$this` TIDAK BISA dipakai di sana (topbar di-render
    dari LAYOUT LUAR ini, bukan langsung dari dalam template Page,
    dibuktikan langsung: "Using $this when not in object context").
    `\Livewire\Livewire::current()` JUGA dicoba, JUGA gagal (balik NULL
    saat full-page render, bukan cuma partial update -- kemungkinan
    component stack Livewire sudah kepop sebelum HTML lengkap
    disatukan). Satu-satunya sumber yang TERBUKTI benar adalah `$livewire`
    di file INI SENDIRI (dipakai `layout.base :livewire="$livewire"` &
    render hook `scopes: $livewire?->getRenderHookScopes()` di bawah,
    keduanya dari Filament asli) -- tinggal diteruskan sebagai prop ke
    topbar, bukan ditebak ulang di dalam topbar.
--}}
@php
    use Filament\Support\Enums\MaxWidth;

    $navigation = filament()->getNavigation();
    $livewire ??= null;
@endphp

<x-filament-panels::layout.base :livewire="$livewire">
    {{-- The sidebar is after the page content in the markup to fix issues with page content overlapping dropdown content from the sidebar. --}}
    <div
        @class([
            'fi-layout flex min-h-screen w-full flex-row-reverse overflow-x-clip',
            'wms-workspace-screen' => ! ($livewire instanceof \App\Filament\Pages\Dashboard),
        ])
        x-data="{
            isMobile: window.innerWidth < 1024,
            mediaQuery: null,
            viewportListener: null,
            init() {
                this.mediaQuery = window.matchMedia('(max-width: 1023px)')
                this.viewportListener = (event) => {
                    this.isMobile = event.matches
                    if (this.isMobile) this.$store.sidebar.close()
                }
                this.mediaQuery.addEventListener('change', this.viewportListener)
                if (this.isMobile) this.$store.sidebar.close()
            },
            destroy() {
                this.mediaQuery?.removeEventListener('change', this.viewportListener)
            },
        }"
        x-on:keydown.escape.window="if (isMobile) $store.sidebar.close()"
    >
        <div
            @if (filament()->isSidebarCollapsibleOnDesktop())
                x-data="{}"
                x-bind:class="{
                    'fi-main-ctn-sidebar-open': $store.sidebar.isOpen,
                }"
                x-bind:style="'display: flex; opacity:1;'" {{-- Mimics `x-cloak`, as using `x-cloak` causes visual issues with chart widgets --}}
            @elseif (filament()->isSidebarFullyCollapsibleOnDesktop())
                x-data="{}"
                x-bind:class="{
                    'fi-main-ctn-sidebar-open': $store.sidebar.isOpen,
                }"
                x-bind:style="'display: flex; opacity:1;'" {{-- Mimics `x-cloak`, as using `x-cloak` causes visual issues with chart widgets --}}
            @elseif (! (filament()->isSidebarCollapsibleOnDesktop() || filament()->isSidebarFullyCollapsibleOnDesktop() || filament()->hasTopNavigation() || (! filament()->hasNavigation())))
                x-data="{}"
                x-bind:style="'display: flex; opacity:1;'" {{-- Mimics `x-cloak`, as using `x-cloak` causes visual issues with chart widgets --}}
            @endif
            @class([
                'fi-main-ctn w-screen flex-1 flex-col',
                'h-full opacity-0 transition-all' => filament()->isSidebarCollapsibleOnDesktop() || filament()->isSidebarFullyCollapsibleOnDesktop(),
                'opacity-0' => ! (filament()->isSidebarCollapsibleOnDesktop() || filament()->isSidebarFullyCollapsibleOnDesktop() || filament()->hasTopNavigation() || (! filament()->hasNavigation())),
                'flex' => filament()->hasTopNavigation() || (! filament()->hasNavigation()),
            ])
        >
            @if (filament()->hasTopbar())
                {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::TOPBAR_BEFORE, scopes: $livewire?->getRenderHookScopes()) }}

                {{-- WMS (2026-09-03): satu-satunya baris yang beda dari
                     aslinya -- :livewire diteruskan ke topbar, lihat
                     docblock di atas. --}}
                <x-filament-panels::topbar :navigation="$navigation" :livewire="$livewire" />

                {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::TOPBAR_AFTER, scopes: $livewire?->getRenderHookScopes()) }}
            @endif

            {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::CONTENT_BEFORE, scopes: $livewire?->getRenderHookScopes()) }}

            <main
                @class([
                    'fi-main mx-auto h-full w-full px-4 md:px-6 lg:px-8',
                    match ($maxContentWidth ??= (filament()->getMaxContentWidth() ?? MaxWidth::SevenExtraLarge)) {
                        MaxWidth::ExtraSmall, 'xs' => 'max-w-xs',
                        MaxWidth::Small, 'sm' => 'max-w-sm',
                        MaxWidth::Medium, 'md' => 'max-w-md',
                        MaxWidth::Large, 'lg' => 'max-w-lg',
                        MaxWidth::ExtraLarge, 'xl' => 'max-w-xl',
                        MaxWidth::TwoExtraLarge, '2xl' => 'max-w-2xl',
                        MaxWidth::ThreeExtraLarge, '3xl' => 'max-w-3xl',
                        MaxWidth::FourExtraLarge, '4xl' => 'max-w-4xl',
                        MaxWidth::FiveExtraLarge, '5xl' => 'max-w-5xl',
                        MaxWidth::SixExtraLarge, '6xl' => 'max-w-6xl',
                        MaxWidth::SevenExtraLarge, '7xl' => 'max-w-7xl',
                        MaxWidth::Full, 'full' => 'max-w-full',
                        MaxWidth::MinContent, 'min' => 'max-w-min',
                        MaxWidth::MaxContent, 'max' => 'max-w-max',
                        MaxWidth::FitContent, 'fit' => 'max-w-fit',
                        MaxWidth::Prose, 'prose' => 'max-w-prose',
                        MaxWidth::ScreenSmall, 'screen-sm' => 'max-w-screen-sm',
                        MaxWidth::ScreenMedium, 'screen-md' => 'max-w-screen-md',
                        MaxWidth::ScreenLarge, 'screen-lg' => 'max-w-screen-lg',
                        MaxWidth::ScreenExtraLarge, 'screen-xl' => 'max-w-screen-xl',
                        MaxWidth::ScreenTwoExtraLarge, 'screen-2xl' => 'max-w-screen-2xl',
                        default => $maxContentWidth,
                    },
                ])
            >
                {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::CONTENT_START, scopes: $livewire?->getRenderHookScopes()) }}

                {{ $slot }}

                {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::CONTENT_END, scopes: $livewire?->getRenderHookScopes()) }}
            </main>

            {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::CONTENT_AFTER, scopes: $livewire?->getRenderHookScopes()) }}

            {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::FOOTER, scopes: $livewire?->getRenderHookScopes()) }}
        </div>

        @if (filament()->hasNavigation())
            <div
                x-cloak
                x-data="{}"
                x-on:click="$store.sidebar.close()"
                x-show="$store.sidebar.isOpen"
                x-transition.opacity.300ms
                class="fi-sidebar-close-overlay fixed inset-0 z-30 bg-gray-950/50 transition duration-500 dark:bg-gray-950/75 lg:hidden"
            ></div>

            <x-filament-panels::sidebar
                :navigation="$navigation"
                class="fi-main-sidebar"
                aria-label="Navigasi utama"
                x-trap.inert.noscroll="$store.sidebar.isOpen && isMobile"
            />

            <script data-navigate-once>
                document.addEventListener('livewire:navigated', () => {
                    setTimeout(() => {
                        let activeSidebarItem = document.querySelector(
                            '.fi-main-sidebar .fi-sidebar-item.fi-active',
                        )

                        if (
                            !activeSidebarItem ||
                            activeSidebarItem.offsetParent === null
                        ) {
                            activeSidebarItem = document.querySelector(
                                '.fi-main-sidebar .fi-sidebar-group.fi-active',
                            )
                        }

                        if (
                            !activeSidebarItem ||
                            activeSidebarItem.offsetParent === null
                        ) {
                            return
                        }

                        const sidebarWrapper = document.querySelector(
                            '.fi-main-sidebar .fi-sidebar-nav',
                        )

                        if (!sidebarWrapper) {
                            return
                        }

                        sidebarWrapper.scrollTo(
                            0,
                            activeSidebarItem.offsetTop -
                                window.innerHeight / 2,
                        )
                    }, 10)
                })
            </script>
        @endif
    </div>
</x-filament-panels::layout.base>

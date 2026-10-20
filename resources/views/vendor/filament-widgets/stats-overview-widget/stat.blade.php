{{--
    Override sitewide (2026-09-03, "home dibagusin lagi") dari
    vendor/filament/widgets/resources/views/stats-overview-widget/stat.blade.php
    -- struktur & fungsionalitas ASLI (chart, description icon/color, url
    tag <a>/<div>, x-load chart Alpine) TIDAK disentuh sama sekali, cuma
    tampilan icon & garis aksen atas yang ditambah. File view Laravel
    resmi (resources/views/vendor/{namespace}/... otomatis menang dari
    path package aslinya, sama pola dengan override header/topbar/
    layout/user-menu/pagination sebelumnya) -- bukan hack, bukan modif
    vendor/ langsung.

    Kenapa ini disentuh (bukan cuma widget Dashboard-nya sendiri): SEMUA
    Stat card di app ini (Dashboard, Inbound/Outbound/Invoicing Overview,
    dst) lewat komponen bawaan ini -- icon aslinya cuma abu-abu kecil
    polos di sebelah label (lihat `getIcon()` asli, `text-gray-400`
    fixed, TIDAK ikut warna Stat::color() sama sekali), garis aksen di
    atas kartu juga tidak ada bawaannya. Diganti jadi badge kotak
    rounded berwarna (ikut Stat::color(), fallback abu-abu kalau warna
    tidak di-set) + garis aksen tipis di tepi atas kartu -- pola umum
    dashboard modern, sekaligus otomatis konsisten di semua Stat card
    lain se-app, bukan Dashboard doang.

    Warna badge/aksen pakai `Filament\Support\get_color_css_variables()`
    (helper resmi Filament, PERSIS pola yang sudah dipakai file ASLI ini
    sendiri untuk descriptionIcon/chart di bawah) -- BUKAN class Tailwind
    literal (mis. `bg-primary-100`) yang berisiko kena bug "invisible
    colors" yang sudah didokumentasikan panjang lebar di
    AdminPanelProvider (compiled CSS Filament cuma berisi class yang
    kebetulan dipakai Filament sendiri).
--}}
@php
    use Filament\Support\Enums\IconPosition;
    use Filament\Support\Facades\FilamentView;

    $statColor = $getColor() ?? 'gray';
    $chartColor = $getChartColor() ?? 'gray';
    $descriptionColor = $getDescriptionColor() ?? 'gray';
    $descriptionIcon = $getDescriptionIcon();
    $descriptionIconPosition = $getDescriptionIconPosition();
    $url = $getUrl();
    $tag = $url ? 'a' : 'div';
    $dataChecksum = $generateDataChecksum();

    $descriptionIconClasses = \Illuminate\Support\Arr::toCssClasses([
        'fi-wi-stats-overview-stat-description-icon h-5 w-5',
        match ($descriptionColor) {
            'gray' => 'text-gray-400 dark:text-gray-500',
            default => 'text-custom-500',
        },
    ]);

    $descriptionIconStyles = \Illuminate\Support\Arr::toCssStyles([
        \Filament\Support\get_color_css_variables(
            $descriptionColor,
            shades: [500],
            alias: 'widgets::stats-overview-widget.stat.description.icon',
        ) => $descriptionColor !== 'gray',
    ]);

    $iconBadgeStyles = \Illuminate\Support\Arr::toCssStyles([
        \Filament\Support\get_color_css_variables(
            $statColor,
            shades: [100, 600],
            alias: 'wms.stats-overview-widget.stat.icon-badge',
        ) => $statColor !== 'gray',
    ]);

    // Bug ditemukan & diperbaiki (2026-09-03, dicek langsung ke HTML
    // yang benar-benar dirender via Livewire::test(), bukan diasumsikan
    // aman): sebelumnya shade yang di-request di sini [400, 600] TIDAK
    // COCOK dengan --c-500 yang dipakai di background-color di bawah --
    // --c-500 tidak pernah ke-define sama sekali, garis aksen jadi
    // transparent/tidak kelihatan (var() ke custom property yang tidak
    // ada = invalid, browser jatuh ke nilai awal, BUKAN error yang
    // kelihatan). shade yang di-request sekarang PERSIS shade yang
    // dipakai (500 saja, cukup untuk satu warna solid).
    $accentStyles = \Illuminate\Support\Arr::toCssStyles([
        \Filament\Support\get_color_css_variables(
            $statColor,
            shades: [500],
            alias: 'wms.stats-overview-widget.stat.accent',
        ) => $statColor !== 'gray',
    ]);
@endphp

<{!! $tag !!}
    @if ($url)
        {{ \Filament\Support\generate_href_html($url, $shouldOpenUrlInNewTab()) }}
    @endif
    {{
        $getExtraAttributeBag()
            ->class([
                'fi-wi-stats-overview-stat wms-stat relative overflow-hidden rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10',
            ])
    }}
>
    {{-- Garis aksen atas -- warna ikut Stat::color(), abu-abu netral
         kalau tidak di-set (bukan hilang total, tetap ada elemen
         strukturnya biar tinggi kartu konsisten). --}}
    <div
        @class([
            'wms-stat-accent absolute inset-x-0 top-0 h-1',
            'bg-gray-200 dark:bg-gray-700' => $statColor === 'gray',
            'fi-color-custom' => $statColor !== 'gray',
        ])
        style="{{ $accentStyles }}{{ $statColor !== 'gray' ? ' background-color: rgb(var(--c-500));' : '' }}"
    ></div>

    <div class="wms-stat-content grid gap-y-3">
        <div class="wms-stat-heading flex items-start justify-between gap-x-3">
            <span
                class="fi-wi-stats-overview-stat-label text-sm font-medium text-gray-500 dark:text-gray-400"
            >
                {{ $getLabel() }}
            </span>

            @if ($icon = $getIcon())
                <span
                    @class([
                        'wms-stat-icon-badge flex h-10 w-10 shrink-0 items-center justify-center rounded-lg',
                        'bg-gray-100 dark:bg-gray-800' => $statColor === 'gray',
                        'fi-color-custom' => $statColor !== 'gray',
                    ])
                    style="{{ $iconBadgeStyles }}{{ $statColor !== 'gray' ? ' background-color: rgb(var(--c-100));' : '' }}"
                >
                    <x-filament::icon
                        :icon="$icon"
                        @class([
                            'fi-wi-stats-overview-stat-icon h-5 w-5',
                            'text-gray-500 dark:text-gray-400' => $statColor === 'gray',
                        ])
                        style="{{ $statColor !== 'gray' ? 'color: rgb(var(--c-600));' : '' }}"
                    />
                </span>
            @endif
        </div>

        <div
            class="fi-wi-stats-overview-stat-value text-3xl font-semibold tracking-tight text-gray-950 dark:text-white"
        >
            {{ $getValue() }}
        </div>

        @if (filled($description = $getDescription()))
            <div class="wms-stat-description flex items-center gap-x-1">
                @if ($descriptionIcon && in_array($descriptionIconPosition, [IconPosition::Before, 'before']))
                    <x-filament::icon
                        :icon="$descriptionIcon"
                        :class="$descriptionIconClasses"
                        :style="$descriptionIconStyles"
                    />
                @endif

                <span
                    @class([
                        'fi-wi-stats-overview-stat-description text-sm',
                        match ($descriptionColor) {
                            'gray' => 'text-gray-500 dark:text-gray-400',
                            default => 'fi-color-custom text-custom-600 dark:text-custom-400',
                        },
                        is_string($descriptionColor) ? "fi-color-{$descriptionColor}" : null,
                    ])
                    @style([
                        \Filament\Support\get_color_css_variables(
                            $descriptionColor,
                            shades: [400, 600],
                            alias: 'widgets::stats-overview-widget.stat.description',
                        ) => $descriptionColor !== 'gray',
                    ])
                >
                    {{ $description }}
                </span>

                @if ($descriptionIcon && in_array($descriptionIconPosition, [IconPosition::After, 'after']))
                    <x-filament::icon
                        :icon="$descriptionIcon"
                        :class="$descriptionIconClasses"
                        :style="$descriptionIconStyles"
                    />
                @endif

                @if (is_numeric($occupancy = $getExtraAttributes()['data-occupancy'] ?? null))
                    <div class="wms-kpi-occupancy" role="progressbar" aria-label="Okupansi Keseluruhan" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ max(0, min(100, (float) $occupancy)) }}" aria-valuetext="{{ $occupancy }}%">
                        <span style="width: {{ max(0, min(100, (float) $occupancy)) }}%"></span>
                    </div>
                @endif
            </div>
        @endif
    </div>

    @if ($chart = $getChart())
        {{-- An empty function to initialize the Alpine component with until it's loaded with `x-load`. This removes the need for `x-ignore`, allowing the chart to be updated via Livewire polling. --}}
        <div x-data="{ statsOverviewStatChart: function () {} }">
            <div
                @if (FilamentView::hasSpaMode())
                    x-load="visible"
                @else
                    x-load
                @endif
                x-load-src="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc('stats-overview/stat/chart', 'filament/widgets') }}"
                x-data="statsOverviewStatChart({
                            dataChecksum: @js($dataChecksum),
                            labels: @js(array_keys($chart)),
                            values: @js(array_values($chart)),
                        })"
                @class([
                    'fi-wi-stats-overview-stat-chart absolute inset-x-0 bottom-0 overflow-hidden rounded-b-xl',
                    match ($chartColor) {
                        'gray' => null,
                        default => 'fi-color-custom',
                    },
                    is_string($chartColor) ? "fi-color-{$chartColor}" : null,
                ])
                @style([
                    \Filament\Support\get_color_css_variables(
                        $chartColor,
                        shades: [50, 400, 500],
                        alias: 'widgets::stats-overview-widget.stat.chart',
                    ) => $chartColor !== 'gray',
                ])
            >
                <canvas x-ref="canvas" class="h-6"></canvas>

                <span
                    x-ref="backgroundColorElement"
                    @class([
                        match ($chartColor) {
                            'gray' => 'text-gray-100 dark:text-gray-800',
                            default => 'text-custom-50 dark:text-custom-400/10',
                        },
                    ])
                ></span>

                <span
                    x-ref="borderColorElement"
                    @class([
                        match ($chartColor) {
                            'gray' => 'text-gray-400',
                            default => 'text-custom-500 dark:text-custom-400',
                        },
                    ])
                ></span>
            </div>
        </div>
    @endif
</{!! $tag !!}>

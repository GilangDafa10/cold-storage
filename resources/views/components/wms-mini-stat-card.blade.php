{{--
    Kartu angka ringkas (2026-09-03, "halaman lain dibuat eye catching
    juga") -- dipakai di MasterDataOverview & LaporanOverview, kartu
    angka polos (bukan lewat StatsOverviewWidget resmi karena datanya
    murni hitungan statis tanpa chart/sparkline, lihat komentar di
    MasterDataOverview.php kenapa sengaja tidak dijadikan widget).
    Tampilannya SENGAJA disamakan persis dengan Stat card asli (badge
    ikon + garis aksen atas, lihat resources/views/vendor/filament-widgets/
    stats-overview-widget/stat.blade.php) supaya halaman-halaman ini
    tidak kelihatan beda gaya dari Dashboard/Overview lain yang sudah
    pakai StatsOverviewWidget.

    Prop:
    - icon, label, value (wajib)
    - color: nama warna Filament (default 'primary')
    - href (opsional): kalau diisi, seluruh kartu jadi link (tag <a>,
      dipakai MasterDataOverview -- kartu-nya sendiri yang jadi tautan
      ke resource, bukan cuma tampilan angka). Kalau kosong, tag <div>
      polos (dipakai LaporanOverview -- di sana link terpisah, section
      "Laporan Lain" di bawahnya).

    laporan-overview.blade.php SEBELUMNYA pakai warna Tailwind mentah
    (bg-blue-50, bg-amber-50, bg-green-50, bg-purple-50) yang TIDAK
    konsisten dengan palet resmi app (primary/success/warning/danger/
    info/gray, lihat AdminPanelProvider::colors()) -- ungu (purple)
    khususnya bukan bagian dari palet sama sekali. Migrasi ke komponen
    ini SEKALIAN memperbaiki itu (dipetakan ke warna semantik yang
    sudah dipakai konsisten di tempat lain, mis. Outbound = 'success'
    persis seperti App\Filament\Widgets\OperationalOverviewWidget).
--}}
@props([
    'icon',
    'label',
    'value',
    'color' => 'primary',
    'href' => null,
])

@php
    $tag = $href ? 'a' : 'div';

    $badgeStyles = \Illuminate\Support\Arr::toCssStyles([
        \Filament\Support\get_color_css_variables(
            $color,
            shades: [100, 600],
            alias: 'wms.mini-stat-card.icon-badge',
        ) => $color !== 'gray',
    ]);

    $accentStyles = \Illuminate\Support\Arr::toCssStyles([
        \Filament\Support\get_color_css_variables(
            $color,
            shades: [500],
            alias: 'wms.mini-stat-card.accent',
        ) => $color !== 'gray',
    ]);
@endphp

<{!! $tag !!}
    @if ($href)
        href="{{ $href }}"
    @endif
    {{
        $attributes->class([
            'wms-animate-in wms-stat relative overflow-hidden rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200',
            'wms-hover-ring-primary transition' => (bool) $href,
        ])
    }}
>
    <div
        @class([
            'wms-stat-accent absolute inset-x-0 top-0 h-1',
            'bg-gray-200' => $color === 'gray',
            'fi-color-custom' => $color !== 'gray',
        ])
        style="{{ $accentStyles }}{{ $color !== 'gray' ? ' background-color: rgb(var(--c-500));' : '' }}"
    ></div>

    <div class="flex items-center gap-4">
        <span
            @class([
                'flex h-12 w-12 shrink-0 items-center justify-center rounded-lg',
                'bg-gray-100' => $color === 'gray',
                'fi-color-custom' => $color !== 'gray',
            ])
            style="{{ $badgeStyles }}{{ $color !== 'gray' ? ' background-color: rgb(var(--c-100));' : '' }}"
        >
            <x-filament::icon
                :icon="$icon"
                @class([
                    'h-6 w-6',
                    'text-gray-500' => $color === 'gray',
                ])
                style="{{ $color !== 'gray' ? 'color: rgb(var(--c-600));' : '' }}"
            />
        </span>

        <div>
            <p class="text-sm text-gray-500">{{ $label }}</p>
            <p class="text-3xl font-bold text-gray-950">{{ $value }}</p>
        </div>
    </div>
</{!! $tag !!}>

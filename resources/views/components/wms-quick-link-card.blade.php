{{--
    Kartu tautan cepat (2026-09-03, "halaman lain dibuat eye catching
    juga") -- dipakai di 6 halaman Overview (Inbound/Outbound/Invoicing/
    Putaway/MasterData/Laporan), sebelumnya markup `<a>` yang di-copy-
    paste ~19 kali dengan class yang sama persis. Diekstrak jadi satu
    komponen supaya (1) konsisten otomatis di semua tempat, (2) badge
    ikon berwarna sekarang ikut pola yang sama dengan Stat card
    (lihat resources/views/vendor/filament-widgets/stats-overview-widget/
    stat.blade.php) -- bukan kotak `wms-bg-primary-tint` polos yang
    warnanya SELALU primary/oranye-biru terlepas dari konteks halaman,
    sekarang bisa ikut `color` yang relevan per link kalau perlu.

    Prop:
    - href, icon, label (wajib)
    - color: nama warna Filament (primary/success/warning/danger/gray,
      default 'primary') -- sama seperti Stat::color().

    Warna badge pakai `Filament\Support\get_color_css_variables()` (pola
    resmi Filament, PERSIS yang dipakai override stat.blade.php) --
    BUKAN class Tailwind literal (mis. `bg-primary-100`) yang berisiko
    kena bug "invisible colors" yang sudah didokumentasikan panjang
    lebar di AdminPanelProvider.
--}}
@props([
    'href',
    'icon',
    'label',
    'color' => 'primary',
])

@php
    $badgeStyles = \Illuminate\Support\Arr::toCssStyles([
        \Filament\Support\get_color_css_variables(
            $color,
            shades: [100, 600],
            alias: 'wms.quick-link-card.icon-badge',
        ) => $color !== 'gray',
    ]);
@endphp

<a
    href="{{ $href }}"
    {{
        $attributes->class([
            'wms-animate-in wms-stat wms-quick-link-card flex items-center justify-between gap-3 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 wms-hover-ring-primary transition',
        ])
    }}
>
    <span class="flex items-center gap-3 font-medium text-gray-950">
        <span
            @class([
                'flex h-10 w-10 shrink-0 items-center justify-center rounded-lg',
                'bg-gray-100' => $color === 'gray',
                'fi-color-custom' => $color !== 'gray',
            ])
            style="{{ $badgeStyles }}{{ $color !== 'gray' ? ' background-color: rgb(var(--c-100));' : '' }}"
        >
            <x-filament::icon
                :icon="$icon"
                @class([
                    'h-5 w-5',
                    'text-gray-500' => $color === 'gray',
                ])
                style="{{ $color !== 'gray' ? 'color: rgb(var(--c-600));' : '' }}"
            />
        </span>

        {{ $label }}
    </span>

    <x-filament::icon icon="heroicon-o-chevron-right" class="h-5 w-5 text-gray-400" />
</a>

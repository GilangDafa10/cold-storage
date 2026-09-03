{{--
    Override sitewide (2026-09-03) dari
    vendor/filament/filament/resources/views/components/header/index.blade.php
    -- HANYA logic breadcrumbs yang diubah (ditandai di bawah), sisanya
    persis sama dengan aslinya. File view Laravel resmi
    (resources/views/vendor/{namespace}/... otomatis MENANG dari path
    package aslinya, sama pola dengan override pagination sebelumnya di
    resources/views/vendor/filament/components/pagination/index.blade.php)
    -- bukan hack, bukan modif vendor/ langsung.

    User minta breadcrumb "Dashboard > Nama Halaman" tampil di SETIAP
    halaman (screenshot referensi: "Dashboard > Users & Roles"). Filament
    SEBENARNYA sudah punya sistem breadcrumb bawaan (Panel::hasBreadcrumbs(),
    default TRUE) -- tapi `Filament\Pages\Page::getBreadcrumbs()` (dipakai
    SEMUA custom Page kita yang bukan Resource/Cluster) SELALU balik array
    kosong `[]` kalau bukan bagian dari Cluster (lihat kode aslinya) --
    itu sebabnya breadcrumb TIDAK PERNAH muncul sama sekali di app ini
    sebelumnya, bukan karena breadcrumb sengaja dimatikan.

    Daripada override getBreadcrumbs() di 30+ Page class satu-satu,
    breadcrumbs di sini SELALU di-generate sendiri: "Dashboard" (link ke
    filament()->getUrl()) + judul halaman saat ini ($heading yang sudah
    tersedia sebagai prop) -- konsisten di semua halaman sekaligus,
    termasuk halaman Resource (List/Edit/dst -- breadcrumb bawaan
    Filament untuk itu, kalau ada, SENGAJA ditimpa juga supaya polanya
    seragam persis 2 tingkat seperti referensi, bukan campur-campur).
    Disembunyikan di halaman Dashboard itu sendiri -- "Dashboard >
    Dashboard/Home" tidak ada gunanya.
--}}
@props([
    'actions' => [],
    'breadcrumbs' => [],
    'heading',
    'subheading' => null,
])

@php
    $isDashboardPage = url()->current() === rtrim(filament()->getUrl(), '/');

    $breadcrumbs = $isDashboardPage ? [] : [
        filament()->getUrl() => 'Dashboard',
        $heading,
    ];
@endphp

<header
    {{ $attributes->class(['fi-header flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between']) }}
>
    <div>
        @if ($breadcrumbs)
            <x-filament::breadcrumbs
                :breadcrumbs="$breadcrumbs"
                class="mb-2 hidden sm:block"
            />
        @endif

        <h1
            class="fi-header-heading text-2xl font-bold tracking-tight text-gray-950 dark:text-white sm:text-3xl"
        >
            {{ $heading }}
        </h1>

        @if ($subheading)
            <p
                class="fi-header-subheading mt-2 max-w-2xl text-lg text-gray-600 dark:text-gray-400"
            >
                {{ $subheading }}
            </p>
        @endif
    </div>

    <div
        @class([
            'flex shrink-0 items-center gap-3',
            'sm:mt-7' => $breadcrumbs,
        ])
    >
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE, scopes: $this->getRenderHookScopes()) }}

        @if ($actions)
            <x-filament::actions :actions="$actions" />
        @endif

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</header>

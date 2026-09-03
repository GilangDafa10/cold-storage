{{--
    Override sitewide (2026-09-03, "notifikasi dikasih lingkaran merah")
    dari vendor/filament/filament/resources/views/components/topbar/
    database-notifications-trigger.blade.php -- HANYA satu atribut baru
    yang ditambah (badge-color="danger"), sisanya persis sama dengan
    aslinya. File view Laravel resmi (resources/views/vendor/{namespace}/...
    otomatis menang dari path package aslinya, sama pola dengan override
    header/topbar/layout/user-menu/pagination/stat sebelumnya) -- bukan
    hack, bukan modif vendor/ langsung.

    Root cause: badge notifikasi BUKAN tidak ada -- sudah otomatis
    tampil begitu ada notifikasi belum dibaca (:badge="$unreadNotificationsCount
    ?: null", null kalau 0 = tidak ada badge sama sekali, itu SUDAH
    benar). Yang salah cuma warnanya -- <x-filament::icon-button> default
    `badgeColor` adalah 'primary' (lihat vendor/filament/support/resources/
    views/components/icon-button.blade.php), dan sejak rebrand 2026-09-03
    'primary' sekarang BIRU (#0A5CA8, sama dengan warna tombol/nav aktif)
    -- bukan warna yang biasa dipakai untuk "perlu perhatian" di
    manapun. Diganti eksplisit ke 'danger' (merah) di sini, sesuai
    konvensi umum badge notifikasi (termasuk referensi Ocean AI
    Management System yang dipakai user, badge bell-nya juga merah).
--}}
<x-filament::icon-button
    :badge="$unreadNotificationsCount ?: null"
    badge-color="danger"
    color="gray"
    icon="heroicon-o-bell"
    icon-alias="panels::topbar.open-database-notifications-button"
    icon-size="lg"
    :label="__('filament-panels::layout.actions.open_database_notifications.label')"
    class="fi-topbar-database-notifications-btn"
/>

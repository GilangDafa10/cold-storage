{{--
    Override sitewide dari vendor/filament/filament/resources/views/
    components/topbar/database-notifications-trigger.blade.php. File view
    Laravel resmi (resources/views/vendor/{namespace}/... otomatis menang
    dari path package aslinya, sama pola dengan override header/topbar/
    layout/user-menu/pagination/stat sebelumnya) -- bukan hack, bukan
    modif vendor/ langsung.

    RONDE 1 (2026-09-03, "notifikasi dikasih lingkaran merah"): cuma
    menambah `badge-color="danger"`. <x-filament::icon-button> default
    `badgeColor`-nya 'primary' (lihat vendor/filament/support/resources/
    views/components/icon-button.blade.php), dan sejak rebrand 'primary'
    sekarang BIRU (#0A5CA8, sama dengan tombol & item nav aktif) -- bukan
    warna yang dipakai untuk "perlu perhatian" di manapun.

    RONDE 2 (2026-09-04, user lapor lingkaran merahnya masih belum
    muncul): warnanya memang sudah benar, yang salah SYARAT MUNCULNYA.
    Diperiksa langsung ke tabel `notifications` (bukan ditebak): ada 1
    notifikasi milik user, `read_at` SUDAH TERISI, dan barisnya masih ada
    (belum di-clear). Badge bawaan Filament pakai `$unreadNotificationsCount`
    -- BELUM DIBACA -- jadi begitu panel notifikasi sekali dibuka
    (Filament otomatis menandai semuanya terbaca), badge langsung hilang
    walaupun notifikasinya masih tergeletak di daftar. Itu persis gejala
    yang dilaporkan user: "ada notif, tapi bunderan merahnya nggak ada".

    Permintaan user eksplisit: lingkaran merah muncul "jika ada notif
    yang belum di clear" -- jadi acuannya diganti dari BELUM DIBACA ke
    BELUM DIHAPUS/DI-CLEAR, yaitu semua baris yang masih ada di daftar.
    Konsekuensinya disadari & memang diinginkan: badge baru hilang kalau
    user menekan tombol "Bersihkan" (clearNotifications() di
    vendor/filament/notifications/src/Livewire/DatabaseNotifications.php,
    yang men-DELETE barisnya), bukan sekadar karena panelnya sempat
    dibuka.

    Query di bawah SENGAJA meniru persis
    DatabaseNotifications::getNotificationsQuery() (relasi notifications()
    milik user + filter `data->format` = 'filament') supaya angka di badge
    tidak akan pernah beda dari jumlah item yang benar-benar tampil di
    dalam panel. `auth()->user()` (guard default, tanpa argumen) juga
    mengikuti DatabaseNotifications::getUser() -- panel ini tidak pernah
    memanggil DatabaseNotifications::authGuard(), jadi guard-nya memang
    default.
--}}
@php
    $unclearedNotificationsCount = auth()->user()
        ?->notifications()
        ->where('data->format', 'filament')
        ->count() ?? 0;
@endphp

<x-filament::icon-button
    :badge="$unclearedNotificationsCount ?: null"
    badge-color="danger"
    color="gray"
    icon="heroicon-o-bell"
    icon-alias="panels::topbar.open-database-notifications-button"
    icon-size="lg"
    :label="__('filament-panels::layout.actions.open_database_notifications.label')"
    class="fi-topbar-database-notifications-btn"
    aria-haspopup="dialog"
    aria-controls="kent-database-notifications"
    aria-expanded="false"
    x-on:click.stop="toggle($event)"
/>

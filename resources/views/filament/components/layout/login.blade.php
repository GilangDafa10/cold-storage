{{--
    Layout khusus halaman login (lihat App\Filament\Pages\Auth\Login).

    Sengaja TIDAK pakai `filament-panels::components.layout.simple` --
    layout itu membungkus slot-nya dalam kartu putih terpusat
    (`.fi-simple-main`, max-w-lg) yang tidak cocok untuk desain
    split-screen full-bleed. Di sini cuma numpang `layout.base` untuk
    <head> (font, style Filament, script dark-mode, dsb) + <body>, tanpa
    wrapper kartu apa pun -- 100% kontrol layout ada di
    filament/pages/auth/login.blade.php.
--}}
<x-filament-panels::layout.base :livewire="$livewire">
    {{ $slot }}
</x-filament-panels::layout.base>

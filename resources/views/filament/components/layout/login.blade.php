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
@php
    // Login uses plain text/password inputs; advanced field CSS is loaded on admin pages.
    foreach (\Filament\Support\Facades\FilamentAsset::getStyles(['filament/forms']) as $asset) {
        $asset->loadedOnRequest();
    }
    if (! filament()->hasBroadcasting() || ! config('filament.broadcasting.echo')) {
        foreach (\Filament\Support\Facades\FilamentAsset::getScripts(['filament/filament'], withCore: true) as $asset) {
            if ($asset->getId() === 'echo') {
                $asset->loadedOnRequest();
            }
        }
    }
@endphp
<x-filament-panels::layout.base :livewire="$livewire">
    {{ $slot }}
</x-filament-panels::layout.base>

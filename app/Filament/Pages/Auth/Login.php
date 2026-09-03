<?php

namespace App\Filament\Pages\Auth;

use Filament\Pages\Auth\Login as BaseLogin;

/**
 * UI redesign (2026-09-03): user minta halaman login diganti dari kotak
 * putih di tengah (bawaan Filament, `filament-panels::pages.auth.login`
 * + layout `components.layout.simple`) jadi split-screen ala referensi
 * yang dikasih (screenshot "Waroeng Command Center") -- panel kiri gelap
 * berisi branding/tagline, panel kanan terang berisi form login.
 *
 * BUKAN sekadar ganti CSS di halaman bawaan: layout `simple` bawaan
 * (lihat vendor/filament/filament/resources/views/components/layout/
 * simple.blade.php) MEMAKSA konten ke dalam kartu terpusat
 * (`fi-simple-main`, max-w-lg) -- tidak ada cara resmi untuk keluar dari
 * itu selain override `$layout` sekaligus `$view`-nya. `$view` custom
 * ada di resources/views/filament/pages/auth/login.blade.php,
 * `$layout` custom (cuma bungkus `layout.base` tanpa kartu) ada di
 * resources/views/filament/components/layout/login.blade.php.
 *
 * `authenticate()`, `getForms()`, rate limiting, dsb dari parent class
 * SENGAJA tidak disentuh -- itu logic otentikasi Filament yang sudah
 * benar, cuma tampilannya yang diganti.
 */
class Login extends BaseLogin
{
    protected static string $view = 'filament.pages.auth.login';

    protected static string $layout = 'filament.components.layout.login';

    public function getHeading(): string
    {
        return 'Selamat datang kembali';
    }

    public function getSubheading(): string
    {
        return 'Masuk untuk mengelola inbound, outbound, dan penagihan gudang.';
    }
}

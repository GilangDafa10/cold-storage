<?php

namespace App\Filament\Pages\Auth;

use App\Http\Controllers\RolePortalController;
use App\UserRole;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Filament\Pages\Auth\Login as BaseLogin;
use Illuminate\Validation\ValidationException;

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
 * Validasi login dan rate limiting tetap memakai parent Filament.
 * Setelah login Forklift berhasil, durasi cookie mengikuti sesi shift PDA.
 */
class Login extends BaseLogin
{
    protected static string $view = 'filament.pages.auth.login';

    protected static string $layout = 'filament.components.layout.login';

    public function mount(): void
    {
        if (auth()->user()?->role === UserRole::FORKLIFT_DRIVER) {
            session()->forget('url.intended');
            $this->redirect(auth()->user()->role->portalUrl());

            return;
        }

        parent::mount();
    }

    public function authenticate(): ?LoginResponse
    {
        $response = parent::authenticate();
        if ($response && auth()->user()) {
            session()->put('url.intended', RolePortalController::destination(auth()->user()->role));
            session()->put('auth.portal', auth()->user()->role->portalSlug());
        }
        if ($response && auth()->user()?->role === UserRole::FORKLIFT_DRIVER) {
            config(['session.lifetime' => max((int) config('session.standard_lifetime', 120), (int) config('session.pda_lifetime', 960))]);
        }

        return $response;
    }

    public function getHeading(): string
    {
        return 'Selamat datang kembali';
    }

    public function getSubheading(): string
    {
        return 'Masuk untuk mengelola inbound, outbound, dan penagihan gudang.';
    }

    /**
     * Revisi P2-4 (spek 3, 2026-09-24): login pakai USERNAME + password
     * (membalik keputusan sadar "login email" sebelumnya). Username
     * disimpan huruf kecil, jadi input dinormalisasi supaya login tidak
     * peka huruf besar/kecil.
     */
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('username')
            ->label('Username')
            ->required()
            ->autocomplete('username')
            ->autofocus()
            ->extraInputAttributes(['tabindex' => 1]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(array $data): array
    {
        return [
            'username' => mb_strtolower(trim((string) $data['username'])),
            'password' => $data['password'],
            'is_active' => true,
        ];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.username' => __('filament-panels::pages/auth/login.messages.failed'),
        ]);
    }
}

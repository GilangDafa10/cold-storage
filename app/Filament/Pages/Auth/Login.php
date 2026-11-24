<?php

namespace App\Filament\Pages\Auth;

use App\Http\Controllers\RolePortalController;
use App\Models\User;
use App\Services\PdaDeviceService;
use App\UserRole;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Facades\Filament;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Filament\Notifications\Notification;
use Filament\Pages\Auth\Login as BaseLogin;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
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
 * Form dan rate limiting memakai Filament; akun menerima password atau PIN tersimpan.
 * Setelah login Forklift berhasil, durasi cookie mengikuti sesi shift PDA.
 */
class Login extends BaseLogin
{
    protected static string $view = 'filament.pages.auth.login';

    protected static string $layout = 'filament.components.layout.login';

    public function mount(): void
    {
        if (auth()->user()?->role === UserRole::FORKLIFT_DRIVER
            && (int) session('pda_binding_version', 0) !== (int) auth()->user()->fresh()->pda_binding_version) {
            // An expired/released device must be able to reach the normal credential form.
            auth()->logout();
            session()->invalidate();
            session()->regenerateToken();
        }
        if (auth()->check()) {
            session()->forget('url.intended');
            $this->redirect(RolePortalController::destination(auth()->user()->role));

            return;
        }

        parent::mount();
    }

    public function authenticate(?string $deviceId = null): ?LoginResponse
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }
        $data = $this->form->getState();
        $credentials = $this->getCredentialsFromFormData($data);
        $user = User::where('username', $credentials['username'])->where('is_active', true)->first();
        $secret = $credentials['password'];
        $passwordMatches = $user && Hash::check($secret, $user->password);
        $pinMatches = $user && $user->pda_pin && preg_match('/^[0-9]{6}$/D', $secret)
            && Hash::check($secret, $user->pda_pin);
        if ((! $passwordMatches && ! $pinMatches) || ! $user?->canAccessPanel(Filament::getCurrentPanel())) {
            $this->throwFailureValidationException();
        }
        try {
            // The encrypted cookie can expire independently of the durable offline queue.
            // Browser identity supplements credentials; it never replaces password/PIN validation.
            if ($deviceId !== null && ! Str::isUuid($deviceId)) {
                throw ValidationException::withMessages(['pda_device' => 'Identitas PDA tidak valid. Muat ulang halaman login.']);
            }
            app(PdaDeviceService::class)->assertLoginAllowed($user, $deviceId ?? request()->cookie(PdaDeviceService::COOKIE));
        } catch (ValidationException $error) {
            $exception = ValidationException::withMessages(['data.username' => collect($error->errors())->flatten()->first()]);
            $this->onValidationError($exception);

            throw $exception;
        }
        Filament::auth()->login($user, $data['remember'] ?? false);
        session()->regenerate();
        session()->forget(['pda_device_id', 'putaway_device_token']);
        session(['pda_binding_version' => (int) $user->pda_binding_version]);
        session()->put('url.intended', RolePortalController::destination($user->role));
        if ($user->role === UserRole::FORKLIFT_DRIVER) {
            config(['session.lifetime' => max((int) config('session.standard_lifetime', 120), (int) config('session.pda_lifetime', 960))]);
        }

        return app(LoginResponse::class);
    }

    public function getHeading(): string
    {
        return 'Selamat datang kembali';
    }

    public function getSubheading(): string
    {
        return 'Masuk menggunakan username dan password atau PIN akun Anda.';
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->label('Password / PIN');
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
        $exception = ValidationException::withMessages([
            'data.username' => 'Username atau password / PIN tidak sesuai.',
        ]);
        $this->onValidationError($exception);

        throw $exception;
    }

    protected function onValidationError(ValidationException $exception): void
    {
        Notification::make()->danger()->title('Login gagal')
            ->body(collect($exception->errors())->flatten()->unique()->implode(' '))
            ->send();
    }
}

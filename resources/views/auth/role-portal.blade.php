<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#07513d">
    <title>Login {{ $role->label() }} — PT Kent</title>
    @vite(['resources/css/role-login.css', 'resources/js/role-login.js'])
    <style>body { margin: 0; }</style>
</head>
<body>
<x-auth.login-shell :context="$role->label()">
    @if($errors->any())<p class="wms-auth-error" role="alert">{{ $errors->first() }}</p>@endif
    @if($currentUser)
        <div class="wms-auth-active">Akun aktif: <strong>{{ $currentUser->username }}</strong><br>{{ $currentUser->role->label() }}</div>
        <p class="wms-auth-note">Untuk masuk sebagai {{ $role->label() }}, ganti akun terlebih dahulu. Tab lain di browser ini memakai sesi yang sama.</p>
        @if($currentUser->role === \App\UserRole::FORKLIFT_DRIVER)
            <p class="wms-auth-note">Selesaikan atau sinkronkan pekerjaan, lalu pilih <strong>Ganti Operator</strong> di halaman Forklift.</p>
            <a class="wms-auth-link" href="{{ $currentUser->role->portalUrl() }}">Buka halaman Forklift</a>
        @else
            <form method="POST" action="{{ route('role-portal.switch', ['portal' => $role->portalSlug()]) }}">@csrf
                <button class="wms-auth-submit" type="submit">Ganti ke akun {{ $role->label() }}</button>
            </form>
            <a class="wms-auth-link" href="{{ $currentUser->role->portalUrl() }}">Kembali ke akun {{ $currentUser->role->label() }}</a>
        @endif
    @else
        <form method="POST" action="{{ route('role-portal.login', ['portal' => $role->portalSlug()]) }}">@csrf
            <div class="wms-auth-field">
                <label class="wms-auth-label" for="username">Username</label>
                <input class="wms-auth-input" id="username" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" value="{{ old('username') }}" required maxlength="255">
            </div>
            @php($secret = $role->usesPin() ? 'pin' : 'password')
            <div class="wms-auth-field">
                <label class="wms-auth-label" for="{{ $secret }}">{{ $role->usesPin() ? 'PIN (6 digit)' : 'Password' }}</label>
                <div class="wms-auth-secret">
                    <input class="wms-auth-input" id="{{ $secret }}" name="{{ $secret }}" type="password" autocomplete="{{ $role->usesPin() ? 'off' : 'current-password' }}" @if($role->usesPin()) inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" @endif required>
                    <button class="wms-auth-reveal" type="button" data-login-reveal aria-controls="{{ $secret }}" aria-pressed="false" aria-label="Tampilkan {{ $role->usesPin() ? 'PIN' : 'password' }}">
                        <x-filament::icon icon="heroicon-o-eye" />
                    </button>
                </div>
            </div>
            <button class="wms-auth-submit" type="submit" aria-label="Masuk {{ $role->label() }}">Masuk</button>
        </form>
    @endif
</x-auth.login-shell>
</body>
</html>

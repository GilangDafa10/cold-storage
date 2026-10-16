{{-- Authentication, validation and rate limiting remain owned by Filament. --}}
<div class="wms-login" style="--wms-login-photo: url('{{ asset('images/login-background.webp') }}');">
    <div class="wms-login-brand">
        <div class="wms-login-brand__logo">
            <img src="{{ asset('images/logo-pt-kent.png') }}" srcset="{{ asset('images/logo-pt-kent-128.webp') }}" width="128" height="128" alt="" class="wms-login-logo">
            {{ filament()->getBrandName() }}
        </div>
        <h1 class="wms-login-brand__headline">Kelola gudang dingin<br>Anda, dari satu tempat.</h1>
        <p class="wms-login-brand__tagline">Pantau barang masuk, penyimpanan, pengiriman, dan penagihan dalam satu alur kerja.</p>
        <div class="wms-login-brand__features">
            <span class="wms-login-brand__feature">Inbound</span>
            <span class="wms-login-brand__feature">Peletakan</span>
            <span class="wms-login-brand__feature">Outbound</span>
            <span class="wms-login-brand__feature">Invoicing</span>
        </div>
        <p class="wms-login-brand__footer">&copy; {{ date('Y') }} {{ filament()->getBrandName() }}</p>
    </div>
    <div class="wms-login-form">
        <div class="wms-login-form__brand">
            <img src="{{ asset('images/logo-pt-kent.png') }}" srcset="{{ asset('images/logo-pt-kent-128.webp') }}" width="128" height="128" alt="" class="wms-login-logo">
            {{ filament()->getBrandName() }}
        </div>
        <h2 class="wms-login-form__heading">{{ $this->getHeading() }}</h2>

        @if (filled($this->getSubheading()))
            <p class="wms-login-form__subheading">{{ $this->getSubheading() }}</p>
        @endif

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, scopes: $this->getRenderHookScopes()) }}

        <x-filament-panels::form id="form" wire:submit="authenticate">
            {{ $this->form }}

            <x-filament-panels::form.actions
                :actions="$this->getCachedFormActions()"
                :full-width="$this->hasFullWidthFormActions()"
            />
        </x-filament-panels::form>

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</div>

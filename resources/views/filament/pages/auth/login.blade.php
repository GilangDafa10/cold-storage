{{-- Authentication, validation and rate limiting remain owned by Filament. --}}
<x-auth.login-shell :context="$this->getSubheading()">
    @vite('resources/js/role-login.js')
    {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, scopes: $this->getRenderHookScopes()) }}
    @if(session('pda_logout_notice'))
        <p class="wms-auth-active wms-auth-note" role="status">{{ session('pda_logout_notice') }}</p>
    @endif
    <div x-data="{ submitting: false }">
    <x-filament-panels::form id="form" x-bind:aria-busy="submitting" x-on:submit.prevent="if (!submitting) { submitting = true; try { await $wire.authenticate(await window.readPdaLoginDevice()) } finally { submitting = false } }">
        {{ $this->form }}
        <x-filament-panels::form.actions
            :actions="$this->getCachedFormActions()"
            :full-width="$this->hasFullWidthFormActions()"
        />
    </x-filament-panels::form>
    </div>
    {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, scopes: $this->getRenderHookScopes()) }}
</x-auth.login-shell>

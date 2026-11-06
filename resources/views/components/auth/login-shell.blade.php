@props(['context' => null])

<div class="wms-login wms-auth">
    <main class="wms-auth-scene" aria-labelledby="login-heading">
        <div class="wms-auth-visual" aria-hidden="true">
            <img src="{{ asset('images/login-warehouse-20261026.webp') }}" width="1536" height="1024" alt="" fetchpriority="high">
        </div>
        <section class="wms-auth-card">
            <div class="wms-auth-brand wms-login-form__brand" aria-label="PT Kent Coldstorage Jakarta">
                <img class="wms-auth-logo" src="{{ asset('images/logo-pt-kent.png') }}" srcset="{{ asset('images/logo-pt-kent-128.webp') }}" width="128" height="128" alt="PT Kent Coldstorage Jakarta">
                <div class="wms-auth-brand-name"><strong>PT Kent</strong><span>Cold Storage</span></div>
            </div>
            <div class="wms-auth-form-panel">
                <header class="wms-auth-heading">
                    <h1 id="login-heading">Halaman Login</h1>
                    @if (filled($context))<p>{{ $context }}</p>@endif
                </header>
                {{ $slot }}
            </div>
            <div class="wms-auth-spacer" aria-hidden="true"></div>
        </section>
    </main>
</div>

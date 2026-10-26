@props(['context' => null])

<div class="wms-login wms-auth">
    <main class="wms-auth-scene" aria-labelledby="login-heading">
        <div class="wms-auth-visual" aria-hidden="true">
            <img src="{{ asset('images/login-warehouse-20261026.webp') }}" width="1536" height="1024" alt="" fetchpriority="high">
            <div class="wms-auth-wordmark wms-auth-wordmark--scene">
                <span>PT KENT</span><small>COLDSTORAGE JAKARTA</small>
            </div>
        </div>
        <section class="wms-auth-card">
            <div class="wms-auth-wordmark wms-login-form__brand" aria-label="PT Kent Coldstorage Jakarta">
                <span>PT KENT</span><small>COLDSTORAGE JAKARTA</small>
            </div>
            <header class="wms-auth-heading">
                <h1 id="login-heading">Masuk</h1>
                @if (filled($context))<p>{{ $context }}</p>@endif
            </header>
            {{ $slot }}
        </section>
    </main>
</div>

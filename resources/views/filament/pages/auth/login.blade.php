{{--
    View konten halaman login split-screen (lihat App\Filament\Pages\Auth\Login
    untuk alasan kenapa $view + $layout bawaan Filament di-override,
    bukan cuma di-styling ulang).

    Rebrand (2026-09-03): palet warna diganti dari oranye/krem "AB FRESH"
    (2026-09-02, referensi visual sementara) ke navy/biru asli PT Ocean
    Mega Persada -- SAMA PERSIS dengan ->colors() di
    App\Providers\Filament\AdminPanelProvider (primary #0A5CA8, sidebar
    navy #071C31), bukan warna baru yang dikarang di sini. Logo asli
    perusahaan (public/images/logo-ocean-mega-persada.png, 55x55px --
    lihat catatan resolusi di AdminPanelProvider) dipasang di pojok
    kiri-atas panel gelap, menggantikan mark SVG placeholder sebelumnya.
    Font TETAP Plus Jakarta Sans -- user eksplisit minta font tidak
    diganti, walau referensi (PDF handover Ocean AI Management System)
    pakai serif untuk headline besar.

    CSS di bawah pakai class `wms-login-*` sendiri (bukan utility
    Tailwind sembarangan) supaya tidak kena bug "invisible colors" yang
    sudah didokumentasikan panjang lebar di AdminPanelProvider: CSS
    terkompilasi Filament (vendor/filament/filament/dist/theme.css)
    cuma berisi class yang KEBETULAN dipakai komponen Filament sendiri,
    class Tailwind literal yang kita tulis manual TIDAK otomatis dapat
    gaya apa pun.

    Field email/password/remember + tombol submit TETAP dirender lewat
    komponen resmi Filament (`x-filament-panels::form`, `$this->form`,
    dst, sama seperti pages/auth/login.blade.php bawaan) -- itu yang
    menjamin validasi, rate limiting, dan warna tombol (--primary-*)
    tetap otomatis konsisten tanpa perlu disentuh di sini.
--}}
<div class="wms-login">
    <style>
        .wms-login {
            display: flex;
            min-height: 100vh;
            font-family: var(--font-family);
        }

        /* Panel kiri -- branding & tagline. */
        .wms-login-brand {
            display: flex;
            flex-direction: column;
            flex: 0 0 44%;
            padding: 3rem 3.5rem;
            background-color: #071C31;
            background-image: radial-gradient(circle at 15% 10%, rgba(10, 92, 168, 0.35), transparent 45%);
            color: #E2E8F0;
        }

        /*
            User lapor (2026-09-03): di layar desktop (min-height 100vh
            jauh lebih tinggi dari konten), blok logo-sampai-tags dulu
            nempel MENTOK ATAS (sisa `justify-content: space-between` di
            atas cuma dorong footer ke bawah, blok konten sendiri tidak
            ikut diapa-apakan) -- kelihatan janggal, banyak ruang kosong
            nganggur di tengah. Trik margin-auto standar flexbox: kasih
            margin atas+bawah auto ke blok konten (elemen INI, bukan
            .wms-login-brand-nya) supaya dia yang numpang di tengah
            RUANG DI ATAS FOOTER (bukan ketengahan mentah satu layar
            penuh, footer tetap mentok bawah seperti sebelumnya) --
            `justify-content: space-between` di parent jadi tidak
            perlu lagi, auto-margin ini yang gantiin perannya.
        */
        .wms-login-brand__content {
            margin-top: auto;
            margin-bottom: auto;
        }

        .wms-login-brand__logo {
            display: flex;
            align-items: center;
            gap: 0.625rem;
            font-size: 1.125rem;
            font-weight: 700;
            letter-spacing: -0.01em;
            color: #FFFFFF;
        }

        /* Logo asli (lingkaran, background transparan -- lihat catatan
           resolusi di AdminPanelProvider) -- TIDAK dibungkus kotak warna
           lagi seperti mark SVG placeholder sebelumnya, badge-nya sendiri
           sudah punya cincin cyan yang kontras jelas di atas navy. */
        .wms-login-brand__logo img {
            width: 2.25rem;
            height: 2.25rem;
            flex-shrink: 0;
        }

        .wms-login-brand__eyebrow {
            display: flex;
            align-items: center;
            gap: 0.625rem;
            margin: 2.5rem 0 1.25rem;
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: rgba(226, 232, 240, 0.65);
        }

        .wms-login-brand__eyebrow::before {
            content: '';
            width: 1.5rem;
            height: 2px;
            background-color: #2E8FE0;
        }

        .wms-login-brand__headline {
            margin: 0 0 1rem;
            font-size: clamp(1.75rem, 2.6vw, 2.5rem);
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: -0.02em;
            color: #FFFFFF;
        }

        .wms-login-brand__tagline {
            max-width: 30rem;
            margin: 0;
            font-size: 0.9375rem;
            line-height: 1.6;
            color: rgba(226, 232, 240, 0.78);
        }

        .wms-login-brand__features {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 2rem;
        }

        .wms-login-brand__feature {
            padding: 0.3125rem 0.75rem;
            border: 1px solid rgba(226, 232, 240, 0.18);
            border-radius: 999px;
            font-size: 0.8125rem;
            color: rgba(226, 232, 240, 0.85);
        }

        .wms-login-brand__footer {
            padding-top: 2rem;
            border-top: 1px solid rgba(226, 232, 240, 0.12);
            font-size: 0.8125rem;
            color: rgba(226, 232, 240, 0.5);
        }

        /* Panel kanan -- form login. */
        .wms-login-form {
            display: flex;
            flex: 1 1 auto;
            align-items: center;
            justify-content: center;
            padding: 3rem 1.5rem;
            background-color: #FFFFFF;
        }

        .wms-login-form__inner {
            width: 100%;
            max-width: 24rem;
        }

        .wms-login-form__heading {
            margin: 0 0 0.5rem;
            font-size: 1.5rem;
            font-weight: 700;
            letter-spacing: -0.01em;
            color: #0F172A;
        }

        .wms-login-form__subheading {
            margin: 0 0 2rem;
            font-size: 0.9375rem;
            color: #64748B;
        }

        @media (max-width: 960px) {
            .wms-login {
                flex-direction: column;
            }

            .wms-login-brand {
                flex: 0 0 auto;
                padding: 2.5rem 1.75rem;
            }

            .wms-login-brand__tagline,
            .wms-login-brand__features,
            .wms-login-brand__footer {
                display: none;
            }

            .wms-login-brand__eyebrow {
                margin: 1.5rem 0 1rem;
            }

            .wms-login-form {
                padding: 2.5rem 1.75rem;
            }
        }
    </style>

    <div class="wms-login-brand">
        <div class="wms-login-brand__content">
            <div class="wms-login-brand__logo">
                <img src="{{ asset('images/logo-ocean-mega-persada.png') }}" alt="{{ filament()->getBrandName() }}">
                {{ filament()->getBrandName() }}
            </div>

            <p class="wms-login-brand__eyebrow">Internal Operations Platform</p>

            <h1 class="wms-login-brand__headline">Kelola gudang dingin<br>Anda, dari satu tempat.</h1>

            <p class="wms-login-brand__tagline">
                Inbound, penempatan lokasi, outbound, dan penagihan per cage --
                tercatat rapi dalam satu sistem, dari barang masuk sampai invoice.
            </p>

            <div class="wms-login-brand__features">
                <span class="wms-login-brand__feature">Inbound</span>
                <span class="wms-login-brand__feature">Putaway</span>
                <span class="wms-login-brand__feature">Outbound</span>
                <span class="wms-login-brand__feature">Invoicing</span>
            </div>
        </div>

        <p class="wms-login-brand__footer">&copy; {{ date('Y') }} {{ filament()->getBrandName() }}</p>
    </div>

    <div class="wms-login-form">
        <div class="wms-login-form__inner">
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
</div>

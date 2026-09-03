{{--
    View konten halaman login split-screen (lihat App\Filament\Pages\Auth\Login
    untuk alasan kenapa $view + $layout bawaan Filament di-override,
    bukan cuma di-styling ulang).

    Revisi (2026-09-03): user kasih screenshot referensi lengkap (Ocean
    AI Management System, halaman login sungguhan) + foto
    public/images/login-background.jpg ("gunakan @background.jpg untuk
    login page seperti gambar ini") -- LAYOUT-nya BEDA dari versi
    sebelumnya (dua panel warna solid rata kiri-kanan), referensi baru
    ini SATU foto full-bleed menutupi seluruh layar, teks brand
    mengambang di kiri, kartu form putih mengambang di kanan (bukan
    panel solid). Dibangun ulang dari struktur flex row biasa (bukan
    dua flex child 44%/56% seperti sebelumnya) supaya teks & kartu
    sama-sama "mengambang" di atas satu foto yang sama.

    Overlay gradient gelap di atas foto WAJIB ada untuk keterbacaan teks
    putih (foto ikan-ikan di dalam air, terang di beberapa titik) --
    tanpa itu, kontras teks tidak konsisten tergantung bagian foto mana
    yang kebetulan ada di belakangnya.

    Video loop (2026-09-03, revisi lanjutan): user kasih
    public/video/login-background.mp4 (dicek dulu lewat ffmpeg sebelum
    dipasang -- 5 detik, 736x414, H.264, ~857KB, jadi ringan buat
    autoplay loop, bukan diasumsikan aman ukurannya). Foto
    login-background.jpg TETAP DIPERTAHANKAN sebagai `background-image`
    di .wms-login (bukan dihapus) -- dipakai video sebagai `poster`
    (tampil sebelum video selesai load) DAN sebagai fallback otomatis
    kalau video di-nonaktifkan lewat `prefers-reduced-motion: reduce`
    (video-nya di-`display:none` di media query itu, foto di belakangnya
    otomatis kelihatan lagi -- tidak perlu logic tambahan). Overlay
    gradient gelap dipindah jadi elemen TERPISAH (`.wms-login-overlay`,
    posisinya di ATAS video/foto tapi di BAWAH teks/kartu) -- sebelumnya
    nempel jadi satu `background-image` bareng foto, kalau tetap begitu
    overlay-nya cuma nutupin foto, tidak ikut nutupin video yang
    dipasang di atasnya.

    Palet warna (overlay, kartu, tombol) TETAP sama dengan
    ->colors() di App\Providers\Filament\AdminPanelProvider (primary
    #0A5CA8, navy #071C31) -- foto cuma MENGGANTIKAN background solid
    navy panel kiri sebelumnya, bukan mengganti palet warna itu sendiri.
    Font TETAP Plus Jakarta Sans -- user eksplisit minta font tidak
    diganti sebelumnya, keputusan itu tidak berubah di revisi ini.

    CSS di bawah pakai class `wms-login-*` sendiri (bukan utility
    Tailwind sembarangan) supaya tidak kena bug "invisible colors" yang
    sudah didokumentasikan panjang lebar di AdminPanelProvider.

    Field email/password/remember + tombol submit TETAP dirender lewat
    komponen resmi Filament (`x-filament-panels::form`, `$this->form`,
    dst, sama seperti pages/auth/login.blade.php bawaan) -- itu yang
    menjamin validasi, rate limiting, dan warna tombol (--primary-*)
    tetap otomatis konsisten tanpa perlu disentuh di sini.
--}}
<div class="wms-login">
    <style>
        .wms-login {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            min-height: 100vh;
            padding: 3rem clamp(1.5rem, 6vw, 6rem);
            font-family: var(--font-family);
            background-color: #071C31;
            background-image: url('{{ asset('images/login-background.jpg') }}');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            overflow: hidden;
        }

        /* Video loop -- di atas foto (background milik parent, SELALU
           di bawah children apa pun tanpa perlu z-index eksplisit),
           object-fit:cover meniru background-size:cover. */
        .wms-login-video {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        /* prefers-reduced-motion (2026-09-03): video di-nonaktifkan,
           foto statis (background-image milik .wms-login di atas)
           otomatis kelihatan lagi -- tidak perlu fallback logic
           tambahan. */
        @media (prefers-reduced-motion: reduce) {
            .wms-login-video {
                display: none;
            }
        }

        /* Overlay gelap -- elemen TERPISAH (lihat docblock atas kenapa),
           menutupi video/foto, di bawah teks & kartu. */
        .wms-login-overlay {
            position: absolute;
            inset: 0;
            background-image: linear-gradient(180deg, rgba(7, 28, 49, 0.58) 0%, rgba(7, 28, 49, 0.8) 100%);
        }

        /* Blok brand -- logo, headline, tagline -- mengambang langsung
           di atas foto/video (bukan panel solid lagi), rata kiri,
           ketengahan vertikal lewat align-items:center di .wms-login.
           z-index:1 supaya di atas .wms-login-overlay (juga absolute,
           urutan DOM overlay lebih dulu jadi cukup aman tanpa z-index
           sebenarnya, tapi eksplisit lebih jelas & tahan perubahan
           urutan markup ke depan). */
        .wms-login-brand {
            position: absolute;
            z-index: 1;
            inset-block: 0;
            inset-inline-start: clamp(1.5rem, 6vw, 6rem);
            display: flex;
            flex-direction: column;
            justify-content: center;
            max-width: 30rem;
            color: #E2E8F0;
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
           resolusi di AdminPanelProvider) -- badge-nya sendiri sudah
           punya cincin cyan yang kontras jelas di atas foto gelap. */
        .wms-login-brand__logo img {
            width: 2.25rem;
            height: 2.25rem;
            flex-shrink: 0;
        }

        .wms-login-brand__headline {
            margin: 2.5rem 0 1rem;
            font-size: clamp(1.75rem, 3.2vw, 2.75rem);
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: -0.02em;
            color: #FFFFFF;
            text-shadow: 0 2px 12px rgba(0, 0, 0, 0.25);
        }

        .wms-login-brand__underline {
            width: 2.5rem;
            height: 2px;
            background-color: #2E8FE0;
            margin-bottom: 1.25rem;
        }

        .wms-login-brand__tagline {
            max-width: 26rem;
            margin: 0;
            font-size: 0.9375rem;
            line-height: 1.6;
            color: rgba(226, 232, 240, 0.85);
            text-shadow: 0 1px 8px rgba(0, 0, 0, 0.25);
        }

        .wms-login-brand__features {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 2rem;
        }

        .wms-login-brand__feature {
            padding: 0.3125rem 0.75rem;
            border: 1px solid rgba(226, 232, 240, 0.3);
            background-color: rgba(7, 28, 49, 0.35);
            backdrop-filter: blur(4px);
            border-radius: 999px;
            font-size: 0.8125rem;
            color: rgba(226, 232, 240, 0.9);
        }

        .wms-login-brand__footer {
            position: absolute;
            z-index: 1;
            inset-inline-start: clamp(1.5rem, 6vw, 6rem);
            inset-block-end: 2rem;
            font-size: 0.8125rem;
            color: rgba(226, 232, 240, 0.6);
            text-shadow: 0 1px 8px rgba(0, 0, 0, 0.35);
        }

        /* Kartu form -- mengambang di kanan, TIDAK memenuhi tinggi
           layar lagi (beda dari panel solid sebelumnya). */
        .wms-login-form {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 26rem;
            /* User lapor (2026-09-03) kartu kemepetan ke tepi kanan --
               digeser kiri dikit lewat margin tambahan DI LUAR padding
               .wms-login yang sudah ada (bukan ganti justify-content,
               supaya kartu tetap "mengambang" dekat kanan seperti
               referensi, cuma tidak semepet itu). clamp supaya tidak
               berlebihan di layar sempit (mobile sudah justify-content:
               center sendiri di media query bawah, tidak kepakai). */
            margin-inline-end: clamp(0rem, 6vw, 6rem);
            padding: 2.5rem;
            border-radius: 1rem;
            background-color: #FFFFFF;
            box-shadow: 0 24px 48px -12px rgba(3, 14, 26, 0.45);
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
                justify-content: center;
                padding: 1.75rem;
            }

            .wms-login-brand {
                display: none;
            }

            .wms-login-form {
                max-width: 24rem;
                padding: 2rem 1.75rem;
            }
        }
    </style>

    <video
        class="wms-login-video"
        autoplay
        loop
        muted
        playsinline
        poster="{{ asset('images/login-background.jpg') }}"
    >
        <source src="{{ asset('video/login-background.mp4') }}" type="video/mp4">
    </video>

    <div class="wms-login-overlay"></div>

    <div class="wms-login-brand">
        <div class="wms-login-brand__logo">
            <img src="{{ asset('images/logo-ocean-mega-persada.png') }}" alt="{{ filament()->getBrandName() }}">
            {{ filament()->getBrandName() }}
        </div>

        <h1 class="wms-login-brand__headline">Kelola gudang dingin<br>Anda, dari satu tempat.</h1>
        <div class="wms-login-brand__underline"></div>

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

    <div class="wms-login-form">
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

<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>404 — Halaman Tidak Ditemukan</title>

        {{--
            Review 3 S11 (2026-09-08): halaman 404 dulu polos & berbahasa
            Inggris ("404 Not Found" apa adanya, override Laravel/nginx),
            tanpa header aplikasi dan tanpa tautan kembali ke Home -- user
            yang salah klik/link lama jadi buntu.

            Sengaja SELF-CONTAINED (CSS inline di sini, BUKAN load
            public/css/filament/filament/app.css) -- halaman error bisa
            muncul di luar konteks panel Filament yang sudah ke-load
            sepenuhnya (mis. request ke URL acak di luar /cold-storage/admin
            sama sekali), jadi tidak boleh bergantung pada bundle CSS
            spesifik panel. Warna primary (#0A5CA8) & font (Plus Jakarta
            Sans -> fallback system-ui) SAMA PERSIS dengan
            AdminPanelProvider::panel() supaya tetap terasa satu identitas
            visual, tapi TIDAK mengimpor apa pun dari sana -- nilai
            hex/nama font disalin literal, bukan referensi.
        --}}
        <style>
            * { box-sizing: border-box; }
            body {
                margin: 0;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                font-family: "Plus Jakarta Sans", ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
                background-color: #F8FAFC;
                color: #0F172A;
                text-align: center;
                padding: 1.5rem;
            }
            .wms-404-code {
                font-size: 4.5rem;
                font-weight: 700;
                color: #0A5CA8;
                line-height: 1;
                margin: 0;
            }
            .wms-404-title {
                font-size: 1.5rem;
                font-weight: 600;
                margin: 1rem 0 0.5rem;
            }
            .wms-404-desc {
                color: #475569;
                max-width: 28rem;
                margin: 0 auto 1.75rem;
                line-height: 1.6;
            }
            .wms-404-link {
                display: inline-block;
                background-color: #0A5CA8;
                color: #fff;
                text-decoration: none;
                font-weight: 600;
                padding: 0.65rem 1.5rem;
                border-radius: 0.5rem;
            }
            .wms-404-link:hover {
                background-color: #084a89;
            }
        </style>
    </head>
    <body>
        <div>
            <p class="wms-404-code">404</p>
            <h1 class="wms-404-title">Halaman Tidak Ditemukan</h1>
            <p class="wms-404-desc">Halaman yang kamu cari tidak ada, atau mungkin sudah dipindahkan/dihapus. Coba cek lagi alamatnya, atau kembali ke halaman utama.</p>
            <a class="wms-404-link" href="{{ url('/cold-storage') }}">Kembali ke Home</a>
        </div>
    </body>
</html>

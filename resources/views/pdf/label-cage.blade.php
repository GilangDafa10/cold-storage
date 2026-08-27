{{--
    Label Cage — sticker kecil, BUKAN turunan pdf.layout (A4). Ukuran
    sticker belum final (urusan pengadaan label freezer-grade, lihat
    prd.md §6.3) — dibaca dari config('print.label.*'), BUKAN hardcode di
    sini (AGENTS-developer-A.md §6), supaya cukup ubah .env kalau ukuran
    label fisik disepakati beda.

    Isi wajib per prd.md §5.7: barcode + Cage ID + SKU + tgl masuk.

    Layout (2026-08-27) dirombak atas permintaan eksplisit pemilik proyek,
    meniru struktur referensi label pengiriman (QR pojok kiri atas, badge
    label hitam per field, angka besar untuk info "N dari total"). Field
    yang ditampilkan tetap data cage yang sungguhan ada di skema kita —
    tidak ada field yang dikarang (tidak ada "fleet"/"packed by" seperti
    referensi, karena itu tidak relevan untuk cage inbound).

    **Deviasi sadar dari prd.md §6**: simbologi diganti dari Code128 ke QR
    atas permintaan eksplisit pemilik — lihat catatan di
    App\Services\BarcodeService & PROGRESS.md soal implikasi hardware
    scanner (alat HID gudang wajib model 2D imager supaya tetap bisa baca
    label ini, bukan sekadar 1D linear scanner).
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Label {{ $cage->cage_id }}</title>
    <style>
        @page {
            size: {{ config('print.label.width_mm') }}mm {{ config('print.label.height_mm') }}mm;
            margin: {{ config('print.label.margin_mm') }}mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9px;
            margin: 0;
        }

        /*
         * Layout ini SENGAJA tidak pakai <table> sama sekali (baik untuk
         * susunan kiri-kanan QR/header maupun band bawah) -- 2 percobaan
         * sebelumnya (nested <table>, lalu table-layout:fixed) sama-sama
         * terbukti rapuh di dompdf: yang pertama bikin konten kepecah ke
         * halaman 2, yang kedua bikin lebar kolom QR berantakan. Div
         * float kiri/kanan + width mm eksplisit + overflow:hidden jauh
         * lebih predictable di dompdf untuk layout 2 kolom sederhana
         * begini. Lihat CageLabelControllerTest untuk regresi yang
         * membuktikan kenapa ini penting, bukan cuma preferensi gaya.
         */
        .qr-col {
            float: left;
        }

        .header-col {
            float: left;
            padding-left: 3mm;
        }

        .badge {
            display: inline-block;
            background: #000;
            color: #fff;
            font-size: 7px;
            font-weight: bold;
            letter-spacing: 0.5px;
            padding: 1.5px 5px;
            border-radius: 2px;
            margin-bottom: 2px;
        }

        .qr-col {
            width: 26mm;
            text-align: center;
        }

        .qr-col img {
            width: 22mm;
            height: 22mm;
        }

        .cage-id {
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 0.5px;
            margin-top: 1px;
        }

        /*
         * white-space:nowrap + overflow:hidden dipakai di SEMUA baris teks
         * bebas-panjang (nama customer, alamat, SKU+deskripsi produk) --
         * BUKAN cuma Str::limit() di Blade. Str::limit() batasi jumlah
         * KARAKTER, tapi lebar render sebenarnya tergantung font (bold
         * lebih lebar dari normal) & ukuran huruf, jadi batas karakter yang
         * "aman" untuk 1 baris itu tidak konsisten. Dompdf TIDAK clip
         * overflow vertikal seperti browser -- dia PAGINATE ke halaman
         * baru begitu ada teks yang wrap ke baris ekstra tak terduga.
         * nowrap+hidden mengunci tinggi baris ini konstan apa pun isinya,
         * itu yang benar-benar mencegah lolos ke halaman 2 (dibuktikan
         * lewat regresi nyata, lihat CageLabelControllerTest::
         * test_label_pdf_is_exactly_one_page_not_split_across_pages --
         * versi cuma-Str::limit() TERNYATA masih tembus 2 halaman kalau
         * teksnya wrap duluan sebelum kepotong).
         */
        .customer-name {
            font-size: 12px;
            font-weight: bold;
            line-height: 1.15;
            white-space: nowrap;
            overflow: hidden;
            width: 68mm;
        }

        .customer-address {
            font-size: 8px;
            color: #333;
            margin-top: 1px;
            white-space: nowrap;
            overflow: hidden;
            width: 68mm;
        }

        hr.sep {
            border: none;
            border-top: 1px dotted #999;
            margin: 2mm 0;
        }

        .produk {
            font-size: 11px;
            font-weight: bold;
            white-space: nowrap;
            overflow: hidden;
            width: 68mm;
        }

        .lot {
            font-size: 8px;
            color: #333;
            margin-top: 1px;
        }

        .bottom-band {
            clear: left;
            padding-top: 3mm;
            padding-left: 3mm;
        }

        /*
         * Sengaja pakai div display:inline-block (BUKAN <table> bersarang
         * di dalam <td>) untuk band bawah ini. Versi awal pakai nested
         * table dan terbukti (2026-08-27, verifikasi visual sungguhan --
         * lihat PROGRESS.md) bikin dompdf diam-diam memecah konten ke
         * HALAMAN KEDUA yang tidak akan pernah ke-print di sticker fisik --
         * lolos dari cek awal karena cuma dicek "PDF valid", bukan
         * dicek jumlah halaman/isi tiap halaman. inline-block terbukti
         * tidak memicu masalah paginasi yang sama.
         */
        .stat-block {
            display: inline-block;
            vertical-align: top;
            width: 23mm;
        }

        .stat-block .big-stat-value {
            font-size: 18px;
            font-weight: bold;
            line-height: 1;
            margin-top: 1px;
        }

        .stat-block .value {
            font-size: 10px;
            font-weight: bold;
            margin-top: 1px;
        }

        .stat-block .badge {
            font-size: 6.5px;
        }
    </style>
</head>
<body>
    <div class="qr-col">
        <img src="{{ $qrDataUri }}" alt="QR {{ $cage->cage_id }}">
        <div class="cage-id">{{ $cage->cage_id }}</div>
    </div>
    <div class="header-col">
        {{--
            Semua teks bebas-panjang (nama customer, alamat, SKU +
            deskripsi produk) WAJIB dibatasi Str::limit() DAN
            nowrap+overflow:hidden+width -- sticker fisik cuma 1 halaman,
            dan dompdf tidak clip overflow seperti browser, dia PAGINATE
            ke halaman baru yang tidak akan pernah ke-print. Ketauan lewat
            regresi nyata (2026-08-27, lihat CageLabelControllerTest::
            test_label_pdf_is_exactly_one_page_not_split_across_pages) --
            nama customer/produk panjang bikin 2 halaman lagi padahal
            alamat sudah dibatasi Str::limit() doang (tanpa CSS clip,
            batas KARAKTER tidak menjamin batas LEBAR render). Jangan
            hapus salah satu dari keduanya.
        --}}
        <span class="badge">CUSTOMER</span>
        <div class="customer-name">{{ \Illuminate\Support\Str::limit($cage->customer->nama, 28) }}</div>
        @if ($cage->customer->alamat)
            <div class="customer-address">{{ \Illuminate\Support\Str::limit($cage->customer->alamat, 45) }}</div>
        @endif

        <hr class="sep">

        <span class="badge">PRODUK</span>
        <div class="produk">{{ \Illuminate\Support\Str::limit($cage->product->kode.' — '.$cage->product->deskripsi, 26) }}</div>
        <div class="lot">Lot: {{ $cage->lot_no }}</div>
    </div>

    <div class="bottom-band">
        <div class="stat-block">
            <span class="badge">CAGE KE-</span>
            <div class="big-stat-value">{{ $cagePosition }}/{{ $cageTotal }}</div>
        </div>
        <div class="stat-block">
            <span class="badge">BERAT BERSIH</span>
            <div class="value">{{ number_format((float) $cage->net_kg, 2) }} kg</div>
        </div>
        <div class="stat-block">
            <span class="badge">JUMLAH DUS</span>
            <div class="value">{{ $cage->jumlah_dus_awal }} dus</div>
        </div>
        <div class="stat-block">
            <span class="badge">MASUK</span>
            <div class="value">{{ $cage->tgl_masuk->translatedFormat('d M Y') }}</div>
        </div>
    </div>
</body>
</html>

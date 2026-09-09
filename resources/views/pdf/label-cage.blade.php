{{--
    Label Cage — sticker kecil, BUKAN turunan pdf.layout (A4). Ukuran
    sticker belum final (urusan pengadaan label freezer-grade, lihat
    prd.md §6.3) — dibaca dari config('print.label.*'), BUKAN hardcode di
    sini (AGENTS-developer-A.md §6), supaya cukup ubah .env kalau ukuran
    label fisik disepakati beda.

    Isi wajib per prd.md §5.7: barcode + Cage ID + SKU + tgl masuk.

    Layout (2026-08-27) meniru SANGAT DEKAT struktur referensi label
    pengiriman yang dikirim pemilik (garis pembatas vertikal QR/info,
    garis horizontal pemisah band atas/bawah, badge "PACKAGE"+angka besar
    di kiri bawah, 3 baris ikon+label di kanan bawah). **Yang SENGAJA
    TIDAK ditiru**: nama brand "AB FRESH" di pojok kanan atas pada
    referensi itu branding perusahaan lain — diganti nama perusahaan kita
    sendiri (config('print.company.name')). Data contoh di referensi
    (nama customer, sopir, plat nomor) juga tidak disalin — field yang
    ditampilkan tetap data cage sungguhan dari skema kita (tidak ada
    "fleet"/"packed by" yang dikarang, diganti field yang relevan untuk
    cage inbound: Berat Bersih, Jumlah Dus, Tanggal Masuk).

    **Deviasi sadar dari prd.md §6**: simbologi diganti dari Code128 ke QR
    atas permintaan eksplisit pemilik — lihat catatan di
    App\Services\BarcodeService & PROGRESS.md soal implikasi hardware
    scanner (alat HID gudang wajib model 2D imager supaya tetap bisa baca
    label ini, bukan sekadar 1D linear scanner).
--}}
@php
    /*
     * Ikon dibuat sendiri sebagai SVG generik sederhana (pin lokasi,
     * timbangan, kotak, kalender -- bentuk universal, BUKAN aset dari
     * icon library manapun), di-render sebagai <img src="data:...">
     * base64 -- SAMA seperti QR code di atas. Dicoba dulu inline <svg>
     * langsung di HTML tapi TERBUKTI tidak konsisten dirender dompdf
     * (ikon hilang total tanpa error) -- pola data-URI ini yang sudah
     * terbukti reliable di label ini (QR code-nya sendiri).
     */
    $svgToDataUri = fn (string $svg) => 'data:image/svg+xml;base64,'.base64_encode($svg);
    $iconPin = $svgToDataUri('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M12 2C8 2 5 5 5 9c0 5 7 13 7 13s7-8 7-13c0-4-3-7-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z" fill="#000"/></svg>');
    $iconScale = $svgToDataUri('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="none" stroke="#000" stroke-width="3"/><circle cx="12" cy="12" r="3" fill="#000"/></svg>');
    $iconBox = $svgToDataUri('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M3 7l9-4 9 4-9 4-9-4zm0 3.5l9 4 9-4V17l-9 4-9-4v-6.5z" fill="#000"/></svg>');
    $iconCalendar = $svgToDataUri('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M7 2v2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2V2h-2v2H9V2H7zM5 9h14v9H5V9z" fill="#000"/></svg>');
@endphp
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

        /*
         * Review 3 S6 (2026-09-08): PDF label 978 KB untuk satu sticker.
         * Ditemukan (dicek langsung ke object internal PDF-nya, bukan
         * tebakan) 3 font file ter-embed: Anton-Regular (custom, wajar)
         * DAN DejaVu Sans + DejaVu Sans Bold sekaligus (font default
         * dompdf, cakupan Unicode SANGAT lebar -- dipakai karena
         * `font-weight: bold` ada di beberapa elemen, dompdf butuh embed
         * varian bold-nya TERPISAH dari regular). Label ini TIDAK PERNAH
         * butuh cakupan Unicode seluas itu -- isinya cuma huruf Latin,
         * angka, tanda baca standar (termasuk em dash "—" di baris
         * PRODUK, tetap didukung penuh oleh encoding font di bawah).
         * Diganti ke Helvetica -- salah satu dari 14 font "Base14" PDF
         * standar yang WAJIB didukung setiap PDF reader/printer TANPA
         * perlu di-embed sama sekali (bukan aset khusus dompdf, bagian
         * dari spesifikasi format PDF itu sendiri) -- menghilangkan
         * SELURUH beban embed DejaVu Sans (regular+bold) dari file,
         * cuma Anton yang tersisa (custom, jauh lebih kecil, sudah
         * di-subset). 'Anton' TIDAK disentuh (baris terpisah di bawah,
         * dipakai buat nama pelanggan & angka besar, satu-satunya yang
         * genuinely butuh font custom).
         */
        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 9px;
            margin: 0;
            border: 1.5px solid #000;
            border-radius: 4mm;
            padding: 0.7mm;
        }

        /*
         * Layout ini SENGAJA tidak pakai <table> sama sekali -- 2
         * percobaan sebelumnya (nested <table>, lalu table-layout:fixed)
         * sama-sama terbukti rapuh di dompdf: yang pertama bikin konten
         * kepecah ke halaman 2, yang kedua bikin lebar kolom QR
         * berantakan. Div float kiri/kanan + width mm eksplisit jauh
         * lebih predictable. Lihat CageLabelControllerTest untuk regresi
         * yang membuktikan kenapa ini penting, bukan cuma preferensi gaya.
         */
        .top-section {
            width: 100%;
        }

        .qr-col {
            float: left;
            width: 26mm;
            text-align: center;
            border-right: 1px solid #000;
            padding-right: 3mm;
        }

        .qr-col img {
            width: 17mm;
            height: 17mm;
        }

        .cage-id {
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 0.5px;
            margin-top: 1px;
        }

        .header-col {
            float: left;
            padding-left: 3mm;
            width: 58mm;
            position: relative;
        }

        .brand {
            position: absolute;
            top: 0;
            right: 0;
            font-size: 8px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .brand .pin {
            display: inline-block;
            width: 9px;
            height: 9px;
            vertical-align: middle;
            margin-right: 2px;
            margin-top: -2px;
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

        /*
         * white-space:nowrap dipakai di SEMUA baris teks bebas-panjang
         * (nama customer, alamat, SKU+deskripsi produk) DIBARENGI
         * Str::limit() dengan batas karakter konservatif -- sticker fisik
         * cuma 1 halaman, dan dompdf tidak clip overflow horizontal
         * dengan andal (overflow:hidden terbukti tidak selalu dihormati),
         * dan tidak clip overflow vertikal seperti browser (dia PAGINATE
         * ke halaman baru begitu teks wrap ke baris ekstra tak terduga).
         * Kombinasi nowrap (kunci tinggi baris) + Str::limit konservatif
         * (kunci lebar via batas karakter, sudah divalidasi empiris pakai
         * data >60 karakter) adalah yang benar-benar terbukti aman di
         * dompdf -- lihat CageLabelControllerTest::
         * test_label_pdf_is_exactly_one_page_not_split_across_pages.
         * Jangan hapus salah satu dari keduanya.
         */
        /*
         * Review 3 S5 (2026-09-08): nama pelanggan tercetak terpotong di
         * label fisik yang ditempel di cage ("PT Sumber Rej...") -- font
         * 22px + Str::limit(13) di bawah cuma muat nama pendek. Font
         * diperkecil 22px->15px (nowrap+overflow:hidden TETAP dipertahankan,
         * BUKAN dihapus -- bungkus ke 2 baris sudah pernah dicoba & TERBUKTI
         * bikin dompdf memecah PDF ke halaman 2, lihat komentar panjang di
         * atas & CageLabelControllerTest::test_label_pdf_is_exactly_one_page_not_split_across_pages).
         * Str::limit ikut dinaikkan 13->24 karakter (lihat markup di bawah)
         * supaya nama pelanggan realistis ("PT Sumber Rejeki Frozen", 23
         * karakter) muat utuh tanpa kepotong -- nama yang JAUH lebih
         * panjang dari itu tetap akan di-Str::limit (batasan fisik sticker
         * tidak bisa dihilangkan total), tapi mayoritas nama PT/CV wajar
         * sekarang muat.
         */
        .customer-name {
            font-family: 'Anton', 'DejaVu Sans', sans-serif;
            font-size: 15px;
            font-weight: normal;
            line-height: 1;
            letter-spacing: 0.3px;
            white-space: nowrap;
            overflow: hidden;
        }

        .customer-address {
            font-size: 8px;
            color: #333;
            margin-top: 1px;
            white-space: nowrap;
            overflow: hidden;
        }

        .customer-address .pin {
            display: inline-block;
            width: 7px;
            height: 7px;
            margin-right: 2px;
        }

        /* Dotted (bukan solid) -- persis gaya referensi, dikonfirmasi ulang pemilik. */
        hr.sep {
            border: none;
            border-top: 1px dotted #999;
            margin: 0.6mm 0;
        }

        .produk {
            font-size: 9px;
            font-weight: bold;
            white-space: nowrap;
            overflow: hidden;
        }

        .lot {
            font-size: 7px;
            font-weight: normal;
            color: #333;
        }

        .bottom-band {
            clear: left;
            width: 100%;
        }

        .bottom-band-inner {
            border-top: 1px solid #000;
            padding-top: 0.5mm;
            margin-top: 0.5mm;
        }

        /* Kiri: badge "CAGE" + angka besar N/Total, meniru "PACKAGE 03/05". */
        .cage-stat {
            float: left;
            width: 42mm;
        }

        .cage-stat .badge {
            font-size: 7.5px;
            padding: 1.5px 6px;
        }

        .cage-stat .big-number {
            font-family: 'Anton', 'DejaVu Sans', sans-serif;
            font-size: 40px;
            font-weight: normal;
            line-height: 1;
            margin-top: 0.5mm;
            margin-left: 4mm;
        }

        /*
         * Slash SENGAJA lurus (bukan miring skew seperti percobaan awal) --
         * permintaan eksplisit pemilik, skew-nya malah bikin "1/1" keliatan
         * seperti kepotong 2 baris alih-alih satu angka utuh.
         */
        .cage-stat .big-number .slash {
            display: inline-block;
        }

        /* Kanan: 3 baris ikon + label + value, meniru FLEET/PACKED BY/PACKED AT. */
        .info-rows {
            float: left;
            width: 42mm;
            border-left: 1px solid #000;
            padding-left: 3mm;
        }

        .info-row {
            display: block;
            border-bottom: 0.75px solid #000;
            padding-bottom: 0.1mm;
            margin-bottom: 0.1mm;
        }

        .info-row:last-child {
            border-bottom: none;
            padding-bottom: 0;
            margin-bottom: 0;
        }

        .info-row .icon {
            display: inline-block;
            width: 12px;
            height: 12px;
            vertical-align: middle;
        }

        .info-row .text {
            display: inline-block;
            vertical-align: middle;
            margin-left: 3px;
        }

        .info-row .badge {
            font-size: 5.5px;
            padding: 0.5px 3px;
            margin-bottom: 1px;
        }

        .info-row .value {
            font-size: 8px;
            font-weight: bold;
            margin-top: 0.2mm;
        }
    </style>
</head>
<body>
    {{--
        Ikon digambar sendiri sebagai inline SVG sederhana (bentuk generik
        universal — timbangan, kotak, kalender — BUKAN aset dari icon
        library manapun), supaya konsisten dengan gaya referensi tanpa
        menyalin aset visual siapa pun.
    --}}
    <div class="top-section">
        <div class="qr-col">
            <img src="{{ $qrDataUri }}" alt="QR {{ $cage->cage_id }}">
            <div class="cage-id">{{ $cage->cage_id }}</div>
        </div>
        <div class="header-col">
            <div class="brand"><img class="pin" src="{{ $iconPin }}" alt="">{{ \Illuminate\Support\Str::limit(config('print.company.name'), 20) }}</div>

            <span class="badge">CUSTOMER</span>
            <div class="customer-name">{{ \Illuminate\Support\Str::limit($cage->customer->nama, 24) }}</div>
            @if ($cage->customer->alamat)
                <div class="customer-address">
                    <img class="pin" src="{{ $iconPin }}" alt="">{{ \Illuminate\Support\Str::limit($cage->customer->alamat, 38) }}
                </div>
            @endif

            <hr class="sep">

            <span class="badge">PRODUK</span>
            <div class="produk">{{ \Illuminate\Support\Str::limit($cage->product->kode.' — '.$cage->product->deskripsi, 20) }} <span class="lot">· Lot: {{ \Illuminate\Support\Str::limit($cage->lot_no, 12) }}</span></div>
        </div>
    </div>

    <div class="bottom-band">
        <div class="bottom-band-inner">
            <div class="cage-stat">
                <span class="badge">CAGE</span>
                <div class="big-number">{{ $cagePosition }} <span class="slash">/</span> {{ $cageTotal }}</div>
            </div>
            <div class="info-rows">
                <div class="info-row">
                    <img class="icon" src="{{ $iconScale }}" alt="">
                    <span class="text">
                        <span class="badge">BERAT BERSIH</span>
                        <div class="value">{{ number_format((float) $cage->net_kg, 2) }} kg</div>
                    </span>
                </div>
                <div class="info-row">
                    <img class="icon" src="{{ $iconBox }}" alt="">
                    <span class="text">
                        <span class="badge">JUMLAH DUS</span>
                        <div class="value">{{ $cage->jumlah_dus_awal }} dus</div>
                    </span>
                </div>
                <div class="info-row">
                    <img class="icon" src="{{ $iconCalendar }}" alt="">
                    <span class="text">
                        <span class="badge">MASUK</span>
                        <div class="value">{{ $cage->tgl_masuk->translatedFormat('d M Y') }}</div>
                    </span>
                </div>
            </div>
        </div>
    </div>
</body>
</html>

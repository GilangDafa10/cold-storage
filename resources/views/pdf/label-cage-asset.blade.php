{{--
    Label Cage Asset (revisi P0 Item 1 & 2, 2026-09-22) — MENGGANTIKAN
    pdf.label-cage.blade.php lama. Label ASET PERMANEN, dicetak SEKALI
    (registrasi tunggal atau generate massal) -- SENGAJA jauh lebih
    sederhana dari label lama (yang isinya customer/produk/berat/lot per-
    inbound): satu cage fisik dipakai berkali-kali sepanjang umurnya untuk
    isi yang berbeda-beda, jadi info spesifik isi TIDAK BISA ditampilkan
    di sini lagi (belum tentu ada isinya sama sekali saat label dicetak --
    label dicetak SEBELUM cage pernah dipakai inbound).

    Barcode Code128 (Item 2, bukan QR lagi) -- linear, lebih lebar dari
    tinggi, beda proporsi dari QR label lama.

    Mendukung banyak aset sekaligus (cetak massal) -- satu sticker per
    "halaman" @page, dipisah <div class="page"> + page-break-after.
    Pola layout (div float, bukan <table>, nowrap+Str::limit untuk teks
    bebas-panjang) mengikuti pelajaran yang sudah terbukti aman di dompdf
    dari label lama -- lihat komentar panjang di pdf.label-cage.blade.php
    kalau butuh konteks kenapa pola ini dipilih.
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Label Cage Asset</title>
    <style>
        @page {
            size: {{ config('print.label.width_mm') }}mm {{ config('print.label.height_mm') }}mm;
            margin: {{ config('print.label.margin_mm') }}mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 9px;
            margin: 0;
        }

        .page {
            border: 1.5px solid #000;
            border-radius: 4mm;
            padding: 2mm;
            page-break-after: always;
        }

        .page:last-child {
            page-break-after: avoid;
        }

        .brand {
            font-size: 8px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            text-align: center;
            white-space: nowrap;
            overflow: hidden;
            margin-bottom: 1mm;
        }

        .barcode-wrap {
            text-align: center;
        }

        .barcode-wrap img {
            width: 90%;
            height: 16mm;
        }

        .kode {
            font-family: 'Anton', 'DejaVu Sans', sans-serif;
            font-size: 26px;
            font-weight: normal;
            letter-spacing: 1px;
            text-align: center;
            margin-top: 1mm;
        }

        hr.sep {
            border: none;
            border-top: 1px dotted #999;
            margin: 1.5mm 0;
        }

        .info-row {
            text-align: center;
            font-size: 8px;
            color: #333;
        }

        .info-row .value {
            font-weight: bold;
            color: #000;
        }
    </style>
    @include('pdf.partials.browser-preview', ['labelPreview' => true])
</head>
<body>
    @foreach ($assets as $asset)
        @for ($copy = 1; $copy <= ($asset->is_untagged_pallet ? 2 : 1); $copy++)
        <div class="page">
            <div class="brand">{{ \Illuminate\Support\Str::limit(config('print.company.name'), 30) }}</div>

            <div class="barcode-wrap">
                <img src="{{ $barcodeDataUri($asset) }}" alt="Barcode {{ $asset->kode }}">
            </div>

            <div class="kode">{{ $asset->kode }}</div>

            <hr class="sep">

            <div class="info-row">
                Jenis Palet: <span class="value">{{ \Illuminate\Support\Str::limit($asset->palletType->nama, 24) }}</span>
            </div>
            <div class="info-row">
                Tare: <span class="value">{{ number_format((float) $asset->palletType->tare_kg, 2) }} kg</span>
            </div>
        </div>
        @endfor
    @endforeach
</body>
</html>

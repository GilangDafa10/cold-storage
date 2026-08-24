{{--
    Label Cage — sticker kecil, BUKAN turunan pdf.layout (A4). Ukuran
    sticker belum final (urusan pengadaan label freezer-grade, lihat
    prd.md §6.3) — dibaca dari config('print.label.*'), BUKAN hardcode di
    sini (AGENTS-developer-A.md §6), supaya cukup ubah .env kalau ukuran
    label fisik disepakati beda.

    Isi wajib per prd.md §5.7: Code128 + Cage ID + SKU + tgl masuk.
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

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10px;
            margin: 0;
        }

        .label {
            text-align: center;
        }

        .barcode img {
            width: {{ config('print.label.width_mm') - (config('print.label.margin_mm') * 2) - 10 }}mm;
            height: auto;
        }

        .cage-id {
            font-size: 14px;
            font-weight: bold;
            letter-spacing: 1px;
            margin-top: 2px;
        }

        .sku {
            font-size: 11px;
            margin-top: 2px;
        }

        .tgl {
            font-size: 9px;
            color: #333;
            margin-top: 1px;
        }
    </style>
</head>
<body>
    <div class="label">
        <div class="barcode">
            <img src="{{ $barcodeDataUri }}" alt="Barcode {{ $cage->cage_id }}">
        </div>
        <div class="cage-id">{{ $cage->cage_id }}</div>
        <div class="sku">{{ $cage->product->kode }} — {{ $cage->product->deskripsi }}</div>
        <div class="tgl">Masuk: {{ $cage->tgl_masuk->translatedFormat('d M Y') }}</div>
    </div>
</body>
</html>

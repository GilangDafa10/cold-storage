{{--
    Label Barcode Lokasi Rak (revisi P3-8). Pola layout sama dengan
    pdf.label-cage-asset (satu sticker per halaman, Code128).
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Label Lokasi Rak</title>
    <style>
        @page {
            size: {{ config('print.label_location.width_mm') }}mm {{ config('print.label_location.height_mm') }}mm;
            margin: {{ config('print.label_location.margin_mm') }}mm;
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
</head>
<body>
    @foreach ($locations as $location)
        <div class="page">
            <div class="brand">{{ \Illuminate\Support\Str::limit(config('print.company.name'), 30) }}</div>

            <div class="barcode-wrap">
                <img src="{{ $barcodeDataUri($location) }}" alt="Barcode {{ $location->kode }}">
            </div>

            <div class="kode">{{ \App\Support\LocationCode::html($location->kode) }}</div>

            <hr class="sep">

            <div class="info-row">
                Kamar: <span class="value">{{ $location->chamber }}</span>
                @if ($location->kolom !== null)
                    &nbsp;&nbsp; Baris: <span class="value">{{ $location->baris }}</span>
                    &nbsp;&nbsp; Kolom: <span class="value">{{ sprintf('%02d',$location->kolom) }}</span>
                @else
                    &nbsp;&nbsp; Lokasi lama — belum dipetakan
                @endif
            </div>
        </div>
    @endforeach
</body>
</html>

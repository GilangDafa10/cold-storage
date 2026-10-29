<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Label inbound {{ $cage->cage_id }}</title>
    <style>
        @page { size: {{ config('print.label.width_mm') }}mm {{ config('print.label.height_mm') }}mm; margin: {{ config('print.label.margin_mm') }}mm; }
        * { box-sizing:border-box; }
        body { margin:0; font-family:DejaVu Sans,Arial,sans-serif; font-size:8px; color:#111; }
        .label { width:100%; text-align:center; }
        .brand { font-size:7px; text-transform:uppercase; }
        h1 { font-size:19px; margin:1mm 0; }
        .destination { font-size:17px; font-weight:bold; border:1px solid #111; padding:1mm; margin:1mm 0; }
        .destination small { font-size:7px; display:block; font-weight:normal; }
        img { display:block; width:90%; height:12mm; margin:1mm auto; }
        p { margin:.5mm 0; } .screen-controls { display:none; }
        @media screen { .screen-controls { display:block; text-align:center; margin-bottom:16px; } body { background:#eef2f1; padding:24px; } .label { background:white; width:{{ config('print.label.width_mm') - 2 * config('print.label.margin_mm') }}mm; padding:3mm; margin:auto; } }
    </style>
    @include('pdf.partials.browser-preview', ['labelPreview' => true])
</head>
<body>
    <div class="screen-controls"><button type="button" onclick="window.print()">Cetak label</button></div>
    <main class="label" id="inbound-intake-label">
        <div class="brand">{{ config('print.company.name') }}</div>
        <h1>{{ $cage->cage_id }}</h1>
        <div class="destination"><small>Lokasi tujuan</small>{{ $cage->planned_location_code ?? $cage->plannedLocation?->kode ?? 'Belum ditentukan' }}</div>
        <p>{{ \Illuminate\Support\Str::limit($cage->customer->nama, 45) }}</p>
        <p><strong>{{ $cage->product->kode }}</strong> · {{ \Illuminate\Support\Str::limit($cage->product->deskripsi, 40) }}</p>
        <p>Net {{ number_format($cage->inbound_net_kg, 2) }} kg · {{ $cage->jumlah_dus_awal === null ? 'Tanpa dus' : $cage->jumlah_dus_awal.' dus' }}</p>
        <p>Lot {{ \Illuminate\Support\Str::limit($cage->lot_no, 25) }} @if($cage->expiry_date) · Exp {{ $cage->expiry_date->format('d/m/Y') }} @endif</p>
        <img src="{{ $barcodeDataUri }}" alt="Barcode {{ $cage->cage_id }}">
    </main>
</body>
</html>

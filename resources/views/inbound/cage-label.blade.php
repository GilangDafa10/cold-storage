@php
    $hasLabelCode = filled($labelCode ?? null);
    $dense = mb_strlen($cage->customer->nama.$cage->product->deskripsi.$cage->lot_no) > 300;
    $paper ??= config('print.inbound_label');
    $copies ??= $cage->cageAsset->inboundLabelCopies();
    $destination ??= $cage->location?->kode ?? $cage->planned_location_code ?? $cage->plannedLocation?->kode ?? 'Belum ditentukan';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Label inbound {{ $cage->cage_id }}</title>
    <style>
        @page { size: {{ $paper['width_mm'] }}mm {{ $paper['height_mm'] }}mm; margin: {{ $paper['margin_mm'] }}mm; }
        * { box-sizing:border-box; }
        body { margin:0; font-family:DejaVu Sans,Arial,sans-serif; font-size:9px; color:#000; }
        .thermal-label { width:100%; padding:0; }
        .thermal-label + .thermal-label { page-break-before:always; }
        .destination { border-bottom:1.5px solid #000; text-align:center; padding:0 0 2mm; }
        .caption { font-size:8px; line-height:1.3; font-weight:normal; }
        .destination-code { font-size:{{ mb_strlen($destination) > 14 ? 28 : ($dense ? 34 : 44) }}px; font-weight:bold; line-height:1.05; overflow-wrap:anywhere; word-wrap:break-word; }
        .customer { font-size:{{ $dense ? 9.5 : (mb_strlen($cage->customer->nama) > 100 ? 11 : (mb_strlen($cage->customer->nama) > 60 ? 16 : 20)) }}px; font-weight:bold; text-align:center; line-height:1.2; margin:{{ $dense ? 1 : 2 }}mm 0; word-wrap:break-word; }
        .barcode { margin:{{ $dense ? 1 : 2 }}mm 0; text-align:center; }
        .barcode img { display:block; width:88mm; height:{{ $dense ? 11 : 14 }}mm; margin:0 auto; }
        .cage-code { font-size:20px; font-weight:bold; line-height:1.2; }
        .product, .lot { margin:{{ $dense ? 1 : 1.5 }}mm 0; line-height:1.2; word-wrap:break-word; }
        .product { font-size:{{ $dense ? 8 : 9 }}px; }
        .lot { font-size:{{ $dense ? 7.5 : 9 }}px; }
        .product strong { font-size:11px; }
        .dates { width:100%; border-collapse:collapse; margin:{{ $dense ? .5 : 2 }}mm 0; }
        .dates td { width:50%; vertical-align:top; padding:0; }
        .dates strong { font-size:10px; }
        .balances { width:100%; border-collapse:collapse; margin-top:{{ $dense ? 1 : 3 }}mm; table-layout:fixed; }
        .balances td { vertical-align:top; padding:0; }
        .balances .qty-cell { width:57%; padding-right:3mm; }
        .qty-box { border:1.5px solid #000; width:auto; height:{{ ($dense ? 30 : 36) - ($hasLabelCode ? 4 : 0) }}mm; padding:1.5mm 2mm; }
        .qty-value { font-size:23px; font-weight:bold; line-height:1.2; }
        .write-space { height:{{ ($dense ? 15 : 21) - ($hasLabelCode ? 4 : 0) }}mm; }
        .net { padding:1mm 0 2mm; }
        .net strong { font-size:14px; }
        .initials { border:1px solid #000; height:{{ ($dense ? 14 : 20) - ($hasLabelCode ? 4 : 0) }}mm; padding:1.5mm; }
        .brand { border-top:1px solid #000; margin-top:{{ $dense ? 1 : 3 }}mm; padding-top:{{ $dense ? .5 : 1.5 }}mm; text-align:center; font-size:7px; }
        .label-code { overflow-wrap:anywhere; margin-top:1mm; font-size:8px; }
        .screen-controls { display:none; }
        @media screen {
            html { background:#e8edee; }
            body { padding:24px; }
            .screen-controls { display:block; text-align:center; margin-bottom:20px; font:14px Arial,sans-serif; }
            .screen-controls button { padding:10px 20px; cursor:pointer; }
            .thermal-label { width:{{ $paper['width_mm'] }}mm; min-height:{{ $paper['height_mm'] }}mm; padding:{{ $paper['margin_mm'] }}mm; background:#fff; margin:0 auto; box-shadow:0 2px 12px #0001; }
            .thermal-label + .thermal-label { margin-top:24px; }
        }
    </style>
    @include('pdf.partials.browser-preview', ['labelPreview' => true, 'previewPaper' => $paper])
</head>
<body>
    @unless($embeddedPreview ?? false)
    <div class="screen-controls"><button type="button" onclick="window.print()">Cetak {{ $copies }} label</button><p>100 × 150 mm · {{ $copies }} label per cage</p></div>
    @endunless
    <main class="thermal-labels" id="inbound-intake-label">
        @for($copy = 1; $copy <= $copies; $copy++)
            <article class="thermal-label" data-label-copy="{{ $copy }}">
                <header class="destination"><div class="caption">LOKASI TUJUAN</div><div class="destination-code">{{ $destination }}</div></header>
                <div class="customer">{{ $cage->customer->nama }}</div>
                <div class="barcode"><img src="{{ $barcodeDataUri }}" alt="Barcode penerimaan {{ $cage->labelBarcode() }}"><div class="caption">PENERIMAAN {{ $cage->receipt_number ?? '—' }}@if($cage->label_revision > 1) · <span>Cetak ulang {{ $cage->label_revision }}</span>@endif</div><div class="cage-code">{{ $cage->cage_id }}</div></div>
                <div class="product">@if($cage->product->is_temporary)<strong>BELUM DIKETAHUI</strong>@else<strong>{{ $cage->product->kode }}</strong><br>{{ $cage->product->deskripsi }}@endif</div>
                <div class="lot"><span class="caption">LOT</span><br><strong>{{ $cage->lot_no ?: '—' }}</strong></div>
                <table class="dates"><tr><td><span class="caption">TANGGAL MASUK</span><br><strong>{{ $cage->tgl_masuk?->format('d/m/Y') ?? '—' }}</strong></td><td><span class="caption">KEDALUWARSA</span><br><strong>{{ $cage->expiry_date?->format('d/m/Y') ?? '—' }}</strong></td></tr></table>
                <table class="balances"><tr><td class="qty-cell"><div class="qty-box"><div class="caption">{{ $cage->jumlah_dus_sisa === null ? 'BERAT BERSIH (kg) · Tanpa dus' : 'QTY (DUS)' }}</div><div class="qty-value">{{ $cage->jumlah_dus_sisa === null ? number_format($cage->net_kg, 2) : $cage->jumlah_dus_sisa }}</div><div class="write-space"></div></div></td><td><div class="net"><span class="caption">BERAT BERSIH</span><br><strong>{{ number_format($cage->net_kg, 2) }} kg</strong><div class="caption">TARE {{ number_format($cage->tare_kg, 2) }} kg</div></div><div class="initials"><span class="caption">PARAF PETUGAS</span></div></td></tr></table>
                @if($labelCode ?? null)<div class="label-code">CODE {{ $labelCode }}</div>@endif
                <footer class="brand">{{ config('print.company.name') }}</footer>
            </article>
        @endfor
    </main>
</body>
</html>

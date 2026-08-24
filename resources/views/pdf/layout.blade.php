{{--
    Base PDF template — dipakai bersama Developer A & B (lihat config/print.php
    untuk penjelasan). Dokumen spesifik (Label Cage, Tanda Terima, Surat
    Jalan, Invoice) meng-extend layout ini, isi slot 'title' dan 'content'.

    Contoh pemakaian:
        @extends('pdf.layout')
        @section('title', 'Tanda Terima')
        @section('content')
            ...isi dokumen...
        @endsection
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>@yield('title', config('app.name'))</title>
    <style>
        @page {
            margin: {{ config('print.margin.top') }}mm {{ config('print.margin.right') }}mm {{ config('print.margin.bottom') }}mm {{ config('print.margin.left') }}mm;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 11px;
            color: #111;
        }

        .kop {
            display: table;
            width: 100%;
            border-bottom: 2px solid #111;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }

        .kop-logo {
            display: table-cell;
            width: 70px;
            vertical-align: middle;
        }

        .kop-logo img {
            max-width: 60px;
            max-height: 60px;
        }

        .kop-text {
            display: table-cell;
            vertical-align: middle;
        }

        .kop-text .company-name {
            font-size: 16px;
            font-weight: bold;
        }

        .kop-text .company-address {
            font-size: 10px;
            color: #444;
        }

        .doc-title {
            text-align: center;
            font-size: 14px;
            font-weight: bold;
            text-transform: uppercase;
            margin: 10px 0 16px;
        }

        .doc-footer {
            margin-top: 24px;
            font-size: 9px;
            color: #666;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="kop">
        @if (config('print.company.logo_path'))
            <div class="kop-logo">
                <img src="{{ config('print.company.logo_path') }}" alt="Logo">
            </div>
        @endif
        <div class="kop-text">
            <div class="company-name">{{ config('print.company.name') }}</div>
            <div class="company-address">{{ config('print.company.address') }}</div>
            @if (config('print.company.phone'))
                <div class="company-address">Telp: {{ config('print.company.phone') }}</div>
            @endif
        </div>
    </div>

    <div class="doc-title">@yield('title')</div>

    @yield('content')

    <div class="doc-footer">
        Dicetak dari sistem WMS Cold Storage — {{ now()->translatedFormat('d F Y H:i') }}
    </div>
</body>
</html>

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

        table.frame {
            width: 100%;
            border-collapse: collapse;
        }

        td {
            vertical-align: top;
            padding: 0;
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

        .qr-cell {
            width: 26mm;
            text-align: center;
        }

        .qr-cell img {
            width: 22mm;
            height: 22mm;
        }

        .cage-id {
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 0.5px;
            margin-top: 1px;
        }

        .header-cell {
            padding-left: 3mm;
        }

        .customer-name {
            font-size: 12px;
            font-weight: bold;
            line-height: 1.15;
        }

        .customer-address {
            font-size: 8px;
            color: #333;
            margin-top: 1px;
        }

        hr.sep {
            border: none;
            border-top: 1px dotted #999;
            margin: 2mm 0;
        }

        .produk {
            font-size: 11px;
            font-weight: bold;
        }

        .lot {
            font-size: 8px;
            color: #333;
            margin-top: 1px;
        }

        .bottom-row td {
            padding-top: 1mm;
        }

        .big-stat-label {
            font-size: 7px;
            font-weight: bold;
            letter-spacing: 0.5px;
        }

        .big-stat-value {
            font-size: 20px;
            font-weight: bold;
            line-height: 1;
            margin-top: 1px;
        }

        .side-fields {
            width: 42mm;
        }

        .side-field {
            margin-bottom: 1.5mm;
        }

        .side-field .badge {
            font-size: 6.5px;
        }

        .side-field .value {
            font-size: 9px;
            font-weight: bold;
            margin-top: 0.5mm;
        }
    </style>
</head>
<body>
    <table class="frame">
        <tr>
            <td class="qr-cell">
                <img src="{{ $qrDataUri }}" alt="QR {{ $cage->cage_id }}">
                <div class="cage-id">{{ $cage->cage_id }}</div>
            </td>
            <td class="header-cell">
                <span class="badge">CUSTOMER</span>
                <div class="customer-name">{{ $cage->customer->nama }}</div>
                @if ($cage->customer->alamat)
                    <div class="customer-address">{{ \Illuminate\Support\Str::limit($cage->customer->alamat, 70) }}</div>
                @endif

                <hr class="sep">

                <span class="badge">PRODUK</span>
                <div class="produk">{{ $cage->product->kode }} — {{ $cage->product->deskripsi }}</div>
                <div class="lot">Lot: {{ $cage->lot_no }}</div>
            </td>
        </tr>
        <tr class="bottom-row">
            <td colspan="2">
                <table class="frame">
                    <tr>
                        <td style="width: 30mm;">
                            <div class="big-stat-label">CAGE KE-</div>
                            <div class="big-stat-value">{{ $cagePosition }}/{{ $cageTotal }}</div>
                        </td>
                        <td class="side-fields">
                            <div class="side-field">
                                <span class="badge">BERAT BERSIH</span>
                                <div class="value">{{ number_format((float) $cage->net_kg, 2) }} kg</div>
                            </div>
                            <div class="side-field">
                                <span class="badge">JUMLAH DUS</span>
                                <div class="value">{{ $cage->jumlah_dus_awal }} dus</div>
                            </div>
                            <div class="side-field">
                                <span class="badge">MASUK</span>
                                <div class="value">{{ $cage->tgl_masuk->translatedFormat('d M Y') }}</div>
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>

@extends('pdf.layout')

@section('title', 'Tanda Terima Barang')

@section('content')
    {{--
        ⚠️ DRAFT — belum diverifikasi ke form fisik asli (kertas kuning,
        prd.md §14). Banner ini SENGAJA muncul di setiap cetakan supaya
        siapa pun yang pegang kertasnya tahu ini belum final — jangan
        dihapus sampai layout sungguhan dikonfirmasi dan baris ini memang
        diminta dihapus.
    --}}
    <div style="border: 2px solid #b45309; background: #fef3c7; color: #92400e; padding: 8px; margin-bottom: 12px; font-size: 10px; font-weight: bold; text-align: center;">
        ⚠ DRAFT — LAYOUT BELUM DIVERIFIKASI KE FORM FISIK ASLI. JANGAN DIPAKAI UNTUK TRANSAKSI RESMI SEBELUM DIREVIEW.
    </div>

    <table style="width: 100%; font-size: 11px; margin-bottom: 12px;">
        <tr>
            <td style="width: 50%; vertical-align: top;">
                <strong>No. Tanda Terima:</strong> TT-{{ $order->no }}<br>
                <strong>No. Inbound Order:</strong> {{ $order->no }}<br>
                <strong>Tanggal:</strong> {{ $order->tanggal->format('d/m/Y') }}
            </td>
            <td style="width: 50%; vertical-align: top;">
                <strong>Customer:</strong> {{ $order->customer->nama }}<br>
                <strong>Supplier:</strong> {{ $order->supplier ?? '-' }}<br>
                <strong>No. Container/Lot:</strong> {{ $order->container_no ?? '-' }} &nbsp;
                <strong>No. ASN:</strong> {{ $order->asn_no ?? '-' }}
            </td>
        </tr>
    </table>

    <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
        <thead>
            <tr style="background: #eee;">
                <th style="border: 1px solid #999; padding: 4px;">Cage ID</th>
                <th style="border: 1px solid #999; padding: 4px;">Produk</th>
                <th style="border: 1px solid #999; padding: 4px;">Lot Number</th>
                <th style="border: 1px solid #999; padding: 4px;">Expiry Date</th>
                <th style="border: 1px solid #999; padding: 4px;">Jml Dus</th>
                <th style="border: 1px solid #999; padding: 4px;">Berat Kotor (kg)</th>
                <th style="border: 1px solid #999; padding: 4px;">Berat Bersih (kg)</th>
                <th style="border: 1px solid #999; padding: 4px;">Kondisi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($order->cages as $cage)
                <tr>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->cage_id }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->product->kode }} — {{ $cage->product->deskripsi }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->lot_no }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->expiry_date?->format('d/m/Y') ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $cage->jumlah_dus_awal }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $cage->gross_kg }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $cage->net_kg }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->stock_status }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" style="border: 1px solid #ccc; padding: 4px; text-align: center;">Belum ada cage untuk order ini.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr style="font-weight: bold;">
                <td colspan="4" style="border: 1px solid #999; padding: 4px; text-align: right;">Total</td>
                <td style="border: 1px solid #999; padding: 4px; text-align: right;">{{ $order->cages->sum('jumlah_dus_awal') }}</td>
                <td style="border: 1px solid #999; padding: 4px; text-align: right;">{{ number_format($order->cages->sum('gross_kg'), 2) }}</td>
                <td style="border: 1px solid #999; padding: 4px; text-align: right;">{{ number_format($order->cages->sum('net_kg'), 2) }}</td>
                <td style="border: 1px solid #999; padding: 4px;"></td>
            </tr>
        </tfoot>
    </table>

    <table style="width: 100%; margin-top: 40px; font-size: 10px;">
        <tr>
            <td style="width: 33%; text-align: center;">
                Diserahkan oleh,<br><br><br><br>
                (____________________)<br>
                Supplier/Driver
            </td>
            <td style="width: 33%; text-align: center;">
                Diperiksa oleh,<br><br><br><br>
                (____________________)<br>
                Admin Gudang
            </td>
            <td style="width: 33%; text-align: center;">
                Diterima oleh,<br><br><br><br>
                (____________________)<br>
                Supervisor
            </td>
        </tr>
    </table>
@endsection

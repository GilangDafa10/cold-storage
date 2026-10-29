@extends('pdf.layout')

@section('title', 'Laporan Inbound')

@section('content')
    {{--
        Review #1 T-4/6.1 (2026-08-31): banner DRAFT dulu ikut tercetak di
        sini juga (bug sejenis dengan Tanda Terima/Surat Jalan, ditemukan
        sekalian saat memperbaiki itu). Peringatannya sudah ada di layar
        (resources/views/filament/pages/laporan-inbound.blade.php) SEBELUM
        user sampai ke tombol Export PDF -- tidak perlu diulang di dalam
        dokumen yang ikut ke luar sistem.
    --}}
    <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
        <thead>
            <tr style="background: #eee;">
                <th style="border: 1px solid #999; padding: 4px;">No. Order</th>
                <th style="border: 1px solid #999; padding: 4px;">Pelanggan</th>
                <th style="border: 1px solid #999; padding: 4px;">Supplier</th>
                <th style="border: 1px solid #999; padding: 4px;">Tanggal</th>
                <th style="border: 1px solid #999; padding: 4px;">No. Container</th>
                <th style="border: 1px solid #999; padding: 4px;">No. ASN</th>
                <th style="border: 1px solid #999; padding: 4px;">Status</th>
                <th style="border: 1px solid #999; padding: 4px;">Jml Cage</th>
                <th style="border: 1px solid #999; padding: 4px;">Total Dus</th>
                <th style="border: 1px solid #999; padding: 4px;">Total Berat Bersih (kg)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $order)
                <tr>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $order->no }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $order->customer->nama }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $order->supplier ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $order->tanggal->format('d/m/Y') }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $order->container_no ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $order->asn_no ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ ucfirst($order->status) }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $order->cages_count }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $order->total_dus ?? '—' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ number_format($order->total_berat ?? 0, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection

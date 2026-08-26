@extends('pdf.layout')

@section('title', 'Laporan Inbound')

@section('content')
    <div style="border: 2px solid #b45309; background: #fef3c7; color: #92400e; padding: 8px; margin-bottom: 12px; font-size: 10px; font-weight: bold; text-align: center;">
        ⚠ DRAFT — bentuk laporan ini belum dikonfirmasi ke pemilik proyek (prd.md tidak beri daftar kolom pasti untuk Laporan Inbound).
    </div>

    <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
        <thead>
            <tr style="background: #eee;">
                <th style="border: 1px solid #999; padding: 4px;">No. Order</th>
                <th style="border: 1px solid #999; padding: 4px;">Customer</th>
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
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $order->total_dus ?? 0 }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ number_format($order->total_berat ?? 0, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection

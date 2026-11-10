@extends('pdf.layout')

@section('title', 'Laporan Outbound')

@section('content')
    <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
        <thead>
            <tr style="background: #eee;">
                <th style="border: 1px solid #999; padding: 4px;">No. Outbound</th>
                <th style="border: 1px solid #999; padding: 4px;">Pelanggan</th>
                <th style="border: 1px solid #999; padding: 4px;">Tujuan</th>
                <th style="border: 1px solid #999; padding: 4px;">No. Kendaraan</th>
                <th style="border: 1px solid #999; padding: 4px;">Cage</th>
                <th style="border: 1px solid #999; padding: 4px;">Produk</th>
                <th style="border: 1px solid #999; padding: 4px;">Dus Keluar</th>
                <th style="border: 1px solid #999; padding: 4px;">Berat Keluar (kg)</th>
                <th style="border: 1px solid #999; padding: 4px;">Tgl Pengambilan</th>
                <th style="border: 1px solid #999; padding: 4px;">Waktu Keluar Gudang</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $pick)
                <tr>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $pick->outboundOrder->no }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $pick->outboundOrder->customer->nama }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $pick->outboundOrder->tujuan }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $pick->outboundOrder->no_kendaraan }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $pick->cage->cage_id }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $pick->outboundLine->product->kode }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $pick->dus_aktual }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $pick->net_kg_keluar }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $pick->picked_at?->format('d/m/Y H:i') }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $pick->gateout_at?->format('d/m/Y H:i') ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection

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
                    <x-pdf.value-cell :value="$pick->outboundOrder->tujuan" />
                    <x-pdf.value-cell :value="$pick->outboundOrder->no_kendaraan" />
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $pick->cage->cage_id }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $pick->outboundLine->product->kode }}</td>
                    <x-pdf.value-cell :value="$pick->dus_aktual" numeric />
                    <x-pdf.value-cell :value="$pick->net_kg_keluar" numeric />
                    <x-pdf.value-cell :value="$pick->picked_at?->format('d/m/Y H:i')" />
                    <x-pdf.value-cell :value="$pick->gateout_at?->format('d/m/Y H:i')" />
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection

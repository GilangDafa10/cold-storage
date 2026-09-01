@extends('pdf.layout')

@section('title', 'Kartu Stock / Movement Log')

@section('content')
    <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
        <thead>
            <tr style="background: #eee;">
                <th style="border: 1px solid #999; padding: 4px;">Tanggal</th>
                <th style="border: 1px solid #999; padding: 4px;">Cage Number</th>
                <th style="border: 1px solid #999; padding: 4px;">Pelanggan</th>
                <th style="border: 1px solid #999; padding: 4px;">Produk</th>
                <th style="border: 1px solid #999; padding: 4px;">Tipe</th>
                <th style="border: 1px solid #999; padding: 4px;">Jml Dus</th>
                <th style="border: 1px solid #999; padding: 4px;">Berat (kg)</th>
                <th style="border: 1px solid #999; padding: 4px;">User</th>
                <th style="border: 1px solid #999; padding: 4px;">Referensi</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $movement)
                <tr>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $movement->tanggal->format('d/m/Y') }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $movement->cage->cage_id ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $movement->cage->customer->nama ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $movement->cage->product->kode ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $movement->tipe === 'IN' ? 'Masuk' : ($movement->tipe === 'OUT' ? 'Keluar' : $movement->tipe) }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $movement->dus }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $movement->net_kg }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $movement->user->name ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $movement->referenceLabel() ?? '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection

@extends('pdf.layout')

@section('title', 'Laporan Aging Stock')

@section('content')
    <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
        <thead>
            <tr style="background: #eee;">
                <th style="border: 1px solid #999; padding: 4px;">Cage Number</th>
                <th style="border: 1px solid #999; padding: 4px;">Product</th>
                <th style="border: 1px solid #999; padding: 4px;">Pelanggan</th>
                <th style="border: 1px solid #999; padding: 4px;">Location</th>
                <th style="border: 1px solid #999; padding: 4px;">Tgl Masuk</th>
                <th style="border: 1px solid #999; padding: 4px;">Aging (Hari)</th>
                <th style="border: 1px solid #999; padding: 4px;">Jml Dus</th>
                <th style="border: 1px solid #999; padding: 4px;">Berat Bersih</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $cage)
                <tr>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->cage_id }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->product->kode }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->customer->nama }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ \App\Support\LocationCode::html($cage->location->kode ?? '-') }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->tgl_masuk->format('d/m/Y') }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $cage->tgl_masuk->startOfDay()->diffInDays(now()->startOfDay()) }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $cage->jumlah_dus_sisa }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $cage->net_kg }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection

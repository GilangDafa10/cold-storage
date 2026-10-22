@extends('pdf.layout')

@section('title', 'Laporan Okupansi')

@section('content')
    <table style="width: 100%; border-collapse: collapse; font-size: 10px; margin-bottom: 12px;">
        <tr>
            <td style="padding: 3px;">Total Lokasi Aktif: <strong>{{ $summary['total'] }}</strong></td>
            <td style="padding: 3px;">Kosong: <strong>{{ $summary['kosong'] }}</strong></td>
            <td style="padding: 3px;">Terisi Sebagian: <strong>{{ $summary['sebagian'] }}</strong></td>
            <td style="padding: 3px;">Penuh: <strong>{{ $summary['penuh'] }}</strong></td>
            <td style="padding: 3px;">Okupansi Keseluruhan: <strong>{{ $summary['persen'] }}%</strong></td>
        </tr>
    </table>

    <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
        <thead>
            <tr style="background: #eee;">
                <th style="border: 1px solid #999; padding: 4px;">Kode Lokasi</th>
                <th style="border: 1px solid #999; padding: 4px;">Chamber</th>
                <th style="border: 1px solid #999; padding: 4px;">Baris</th>
                <th style="border: 1px solid #999; padding: 4px;">Kolom</th>
                <th style="border: 1px solid #999; padding: 4px;">Status</th>
                <th style="border: 1px solid #999; padding: 4px;">Kapasitas</th>
                <th style="border: 1px solid #999; padding: 4px;">Terpakai</th>
                <th style="border: 1px solid #999; padding: 4px;">Kosong</th>
                <th style="border: 1px solid #999; padding: 4px;">Okupansi</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $location)
                <tr>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ \App\Support\LocationCode::html($location->kode) }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $location->chamber }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $location->baris ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $location->kolom ?? 'Belum dipetakan' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ ucfirst($location->status) }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $location->kapasitas ?? 'Tidak dibatasi' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $location->occupying_cages_count }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $location->sisaKapasitas($location->occupying_cages_count) ?? 'Tidak dibatasi' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ ($p = $location->persenOkupansi($location->occupying_cages_count)) !== null ? $p.'%' : '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection

@extends('pdf.layout')

@section('title', 'Laporan Stock by Location')

@section('content')
    <table style="width: 100%; border-collapse: collapse; font-size: 8px;">
        <thead>
            <tr style="background: #eee;">
                <th style="border: 1px solid #999; padding: 3px;">Product</th>
                <th style="border: 1px solid #999; padding: 3px;">Description</th>
                <th style="border: 1px solid #999; padding: 3px;">Pallet</th>
                <th style="border: 1px solid #999; padding: 3px;">QTY On Hand</th>
                <th style="border: 1px solid #999; padding: 3px;">QTY Available</th>
                <th style="border: 1px solid #999; padding: 3px;">Cage No.</th>
                <th style="border: 1px solid #999; padding: 3px;">Code</th>
                <th style="border: 1px solid #999; padding: 3px;">Location</th>
                <th style="border: 1px solid #999; padding: 3px;">UOM</th>
                <th style="border: 1px solid #999; padding: 3px;">Status</th>
                <th style="border: 1px solid #999; padding: 3px;">Lot</th>
                <th style="border: 1px solid #999; padding: 3px;">Expiry</th>
                <th style="border: 1px solid #999; padding: 3px;">Doc. Date</th>
                <th style="border: 1px solid #999; padding: 3px;">ASN No</th>
                <th style="border: 1px solid #999; padding: 3px;">Berat Bersih</th>
                <th style="border: 1px solid #999; padding: 3px;">Pelanggan</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $cage)
                <tr>
                    <td style="border: 1px solid #ccc; padding: 3px;">{{ $cage->product->kode }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px;">{{ $cage->product->deskripsi }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px;">{{ $cage->product->pallet_denomination ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px; text-align: right;">{{ $cage->jumlah_dus_sisa }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px; text-align: right;">{{ $cage->qty_available }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px;">{{ $cage->cage_id }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px;">{{ $cage->nomor_code ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px;">{{ $cage->location->kode ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px;">{{ $cage->product->uom }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px;">{{ $cage->stock_status }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px;">{{ $cage->lot_no }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px;">{{ $cage->expiry_date?->format('d/m/Y') ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px;">{{ $cage->inboundOrder->tanggal?->format('d/m/Y') ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px;">{{ $cage->inboundOrder->asn_no ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px; text-align: right;">{{ $cage->net_kg }}</td>
                    <td style="border: 1px solid #ccc; padding: 3px;">{{ $cage->customer->nama }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection

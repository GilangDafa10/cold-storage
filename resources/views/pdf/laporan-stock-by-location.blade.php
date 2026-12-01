@extends('pdf.layout')

@section('title', 'Laporan Stock by Location')

@section('content')
    <p style="font-size: 9px; line-height: 1.5;">{{ \App\Services\StockEligibilityService::REPORT_DEFINITION }}</p>
    <style>
        .stock-table { width: 100%; border-collapse: collapse; font-size: 9px; table-layout: fixed; }
        .stock-table th, .stock-table td { border: 1px solid #999; padding: 4px; vertical-align: top; overflow-wrap: anywhere; word-wrap: break-word; }
        .stock-table th { background: #eee; }
        .stock-table .number { text-align: right; }
        .stock-table .detail { font-size: 8px; color: #444; background: #f7f7f7; }
        .stock-table .expired { color: #9b1c1c; }
    </style>
    <table class="stock-table">
        <thead>
            <tr>
                <th>SKU</th><th>Cage</th><th>Lokasi</th><th>Berat Sisa kg</th>
                <th>Saldo Fisik Tercatat dus</th><th>Direservasi dus</th><th>Bebas Reservasi dus</th>
                <th>Syarat Dasar Auto-pick dus</th><th>Kondisi</th><th>Expiry</th><th>Status Expiry</th><th>Pelanggan</th>
            </tr>
        </thead>
        @foreach ($rows as $cage)
            @php
                $eligibility = app(\App\Services\StockEligibilityService::class);
                $qty = $eligibility->quantities($cage);
            @endphp
            <tbody>
                <tr>
                    <td>{{ $cage->product->kode }}</td><td>{{ $cage->cage_id }}</td>
                    <x-pdf.value-cell :value="\App\Support\LocationCode::html($cage->location?->kode, '')" /><td class="number">{{ $cage->net_kg }}</td>
                    <x-pdf.value-cell :value="$qty['physical_dus']" numeric /><x-pdf.value-cell :value="$qty['reserved_dus']" numeric />
                    <x-pdf.value-cell :value="$qty['unreserved_dus']" numeric /><x-pdf.value-cell :value="$qty['auto_pickable_dus']" numeric />
                    <td>{{ $cage->stock_status }}</td><x-pdf.value-cell :value="$cage->expiry_date?->format('d/m/Y')" />
                    <td @class(['expired' => $eligibility->isExpired($cage)])>{{ $eligibility->expiryLabel($cage) }}</td>
                    <td>{{ $cage->customer->nama }}</td>
                </tr>
                <tr>
                    <td colspan="12" class="detail">
                        Deskripsi: {{ $cage->product->deskripsi }}; Isi palet: {{ $cage->product->pallet_denomination ?? '-' }};
                        Code: {{ $cage->nomor_code ?? '-' }}; UOM: {{ $cage->product->uom }}; Lot: {{ $cage->lot_no }};
                        Tanggal dokumen: {{ $cage->inboundOrder->tanggal?->format('d/m/Y') ?? '-' }};
                        ASN: {{ $cage->inboundOrder->asn_no ?? '-' }}
                        @if($cage->jumlah_dus_sisa === null)
                            ; Tanpa dus · Direservasi: {{ number_format($qty['reserved_kg'], 2) }} kg
                            ; Bebas reservasi: {{ number_format($qty['unreserved_kg'], 2) }} kg
                        @endif
                    </td>
                </tr>
            </tbody>
        @endforeach
    </table>
@endsection

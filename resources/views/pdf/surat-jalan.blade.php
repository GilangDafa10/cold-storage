@extends('pdf.layout')

@section('title', 'Surat Jalan')

@section('content')
    @php
        $lembar ??= \App\Models\Setting::current()->lembarFor('surat_jalan');
        $orderQr = app(\App\Services\BarcodeService::class)->toQrPngDataUri($order->no);
    @endphp
    @foreach ($lembar as $nomor => $label)
        <div @if (! $loop->first) style="page-break-before: always;" @endif>
            @unless ($loop->first)
                @include('pdf.partials.kop', ['judul' => 'Surat Jalan'])
            @endunless
            <div style="text-align: right; font-size: 10px; font-weight: bold; margin-bottom: 6px;">Lembar {{ $nomor }} / {{ $label }}</div>
    <table style="width: 100%; font-size: 11px; margin-bottom: 12px;">
        <tr>
            <td style="vertical-align: top;">
                <strong>No. Surat Jalan:</strong> SJ-{{ $order->no }}<br>
                <strong>No. Outbound Order:</strong> {{ $order->no }}<br>
                <strong>Tanggal:</strong> {{ $order->tanggal->format('d/m/Y') }}
            </td>
            <td style="vertical-align: top;">
                <strong>Kepada:</strong> {{ $order->customer->nama }}<br>
                <strong>Tujuan:</strong> {{ $order->tujuan ?? '-' }}<br>
                <strong>No. Kendaraan:</strong> {{ $order->no_kendaraan ?? '-' }}
                @if (filled($order->customer_reference))
                    <br><strong>PO / surat jalan customer:</strong> {{ $order->customer_reference }}
                @endif
            </td>
            <td style="width: 34mm; vertical-align: top; text-align: center;">
                <img src="{{ $orderQr }}" data-delivery-note-qr alt="QR nomor order" style="width: 22mm; height: 22mm; padding: 5mm; background: #fff;"><br>
                <strong>Scan nomor order</strong>
            </td>
        </tr>
    </table>

    <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
        <thead>
            <tr style="background: #eee;">
                <th style="border: 1px solid #999; padding: 4px;">Cage ID</th>
                <th style="border: 1px solid #999; padding: 4px;">Produk</th>
                <th style="border: 1px solid #999; padding: 4px;">Lot Number</th>
                <th style="border: 1px solid #999; padding: 4px;">Jml Dus</th>
                <th style="border: 1px solid #999; padding: 4px;">Berat Bersih (kg)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($order->picks as $pick)
                <tr>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $pick->cage->cage_id }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $pick->outboundLine->product->kode }} — {{ $pick->outboundLine->product->deskripsi }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $pick->cage->lot_no }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $pick->dus_aktual ?? '—' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ number_format($pick->net_kg_keluar, 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" style="border: 1px solid #ccc; padding: 4px; text-align: center;">{{ $order->dock_finalization ? 'Pratinjau: belum ada finalisasi muat dan keluar untuk order ini.' : 'Belum ada pengambilan barang yang dikonfirmasi untuk order ini.' }}</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr style="font-weight: bold;">
                <td colspan="3" style="border: 1px solid #999; padding: 4px; text-align: right;">Total</td>
                <td style="border: 1px solid #999; padding: 4px; text-align: right;">{{ $order->picks->whereNotNull('dus_aktual')->isEmpty() ? '—' : $order->picks->sum('dus_aktual') }}</td>
                <td style="border: 1px solid #999; padding: 4px; text-align: right;">{{ number_format($order->picks->sum('net_kg_keluar'), 2) }}</td>
            </tr>
        </tfoot>
    </table>

    <table style="width: 100%; margin-top: 40px; font-size: 10px;">
        <tr>
            <td style="width: 33%; text-align: center;">
                Dikeluarkan oleh,<br><br><br><br>
                (____________________)<br>
                Admin Gudang
            </td>
            <td style="width: 33%; text-align: center;">
                Dibawa oleh,<br><br><br><br>
                (____________________)<br>
                Sopir
            </td>
            <td style="width: 33%; text-align: center;">
                Diterima oleh,<br><br><br><br>
                (____________________)<br>
                {{ $order->customer->nama }}
            </td>
        </tr>
    </table>
        </div>
    @endforeach
@endsection

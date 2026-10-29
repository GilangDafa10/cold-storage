@extends('pdf.layout')

@section('title', 'Tanda Terima Barang')

@section('content')
    @php($lembar ??= \App\Models\Setting::current()->lembarFor('tanda_terima'))
    @foreach ($lembar as $nomor => $label)
        <div @if (! $loop->first) style="page-break-before: always;" @endif>
            @unless ($loop->first)
                @include('pdf.partials.kop', ['judul' => 'Tanda Terima Barang'])
            @endunless
            <div style="text-align: right; font-size: 10px; font-weight: bold; margin-bottom: 6px;">Lembar {{ $nomor }} / {{ $label }}</div>
    {{--
        Review #1 T-4 (2026-08-31): banner DRAFT dulu ikut tercetak DI DALAM
        PDF ini -- niatnya jujur soal status layout, tapi begitu tercetak di
        kertas, banner itu ikut sampai ke tangan customer (kertas kuning
        sungguhan). Peringatannya TIDAK dihapus, cuma dipindah: sekarang
        muncul sebagai requiresConfirmation() sebelum tombol "Cetak Tanda
        Terima" diklik (lihat App\Filament\Resources\InboundOrderResource)
        -- yang dilihat operator gudang, bukan yang dibawa customer.
    --}}
    <table style="width: 100%; font-size: 11px; margin-bottom: 12px;">
        <tr>
            <td style="width: 50%; vertical-align: top;">
                <strong>No. Tanda Terima:</strong> TT-{{ $order->no }}<br>
                <strong>No. Inbound Order:</strong> {{ $order->no }}<br>
                <strong>Tanggal:</strong> {{ $order->tanggal->format('d/m/Y') }}
            </td>
            <td style="width: 50%; vertical-align: top;">
                <strong>Pelanggan:</strong> {{ $order->customer->nama }}<br>
                <strong>Supplier:</strong> {{ $order->supplier ?? '-' }}<br>
                <strong>No. Container/Lot:</strong> {{ $order->container_no ?? '-' }} &nbsp;
                <strong>No. ASN:</strong> {{ $order->asn_no ?? '-' }}
            </td>
        </tr>
    </table>

    <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
        <thead>
            <tr style="background: #eee;">
                <th style="border: 1px solid #999; padding: 4px;">Cage ID</th>
                <th style="border: 1px solid #999; padding: 4px;">Code</th>
                <th style="border: 1px solid #999; padding: 4px;">Produk</th>
                <th style="border: 1px solid #999; padding: 4px;">Lot Number</th>
                <th style="border: 1px solid #999; padding: 4px;">Expiry Date</th>
                <th style="border: 1px solid #999; padding: 4px;">Jml Dus</th>
                <th style="border: 1px solid #999; padding: 4px;">Berat Kotor (kg)</th>
                <th style="border: 1px solid #999; padding: 4px;">Berat Bersih (kg)</th>
                <th style="border: 1px solid #999; padding: 4px;">Kondisi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($order->cages as $cage)
                <tr>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->cage_id }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->nomor_code ?? ($cage->status === \App\CageStatus::PENDING ? 'belum diletakkan' : 'Code belum tersedia') }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->product->kode }} — {{ $cage->product->deskripsi }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->lot_no }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->expiry_date?->format('d/m/Y') ?? '-' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $cage->jumlah_dus_awal ?? '—' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ number_format($cage->inbound_gross_kg, 2) }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ number_format($cage->inbound_net_kg, 2) }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $cage->stock_status }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" style="border: 1px solid #ccc; padding: 4px; text-align: center;">Belum ada cage untuk order ini.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr style="font-weight: bold;">
                <td colspan="5" style="border: 1px solid #999; padding: 4px; text-align: right;">Total</td>
                <td style="border: 1px solid #999; padding: 4px; text-align: right;">{{ $order->cages->contains(fn ($cage) => $cage->jumlah_dus_awal !== null) ? $order->cages->sum('jumlah_dus_awal') : '—' }}</td>
                <td style="border: 1px solid #999; padding: 4px; text-align: right;">{{ number_format($order->cages->sum('inbound_gross_kg'), 2) }}</td>
                <td style="border: 1px solid #999; padding: 4px; text-align: right;">{{ number_format($order->cages->sum('inbound_net_kg'), 2) }}</td>
                <td style="border: 1px solid #999; padding: 4px;"></td>
            </tr>
        </tfoot>
    </table>

    <table style="width: 100%; margin-top: 40px; font-size: 10px;">
        <tr>
            <td style="width: 33%; text-align: center;">
                Diserahkan oleh,<br><br><br><br>
                (____________________)<br>
                Supplier/Driver
            </td>
            <td style="width: 33%; text-align: center;">
                Diperiksa oleh,<br><br><br><br>
                (____________________)<br>
                Admin Gudang
            </td>
            <td style="width: 33%; text-align: center;">
                Diterima oleh,<br><br><br><br>
                (____________________)<br>
                Supervisor
            </td>
        </tr>
    </table>
        </div>
    @endforeach
@endsection

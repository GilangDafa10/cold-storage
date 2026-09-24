@extends('pdf.layout')

@section('title', 'Laporan Piutang')

@section('content')
    <p style="font-size: 10px; margin-bottom: 8px;">
        Total piutang: Rp {{ number_format($rows->sum('total'), 0, ',', '.') }} ({{ $rows->count() }} invoice belum lunas)
    </p>
    <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
        <thead>
            <tr style="background: #eee;">
                <th style="border: 1px solid #999; padding: 4px;">No. Invoice</th>
                <th style="border: 1px solid #999; padding: 4px;">Pelanggan</th>
                <th style="border: 1px solid #999; padding: 4px;">Referensi</th>
                <th style="border: 1px solid #999; padding: 4px;">Tgl Terbit</th>
                <th style="border: 1px solid #999; padding: 4px;">Periode</th>
                <th style="border: 1px solid #999; padding: 4px;">Total (Rp)</th>
                <th style="border: 1px solid #999; padding: 4px;">Umur Piutang (Hari)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $invoice)
                <tr>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $invoice->no }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $invoice->customer->nama }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $invoice->billing_reference ?? '—' }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $invoice->tanggalTerbit()->format('d/m/Y') }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $invoice->periode_awal->format('d/m/Y') }} – {{ $invoice->periode_akhir->format('d/m/Y') }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ number_format($invoice->total, 0, ',', '.') }}</td>
                    {{-- Review 3 P2 (2026-09-08): lihat komentar lengkap di
                         LaporanPiutang -- pakai Invoice::umurPiutangHari()
                         (tidak pernah negatif) yang SAMA dengan tabel di
                         layar, bukan hitung ulang terpisah yang bisa
                         divergen. --}}
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ $invoice->umurPiutangHari() ?? 'Belum jatuh tempo' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection

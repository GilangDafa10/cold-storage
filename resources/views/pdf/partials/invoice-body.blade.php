    <table style="width: 100%; margin-bottom: 16px;">
        <tr>
            <td style="width: 50%; vertical-align: top;">
                <strong>Kepada:</strong><br>
                {{ $invoice->customer->nama }}<br>
                {{ $invoice->customer->alamat }}
                @if ($invoice->billing_email)
                    <br>Email tagihan: {{ $invoice->billing_email }}
                @endif
                @if ($invoice->customer->npwp)
                    <br>NPWP: {{ $invoice->customer->npwp }}
                @endif
                @if ($companyNpwp = \App\Models\Setting::current()->company_npwp)
                    <br><span style="color: #555;">NPWP Penerbit: {{ $companyNpwp }}</span>
                @endif
            </td>
            <td style="width: 50%; vertical-align: top; text-align: right;">
                <strong>No. Invoice:</strong> {{ $invoice->no }}<br>
                <strong>Tanggal:</strong> {{ $invoice->tanggalTerbit()->translatedFormat('d F Y') }}<br>
                @if ($invoice->billing_reference)
                    <strong>Referensi Tagihan:</strong> {{ $invoice->billing_reference }}<br>
                @endif
                {{-- Review 3 S7 (2026-09-08): lihat komentar lengkap di
                     InvoiceResource -- label diganti jujur sesuai isi
                     sebenarnya (rentang tanggal generate, BUKAN periode
                     yang ditagih -- itu ada per baris tabel di bawah).
                     Data/logic TIDAK diubah, cuma label. --}}
                <strong>Periode Transaksi:</strong> {{ $invoice->periode_awal->format('d/m/Y') }} – {{ $invoice->periode_akhir->format('d/m/Y') }}<br>
                @if ($invoice->jatuh_tempo)
                    <strong>Jatuh Tempo:</strong> {{ $invoice->jatuh_tempo->format('d/m/Y') }}<br>
                @endif
                <strong>Status:</strong> {{ ucfirst($invoice->status) }}
            </td>
        </tr>
    </table>

    <table style="width: 100%; border-collapse: collapse; font-size: 10px;">
        <thead>
            <tr style="background: #eee;">
                <th style="border: 1px solid #999; padding: 4px; text-align: left;">Deskripsi</th>
                <th style="border: 1px solid #999; padding: 4px; text-align: right;">Qty</th>
                <th style="border: 1px solid #999; padding: 4px; text-align: left;">Satuan</th>
                <th style="border: 1px solid #999; padding: 4px; text-align: right;">Tarif</th>
                <th style="border: 1px solid #999; padding: 4px; text-align: right;">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->lines as $line)
                <tr>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $line->deskripsi }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">{{ number_format($line->qty, 2) }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px;">{{ $line->satuan }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">Rp {{ number_format($line->tarif, 0, ',', '.') }}</td>
                    <td style="border: 1px solid #ccc; padding: 4px; text-align: right;">Rp {{ number_format($line->jumlah, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table style="width: 100%; margin-top: 12px;">
        <tr>
            <td style="width: 70%;"></td>
            <td style="width: 30%;">
                <table style="width: 100%; font-size: 11px;">
                    <tr>
                        <td>Subtotal</td>
                        <td style="text-align: right;">Rp {{ number_format($invoice->subtotal, 0, ',', '.') }}</td>
                    </tr>
                    {{-- Review 2 O9 (2026-09-07): baris diskon dulu tidak
                         pernah ada -- dokumen yang benar-benar sampai ke
                         customer sekarang menunjukkan diskon-nya (kalau
                         ada), bukan cuma total akhir yang sudah dipotong
                         tanpa keterangan. Disembunyikan kalau 0 (invoice
                         tanpa diskon) supaya tidak mengganggu dokumen yang
                         sudah rapi. --}}
                    @if ($invoice->diskon > 0)
                        <tr>
                            <td>Diskon</td>
                            <td style="text-align: right;">- Rp {{ number_format($invoice->diskon, 0, ',', '.') }}</td>
                        </tr>
                    @endif
                    @if ($invoice->ppn_auto && $invoice->dpp !== null)
                        <tr>
                            <td>DPP Nilai Lain</td>
                            <td style="text-align: right;">Rp {{ number_format($invoice->dpp, 0, ',', '.') }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td>PPN{{ $invoice->ppn_auto ? ' '.rtrim(rtrim(number_format($invoice->ppn_rate, 2, ',', '.'), '0'), ',').'%' : '' }}</td>
                        <td style="text-align: right;">Rp {{ number_format($invoice->ppn, 0, ',', '.') }}</td>
                    </tr>
                    @if ($invoice->pph23Information() !== null)
                        <tr>
                            <td>Informasi PPh 23 ({{ number_format($invoice->pph23_rate, 2, ',', '.') }}%)</td>
                            <td style="text-align: right;">Rp {{ number_format($invoice->pph23Information(), 0, ',', '.') }}</td>
                        </tr>
                        <tr><td colspan="2" style="font-size: 9px;">Dari subtotal setelah diskon sebelum PPN; tidak mengurangi total invoice.</td></tr>
                    @endif
                    <tr style="font-weight: bold; border-top: 1px solid #333;">
                        <td>Total</td>
                        <td style="text-align: right;">Rp {{ number_format($invoice->total, 0, ',', '.') }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

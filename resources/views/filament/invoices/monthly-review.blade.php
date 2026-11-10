@if ($review)
    @php
        $counts = collect($review['rows'])->countBy('status');
        $readyTotal = collect($review['rows'])->where('status', 'ready')->sum('total');
        $labels = ['ready' => 'Siap', 'blocked' => 'Tertahan', 'empty' => 'Tanpa tagihan', 'issued' => 'Terbit / Lunas', 'failed' => 'Gagal diproses'];
        $colors = ['ready' => 'success', 'blocked' => 'warning', 'empty' => 'gray', 'issued' => 'gray', 'failed' => 'danger'];
    @endphp
    <div style="display:grid;gap:1rem">
        <p><strong>{{ $counts['ready'] ?? 0 }} draft siap</strong> · Rp {{ number_format($readyTotal, 0, ',', '.') }}
            · {{ ($counts['blocked'] ?? 0) + ($counts['failed'] ?? 0) }} pelanggan tertahan</p>
        <div style="overflow:auto;max-height:55vh;border:1px solid #dce5e2;border-radius:12px">
            <table style="width:100%;border-collapse:collapse;text-align:left;font-size:14px">
                <thead style="background:#edf4f1">
                    <tr>
                        @foreach (['Pelanggan', 'Invoice', 'Status', 'Total', 'Catatan'] as $heading)
                            <th scope="col" style="padding:12px;white-space:nowrap">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($review['rows'] as $row)
                        <tr style="border-top:1px solid #dce5e2;vertical-align:top">
                            <td style="padding:12px;min-width:180px">{{ $row['customer'] }}</td>
                            <td style="padding:12px;white-space:nowrap">
                                @if ($row['invoice_id'])
                                    <a href="{{ \App\Filament\Resources\InvoiceResource::getUrl('edit', ['record' => $row['invoice_id']]) }}" target="_blank" rel="noopener" style="color:#08604b;text-decoration:underline">{{ $row['no'] }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td style="padding:12px;white-space:nowrap"><x-filament::badge :color="$colors[$row['status']]">{{ $labels[$row['status']] }}</x-filament::badge></td>
                            <td style="padding:12px;text-align:right;white-space:nowrap">{{ $row['invoice_id'] ? 'Rp '.number_format($row['total'], 0, ',', '.') : '—' }}</td>
                            <td style="padding:12px;min-width:260px">
                                @foreach ($row['messages'] as $message)
                                    <p>{{ $message }}</p>
                                @endforeach
                                @if ($row['messages'] === [])
                                    {{ match ($row['status']) { 'ready' => 'Periksa rincian invoice sebelum menerbitkan.', 'issued' => 'Tidak diubah oleh proses bulanan.', default => 'Tidak ada tagihan untuk bulan ini.' } }}
                                @endif
                                @if ($row['processed_at'])
                                    <p style="font-size:12px;color:#647873;margin-top:4px">Terakhir diproses {{ $row['processed_at'] }} WIB</p>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="padding:16px;text-align:center">Belum ada pelanggan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p style="font-size:13px;color:#647873">Tinjauan {{ $review['label'] }} mengikuti data terbaru. Pelanggan tertahan perlu diperbaiki lalu diproses ulang. Invoice yang berubah setelah tinjauan harus ditinjau kembali.</p>
    </div>
@else
    <p>Pilih bulan tagihan yang sudah berakhir.</p>
@endif

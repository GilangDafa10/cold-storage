@if ($review)
    @php
        $counts = collect($review['rows'])->countBy('status');
        $readyTotal = collect($review['rows'])->where('status', 'ready')->sum('total');
        $labels = ['ready' => 'Siap', 'blocked' => 'Tertahan', 'empty' => 'Tanpa tagihan', 'issued' => 'Terbit / Lunas', 'failed' => 'Gagal diproses'];
        $colors = ['ready' => 'success', 'blocked' => 'warning', 'empty' => 'gray', 'issued' => 'gray', 'failed' => 'danger'];
    @endphp
    <div class="kent-monthly-review">
        <p><strong>{{ $counts['ready'] ?? 0 }} draft siap</strong> · Rp {{ number_format($readyTotal, 0, ',', '.') }}
            · {{ ($counts['blocked'] ?? 0) + ($counts['failed'] ?? 0) }} pelanggan tertahan</p>
        <div class="kent-monthly-review-scroll">
            <table class="kent-monthly-review-table">
                <thead>
                    <tr>
                        @foreach (['Pelanggan', 'Invoice', 'Status', 'Total', 'Catatan'] as $heading)
                            <th scope="col">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($review['rows'] as $row)
                        <tr>
                            <td class="kent-monthly-review-customer">{{ $row['customer'] }}</td>
                            <td class="kent-monthly-review-nowrap">
                                @if ($row['invoice_id'])
                                    <a href="{{ \App\Filament\Resources\InvoiceResource::getUrl('edit', ['record' => $row['invoice_id']]) }}" target="_blank" rel="noopener" class="kent-monthly-review-link">{{ $row['no'] }}</a>
                                @else
                                    <x-table-empty />
                                @endif
                            </td>
                            <td class="kent-monthly-review-nowrap"><x-filament::badge :color="$colors[$row['status']]">{{ $labels[$row['status']] }}</x-filament::badge></td>
                            <td class="kent-monthly-review-amount">
                                @if ($row['invoice_id'] && isset($row['total']))
                                    Rp {{ number_format($row['total'], 0, ',', '.') }}
                                @else
                                    <x-table-empty />
                                @endif
                            </td>
                            <td class="kent-monthly-review-notes">
                                @foreach ($row['messages'] as $message)
                                    <p>{{ $message }}</p>
                                @endforeach
                                @if ($row['messages'] === [])
                                    {{ match ($row['status']) { 'ready' => 'Periksa rincian invoice sebelum menerbitkan.', 'issued' => 'Tidak diubah oleh proses bulanan.', default => 'Tidak ada tagihan untuk bulan ini.' } }}
                                @endif
                                @if ($row['processed_at'])
                                    <p class="kent-monthly-review-time">Terakhir diproses {{ $row['processed_at'] }} WIB</p>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="kent-monthly-review-empty">Belum ada pelanggan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="kent-monthly-review-footnote">Tinjauan {{ $review['label'] }} mengikuti data terbaru. Pelanggan tertahan perlu diperbaiki lalu diproses ulang. Invoice yang berubah setelah tinjauan harus ditinjau kembali.</p>
    </div>
@else
    <p>Pilih bulan tagihan yang sudah berakhir.</p>
@endif

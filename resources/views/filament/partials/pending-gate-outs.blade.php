<div>
    <!-- Do what you can, with what you have, where you are. - Theodore Roosevelt -->
</div>
@if($pending->isNotEmpty())
    <aside class="wms-gateout-alert" role="status">
        <strong>Pengambilan belum dikonfirmasi keluar gudang</strong>
        <p>Melewati {{ app(\App\Services\PendingGateOutService::class)->warningMinutes() }} menit. Invoice pelanggan terkait diblokir sampai waktu keluar dipastikan.</p>
        <ul>@foreach($pending as $pendingPick)<li>{{ $pendingPick->cage?->cage_id ?? '-' }} · {{ $pendingPick->outboundOrder?->no }} · Diambil {{ $pendingPick->picked_at->format('d/m/Y H:i') }}</li>@endforeach</ul>
        <a href="{{ \App\Filament\Pages\ScanGateOut::getUrl() }}">Buka konfirmasi keluar gudang →</a>
    </aside>
@endif
@if(($invoiceReviews ?? collect())->isNotEmpty())
    <aside class="wms-gateout-alert" role="status"><strong>Tagihan lama perlu ditinjau</strong><p>Waktu keluar sudah dicatat. Invoice yang mencakup waktu tersebut tidak diubah otomatis; generate berikutnya menunggu peninjauan Supervisor.</p>
        <ul>@foreach($invoiceReviews as $reviewPick)<li>{{ $reviewPick->cage?->cage_id }} · Keluar {{ $reviewPick->gateout_at->format('d/m/Y H:i') }} · {{ $reviewPick->invoicesForReview()->pluck('no')->implode(', ') }}</li>@endforeach</ul>
        <a href="{{ \App\Filament\Pages\ScanGateOut::getUrl() }}">Buka peninjauan tagihan →</a>
    </aside>
@endif

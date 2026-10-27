@php($movements = collect($getState()))
<div class="kent-cage-movements" data-testid="cage-movement-timeline">
    @if ($movements->isEmpty())
        <p class="kent-cage-movement-empty">Belum ada pergerakan tercatat.</p>
    @else
        <ol aria-label="Riwayat pergerakan cage">
            @foreach ($movements as $movement)
                <li data-movement-id="{{ $movement->id }}" class="kent-cage-movement" data-type="{{ $movement->tipe }}">
                    <span class="kent-cage-movement-dot" aria-hidden="true"></span>
                    <div class="kent-cage-movement-top">
                        <strong>{{ $movement->tipe === 'IN' ? 'Masuk' : 'Keluar' }}</strong>
                        <time datetime="{{ $movement->tanggal->format('Y-m-d') }}">{{ $movement->tanggal->format('d/m/Y') }}</time>
                    </div>
                    <p class="kent-cage-movement-amount">@if($movement->dus !== null)<strong>{{ number_format($movement->dus, 0, ',', '.') }} dus</strong><span aria-hidden="true"> · </span>@endif{{ number_format((float) $movement->net_kg, 2, ',', '.') }} kg</p>
                    <p class="kent-cage-movement-meta">{{ $movement->referenceLabel() ?? 'Tanpa referensi' }} · {{ $movement->user?->name ?? 'Pengguna tidak tercatat' }}</p>
                </li>
            @endforeach
        </ol>
    @endif
</div>

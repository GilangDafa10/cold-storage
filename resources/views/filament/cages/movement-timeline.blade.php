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
                    <p class="kent-cage-movement-amount"><strong>{{ number_format($movement->dus, 0, ',', '.') }} dus</strong><span aria-hidden="true"> · </span>{{ number_format((float) $movement->net_kg, 2, ',', '.') }} kg</p>
                    <p class="kent-cage-movement-meta">{{ $movement->referenceLabel() ?? 'Tanpa referensi' }} · {{ $movement->user?->name ?? 'Pengguna tidak tercatat' }}</p>
                </li>
            @endforeach
        </ol>
    @endif
</div>
{{-- Infolist actions cannot mount a second action modal inside a drawer in Filament 3. --}}
<div x-data="{ sectionTitle: '', sectionDescription: '' }"
    x-on:cage-section-help.window="if ($event.detail.id === @js($getLivewire()->getId().'-cage-information')) { sectionTitle = $event.detail.title; sectionDescription = $event.detail.description; $dispatch('open-modal', { id: $event.detail.id }); }">
    <x-filament::modal :id="$getLivewire()->getId().'-cage-information'" width="md" :close-by-escaping="false"
        x-on:keydown.escape.window.capture="if (isOpen) { $event.stopImmediatePropagation(); close(); }">
        <x-slot name="heading"><span x-text="sectionTitle"></span></x-slot>
        <p class="kent-cage-section-explanation" x-text="sectionDescription"></p>
        <x-slot name="footer"><x-filament::button x-on:click="close()">Mengerti</x-filament::button></x-slot>
    </x-filament::modal>
</div>

<x-filament-panels::page>
    <x-warehouse-tabs active="move" />
    <a href="{{ \App\Filament\Pages\RoomMap::getUrl() }}" class="wms-floor-link">Lihat Peta Kamar</a>
    <x-filament::section heading="Pindahkan cage paling atas">
        <form wire:submit="findCage" class="wms-floor-toolbar"><label for="move-barcode">Barcode cage</label><input id="move-barcode" wire:model="barcode" required autocomplete="off" class="wms-floor-input"><x-filament::button type="submit" wire:loading.attr="disabled">Cari Cage</x-filament::button></form>
        @error('barcode')<p class="wms-floor-error">{{ $message }}</p>@enderror
        @if($this->cage)
            <p class="wms-floor-help">{{ $this->cage->cage_id }} · {{ $this->cage->product?->kode }} · {{ $this->cage->location?->kode }} · Level {{ $this->cage->stack_position ?? '—' }}</p>
            <form wire:submit="move" class="wms-floor-form"><label for="move-destination">Tujuan</label><select id="move-destination" wire:model="destinationId" wire:loading.attr="disabled" wire:target="findCage,move" required class="wms-floor-select"><option value="">Pilih titik lantai</option>@foreach($this->destinations as $location)@if($location->id!==$this->cage->location_id)<option value="{{ $location->id }}">{{ $location->kode }}</option>@endif @endforeach</select>
                @error('destinationId')<p class="wms-floor-error">{{ $message }}</p>@enderror
                <label for="move-reason">Alasan perpindahan</label><textarea id="move-reason" wire:model="reason" wire:loading.attr="disabled" wire:target="findCage,move" required minlength="5" maxlength="1000" class="wms-floor-input"></textarea>
                @error('reason')<p class="wms-floor-error">{{ $message }}</p>@enderror @error('cageId')<p class="wms-floor-error">{{ $message }}</p>@enderror
                <x-filament::button type="submit" wire:loading.attr="disabled">Konfirmasi Pindah Lokasi</x-filament::button>
            </form>
        @endif
    </x-filament::section>
    <x-filament::section heading="Riwayat perpindahan terbaru"><div class="wms-floor-history">@forelse($this->history as $movement)<article><strong>{{ $movement->cage?->cage_id }}</strong><span>{{ $movement->fromLocation?->kode }} → {{ $movement->toLocation?->kode }} · Level {{ $movement->to_position }}</span><p>{{ $movement->reason }}</p><small>{{ $movement->user?->name }} · {{ $movement->created_at->format('d/m/Y H:i') }}</small></article>@empty<p>Belum ada perpindahan.</p>@endforelse</div></x-filament::section>
</x-filament-panels::page>

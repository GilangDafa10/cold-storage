<x-filament-panels::page>
    <x-warehouse-tabs active="move" />
    <x-filament::section heading="Pindahkan cage paling atas">
        <form wire:submit="findCage" class="wms-floor-toolbar wms-move-search"><div class="wms-move-field"><label for="move-barcode">Barcode cage</label><input id="move-barcode" wire:model="barcode" required autocomplete="off" class="wms-floor-input"></div><x-filament::button type="submit" wire:loading.attr="disabled">Cari Cage</x-filament::button></form>
        @error('barcode')<p class="wms-floor-error">{{ $message }}</p>@enderror
        @if($this->cage)
            <p class="wms-floor-help">{{ $this->cage->cage_id }} · {{ $this->cage->product?->kode }} · {{ \App\Support\LocationCode::html($this->cage->location?->kode) }} · Level {{ $this->cage->stack_position ?? '—' }}</p>
            <form wire:submit="move" class="wms-floor-form">
                <fieldset class="wms-move-destination">
                    <legend>Tujuan</legend>
                    <div class="wms-move-field">
                        <label for="move-room">Kamar</label>
                        <select id="move-room" wire:model.live="destinationRoom" required class="wms-floor-select" wire:loading.attr="disabled" wire:target="findCage,move">
                            <option value="">Pilih kamar</option>
                            @foreach($this->destinationRooms as $room)<option value="{{ $room }}">Kamar {{ $room }}</option>@endforeach
                        </select>
                        @error('destinationRoom')<p class="wms-floor-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="wms-move-field">
                        <label for="move-row">Baris</label>
                        <select id="move-row" wire:model.live="destinationRow" required class="wms-floor-select" @disabled(blank($destinationRoom)) wire:loading.attr="disabled" wire:target="destinationRoom,findCage,move">
                            <option value="">Pilih baris</option>
                            @if(filled($destinationRoom))@foreach($this->destinationRows as $row)<option value="{{ $row }}">Baris {{ $row }}</option>@endforeach @endif
                        </select>
                        @error('destinationRow')<p class="wms-floor-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="wms-move-field">
                        <label for="move-destination">Kolom</label>
                        <select id="move-destination" wire:model="destinationId" required class="wms-floor-select" @disabled(blank($destinationRoom) || blank($destinationRow)) wire:loading.attr="disabled" wire:target="destinationRoom,destinationRow,findCage,move">
                            <option value="">Pilih kolom</option>
                            @foreach($this->destinationColumns as $location)<option value="{{ $location->id }}">Kolom {{ sprintf('%02d', $location->kolom) }} · {{ $location->kode }}</option>@endforeach
                        </select>
                        @error('destinationId')<p class="wms-floor-error">{{ $message }}</p>@enderror
                    </div>
                </fieldset>
                @if($this->destinations->isEmpty())<p class="wms-floor-help">Tidak ada tujuan tersedia. Semua lokasi lain penuh, diblokir, atau belum dipetakan.</p>@endif
                <label for="move-reason">Alasan perpindahan</label><textarea id="move-reason" wire:model="reason" wire:loading.attr="disabled" wire:target="findCage,move" required minlength="5" maxlength="1000" class="wms-floor-input"></textarea>
                @error('reason')<p class="wms-floor-error">{{ $message }}</p>@enderror @error('cageId')<p class="wms-floor-error">{{ $message }}</p>@enderror
                <x-filament::button type="submit" wire:loading.attr="disabled">Konfirmasi Pindah Lokasi</x-filament::button>
            </form>
        @endif
    </x-filament::section>
    <x-filament::section heading="Riwayat perpindahan terbaru" class="wms-move-history-section">
        <div class="wms-floor-history wms-move-history">
            @forelse($this->history as $movement)
                <article wire:key="move-history-{{ $movement->id }}">
                    <strong class="wms-move-history-cage">{{ $movement->cage?->cage_id ?? '—' }}</strong>
                    <div class="wms-move-history-route">
                        <span>{{ \App\Support\LocationCode::html($movement->fromLocation?->kode) }} <span aria-label="ke">→</span> {{ \App\Support\LocationCode::html($movement->toLocation?->kode) }}</span>
                        <small>Level {{ $movement->from_position ?? '—' }} → {{ $movement->to_position ?? '—' }}</small>
                    </div>
                    <p class="wms-move-history-reason">{{ $movement->reason }}</p>
                    <div class="wms-move-history-meta">
                        <span>{{ $movement->user?->name ?? '—' }}</span>
                        <time datetime="{{ $movement->created_at->toIso8601String() }}">{{ $movement->created_at->format('d/m/Y H:i') }}</time>
                    </div>
                </article>
            @empty
                <p class="wms-move-history-empty">Belum ada perpindahan.</p>
            @endforelse
        </div>
    </x-filament::section>
</x-filament-panels::page>

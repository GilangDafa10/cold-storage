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
    <x-filament::section heading="Riwayat perpindahan" class="wms-move-history-section">
        <div class="wms-movement-filters">
            <label class="wms-movement-search"><span class="sr-only">Cari riwayat perpindahan</span><x-heroicon-o-magnifying-glass /><input type="search" wire:model.live.debounce.350ms="historySearch" placeholder="Cari cage, lokasi, atau alasan" aria-label="Cari riwayat perpindahan"></label>
            <label><span class="sr-only">Petugas</span><select wire:model.live="historyActor" aria-label="Petugas"><option value="">Semua petugas</option>@foreach($this->historyActors as $actor)<option value="{{ $actor->id }}">{{ $actor->name }}</option>@endforeach</select></label>
            <label><span class="sr-only">Tanggal perpindahan</span><input type="date" wire:model.live="historyDate" aria-label="Tanggal perpindahan"></label>
            <button type="button" wire:click="resetHistoryFilters" class="wms-movement-reset"><x-heroicon-o-arrow-path />Reset</button>
        </div>
        @php($movements = $this->historyTable)
        <div class="wms-movement-table-scroll" role="region" aria-label="Riwayat perpindahan" tabindex="0">
            <table class="wms-movement-table">
                <thead><tr><th>Tanggal</th><th>Cage ID</th><th>Perubahan level</th><th>Lokasi awal → baru</th><th>Alasan</th><th>Petugas</th><th>Waktu</th></tr></thead>
                <tbody>
                    @forelse($movements as $movement)
                        <tr wire:key="move-history-{{ $movement->id }}">
                            <td>{{ $movement->created_at->format('d/m/Y') }}</td>
                            <td><strong>{{ $movement->cage?->cage_id ?? '—' }}</strong></td>
                            <td>Level {{ $movement->from_position ?? '—' }} → Level {{ $movement->to_position ?? '—' }}</td>
                            <td>{{ \App\Support\LocationCode::html($movement->fromLocation?->kode) }} → {{ \App\Support\LocationCode::html($movement->toLocation?->kode) }}</td>
                            <td class="wms-movement-reason">{{ $movement->reason }}</td>
                            <td>{{ $movement->user?->name ?? '—' }}</td>
                            <td><time datetime="{{ $movement->created_at->toIso8601String() }}">{{ $movement->created_at->format('H:i:s') }}</time></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="wms-movement-empty">{{ $historySearch !== '' || $historyActor !== '' || $historyDate !== '' ? 'Tidak ada perpindahan sesuai filter.' : 'Belum ada perpindahan.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="wms-movement-pagination">{{ $movements->links() }}</div>
    </x-filament::section>
</x-filament-panels::page>

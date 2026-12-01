<x-filament-panels::page>
    <x-warehouse-tabs active="move" />
    @php
        $cage = $this->cage;
        $locations = $this->locationOptions;
        $displayedRoom = $destinationRoom ?? $cage?->location?->chamber ?? $locations->first()?->chamber;
        $roomLocations = $locations->filter(fn ($location) => (string) $location->chamber === (string) $displayedRoom);
        $availabilityById = $this->destinationAvailability;
        $selected = $this->selectedDestination;
        $committed = $selected?->committedStackHeight() ?? 0;
        $selectedAvailable = $selected && $selected->id !== $sourceLocationId && $selected->status !== 'blocked' && ! $selected->isFull($committed);
        $nextPosition = $selected ? max((int) $selected->occupying_cages_max_stack_position, $selected->occupying_cages_count) + 1 : null;
    @endphp
    <div class="wms-move-workspace">
        <div class="wms-move-steps" x-data="{ code: $wire.entangle('barcode') }" data-testid="move-workspace">
            <section class="wms-move-step" aria-labelledby="move-step-one" data-testid="move-step-one">
                <h2 id="move-step-one"><span>1</span>Pilih cage</h2>
                <form wire:submit="findCage" novalidate>
                    <label for="move-barcode">Scan / ketik nomor cage</label>
                    <div class="wms-move-scan">
                        <input id="move-barcode" x-model="code" x-on:input.debounce.250ms="$wire.$refresh()" maxlength="80" autocomplete="off" spellcheck="false" placeholder="Contoh: D-0130" class="wms-floor-input" wire:loading.attr="readonly" wire:target="findCage,move,selectSuggestedCage">
                        <button type="submit" aria-label="Cari cage" wire:loading.attr="disabled" wire:target="findCage,move,selectSuggestedCage"><x-heroicon-o-magnifying-glass /></button>
                    </div>
                </form>
                @error('barcode')<p class="wms-floor-error">{{ $message }}</p>@enderror
                <div class="wms-move-cage-empty" x-show="!$wire.cageId && code.trim() === ''" data-testid="move-cage-empty">Belum ada cage dipilih.</div>
                @if(trim($barcode) !== '' && ! $cage)
                    <div class="wms-move-suggestions" wire:key="move-suggestions-{{ md5(trim($barcode)) }}" x-data="{ fetching: false }" x-show="code.trim() === @js(trim($barcode))" x-on:scroll.throttle.150ms="if (!fetching && $el.scrollTop + $el.clientHeight >= $el.scrollHeight - 80 && $el.querySelector('[data-suggestions-more]')) { fetching = true; $wire.loadMoreCageSuggestions(@js(trim($barcode))).finally(() => fetching = false) }" data-testid="move-cage-suggestions" role="region" aria-label="Hasil pencarian cage" tabindex="0" aria-live="polite">
                        @forelse(array_slice($this->cageSuggestions, 0, $suggestionLimit) as $suggestion)
                            <button type="button" wire:key="move-suggestion-{{ $suggestion['id'] }}" wire:click="selectSuggestedCage({{ $suggestion['id'] }})" class="wms-move-suggestion" data-suggestion-code="{{ $suggestion['code'] }}" @disabled(! $suggestion['selectable']) wire:loading.attr="disabled" wire:target="barcode,findCage,move,selectSuggestedCage">
                                <span class="wms-move-suggestion-heading"><strong>{{ $suggestion['code'] }}</strong><small>Level {{ $suggestion['level'] ?? '-' }}</small></span>
                                <span class="wms-move-suggestion-description" title="{{ $suggestion['customer'] }} · {{ $suggestion['product'] }}">{{ $suggestion['customer'] }} · {{ $suggestion['product'] }}</span>
                                <span class="wms-move-suggestion-location">{{ \App\Support\LocationCode::html($suggestion['location']) }}@if($suggestion['unavailable_reason'])<small> · {{ $suggestion['unavailable_reason'] }}</small>@endif</span>
                            </button>
                        @empty
                            <p>Tidak ada cage yang cocok.</p>
                        @endforelse
                        @if(count($this->cageSuggestions) > $suggestionLimit)<div data-suggestions-more class="wms-move-suggestions-more"><span wire:loading wire:target="loadMoreCageSuggestions">Memuat cage…</span></div>@endif
                    </div>
                @endif
                @if($cage)
                    <div class="wms-move-cage-result" x-show="code.trim() === $wire.resolvedBarcode" data-testid="move-cage-result" aria-live="polite">
                        <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                            <strong>{{ $cage->cage_id }}</strong>
                            <span class="wms-move-origin">{{ \App\Support\LocationCode::html($cage->location?->kode) }} · <abbr title="Level {{ $cage->stack_position ?? '-' }}">L{{ $cage->stack_position ?? '-' }}</abbr></span>
                        </div>
                        <p>{{ collect([$cage->customer?->nama, $cage->product?->deskripsi ?? $cage->product?->kode])->filter()->join(' · ') }}</p>
                    </div>
                @endif
                @error('cageId')<p class="wms-floor-error">{{ $message }}</p>@enderror
            </section>
            <section class="wms-move-step" aria-labelledby="move-step-two" data-testid="move-step-two">
                <h2 id="move-step-two"><span>2</span>Pilih tujuan</h2>
                <div class="wms-move-step-body">
                <div class="wms-move-rooms" role="group" aria-label="Kamar tujuan">
                    @foreach($locations->pluck('chamber')->unique() as $room)
                        <button type="button" wire:click="chooseDestinationRoom(@js((string) $room))" aria-pressed="{{ (string) $displayedRoom === (string) $room ? 'true' : 'false' }}" wire:loading.attr="disabled" wire:target="findCage,move,chooseDestination,chooseDestinationRoom" data-move-room="{{ $room }}">Kamar {{ $room }}</button>
                    @endforeach
                </div>
                <div class="wms-move-grid" id="move-destination" data-testid="move-location-grid">
                    @foreach($roomLocations->groupBy(fn ($location) => ($location->usesBlockLayout() ? 'block:' : 'legacy:').(ctype_digit((string) $location->baris) ? sprintf('%02d', (int) $location->baris) : (string) $location->baris)) as $rowKey => $rowLocations)
                        @php
                            $isBlock = $rowLocations->first()->usesBlockLayout();
                            $row = $isBlock ? $rowLocations->first()->block : sprintf('%02d', (int) $rowLocations->first()->baris);
                            $unavailableGroups = $rowLocations->filter(fn ($location) => $availabilityById[$location->id]['state'] === 'unavailable')
                                ->groupBy(fn ($location) => $availabilityById[$location->id]['short_reason'] ?? $availabilityById[$location->id]['reason']);
                        @endphp
                        <details class="wms-move-grid-row" name="move-destination-rows" wire:key="move-room-{{ $displayedRoom }}-row-{{ $rowKey }}" wire:ignore.self @if($destinationId && $destinationRow === (string) $row) open @endif>
                            <summary><span>{{ $isBlock ? 'Blok' : 'Baris' }} {{ $row }}</span><x-heroicon-o-chevron-down aria-hidden="true" /></summary>
                            <div class="wms-move-petaks">
                                @foreach($rowLocations as $location)
                                    @php
                                        $count = $location->committedStackHeight();
                                        $availability = $availabilityById[$location->id];
                                        $state = $availability['state'];
                                        $description = $availability['reason'] ?? ($location->isUnlimited() ? 'kapasitas tidak dibatasi' : 'sisa '.$location->sisaKapasitas($count).' slot');
                                    @endphp
                                    <button type="button" wire:key="move-location-{{ $location->id }}" wire:click="chooseDestination({{ $location->id }})" data-move-location="{{ $location->kode }}" data-state="{{ $state }}" title="{{ $description }}" aria-label="Tujuan {{ $location->kode }}, {{ $description }}" aria-pressed="{{ $destinationId === $location->id ? 'true' : 'false' }}" @disabled($state !== 'available') wire:loading.attr="disabled" wire:target="findCage,move,chooseDestination,chooseDestinationRoom">{{ $isBlock ? $location->kode : $row.'-'.sprintf('%02d', $location->kolom) }}</button>
                                @endforeach
                            </div>
                            @if($unavailableGroups->isNotEmpty())
                                <dl class="wms-move-unavailable" aria-label="Alasan petak tidak tersedia">
                                    @foreach($unavailableGroups as $shortReason => $unavailableLocations)
                                        <dt>{{ $unavailableLocations->pluck('kode')->join(', ') }}</dt>
                                        <dd>{{ $shortReason }}</dd>
                                    @endforeach
                                </dl>
                            @endif
                        </details>
                    @endforeach
                    @if($locations->isEmpty())<p class="wms-floor-help">Belum ada lokasi yang dipetakan.</p>@endif
                </div>
                @if($selected)
                    <div class="wms-move-selected" aria-live="polite">
                        <strong>{{ \App\Support\LocationCode::html($selected->kode) }}</strong>
                        <span>{{ $selected->isUnlimited() ? 'Kapasitas tidak dibatasi' : 'Sisa '.$selected->sisaKapasitas($committed).' slot' }}</span>
                    </div>
                @endif
                @error('destinationRoom')<p class="wms-floor-error">{{ $message }}</p>@enderror
                @error('destinationRow')<p class="wms-floor-error">{{ $message }}</p>@enderror
                @error('destinationId')<p class="wms-floor-error">{{ $message }}</p>@enderror
                <div class="wms-move-reason-label flex items-center justify-between gap-2">
                    <label for="move-reason">Alasan perpindahan</label>
                    <small id="move-reason-hint">Min. 5 karakter</small>
                </div>
                @if($this->storageWarning)<p role="alert">{{ $this->storageWarning }}</p>@endif
                <textarea id="move-reason" aria-describedby="move-reason-hint" wire:model.live.debounce.250ms="reason" wire:loading.attr="readonly" wire:target="findCage,move" minlength="5" maxlength="1000" rows="1" placeholder="Tulis alasan…" class="wms-floor-input"></textarea>
                @error('reason')<p class="wms-floor-error">{{ $message }}</p>@enderror
                </div>
            </section>
            <form wire:submit="move" novalidate class="wms-move-step" aria-labelledby="move-step-three" data-testid="move-step-three">
                <h2 id="move-step-three"><span>3</span>Konfirmasi</h2>
                <div class="wms-move-summary" aria-live="polite" data-testid="move-summary">
                    <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                        <strong><span class="sr-only">Cage </span><span x-text="$wire.cageId && code.trim() === $wire.resolvedBarcode ? @js($cage?->cage_id) : 'Belum dipilih'">{{ $cage?->cage_id ?? 'Belum dipilih' }}</span></strong>
                        <small x-show="$wire.cageId && code.trim() === $wire.resolvedBarcode">Level {{ $cage?->stack_position ?? '-' }}</small>
                    </div>
                    <div class="wms-move-route">
                        <div><small>Dari</small><strong x-show="$wire.cageId && code.trim() === $wire.resolvedBarcode">{{ \App\Support\LocationCode::html($cage?->location?->kode) }}</strong><strong x-show="!$wire.cageId || code.trim() !== $wire.resolvedBarcode"><x-table-empty /></strong></div>
                        <span aria-hidden="true">→</span>
                        <div><small>Ke</small><strong><x-table-value :value="$selected ? \App\Support\LocationCode::html($selected->kode) : null" /></strong>@if($selected)<small>Level {{ $nextPosition }} · otomatis</small>@endif</div>
                    </div>
                </div>
                <div class="wms-move-confirm"><button type="submit" data-testid="move-confirm" @disabled(! $cage || ! $selectedAvailable || mb_strlen(trim($reason)) < 5) x-bind:disabled="!$wire.cageId || code.trim() !== $wire.resolvedBarcode || !@js((bool) $selectedAvailable) || ($wire.reason || '').trim().length < 5" wire:loading.attr="disabled" wire:target="findCage,move,chooseDestination,chooseDestinationRoom">Konfirmasi Pindah</button></div>
            </form>
        </div>
    </div>
    <x-filament::section heading="Riwayat perpindahan" class="wms-move-history-section">
        <div class="wms-movement-filters">
            <label class="wms-movement-search"><span class="sr-only">Cari riwayat perpindahan</span><x-heroicon-o-magnifying-glass /><input type="search" wire:model.live.debounce.350ms="historySearch" placeholder="Cari cage, lokasi, atau alasan" aria-label="Cari riwayat perpindahan"></label>
            <label><span class="sr-only">Petugas</span><select wire:model.live="historyActor" aria-label="Petugas"><option value="">Semua petugas</option>@foreach($this->historyActors as $actor)<option value="{{ $actor->id }}">{{ $actor->name }}</option>@endforeach</select></label>
            <label><span class="sr-only">Tanggal perpindahan</span><input type="date" wire:model.live="historyDate" aria-label="Tanggal perpindahan"></label>
            <button type="button" wire:click="resetHistoryFilters" class="wms-movement-reset"><x-heroicon-o-arrow-path />Reset</button>
        </div>
        @php
            $movements = $this->historyTable;
        @endphp
        <div class="wms-movement-table-scroll" role="region" aria-label="Riwayat perpindahan" tabindex="0">
            <table class="wms-movement-table">
                <thead><tr><th>Tanggal</th><th>Cage ID</th><th>Perubahan level</th><th>Lokasi awal → baru</th><th>Alasan</th><th>Petugas</th><th>Waktu</th></tr></thead>
                <tbody>
                    @forelse($movements as $movement)
                        <tr wire:key="move-history-{{ $movement->id }}">
                            <td>{{ $movement->created_at->format('d/m/Y') }}</td>
                            <td>@if(filled($movement->cage?->cage_id))<strong>{{ $movement->cage->cage_id }}</strong>@else <x-table-empty /> @endif</td>
                            <td>Level {{ $movement->from_position ?? '-' }} → Level {{ $movement->to_position ?? '-' }}</td>
                            <td>{{ \App\Support\LocationCode::html($movement->fromLocation?->kode) }} → {{ \App\Support\LocationCode::html($movement->toLocation?->kode) }}</td>
                            <td class="wms-movement-reason">{{ $movement->reason }}</td>
                            <td><x-table-value :value="$movement->user?->name" /></td>
                            <td><time datetime="{{ $movement->created_at->toIso8601String() }}">{{ $movement->created_at->format('H:i:s') }}</time></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="wms-movement-empty">{{ $historySearch !== '' || $historyActor !== '' || $historyDate !== '' ? 'Tidak ada perpindahan sesuai filter.' : 'Belum ada perpindahan.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('filament.tables.pagination', [
            'paginator' => $movements,
            'pageOptions' => [10, 25, 50, 100],
            'currentPageOptionProperty' => 'historyPerPage',
            'isRtl' => __('filament-panels::layout.direction') === 'rtl',
            'attributes' => new \Illuminate\View\ComponentAttributeBag,
        ])
    </x-filament::section>
</x-filament-panels::page>

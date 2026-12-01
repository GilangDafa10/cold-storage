@php
    $locations = collect($this->locationData);
    $formatLocations = $locations->where('format', $this->destinationFormat);
    $rooms = $formatLocations->groupBy(fn ($location) => (string) $location['room']);
    $selected = $locations->firstWhere('id', (int) ($this->data['planned_location_id'] ?? 0));
    $canSuggest = filled($this->data['customer_id'] ?? null) && filled($this->data['product_id'] ?? null)
        && ($this->storageDecision['effective_type'] !== 'rack' || (float) ($this->data['gross_kg'] ?? 0) > 0);
    $displayRoom = $rooms->has($this->destinationRoom) ? $this->destinationRoom : $rooms->keys()->first();
    $roomLocations = $formatLocations->filter(fn ($location) => (string) $location['room'] === (string) $displayRoom);
    $groups = $roomLocations->groupBy(fn ($location) => $location['kind'].'-'.($location['block'] ?? $location['rack'] ?? ''));
    $groupKey = $groups->has($this->destinationGroup) ? $this->destinationGroup : $groups->keys()->first();
    $group = $groups->get($groupKey, collect());
    $groupLabel = fn ($items) => match ($items->first()['kind']) {
        'block' => 'Blok '.$items->first()['block'],
        'rack' => 'Rak '.$items->first()['rack'],
        default => 'Baris–kolom',
    };
    $selectedAvailable = $selected && in_array($selected['tone'], ['empty', 'occupied']);
@endphp
<div class="wms-intake-location" data-testid="inbound-inline-location">
    <div class="wms-intake-location-summary" role="status" data-selected="{{ $selected ? 'true' : 'false' }}">
        <div class="wms-intake-location-chosen">
            <x-filament::icon icon="heroicon-o-map-pin" />
            <div>
                <span>Tujuan pada label</span>
                <strong data-testid="inbound-location-code">{{ $selected['code'] ?? ($this->labelPreview['location'] ?? 'Belum dipilih') }}</strong>
                @if($selected)
                    <p class="wms-intake-location-description">Kamar {{ $selected['room'] }} · @if($selected['kind'] === 'block')Blok {{ $selected['block'] }} · Lajur {{ $selected['lane'] }} · {{ $selected['depth'] === 1 ? 'Depan' : 'Belakang' }}@elseif($selected['kind'] === 'rack')Rak {{ $selected['rack'] }} · Kolom {{ str_pad((string) $selected['rack_column'], 2, '0', STR_PAD_LEFT) }} · Level {{ $selected['rack_level'] }}@else Baris {{ str_pad((string) $selected['row'], 2, '0', STR_PAD_LEFT) }} · Kolom {{ str_pad((string) $selected['column'], 2, '0', STR_PAD_LEFT) }}@endif</p>
                @endif
            </div>
        </div>
        @if(!$this->correctionCageId)
            <div class="wms-intake-location-actions">
                @if($selectedAvailable)
                    <span class="wms-intake-location-capacity" data-testid="inbound-location-capacity">{{ $selected['capacity'] === null ? 'Kapasitas tidak dibatasi' : 'Sisa '.$selected['remaining'].' slot cage' }}</span>
                @endif
                <button type="button" class="wms-intake-use-suggestion" wire:click="suggestDestination" wire:loading.attr="disabled" @disabled(!$canSuggest) data-testid="inbound-use-suggestion">Pakai saran</button>
            </div>
        @endif
    </div>
    @error('data.planned_location_id')<p class="wms-intake-error" role="alert">{{ $message }}</p>@enderror
    @if(!$this->correctionCageId && config('app.rack_storage_enabled', false)
        && !empty($this->data['customer_id']) && !empty($this->data['product_id'])
        && $this->storageDecision['effective_type'] === 'rack' && (float) ($this->data['gross_kg'] ?? 0) <= 0)
        <p class="wms-intake-location-description" role="status" data-testid="inbound-rack-weight-hint">Isi berat kotor untuk mendapatkan saran lokasi rak.</p>
    @endif
    @if(!$this->correctionCageId)
    <div id="inbound-location-step-content" class="wms-intake-location-controls" x-show="!isCollapsed">
        @if($locations->pluck('format')->unique()->count() > 1)
            <div class="wms-intake-room-options" role="group" aria-label="Format lokasi tujuan">
                @foreach(['new' => 'Denah baru', 'legacy' => 'Lokasi lama'] as $format => $label)
                    <button type="button" wire:key="inbound-format-{{ $format }}" wire:click="browseDestinationFormat('{{ $format }}')" wire:loading.attr="disabled" aria-pressed="{{ $this->destinationFormat === $format ? 'true' : 'false' }}" data-destination-format="{{ $format }}">{{ $label }}</button>
                @endforeach
            </div>
        @endif
        @if($rooms->isNotEmpty())
            <x-filament::grid :default="2" class="gap-4 wms-intake-location-filters">
                <label class="grid gap-1.5 min-w-0">
                    <span>Kamar</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:change="browseDestinationRoom($event.target.value)" wire:loading.attr="disabled" aria-label="Kamar tujuan" data-testid="inbound-location-room">
                            @foreach($rooms as $room => $items)
                                <option value="{{ $room }}" @selected((string) $displayRoom === (string) $room)>Kamar {{ $room }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label class="grid gap-1.5 min-w-0">
                    <span>{{ $group->first()['kind'] === 'block' ? 'Blok' : ($group->first()['kind'] === 'rack' ? 'Rak' : 'Area') }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:change="browseDestinationGroup($event.target.value)" wire:loading.attr="disabled" aria-label="Area tujuan" data-testid="inbound-location-group" wire:key="inbound-group-select-{{ $this->destinationFormat }}-{{ $displayRoom }}">
                            @foreach($groups as $key => $items)
                                <option value="{{ $key }}" @selected($groupKey === $key)>{{ $groupLabel($items) }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            </x-filament::grid>
            @php
                $kind = $group->first()['kind'];
                $rowKey = match ($kind) { 'block' => 'lane', 'rack' => 'rack_level', default => 'row' };
                $columnKey = match ($kind) { 'block' => 'depth', 'rack' => 'rack_column', default => 'column' };
                $rowLabel = match ($kind) { 'block' => 'Lajur', 'rack' => 'Level', default => 'Baris' };
                $rows = $group->groupBy($rowKey);
                $rows = $kind === 'rack' ? $rows->sortKeysDesc(SORT_NUMERIC) : $rows->sortKeys(SORT_NATURAL);
                $columns = $kind === 'block' ? collect([1, 2]) : $group->pluck($columnKey)->unique()->sort()->values();
            @endphp
            <div class="wms-intake-floor-scroll" data-layout="{{ $kind }}" role="region" aria-label="Denah {{ $groupLabel($group) }}, gulir untuk melihat lajur lainnya"
                wire:key="inbound-grid-scroll-{{ $this->destinationFormat }}-{{ $displayRoom }}-{{ $groupKey }}"
                x-data x-effect="const id = $wire.data.planned_location_id; $nextTick(() => {
                    const cell = $el.querySelector('[data-location-id=&quot;' + id + '&quot;]');
                    if (!cell) return;
                    const bounds = $el.getBoundingClientRect(), target = cell.getBoundingClientRect();
                    const header = $el.querySelector('thead').getBoundingClientRect().height + 8;
                    if (target.top < bounds.top + header) $el.scrollTop += target.top - bounds.top - header;
                    else if (target.bottom > bounds.bottom - 6) $el.scrollTop += target.bottom - bounds.bottom + 6;
                })">
                <table class="wms-intake-floor" style="--location-columns: {{ $columns->count() }}" aria-label="Petak lokasi Kamar {{ $displayRoom }} {{ $groupLabel($group) }}" data-testid="inbound-location-grid">
                    <thead><tr><th scope="col">{{ $rowLabel }}</th>@foreach($columns as $column)<th scope="col">{{ $kind === 'block' ? ($column === 1 ? 'Depan' : 'Belakang') : 'Kol. '.str_pad((string) $column, 2, '0', STR_PAD_LEFT) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach($rows as $row => $rowCells)
                            @php
                                $byColumn = $rowCells->keyBy($columnKey);
                            @endphp
                            <tr wire:key="inbound-grid-row-{{ md5($this->destinationFormat.'-'.(string) $displayRoom.'-'.$groupKey.'-'.(string) $row) }}">
                                <th scope="row">{{ $kind === 'rack' ? $row : str_pad((string) $row, 2, '0', STR_PAD_LEFT) }}</th>
                                @foreach($columns as $column)
                                    @php
                                        $cell = $byColumn->get($column);
                                    @endphp
                                    @if($cell)
                                        @php
                                            $unavailable = !in_array($cell['tone'], ['empty', 'occupied']);
                                            $state = $unavailable ? ($cell['tone'] === 'full' ? 'full' : 'blocked') : 'available';
                                            $capacity = $cell['capacity'] === null ? 'Kapasitas tidak dibatasi' : 'Sisa '.$cell['remaining'].' slot cage';
                                            if ($kind === 'rack') $capacity .= ' · Batas beban '.number_format((float) $cell['max_weight_kg'], 0, ',', '.').' kg';
                                            $status = match ($cell['tone']) {
                                                'incompatible' => 'Lajur tidak sesuai pelanggan, SKU, atau rentang FIFO 7 hari',
                                                'access-blocked' => 'Akses melalui petak depan belum tersedia',
                                                'rear-first' => 'Isi petak belakang terlebih dahulu',
                                                'offline-claim' => 'Petak menunggu sinkronisasi peletakan PDA',
                                                'blocked' => 'Diblokir',
                                                'full' => 'Penuh',
                                                default => 'Tersedia, '.$capacity,
                                            };
                                        @endphp
                                        <td wire:key="inbound-grid-cell-{{ $cell['id'] }}">
                                            <button type="button" class="wms-intake-cell" wire:click="chooseLocation({{ $cell['id'] }})" wire:loading.attr="disabled" @disabled($unavailable) aria-pressed="{{ ($selected['id'] ?? null) === $cell['id'] ? 'true' : 'false' }}" aria-label="{{ $cell['code'] }}, {{ $status }}" title="{{ $cell['code'] }} · {{ $status }}" data-location-id="{{ $cell['id'] }}" data-location-code="{{ $cell['code'] }}" data-state="{{ $state }}">{{ $kind === 'legacy' ? str_pad((string) $cell['row'], 2, '0', STR_PAD_LEFT).'-'.str_pad((string) $cell['column'], 2, '0', STR_PAD_LEFT) : $cell['code'] }}</button>
                                        </td>
                                    @else
                                        <td class="wms-intake-unmapped" aria-label="Tidak ada petak"><x-table-empty /></td>
                                    @endif
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="wms-intake-help">Lokasi tujuan belum tersedia untuk customer ini.</p>
        @endif
        @if($selected && !$selectedAvailable)
            <p class="wms-intake-error" role="alert">Lokasi tidak tersedia. Pilih petak lain.</p>
        @endif
        @if($rooms->isNotEmpty())
            <div class="wms-intake-location-legend" aria-label="Keterangan status petak">
                <span><i aria-hidden="true"></i>Tersedia</span><span><i data-state="selected" aria-hidden="true"></i>Dipilih</span><span><i data-state="full" aria-hidden="true"></i>Penuh</span><span><i data-state="blocked" aria-hidden="true"></i>Diblokir atau lajur tidak sesuai</span>
            </div>
        @endif
    </div>
    @endif
</div>

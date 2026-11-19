@php
    $locations = collect($this->locationData);
    $formatLocations = $locations->where('format', $this->destinationFormat);
    $rooms = $formatLocations->groupBy(fn ($location) => (string) $location['room']);
    $selected = $locations->firstWhere('id', (int) ($this->data['planned_location_id'] ?? 0));
    $suggested = $locations->firstWhere('id', $this->suggestedLocationId);
    $displayRoom = $rooms->has($this->destinationRoom) ? $this->destinationRoom : $rooms->keys()->first();
    $roomLocations = $formatLocations->filter(fn ($location) => (string) $location['room'] === (string) $displayRoom);
    $groups = $roomLocations->groupBy(fn ($location) => $location['kind'].'-'.($location['block'] ?? $location['rack'] ?? ''));
    $roomAvailable = $roomLocations->contains(fn ($location) => !in_array($location['tone'], ['blocked', 'full']));
    $selectedAvailable = $selected && !in_array($selected['tone'], ['blocked', 'full']);
@endphp
<div class="wms-intake-location" data-testid="inbound-inline-location">
    <div class="wms-intake-location-summary" role="status" data-selected="{{ $selected ? 'true' : 'false' }}">
        <div class="wms-intake-location-chosen">
            <x-filament::icon icon="heroicon-o-map-pin" />
            <div>
                <span>Tujuan pada label</span>
                <strong data-testid="inbound-location-code">{{ $selected['code'] ?? ($this->labelPreview['location'] ?? 'Belum dipilih') }}</strong>
                @if($selected)
                    <p class="wms-intake-location-description">Kamar {{ $selected['room'] }} · @if($selected['kind'] === 'block')Blok {{ $selected['block'] }} · Lajur {{ $selected['lane'] }} · Kedalaman {{ $selected['depth'] }}@elseif($selected['kind'] === 'rack')Rak {{ $selected['rack'] }} · Kolom {{ str_pad((string) $selected['rack_column'], 2, '0', STR_PAD_LEFT) }} · Level {{ $selected['rack_level'] }}@else Baris {{ str_pad((string) $selected['row'], 2, '0', STR_PAD_LEFT) }} · Kolom {{ str_pad((string) $selected['column'], 2, '0', STR_PAD_LEFT) }}@endif</p>
                @endif
            </div>
        </div>
        @if(!$this->correctionCageId)
        <div class="wms-intake-location-actions">
            @if($selectedAvailable)
                <span class="wms-intake-location-capacity" data-testid="inbound-location-capacity">{{ $selected['capacity'] === null ? 'Kapasitas tidak dibatasi' : 'Sisa '.max(0, $selected['capacity'] - $selected['count']).' slot cage' }}</span>
            @endif
            <button type="button" class="wms-intake-use-suggestion" wire:click="suggestDestination" wire:loading.attr="disabled" @disabled(!$suggested) data-testid="inbound-use-suggestion">Pakai saran</button>
        </div>
        @endif
    </div>
    @if(!$this->correctionCageId)
    <details class="wms-intake-location-options" wire:key="inbound-location-options" wire:ignore.self><summary><span>Ubah lokasi tujuan</span><x-filament::icon icon="heroicon-o-chevron-down" /></summary>
    <div class="wms-intake-room-bar">
        <span>Format</span>
        <div class="wms-intake-room-options" role="group" aria-label="Format lokasi tujuan">
            @foreach(['new' => 'Denah baru', 'legacy' => 'Lokasi lama'] as $format => $label)
                <button type="button" wire:key="inbound-format-{{ $format }}" wire:click="browseDestinationFormat('{{ $format }}')" wire:loading.attr="disabled" aria-pressed="{{ $this->destinationFormat === $format ? 'true' : 'false' }}" data-destination-format="{{ $format }}">{{ $label }}</button>
            @endforeach
        </div>
    </div>
    @if($rooms->isNotEmpty())
        <div class="wms-intake-room-bar">
            <span>Kamar</span>
            <div class="wms-intake-room-options" role="group" aria-label="Pilih kamar tujuan">
                @foreach($rooms as $room => $group)
                    <button type="button" wire:key="inbound-room-{{ md5((string) $room) }}" wire:click="browseDestinationRoom(@js((string) $room))" wire:loading.attr="disabled" aria-pressed="{{ (string) $displayRoom === (string) $room ? 'true' : 'false' }}" data-room="{{ $room }}">Kamar {{ $room }}</button>
                @endforeach
            </div>
        </div>
        <div class="wms-intake-floor-heading"><strong>Petak Kamar {{ $displayRoom }}</strong><span>Buka daftar untuk memilih petak.</span></div>
        <div class="grid gap-3">
        @foreach($groups as $groupKey => $group)
            @php
                $kind = $group->first()['kind'];
                $rowKey = match ($kind) { 'block' => 'lane', 'rack' => 'rack_level', default => 'row' };
                $columnKey = match ($kind) { 'block' => 'depth', 'rack' => 'rack_column', default => 'column' };
                $rowLabel = match ($kind) { 'block' => 'Lajur', 'rack' => 'Level', default => 'Baris' };
                $rows = $group->groupBy($rowKey);
                $rows = $kind === 'rack' ? $rows->sortKeysDesc(SORT_NUMERIC) : $rows->sortKeys(SORT_NATURAL);
                $columns = $kind === 'block' ? collect([1, 2]) : $group->pluck($columnKey)->unique()->sort()->values();
                $groupLabel = match ($kind) {
                    'block' => 'Blok '.$group->first()['block'],
                    'rack' => 'Rak '.$group->first()['rack'],
                    default => 'Baris–kolom',
                };
            @endphp
            <x-filament::section collapsible collapsed compact :heading="$groupLabel"
                wire:key="inbound-location-group-{{ md5($this->destinationFormat.'-'.(string) $displayRoom.'-'.$groupKey) }}"
                data-testid="inbound-location-group">
                <x-slot name="headerEnd">
                    <x-filament::badge color="gray">{{ $group->count() }} petak</x-filament::badge>
                    @if($selected && $group->contains('id', $selected['id']))
                        <x-filament::badge color="primary">Dipilih: {{ $selected['code'] }}</x-filament::badge>
                    @endif
                </x-slot>
        <table class="wms-intake-floor" wire:key="inbound-grid-{{ $this->destinationFormat }}-{{ $displayRoom }}-{{ $groupKey }}" aria-label="Petak lokasi Kamar {{ $displayRoom }} {{ $groupKey }}" data-testid="inbound-location-grid">
            <thead><tr><th scope="col">{{ $rowLabel }}</th>@foreach($columns as $column)<th scope="col">{{ $kind === 'block' ? ($column === 1 ? 'Depan' : 'Belakang') : 'Kol. '.str_pad((string) $column, 2, '0', STR_PAD_LEFT) }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach($rows as $row => $rowCells)
                    @php
                        $byColumn = $rowCells->keyBy($columnKey);
                    @endphp
                    <tr wire:key="inbound-grid-row-{{ md5($this->destinationFormat.'-'.(string) $displayRoom.'-'.$groupKey.'-'.(string) $row) }}">
                        <th scope="row"><span class="wms-intake-mobile-row-label">{{ $rowLabel }} </span>{{ $kind === 'rack' ? $row : str_pad((string) $row, 2, '0', STR_PAD_LEFT) }}</th>
                        @foreach($columns as $column)
                            @php
                                $cell = $byColumn->get($column);
                            @endphp
                            @if($cell)
                                @php
                                    $unavailable = in_array($cell['tone'], ['blocked', 'full']);
                                    $state = $cell['tone'] === 'blocked' ? 'blocked' : ($cell['tone'] === 'full' ? 'full' : 'available');
                                                    $capacity = $cell['capacity'] === null ? 'Kapasitas tidak dibatasi' : 'Sisa '.max(0, $cell['capacity'] - $cell['count']).' slot cage';
                                                    if ($kind === 'rack') $capacity .= ' · Batas beban '.number_format((float) $cell['max_weight_kg'], 0, ',', '.').' kg';
                                    $status = $state === 'blocked' ? 'Diblokir' : ($state === 'full' ? 'Penuh' : 'Tersedia, '.$capacity);
                                @endphp
                                <td wire:key="inbound-grid-cell-{{ $cell['id'] }}">
                                    <button type="button" class="wms-intake-cell" wire:click="chooseLocation({{ $cell['id'] }})" wire:loading.attr="disabled" @disabled($unavailable) aria-pressed="{{ ($selected['id'] ?? null) === $cell['id'] ? 'true' : 'false' }}" aria-label="{{ $cell['code'] }}, {{ $status }}" title="{{ $cell['code'] }} · {{ $status }}" data-location-id="{{ $cell['id'] }}" data-location-code="{{ $cell['code'] }}" data-state="{{ $state }}">{{ $kind === 'legacy' ? str_pad((string) $cell['row'], 2, '0', STR_PAD_LEFT).'-'.str_pad((string) $cell['column'], 2, '0', STR_PAD_LEFT) : $cell['code'] }}</button>
                                </td>
                            @else
                                <td class="wms-intake-unmapped" aria-hidden="true"></td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
            </x-filament::section>
        @endforeach
        </div>
        <div class="wms-intake-location-legend" aria-label="Keterangan status petak">
            <span><i aria-hidden="true"></i>Tersedia</span><span><i data-state="selected" aria-hidden="true"></i>Dipilih</span><span><i data-state="full" aria-hidden="true"></i>Penuh</span><span><i data-state="blocked" aria-hidden="true"></i>Diblokir</span>
        </div>
    @else
        <p class="wms-intake-help">{{ $this->destinationFormat === 'new' ? 'Denah baru belum tersedia untuk customer ini. Coba Lokasi lama.' : 'Lokasi lama belum tersedia untuk customer ini.' }}</p>
    @endif
    </details>
    @if($selected && !$selectedAvailable)
        <p class="wms-intake-error">Lokasi tidak tersedia. Pilih petak lain.</p>
    @elseif(!$selected && $rooms->isNotEmpty())
        <p class="wms-intake-help">{{ $roomAvailable ? 'Pilih satu petak yang tersedia di Kamar '.$displayRoom.'.' : 'Kamar '.$displayRoom.' belum memiliki petak tersedia. Pilih kamar lain atau pakai saran.' }}</p>
    @endif
    @error('data.planned_location_id')<p class="wms-intake-error" role="alert">{{ $message }}</p>@enderror
    @endif
</div>

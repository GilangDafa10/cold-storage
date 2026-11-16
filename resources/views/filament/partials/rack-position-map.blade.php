@if($rackLocations->isNotEmpty())
    <x-filament::section heading="Skema posisi rak" description="Kolom dan level mengikuti master lokasi; tampilan ini bukan denah fisik vendor.">
        @foreach($rackLocations->groupBy(fn ($location) => $location->chamber.'-'.$location->rack_code) as $rack)
            @php
                $firstSlot = $rack->first();
                $columns = $rack->pluck('rack_column')->unique()->sort()->values();
                $levels = $rack->pluck('rack_level')->unique()->sortDesc()->values();
            @endphp
            <div style="margin-bottom:16px" wire:key="rack-map-{{ $firstSlot->chamber }}-{{ $firstSlot->rack_code }}">
                <p><strong>Kamar {{ $firstSlot->chamber }} · Rak {{ $firstSlot->rack_code }}</strong></p>
                <div style="overflow-x:auto">
                    <table style="width:100%;border-spacing:12px;border-collapse:separate">
                        <thead><tr><th scope="col">Level</th>@foreach($columns as $column)<th scope="col">Kolom {{ str_pad($column, 2, '0', STR_PAD_LEFT) }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach($levels as $level)
                                <tr><th scope="row">{{ $level }}</th>
                                    @foreach($columns as $column)
                                        @php
                                            $slot = $rack->first(fn ($location) => $location->rack_column === $column && $location->rack_level === $level);
                                        @endphp
                                        <td style="min-width:170px;vertical-align:top">
                                            @if($slot)
                                                @php
                                                    $occupied = $slot->occupying_cages_count > 0;
                                                    $state = $slot->status === 'blocked' ? 'Diblokir' : ($occupied ? 'Terisi' : 'Kosong');
                                                @endphp
                                                <x-filament::button type="button" outlined :color="$slot->status === 'blocked' ? 'danger' : ($occupied ? 'warning' : 'gray')" wire:click="showLocation({{ $slot->id }})" style="width:100%" data-rack-location="{{ $slot->kode }}">
                                                    {{ $slot->kode }} · {{ $state }}
                                                </x-filament::button>
                                                @foreach($slot->occupyingCages as $pallet)
                                                    <p>{{ $pallet->cageAsset?->kode }} · {{ $pallet->product?->kode }}</p>
                                                    <p>{{ $pallet->customer?->nama }}</p>
                                                @endforeach
                                                <small>1 palet · maks. {{ number_format((float) $slot->max_weight_kg, 0, ',', '.') }} kg</small>
                                            @else
                                                <span>—</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </x-filament::section>
@endif

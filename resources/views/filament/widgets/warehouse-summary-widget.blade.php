<x-filament-widgets::widget class="kent-warehouse-summary">
    <div wire:poll.60s class="kent-warehouse-summary-stack">
        <x-filament::section heading="Okupansi Kapasitas" description="Posisi saat ini · kapasitas slot lokasi">
            @if ($capacity > 0)
            <div class="kent-capacity-caption"><strong>{{ number_format($occupancy['persen'], 1, ',', '.') }}%</strong><span>{{ $used }} dari {{ $capacity }} slot terpakai</span></div>
            <div class="kent-capacity-track" role="progressbar" aria-label="Kapasitas slot terpakai" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, max(0, $occupancy['persen'])) }}" aria-valuetext="{{ $used }} dari {{ $capacity }} slot terpakai">
                <span style="width: {{ min(100, max(0, $occupancy['persen'])) }}%"></span>
            </div>
            <p class="kent-capacity-available">{{ $available }} slot tersedia</p>
                @if ($occupancy['unlimited'] > 0)
                    <p class="kent-capacity-available">{{ $occupancy['unlimited'] }} lokasi tanpa batas tidak masuk persentase kapasitas.</p>
                @endif
            @else
                <div class="kent-capacity-caption"><strong>{{ $occupancy['total'] - $occupancy['kosong'] }} lokasi terisi</strong><span>{{ $occupancy['occupied'] }} cage tersimpan</span></div>
                <p class="kent-capacity-available">{{ $occupancy['total'] ? 'Kapasitas lokasi tidak dibatasi.' : 'Belum ada lokasi aktif.' }}</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Status Invoice" :description="$invoiceTotal.' invoice · seluruh periode'">
            @php
                $statuses = ['draft' => 'Draft', 'terbit' => 'Terbit', 'lunas' => 'Lunas'];
            @endphp
            <div x-data="{ selected: null }">
                @if ($invoiceTotal > 0)
                    <div class="kent-invoice-track" role="group" aria-label="Proporsi jumlah invoice menurut status">
                        @foreach ($statuses as $status => $label)
                            @if ($invoices[$status] > 0)
                                <button type="button" class="kent-invoice-segment" data-status="{{ $status }}" style="width: {{ $invoices[$status] / $invoiceTotal * 100 }}%" x-on:click="selected = selected === '{{ $status }}' ? null : '{{ $status }}'" x-bind:aria-pressed="selected === '{{ $status }}'" aria-label="{{ $label }}: {{ $invoices[$status] }} invoice" title="{{ $label }}: {{ $invoices[$status] }} invoice">
                                    <span x-bind:style="selected && selected !== '{{ $status }}' ? 'opacity: .35' : ''"></span>
                                </button>
                            @endif
                        @endforeach
                    </div>
                @else
                    <p class="kent-invoice-empty">Belum ada invoice.</p>
                @endif
                <div class="kent-invoice-legend" role="group" aria-label="Pilih status invoice">
                    @foreach ($statuses as $status => $label)
                        <button type="button" class="kent-invoice-status" data-status="{{ $status }}" x-on:click="selected = selected === '{{ $status }}' ? null : '{{ $status }}'" x-bind:aria-pressed="selected === '{{ $status }}'">
                            <span class="kent-invoice-dot" data-status="{{ $status }}" aria-hidden="true"></span>
                            <span>{{ $label }}</span><strong>{{ $invoices[$status] }}</strong>
                            <span class="kent-invoice-share">{{ $invoiceTotal > 0 ? number_format($invoices[$status] / $invoiceTotal * 100, 1, ',', '.') : '0' }}%</span>
                        </button>
                    @endforeach
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-widgets::widget>

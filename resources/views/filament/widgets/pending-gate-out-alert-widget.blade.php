<x-filament-widgets::widget class="kent-gateout-alert-widget" data-home-refresh="$refresh" data-home-updated-at="{{ now()->toIso8601String() }}">
    <div wire:poll.60s>
        @if ($total > 0)
            <section class="kent-gateout-reminder" x-data="{ expanded: false }" x-on:keydown.escape.prevent.stop="expanded = false; $refs.trigger.focus()" aria-label="Pengambilan menunggu konfirmasi keluar gudang">
                <h2>
                    <button type="button" class="kent-gateout-trigger" x-ref="trigger" x-on:click="expanded = ! expanded" aria-expanded="false" x-bind:aria-expanded="expanded.toString()" aria-controls="kent-gateout-details">
                        <x-filament::icon icon="heroicon-o-truck" class="kent-gateout-icon" />
                        <span class="kent-gateout-title">Pengambilan belum dikonfirmasi keluar gudang ({{ $total }})</span>
                        <x-filament::icon icon="heroicon-m-chevron-down" class="kent-gateout-chevron" x-bind:class="expanded && 'kent-gateout-expanded'" />
                    </button>
                </h2>
                <div id="kent-gateout-details" class="kent-gateout-details" x-cloak x-show="expanded">
                    <p class="kent-gateout-context">Melewati {{ $warningMinutes }} menit. Invoice pelanggan terkait diblokir sampai waktu keluar dipastikan.</p>
                    <table class="kent-gateout-table">
                        <caption class="sr-only">Pengambilan tertua yang menunggu konfirmasi keluar gudang</caption>
                        <thead class="kent-gateout-headings">
                            <tr><th scope="col">Cage</th><th scope="col">Pelanggan</th><th scope="col">Order</th><th scope="col">Diambil</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($pending as $pick)
                                <tr wire:key="gateout-reminder-{{ $pick->id }}">
                                    <th scope="row" data-label="Cage"><x-table-value :value="$pick->cage?->cage_id" /></th>
                                    <td data-label="Pelanggan"><x-table-value :value="$pick->outboundOrder?->customer?->nama" /></td>
                                    <td data-label="Order"><x-table-value :value="$pick->outboundOrder?->no" /></td>
                                    <td data-label="Diambil"><time datetime="{{ $pick->picked_at->toIso8601String() }}">{{ $pick->picked_at->format('d/m/Y H:i') }}</time><a class="kent-gateout-row-link" href="{{ \App\Filament\Pages\ScanGateOut::getUrl() }}" wire:navigate aria-label="Konfirmasi keluar cage {{ $pick->cage?->cage_id ?? 'ini' }}"><span aria-hidden="true">→</span></a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <footer class="kent-gateout-footer">
                        @if ($total > $pending->count())
                            <span>{{ $pending->count() }} dari {{ $total }} pengambilan ditampilkan</span>
                        @endif
                        <a href="{{ \App\Filament\Pages\ScanGateOut::getUrl() }}" wire:navigate>Buka konfirmasi keluar gudang <span aria-hidden="true">→</span></a>
                    </footer>
                </div>
            </section>
        @endif
    </div>
</x-filament-widgets::widget>

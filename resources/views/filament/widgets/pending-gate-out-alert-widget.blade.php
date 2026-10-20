<x-filament-widgets::widget class="kent-gateout-alert-widget">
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
                    <ul class="kent-gateout-list">
                        @foreach ($pending as $pick)
                            <li wire:key="gateout-reminder-{{ $pick->id }}">
                                <div class="kent-gateout-record">
                                    <strong>{{ $pick->cage?->cage_id ?? '—' }}</strong>
                                    <span>{{ $pick->outboundOrder?->customer?->nama ?? '—' }}</span>
                                </div>
                                <div class="kent-gateout-record">
                                    <span>{{ $pick->outboundOrder?->no ?? '—' }}</span>
                                    <span>Diambil {{ $pick->picked_at->format('d/m/Y H:i') }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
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

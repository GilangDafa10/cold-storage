<x-filament-widgets::widget class="kent-activity-timeline" data-home-refresh="$refresh" data-home-updated-at="{{ now()->toIso8601String() }}">
    <div class="kent-activity-pair" wire:poll.60s>
        <x-filament::section heading="Activity" description="5 aktivitas terbaru">
            <x-slot name="headerEnd">
                <x-filament::icon-button icon="heroicon-o-arrow-up-right" tag="a" :href="\App\Filament\Pages\LogAktivitas::getUrl()" label="Lihat semua aktivitas" wire:navigate />
            </x-slot>
            <ol class="kent-activity-list">
                @forelse ($activities as $activity)
                    <li class="kent-activity-event" wire:key="activity-{{ $activity['id'] }}">
                        <details wire:ignore.self>
                            <summary>
                                <span class="kent-activity-label">{{ $activity['label'] }}</span>
                                <span class="kent-activity-meta">
                                    <span class="kent-activity-subject">{{ $activity['subject'] }}</span>
                                    <time datetime="{{ $activity['time']->toIso8601String() }}">{{ $activity['time']->format('d/m H:i') }}</time>
                                </span>
                            </summary>
                            <dl class="kent-activity-detail">
                                <div><dt>Petugas</dt><dd>{{ $activity['user'] }}</dd></div>
                                <div><dt>Waktu</dt><dd>{{ $activity['time']->format('d/m/Y H:i:s') }}</dd></div>
                            </dl>
                        </details>
                    </li>
                @empty
                    <li class="kent-activity-empty">Belum ada aktivitas tercatat.</li>
                @endforelse
            </ol>
        </x-filament::section>

        <x-filament::section heading="Pergerakan hari ini" :description="$movementDate">
            <div class="kent-daily-movement" x-data="{ direction: 'in' }">
                <div class="kent-movement-totals" aria-label="Arah pergerakan">
                    @foreach (['in' => 'Barang masuk', 'out' => 'Barang keluar'] as $direction => $label)
                        <button type="button" class="kent-movement-total" x-on:click="direction = '{{ $direction }}'" :aria-pressed="direction === '{{ $direction }}'" aria-controls="movement-customers-{{ $direction }}">
                            <span>{{ $label }}</span>
                            <span class="kent-movement-count"><strong>{{ number_format($movements[$direction]['cages'], 0, ',', '.') }}</strong> cage</span>
                            <span class="kent-movement-secondary">{{ number_format($movements[$direction]['kg'], 2, ',', '.') }} kg · {{ $movements[$direction]['orders'] }} order</span>
                        </button>
                    @endforeach
                </div>
                @foreach (['in' => 'Barang masuk', 'out' => 'Barang keluar'] as $direction => $label)
                    <div id="movement-customers-{{ $direction }}" class="kent-movement-customers" x-show="direction === '{{ $direction }}'" @if ($direction === 'out') x-cloak @endif tabindex="0" role="region" aria-label="{{ $label }} per pelanggan">
                        <table>
                            <caption class="sr-only">{{ $label }} per pelanggan</caption>
                            <thead><tr><th scope="col">Pelanggan</th><th scope="col">Cage</th><th scope="col">Berat (kg)</th></tr></thead>
                            <tbody>
                                @forelse ($movements[$direction]['customers'] as $customer)
                                    <tr><td>{{ $customer['name'] }}</td><td>{{ number_format($customer['cages'], 0, ',', '.') }}</td><td>{{ number_format($customer['kg'], 2, ',', '.') }}</td></tr>
                                @empty
                                    <tr><td colspan="3" class="kent-movement-empty">Belum ada {{ strtolower($label) }} hari ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    </div>
</x-filament-widgets::widget>

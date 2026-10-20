<x-filament-widgets::widget class="kent-activity-timeline">
    <x-filament::section heading="Activity" description="Terbaru">
        <div wire:poll.60s class="kent-activity-content">
            <ol class="kent-activity-list">
                @forelse ($activities as $activity)
                    <li class="kent-activity-event" wire:key="activity-{{ $activity['id'] }}">
                        <details wire:ignore.self>
                            <summary>
                                <span class="kent-activity-label">{{ $activity['label'] }}</span>
                                <span class="kent-activity-subject">{{ $activity['subject'] }}</span>
                                <time datetime="{{ $activity['time']->toIso8601String() }}">{{ $activity['time']->isToday() ? $activity['time']->format('H:i') : $activity['time']->format('d/m H:i') }}</time>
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
            <a class="kent-activity-more" href="{{ \App\Filament\Pages\LogAktivitas::getUrl() }}" wire:navigate>Lihat lainnya <x-filament::icon icon="heroicon-o-arrow-right" /></a>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

<x-filament-widgets::widget class="kent-activity-timeline">
    <x-filament::section heading="Activity" description="Terbaru">
        <div wire:poll.60s class="kent-activity-content" x-data="{
            resizeObserver: null,
            mutationObserver: null,
            init() {
                this.$nextTick(() => {
                    this.resizeObserver = new ResizeObserver(() => this.fit());
                    this.resizeObserver.observe(this.$refs.list);
                    this.mutationObserver = new MutationObserver(() => this.fit());
                    this.mutationObserver.observe(this.$refs.list, { childList: true, subtree: true });
                    this.fit();
                });
            },
            fit() {
                const list = this.$refs.list;
                const items = [...list.children];
                items.forEach(item => item.hidden = false);
                if (!window.matchMedia('(min-width: 1280px)').matches) return;
                const available = list.clientHeight;
                let used = 0;
                let full = false;
                items.forEach(item => {
                    used += item.getBoundingClientRect().height;
                    full = full || used > available;
                    item.hidden = full;
                });
            },
            destroy() {
                this.resizeObserver?.disconnect();
                this.mutationObserver?.disconnect();
            }
        }" x-on:toggle.capture="fit()">
            <ol class="kent-activity-list" x-ref="list">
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

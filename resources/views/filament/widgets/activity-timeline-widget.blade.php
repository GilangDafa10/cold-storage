<x-filament-widgets::widget class="kent-activity-timeline">
    <x-filament::section heading="Activity" description="Terbaru ke terlama">
        <div wire:poll.60s class="kent-activity-content">
            <div class="relative" x-data="{
                line: '', arrows: '', resizeObserver: null, mutationObserver: null,
                init() {
                    this.$nextTick(() => {
                        this.resizeObserver = new ResizeObserver(() => this.draw());
                        this.resizeObserver.observe(this.$refs.list);
                        this.mutationObserver = new MutationObserver(() => this.draw());
                        this.mutationObserver.observe(this.$refs.list, { childList: true, subtree: true });
                        document.fonts.ready.then(() => { if (this.$el.isConnected) this.draw(); });
                        this.draw();
                    });
                },
                draw() {
                    if (!window.matchMedia('(min-width: 640px)').matches) { this.line = this.arrows = ''; return; }
                    const list = this.$refs.list, bounds = list.getBoundingClientRect();
                    const points = [...list.querySelectorAll('.kent-activity-event')].map(item => {
                        const rect = item.getBoundingClientRect(), dot = getComputedStyle(item, '::before');
                        return { x: rect.left - bounds.left + parseFloat(dot.left) + parseFloat(dot.width) / 2,
                            y: rect.top - bounds.top + parseFloat(dot.top) + parseFloat(dot.height) / 2 };
                    });
                    let line = '', arrows = '';
                    points.forEach((point, index) => {
                        if (!index) { line = 'M ' + point.x + ' ' + point.y; return; }
                        const previous = points[index - 1];
                        if (Math.abs(previous.y - point.y) > 2) {
                            const right = bounds.width + 8, turn = point.y - 12, middle = (right + point.x) / 2;
                            line += ' H ' + right + ' V ' + turn + ' H ' + point.x + ' V ' + point.y;
                            arrows += ' M ' + (middle + 4) + ' ' + (turn - 3) + ' l -4 3 l 4 3';
                        } else {
                            line += ' L ' + point.x + ' ' + point.y;
                            const middle = (previous.x + point.x) / 2;
                            arrows += ' M ' + (middle - 4) + ' ' + (point.y - 3) + ' l 4 3 l -4 3';
                        }
                    });
                    this.line = line; this.arrows = arrows;
                },
                destroy() { this.resizeObserver?.disconnect(); this.mutationObserver?.disconnect(); }
            }">
            <svg class="kent-activity-connections" aria-hidden="true" focusable="false">
                <path :d="line" />
                <path class="kent-activity-directions" :d="arrows" />
            </svg>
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
            </div>
            <a class="kent-activity-more" href="{{ \App\Filament\Pages\LogAktivitas::getUrl() }}" wire:navigate>Lihat lainnya <x-filament::icon icon="heroicon-o-arrow-right" /></a>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

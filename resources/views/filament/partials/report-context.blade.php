<?php $analytics = $this->getReportAnalytics(); ?>
<section class="wms-report-analytics" aria-label="Ringkasan dan grafik laporan">
    <div class="wms-report-metric-stack">
        @foreach($analytics['metrics'] as $metric)
            <article class="wms-report-metric">
                <span>{{ $metric['label'] }}</span>
                <strong data-testid="{{ $loop->first ? 'report-result-count' : 'report-stat-value' }}">{{ number_format($metric['value'], $metric['decimals'], ',', '.') }}{{ $metric['label'] === 'Okupansi saat ini' ? '%' : '' }}</strong>
                <small>{{ $metric['note'] }}</small>
            </article>
        @endforeach
    </div>
    <article class="wms-report-chart">
        <header><h3>{{ $analytics['barTitle'] }}</h3><span>{{ $analytics['barUnit'] }}</span></header>
        <?php $barMax = max([1, ...array_column($analytics['bars'], 'value')]); ?>
        <div class="wms-report-bars" data-report-chart="bar">
            @forelse($analytics['bars'] as $bar)
                <div class="wms-report-bar-row" tabindex="0" data-report-tooltip-title="{{ $bar['label'] }}" data-report-tooltip-value="{{ number_format($bar['value'], match ($analytics['barUnit']) { 'kg' => 2, '%' => 1, default => 0 }, ',', '.') }} {{ $analytics['barUnit'] }}" aria-label="{{ $bar['label'] }}: {{ number_format($bar['value'], match ($analytics['barUnit']) { 'kg' => 2, '%' => 1, default => 0 }, ',', '.') }} {{ $analytics['barUnit'] }}">
                    <span>{{ $bar['label'] }}</span>
                    <div class="wms-report-bar-track"><i style="width:{{ max(0, min(100, $bar['value'] / $barMax * 100)) }}%"></i></div>
                    <strong>{{ number_format($bar['value'], match ($analytics['barUnit']) { 'kg' => 2, '%' => 1, default => 0 }, ',', '.') }}</strong>
                </div>
            @empty<p class="wms-report-chart-empty">Tidak ada data sesuai filter.</p>@endforelse
        </div>
    </article>
    <article class="wms-report-chart">
        <header><h3>{{ $analytics['lineTitle'] }}</h3><span>{{ $analytics['lineUnit'] }}</span></header>
        @if(count($analytics['line']))
            <?php
                $points = $analytics['line'];
                $maxValue = max([1, ...array_column($points, 'value'), ...array_column($analytics['secondary'], 'value')]) * 1.1;
                $pointCount = count($points);
                $x = fn ($i) => 55 + $i / max(1, $pointCount - 1) * 330;
                $y = fn ($value) => 104 - $value / $maxValue * 88;
                $secondaryY = array_map(fn ($point) => $y($point['value']), $analytics['secondary']);
                $path = collect($points)->map(fn ($point, $i) => ($i ? 'L' : 'M').$x($i).','.$y($point['value']))->join(' ');
            ?>
            <svg class="wms-report-line" viewBox="0 0 400 135" role="img" aria-label="{{ $analytics['lineTitle'] }} ({{ $analytics['lineUnit'] }})" data-report-chart="line">
                <title>{{ $analytics['lineTitle'] }}</title>
                @foreach([0, 0.5, 1] as $tick)
                    <line x1="55" x2="385" y1="{{ $y($maxValue * $tick) }}" y2="{{ $y($maxValue * $tick) }}" class="wms-report-chart-grid" />
                    <text data-report-axis x="48" y="{{ $y($maxValue * $tick) + 4 }}" text-anchor="end">{{ number_format($maxValue * $tick, 0, ',', '.') }}</text>
                @endforeach
                <path d="{{ $path }}" class="wms-report-line-primary" />
                @if($analytics['secondary'])
                    <path d="{{ collect($analytics['secondary'])->map(fn ($point, $i) => ($i ? 'L' : 'M').$x($i).','.$y($point['value']))->join(' ') }}" class="wms-report-line-secondary" data-report-secondary-y='@json($secondaryY)' />
                @endif
                @foreach($points as $point)
                    <circle cx="{{ $x($loop->index) }}" cy="{{ $y($point['value']) }}" r="3" class="wms-report-point"></circle>
                    @if($loop->first || $loop->last || $loop->index === (int) floor(($pointCount - 1) / 2))
                        <text data-report-index="{{ $loop->index }}" x="{{ $x($loop->index) }}" y="130" text-anchor="{{ $loop->first ? 'start' : ($loop->last ? 'end' : 'middle') }}">{{ $point['label'] }}</text>
                    @endif
                @endforeach
                @foreach($points as $point)
                    <rect x="{{ max(55, $x($loop->index) - 165 / max(1, $pointCount - 1)) }}" y="10" width="{{ min(385, $x($loop->index) + 165 / max(1, $pointCount - 1)) - max(55, $x($loop->index) - 165 / max(1, $pointCount - 1)) }}" height="102" fill="transparent" tabindex="0" class="wms-report-chart-hit"
                        data-report-tooltip-title="{{ $point['label'] }}"
                        data-report-tooltip-value="{{ $analytics['secondary'] ? 'Terisi: ' : '' }}{{ number_format($point['value'], $analytics['lineUnit'] === 'kg' ? 2 : 0, ',', '.') }} {{ $analytics['lineUnit'] }}{{ isset($analytics['secondary'][$loop->index]) ? ' · Kapasitas: '.number_format($analytics['secondary'][$loop->index]['value'], 0, ',', '.').' '.$analytics['lineUnit'] : '' }}"
                        aria-label="{{ $point['label'] }}: {{ number_format($point['value'], $analytics['lineUnit'] === 'kg' ? 2 : 0, ',', '.') }} {{ $analytics['lineUnit'] }}" />
                @endforeach
            </svg>
            @if($analytics['secondary'])<div class="wms-report-chart-legend"><span>● Terisi</span><span>┄ Kapasitas</span></div>@endif
        @else<p class="wms-report-chart-empty">Tidak ada data sesuai filter.</p>@endif
    </article>
</section>
<p class="wms-report-chart-note">{{ $analytics['note'] }}</p>

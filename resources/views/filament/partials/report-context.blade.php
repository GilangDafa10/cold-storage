<section class="wms-report-context" aria-label="Ringkasan laporan">
    @foreach ($this->getReportSummary() as $label => $value)
        <div class="wms-report-stat">
            <span>{{ $label }}</span>
            <strong data-testid="{{ $loop->first ? 'report-result-count' : 'report-stat-value' }}">{{ number_format($value, str_contains($label, 'kg') || str_contains($label, '%') ? 2 : 0, ',', '.') }}</strong>
        </div>
    @endforeach
</section>

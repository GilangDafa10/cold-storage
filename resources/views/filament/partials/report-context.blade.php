<section class="wms-report-context" aria-label="Konteks laporan">
    <div class="wms-report-result">
        <span class="wms-report-eyebrow">Hasil laporan</span>
        <div><strong data-testid="report-result-count">{{ number_format($this->getAllTableRecordsCount(), 0, ',', '.') }}</strong> <span>{{ $unit }}</span></div>
        <p>Seluruh hasil pencarian dan filter, termasuk halaman lainnya.</p>
    </div>
    <div class="wms-report-scope">
        <span class="wms-report-eyebrow">Cakupan data</span>
        <p>{{ $scope }}</p>
        <span class="wms-report-hint">Gunakan Filter laporan untuk mempersempit hasil. Export Excel dan PDF mengikuti pilihan tersebut.</span>
    </div>
</section>

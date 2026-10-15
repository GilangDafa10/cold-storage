<x-filament-panels::page>
    <section class="wms-activity-overview" aria-label="Ringkasan aktivitas">
        <div class="wms-activity-count">
            <span>Hasil penelusuran</span>
            <strong data-testid="activity-total">{{ number_format($this->getAllTableRecordsCount(), 0, ',', '.') }}</strong>
            <p>Seluruh hasil pencarian dan filter, termasuk halaman lainnya.</p>
        </div>
        <div class="wms-activity-context">
            <h2>Jejak operasional</h2>
            <p>Catatan menampilkan aktivitas yang direkam oleh sistem. Buka Detail untuk memeriksa pengguna, waktu, kode aksi, dan identitas catatan sumber.</p>
            <span>Log ditampilkan untuk penelusuran dan tidak dapat diubah dari halaman ini.</span>
        </div>
    </section>

    {{ $this->table }}
</x-filament-panels::page>

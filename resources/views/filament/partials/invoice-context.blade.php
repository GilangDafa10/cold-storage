<section class="wms-workspace-panel wms-invoice-stack" aria-label="Ringkasan invoice">
    <div class="wms-invoice-heading">
        <div>
            <p class="wms-invoice-eyebrow">{{ $invoice->billing_month?->translatedFormat('F Y') ?? 'Tagihan historis' }}</p>
            <h2 class="wms-invoice-title">{{ $invoice->customer->nama }}</h2>
            <p class="wms-invoice-note">{{ $invoice->billing_reference ?: $invoice->no }}</p>
        </div>
        <div><p class="wms-invoice-note">Total invoice</p><p class="wms-invoice-amount" data-testid="invoice-current-total">Rp {{ number_format((float) $invoice->total, 0, ',', '.') }}</p></div>
    </div>
    <ol class="wms-invoice-status-path" aria-label="Status invoice tersimpan">
        @foreach (['draft' => 'Draft', 'terbit' => 'Terbit', 'lunas' => 'Lunas'] as $state => $label)
            <li @if ($invoice->status === $state) aria-current="step" @endif>{{ $label }}</li>
        @endforeach
    </ol>
    <dl class="wms-invoice-meta">
        <div><dt>No. invoice</dt><dd>{{ $invoice->no }}</dd></div>
        <div><dt>Tanggal invoice</dt><dd>{{ $invoice->tanggalTerbit()->format('d/m/Y') }}</dd></div>
        <div><dt>Jatuh tempo</dt><dd>{{ $invoice->jatuh_tempo?->format('d/m/Y') ?? 'Belum diisi' }}</dd></div>
        <div><dt>Metode</dt><dd>{{ $invoice->metode }}</dd></div>
    </dl>
    @if ($invoice->isDraft())
        <div class="wms-invoice-notice"><x-heroicon-o-pencil-square /><p>Invoice masih Draft. Periksa baris, diskon, dan pajak sebelum mengubah status menjadi Terbit.</p></div>
    @else
        <div class="wms-invoice-notice wms-invoice-locked" role="status"><x-heroicon-o-lock-closed /><p>Invoice {{ ucfirst($invoice->status) }}: baris, diskon, dan pengaturan PPN terkunci. {{ auth()->user()?->role?->canReopenInvoice() ? 'Anda dapat membuka kembali ke Draft melalui Status invoice jika perlu koreksi.' : 'Hubungi Supervisor jika diperlukan koreksi tagihan.' }}</p></div>
    @endif
</section>

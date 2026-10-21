<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Concerns\HasStatusTabs;
use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\InvoiceResource;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

/**
 * Tidak ada CreateAction/halaman create — invoice HANYA dibuat lewat tombol
 * "Generate Invoice Bulanan" (App\Services\InvoiceGenerationService), bukan
 * diisi manual dari kosong, supaya baris tagihan otomatis (periode/kg-hari)
 * selalu konsisten dengan billing_periods & stock_movements.
 */
class ListInvoices extends ListRecords
{
    use HasStatusTabs;
    use OpensRecordDrawers;

    protected array $extraBodyAttributes = ['class' => 'wms-invoice-screen'];

    protected static string $resource = InvoiceResource::class;

    #[On('invoice-lines-updated')]
    public function refreshInvoiceSummary(int $invoiceId): void
    {
        $this->flushCachedTableRecords();
        $record = $this->getMountedTableAction()?->getRecord();
        if ($record?->getKey() === $invoiceId) {
            $record->refresh();
        }
    }

    public function getSubheading(): string
    {
        return 'Tinjau tagihan bulanan, periksa rincian, lalu terbitkan invoice setelah nominal sesuai.';
    }

    /** Summary follows table filters/search and includes every matching row. */
    #[Computed]
    public function statusSummary(): array
    {
        $summary = $this->getFilteredTableQuery()->reorder()->toBase()
            ->selectRaw('COUNT(*) as invoice_count')
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END), 0) as draft_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'terbit' THEN 1 ELSE 0 END), 0) as issued_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'lunas' THEN 1 ELSE 0 END), 0) as paid_count")
            ->first();

        return ['total' => (int) $summary->invoice_count, 'draft' => (int) $summary->draft_count,
            'terbit' => (int) $summary->issued_count, 'lunas' => (int) $summary->paid_count];
    }

    /**
     * Review 2 Y13 (2026-09-07): view kustom (bukan default vendor)
     * supaya bisa menyisipkan <x-invoicing-tabs> -- InvoiceResource &
     * LaporanJatuhTempoPeriode digabung jadi satu menu sidebar "Invoice"
     * lewat navigasi tab (lihat resources/views/components/invoicing-tabs.blade.php).
     */
    /**
     * Billing C8: hasil Pratinjau Tagihan (tidak disimpan) -- ditampilkan sebagai
     * panel di atas tabel; null = tidak ada pratinjau.
     *
     * @var array<string, mixed>|null
     */
    public ?array $preview = null;

    public function tutupPratinjau(): void
    {
        $this->preview = null;
    }

    protected static string $view = 'filament.resources.invoice-resource.pages.list-invoices';

    protected function statusTabOptions(): array
    {
        return ['draft' => 'Draft', 'terbit' => 'Terbit', 'lunas' => 'Lunas'];
    }
}

<?php

namespace App\Filament\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\InvoiceGenerationService;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Billing C9: "Pratinjau Tagihan Bulan" (dulu "Cage Jatuh Tempo Periode
 * Baru Bulan Ini") -- untuk SEMUA customer sekaligus, dihitung dengan mesin
 * yang SAMA dengan Generate Invoice (InvoiceGenerationService::previewForCustomer
 * -> BillingCalculator), bukan lagi hitungan kursor terpisah, jadi angka di sini
 * pasti sama dengan yang akan dihasilkan Generate. Dry-run: tidak menyimpan apa pun.
 *
 * Per customer ditampilkan status bulan itu: sudah ada invoice, diblokir (bulan
 * sebelumnya belum di-generate), bulan belum berakhir (generate sungguhan belum
 * bisa), siap di-generate, atau tidak ada tagihan -- plus peringatan (cage tanpa
 * pricing type / tanpa tarif) dan rincian baris.
 *
 * Nama kelas, slug (`billing-period-due`), dan tab tetap dipertahankan supaya
 * route/navigasi yang sudah ada tidak pecah; hanya isi & judul yang berubah.
 */
class LaporanJatuhTempoPeriode extends Page
{
    protected array $extraBodyAttributes = ['class' => 'wms-invoice-screen'];

    public function getSubheading(): string
    {
        return 'Periksa perkiraan baris tagihan baru, status penagihan, dan kendala tiap pelanggan sebelum generate.';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationGroup = 'Invoicing';

    protected static ?string $navigationLabel = 'Pratinjau Tagihan Bulan';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'billing-period-due';

    protected static ?string $title = 'Pratinjau Tagihan Bulan';

    protected static string $view = 'filament.pages.laporan-jatuh-tempo-periode';

    /**
     * Review 2 Y13 (2026-09-07): digabung ke satu menu sidebar "Invoice"
     * (InvoiceResource) lewat navigasi tab (lihat
     * `filament.pages.partials.invoicing-tabs`, disertakan di blade
     * halaman ini & di view kustom ListInvoices) -- bukan lagi item
     * sidebar sendiri. Route & class TIDAK dihapus/disentuh logic-nya.
     */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    /** Awal bulan tagihan yang dipratinjau (Y-m-d, tanggal 1). */
    public string $bulan = '';

    /** Filter customer (null = semua customer ber-tarif). */
    public ?int $customerId = null;

    public function mount(): void
    {
        $this->bulan = now()->startOfMonth()->toDateString();
    }

    public function resetPreviewFilters(): void
    {
        $this->bulan = now()->startOfMonth()->toDateString();
        $this->customerId = null;
    }

    /** @return array<string, string> */
    #[Computed]
    public function bulanOptions(): array
    {
        return InvoiceResource::bulanOptions();
    }

    /** @return Collection<int, Customer> */
    #[Computed]
    public function customers(): Collection
    {
        return Customer::whereHas('rateCards')->orderBy('kode')->get();
    }

    /**
     * Satu baris per customer: hasil pratinjau + status bulan itu.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function rows(): Collection
    {
        $bulan = Carbon::parse($this->bulan)->startOfMonth();
        $service = app(InvoiceGenerationService::class);

        $customers = $this->customers
            ->when($this->customerId, fn (Collection $c) => $c->where('id', $this->customerId));
        $previews = $service->previewForCustomers($customers, $bulan);
        $invoices = Invoice::whereIn('customer_id', $customers->pluck('id'))
            ->where('billing_month', '>=', $bulan->toDateString())
            ->where('billing_month', '<', $bulan->copy()->addDay()->toDateString())
            ->get()->keyBy('customer_id');

        return $customers
            ->map(function (Customer $customer) use ($previews, $invoices) {
                $preview = $previews[$customer->id];
                $invoice = $invoices->get($customer->id);

                $blocked = (string) $preview['blocked'];
                $status = match (true) {
                    str_contains($blocked, 'di-generate lebih dulu') => 'diblokir',
                    $preview['lines'] === [] && $invoice !== null => 'sudah_ada',
                    $preview['lines'] === [] => 'kosong',
                    str_contains($blocked, 'belum berakhir') => 'belum_berakhir',
                    $invoice !== null => 'lanjut_draft',
                    default => 'siap',
                };

                return ['customer' => $customer, 'preview' => $preview, 'invoice' => $invoice, 'status' => $status];
            })
            ->values();
    }

    /** Total perkiraan seluruh customer yang ditampilkan. */
    public function totalPerkiraan(): float
    {
        return (float) $this->rows->sum(fn (array $r) => $r['preview']['total']);
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'siap' => 'Siap di-generate',
            'lanjut_draft' => 'Melengkapi invoice Draft',
            'belum_berakhir' => 'Bulan belum berakhir',
            'diblokir' => 'Diblokir (bulan sebelumnya)',
            'sudah_ada' => 'Sudah di-generate',
            default => 'Tidak ada tagihan',
        };
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'siap', 'lanjut_draft' => 'success',
            'belum_berakhir' => 'info',
            'diblokir' => 'danger',
            'sudah_ada' => 'gray',
            default => 'gray',
        };
    }
}

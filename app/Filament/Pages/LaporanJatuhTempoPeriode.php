<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Models\Cage;
use App\Models\RateCard;
use App\Services\BillingPeriodCalculator;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * "Cage yang belum ditagih untuk bulan kalender ini" (prd.md §5.6, wajib
 * ada supaya admin bisa cek sebelum invoice period_based diterbitkan).
 * BUKAN salah satu dari 18 layar bernomor -- bagian dari fitur Invoicing
 * (screen 18), dibuat halaman sendiri karena datanya hasil hitungan
 * (App\Services\BillingPeriodCalculator), bukan query tabel langsung,
 * jadi tidak cocok pakai Filament HasTable biasa.
 *
 * Revisi P0 Item 3 (2026-09-22, disetujui user): sejak billing period_based
 * pindah ke bulan kalender, "bulan ini" DI SINI SEKARANG SAMA PERSIS dengan
 * cara InvoiceGenerationService menghitung -- bukan lagi sekadar lensa
 * filter terpisah di atas periode 30-harian seperti versi lama. Nama kelas
 * & judul halaman ("Jatuh Tempo Periode") dipertahankan apa adanya (cuma
 * makna internalnya yang berubah) supaya route/navigasi/tab yang sudah ada
 * tidak ikut pecah.
 *
 * Revisi P0 Item 3 Gap 2 (2026-09-22): sejak `billing_periods.tgl_mulai`
 * tidak lagi selalu align ke tanggal 1 kalender (rolling dari tgl_masuk
 * cage), cek "sudah ditagih atau belum" TIDAK BISA lagi pakai
 * `whereDate('tgl_mulai', $range['start'])` -- itu hampir tidak pernah
 * cocok sekarang. Diganti bandingkan `cages.tgl_tertagih_sampai` langsung
 * terhadap akhir bulan efektif, pola yang sama dengan
 * InvoiceGenerationService::planCalendarMonthLines() (tanpa perlu panggil
 * billableMonthsAndDays() penuh -- laporan ini cuma butuh tahu ADA/TIDAK
 * ADA yang baru, bukan rincian bulan+harinya).
 */
class LaporanJatuhTempoPeriode extends Page
{
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationGroup = 'Invoicing';

    protected static ?string $navigationLabel = 'Jatuh Tempo Periode';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'billing-period-due';

    protected static ?string $title = 'Cage Jatuh Tempo Periode Baru Bulan Ini';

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

    #[Computed]
    public function dueCages(): Collection
    {
        $month = now()->startOfMonth();
        $calc = new BillingPeriodCalculator;
        $range = $calc->monthRange($month);

        $rateCardsByCustomer = RateCard::whereHas('pricingType', fn ($q) => $q->where('billing_basis', 'period_based'))
            ->with('pricingType')
            ->get()
            ->groupBy('customer_id');

        if ($rateCardsByCustomer->isEmpty()) {
            return collect();
        }

        $results = collect();

        // Review 3 K4 (2026-09-08): sebelum ini TIDAK ada filter status sama
        // sekali -- cage yang sudah OUT (fisik sudah keluar gudang, 0 dus
        // sisa, tanpa lokasi) tetap ikut dijadwalkan, padahal barangnya
        // sudah tidak ada. Mesin invoice-nya sendiri SUDAH benar
        // (isBillableInMonth() tidak peduli status cage sekarang -- generate
        // invoice sungguhan TIDAK menagih cage yang sudah OUT), yang salah
        // cuma laporan INI: halaman ini tugasnya kasih tahu admin APA YANG
        // belum ditagih SEBELUM tekan Generate -- kalau isinya salah, admin
        // bisa kira ada yang belum tertagih lalu nagih manual, jadi tagihan
        // ganda. PENDING/STORED/PARTIAL/PICKED semua TETAP dihitung (masih
        // fisik ada di gudang/lokasi, cuma OUT yang benar-benar sudah pergi).
        $cages = Cage::whereIn('customer_id', $rateCardsByCustomer->keys())
            ->where('status', '!=', CageStatus::OUT->value)
            ->with(['product', 'customer'])
            ->get();

        foreach ($cages as $cage) {
            $rateCard = $this->findRateCard($rateCardsByCustomer->get($cage->customer_id, collect()), $cage);

            if (! $rateCard) {
                continue;
            }

            $effectiveEnd = $cage->tgl_keluar
                ? Carbon::parse($cage->tgl_keluar)->min($range['end'])
                : $range['end'];

            $billedUntil = $cage->tgl_tertagih_sampai
                ? Carbon::parse($cage->tgl_tertagih_sampai)
                : $cage->tgl_masuk->copy()->subDay();

            if ($effectiveEnd->lessThanOrEqualTo($billedUntil)) {
                continue; // belum aktif bulan ini, atau sudah tertagih sampai bulan ini.
            }

            $results->push([
                'cage' => $cage,
                'pricing_type' => $rateCard->pricingType,
                'tgl_mulai' => $billedUntil->copy()->addDay(),
                'tgl_selesai' => $effectiveEnd,
            ]);
        }

        return $results->sortBy('cage.tgl_masuk')->values();
    }

    protected function findRateCard(Collection $rateCards, Cage $cage): ?RateCard
    {
        return $rateCards->first(fn (RateCard $rc) => $rc->product_id === $cage->product_id)
            ?? $rateCards->first(fn (RateCard $rc) => $rc->product_id === null);
    }
}

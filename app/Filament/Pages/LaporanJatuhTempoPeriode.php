<?php

namespace App\Filament\Pages;

use App\Models\Cage;
use App\Models\RateCard;
use App\RateCardMethod;
use App\Services\BillingPeriodCalculator;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * "Cage yang jatuh tempo periode baru bulan ini" (prd.md §5.6, wajib ada
 * supaya admin bisa cek sebelum invoice per_palet_periode/per_kg_periode
 * diterbitkan). BUKAN salah satu dari 18 layar bernomor -- bagian dari
 * fitur Invoicing (screen 18), dibuat halaman sendiri karena datanya hasil
 * hitungan (App\Services\BillingPeriodCalculator), bukan query tabel
 * langsung, jadi tidak cocok pakai Filament HasTable biasa.
 *
 * "Bulan ini" = bulan kalender saat halaman dibuka (utilitas admin buat
 * jadwal cek, BUKAN cara periode 30 hari dihitung -- itu tetap murni dari
 * tgl_masuk, tidak berubah, lihat App\Services\BillingPeriodCalculator).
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
        $startOfMonth = now()->startOfMonth();
        $endOfMonth = now()->endOfMonth();
        $calc = new BillingPeriodCalculator;

        $rateCardsByCustomer = RateCard::whereIn('metode', [
            RateCardMethod::PER_PALET_PERIODE->value,
            RateCardMethod::PER_KG_PERIODE->value,
        ])->get()->groupBy('customer_id');

        if ($rateCardsByCustomer->isEmpty()) {
            return collect();
        }

        $results = collect();

        $cages = Cage::whereIn('customer_id', $rateCardsByCustomer->keys())
            ->with(['product', 'customer'])
            ->get();

        foreach ($cages as $cage) {
            $rateCard = $this->findRateCard($rateCardsByCustomer->get($cage->customer_id, collect()), $cage);

            if (! $rateCard) {
                continue;
            }

            $periodsDue = $calc->periodsDueAsOf($cage->tgl_masuk, $endOfMonth);
            $alreadyBilled = $cage->billingPeriods()->pluck('periode_ke')->all();

            for ($periodeKe = 1; $periodeKe <= $periodsDue; $periodeKe++) {
                if (in_array($periodeKe, $alreadyBilled, true)) {
                    continue;
                }

                $range = $calc->periodRange($cage->tgl_masuk, $periodeKe);

                if ($range['start']->between($startOfMonth, $endOfMonth)) {
                    $results->push([
                        'cage' => $cage,
                        'metode' => $rateCard->metode,
                        'periode_ke' => $periodeKe,
                        'tgl_mulai' => $range['start'],
                        'tgl_selesai' => $range['end'],
                    ]);
                }
            }
        }

        return $results->sortBy('tgl_mulai')->values();
    }

    protected function findRateCard(Collection $rateCards, Cage $cage): ?RateCard
    {
        return $rateCards->first(fn (RateCard $rc) => $rc->product_id === $cage->product_id)
            ?? $rateCards->first(fn (RateCard $rc) => $rc->product_id === null);
    }
}

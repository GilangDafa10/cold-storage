<?php

namespace App\Services;

use App\CageStatus;
use App\FifoMode;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * FIFO per kombinasi customer_id + product_id (RULES.md §7), dengan cage
 * PARTIAL (sisa dari pick sebelumnya) sebagai prioritas teratas, di atas
 * urutan tgl_masuk (AGENTS-developer-B.md §4 poin 8) -- bukan cuma
 * tgl_masuk polos, cage sisa selalu didahulukan.
 *
 * Revisi lanjutan #2 & #3 (2026-09-23, acceptance checklist §18): cage
 * yang SUDAH lewat expiry TIDAK BOLEH terpilih otomatis di sini sama
 * sekali -- cuma bisa keluar lewat override manual + alasan
 * (App\Filament\Pages\PickList action `override`, TIDAK disentuh di
 * service ini, sengaja tetap mengizinkan pilih cage manapun termasuk
 * yang expired). `expiry_date` NULL dianggap "tidak pernah expired"
 * (kolom ini opsional saat Penimbangan, prd.md tidak mewajibkannya) --
 * cage begitu tetap boleh terpilih otomatis seperti biasa.
 *
 * Revisi lanjutan #4 (2026-09-23): urutan SEKUNDER (setelah PARTIAL-
 * priority) sekarang ikut `customers.fifo_mode` -- FIFO (tgl_masuk,
 * default & perilaku lama, tidak berubah untuk customer manapun yang
 * belum diubah settingnya) atau FEFO (expiry_date terdekat). Item #2 & #3
 * di atas TIDAK terpengaruh mode ini sama sekali -- cage expired tetap
 * selalu dikecualikan, cage PARTIAL tetap selalu didahulukan, di kedua
 * mode.
 */
class FifoService
{
    /**
     * Urutan cage yang tersedia untuk pick, customer+produk tertentu.
     * PARTIAL dulu (cage sisa), baru STORED -- di antara keduanya,
     * diurutkan tgl_masuk (mode FIFO) atau expiry_date (mode FEFO)
     * mengikuti `customers.fifo_mode`. Query yang sama dipakai
     * generatePickList() dan bisa dipanggil langsung untuk
     * preview/testing tanpa efek samping.
     *
     * Cage yang `expiry_date`-nya sudah lewat hari ini DIKECUALIKAN dari
     * daftar ini (item #3, berlaku di KEDUA mode) -- kalau itu bikin
     * stock tidak cukup, tetap dilaporkan sebagai shortage lewat
     * mekanisme yang sudah ada (generateForLine()), BUKAN diam-diam
     * tetap dipilih.
     *
     * @return Collection<int, Cage>
     */
    public function availableCagesFifoOrder(int $customerId, int $productId): Collection
    {
        $fifoMode = Customer::find($customerId)?->fifo_mode ?? FifoMode::FIFO;

        return Cage::query()
            ->where('customer_id', $customerId)
            ->where('product_id', $productId)
            ->whereIn('status', [CageStatus::STORED->value, CageStatus::PARTIAL->value])
            ->where(fn ($q) => $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', today()))
            ->orderByRaw("CASE WHEN status = '".CageStatus::PARTIAL->value."' THEN 0 ELSE 1 END")
            ->when(
                $fifoMode === FifoMode::FEFO,
                // NULLS LAST ditulis eksplisit lewat CASE, bukan
                // mengandalkan perilaku default urutan NULL tiap driver
                // DB (Postgres production: NULLS LAST default untuk ASC;
                // SQLite yang dipakai test suite: NULLS FIRST) -- beda
                // driver beda hasil kalau dibiarkan implisit, persis kelas
                // bug yang sama seperti insiden lockForUpdate()+aggregate
                // sebelumnya (PROGRESS.md, generate massal Cage Asset).
                fn ($q) => $q->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END')->orderBy('expiry_date'),
                fn ($q) => $q->orderBy('tgl_masuk'),
            )
            ->orderBy('id')
            ->get();
    }

    /**
     * Item #2: cage lain (customer+SKU sama, TIDAK expired, TIDAK sedang
     * dipakai pick lain) dengan `expiry_date` lebih dekat dari cage yang
     * baru saja dipilih FIFO -- kalau ketemu, PickList tampilkan
     * peringatan kuning (admin boleh lanjut/ganti lewat action override
     * yang sudah ada). Cuma bandingkan kalau cage yang dipilih SENDIRI
     * punya `expiry_date` -- tanpa itu tidak ada dasar objektif untuk
     * bilang cage lain "lebih dekat" (bukan berarti cage lain itu tidak
     * relevan, cuma datanya tidak lengkap untuk dibandingkan).
     *
     * Alternatif yang dicari HARUS masih eligible untuk auto-pick (tidak
     * expired) -- kalau alternatif "lebih dekat" itu ternyata SUDAH
     * expired, itu tanggung jawab item #3 (sudah otomatis tidak akan
     * pernah terpilih), bukan sesuatu yang perlu ditawarkan di sini.
     */
    public function nearestExpiryAlternative(Cage $selected, int $customerId, int $productId): ?Cage
    {
        if (! $selected->expiry_date) {
            return null;
        }

        return $this->availableCagesFifoOrder($customerId, $productId)
            ->reject(fn (Cage $c) => $c->id === $selected->id)
            ->filter(fn (Cage $c) => $c->expiry_date && $c->expiry_date->lt($selected->expiry_date))
            ->sortBy('expiry_date')
            ->first();
    }

    /**
     * Konversi qty_diminta+uom baris outbound ke target jumlah dus -- cage
     * cuma melacak jumlah_dus_sisa (bukan berat per-dus individual), jadi
     * kg/ton didekati lewat product.berat_per_dus lalu dibulatkan ke atas
     * (lebih baik siapkan sedikit lebih banyak daripada kurang).
     */
    public function targetDus(Product $product, float $qty, string $uom): int
    {
        return match ($uom) {
            'dus' => (int) ceil($qty),
            'kg' => (int) ceil($qty / (float) $product->berat_per_dus),
            'ton' => (int) ceil(($qty * 1000) / (float) $product->berat_per_dus),
            default => (int) ceil($qty),
        };
    }

    /**
     * Generate Pick List untuk satu Outbound Order. Per baris SKU: picks
     * yang BELUM discan dihapus & dihitung ulang dari nol (misal admin ubah
     * qty_diminta atau ada cage baru masuk); picks yang SUDAH discan
     * (`picked_at` terisi) tidak disentuh, dan dus-nya dianggap "terpenuhi"
     * saat menghitung sisa kebutuhan -- supaya generate ulang tidak
     * dobel-alokasi dus yang sudah benar-benar diambil.
     *
     * @return array{lines: array<int, array{outbound_line_id: int, target_dus: int, allocated_dus: int, shortage_dus: int}>}
     *                                                                                                                        shortage_dus > 0 artinya stock cage tidak cukup memenuhi
     *                                                                                                                        target -- pick list tetap dibuat semaksimal cage yang ada.
     */
    public function generatePickList(OutboundOrder $order): array
    {
        $summary = [];

        foreach ($order->lines()->with('product')->get() as $line) {
            $summary[] = $this->generateForLine($line);
        }

        return ['lines' => $summary];
    }

    /**
     * @return array{outbound_line_id: int, target_dus: int, allocated_dus: int, shortage_dus: int}
     */
    protected function generateForLine(OutboundLine $line): array
    {
        $line->picks()->whereNull('picked_at')->delete();

        $product = $line->product;
        $targetDus = $this->targetDus($product, (float) $line->qty_diminta, $line->uom);

        $alreadyPicked = (int) $line->picks()->whereNotNull('picked_at')->sum('dus_aktual');
        $remaining = max(0, $targetDus - $alreadyPicked);
        $allocated = $alreadyPicked;

        foreach ($this->availableCagesFifoOrder($line->outboundOrder->customer_id, $product->id) as $cage) {
            if ($remaining <= 0) {
                break;
            }

            $dusFromThisCage = min($remaining, $cage->jumlah_dus_sisa);

            if ($dusFromThisCage <= 0) {
                continue;
            }

            Pick::create([
                'outbound_id' => $line->outbound_id,
                'outbound_line_id' => $line->id,
                'cage_id' => $cage->id,
                'dus_rencana' => $dusFromThisCage,
            ]);

            $remaining -= $dusFromThisCage;
            $allocated += $dusFromThisCage;
        }

        return [
            'outbound_line_id' => $line->id,
            'target_dus' => $targetDus,
            'allocated_dus' => $allocated,
            'shortage_dus' => max(0, $remaining),
        ];
    }
}

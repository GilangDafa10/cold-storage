<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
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
 */
class FifoService
{
    /**
     * Urutan cage yang tersedia untuk pick, customer+produk tertentu.
     * PARTIAL dulu (cage sisa), baru STORED, keduanya diurutkan tgl_masuk
     * paling awal -- ini query yang sama dipakai generatePickList() dan
     * bisa dipanggil langsung untuk preview/testing FIFO tanpa efek samping.
     *
     * @return Collection<int, Cage>
     */
    public function availableCagesFifoOrder(int $customerId, int $productId): Collection
    {
        return Cage::query()
            ->where('customer_id', $customerId)
            ->where('product_id', $productId)
            ->whereIn('status', [CageStatus::STORED->value, CageStatus::PARTIAL->value])
            ->orderByRaw("CASE WHEN status = '".CageStatus::PARTIAL->value."' THEN 0 ELSE 1 END")
            ->orderBy('tgl_masuk')
            ->orderBy('id')
            ->get();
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
     *         shortage_dus > 0 artinya stock cage tidak cukup memenuhi
     *         target -- pick list tetap dibuat semaksimal cage yang ada.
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

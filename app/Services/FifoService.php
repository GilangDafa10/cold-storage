<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Mengurutkan stok eligible per customer dan produk berdasarkan kelompok
 * umur. Kelompok tertua selalu didahulukan; di dalam kelompok, cage yang
 * paling akhir diletakkan dianggap paling mudah diambil.
 */
class FifoService
{
    /**
     * Urutan cage yang tersedia untuk pick, customer+produk tertentu.
     * Mode efektif berasal dari override produk, lalu pengaturan customer.
     * PARTIAL hanya menjadi pemecah seri setelah kelompok dan placed_at.
     * Hanya sisa dus yang belum direservasi pick pending yang tersedia.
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
        return $this->pickPlan($customerId, $productId)['cages'];
    }

    /**
     * @return array{
     *     cages: Collection<int, Cage>,
     *     reasons: array<int, string>,
     *     blocked: null|array{group_key: string, group_label: string, blocked_dus: int, cage_ids: array<int, int>}
     * }
     */
    public function pickPlan(int $customerId, int $productId): array
    {
        return $this->buildPickPlan($customerId, $productId);
    }

    protected function buildPickPlan(int $customerId, int $productId, bool $lock = false): array
    {
        $customer = Customer::findOrFail($customerId);
        $product = Product::findOrFail($productId);
        $grouping = app(FifoGroupingService::class);
        $accessibility = app(StackAccessibilityService::class);
        $mode = $grouping->effectiveMode($customer, $product);

        $query = Cage::query()
            ->where('customer_id', $customerId)
            ->where('product_id', $productId)
            ->whereIn('status', [CageStatus::STORED->value, CageStatus::PARTIAL->value])
            ->where('stock_status', 'Normal')
            ->where('jumlah_dus_sisa', '>', 0)
            ->where(fn ($q) => $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', today()))
            ->with(['customer', 'product', 'inboundOrder', 'location', 'cageAsset'])
            ->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        $candidates = $query->get();
        $reserved = app(StockReservationService::class)->pendingDus($candidates->modelKeys(), lock: $lock);
        $candidates = $candidates
            ->each(fn (Cage $cage) => $cage->setAttribute('allocated_dus', $reserved[$cage->id] ?? 0))
            ->filter(fn (Cage $cage) => $cage->qty_available > 0)
            ->sort(function (Cage $a, Cage $b) use ($grouping, $mode): int {
                $groupA = $grouping->metadata($a, $mode);
                $groupB = $grouping->metadata($b, $mode);

                return ($groupA['order'] <=> $groupB['order']) ?: ($a->id <=> $b->id);
            })
            ->values();

        $stacks = $accessibility->buildStacks($candidates);
        $ordered = collect();
        $reasons = [];
        $blocked = null;
        $removedAtLocation = [];

        $groups = $candidates->groupBy(fn (Cage $cage) => $grouping->metadata($cage, $mode)['key']);

        foreach ($groups as $groupCages) {
            $remaining = $groupCages->keyBy('id');

            while ($remaining->isNotEmpty()) {
                $accessible = $remaining->filter(fn (Cage $cage) => $accessibility->isAccessible($cage, $stacks));

                if ($accessible->isEmpty()) {
                    break;
                }

                /** @var Cage $next */
                $next = $accessibility->sortAccessible($accessible)->first();
                $ordered->push($next);
                $reasons[$next->id] = $accessibility->selectionReason(
                    $next,
                    ($removedAtLocation[$next->location_id] ?? 0) > 0,
                );

                // Alokasi hanya stok bebas. Bagian yang dijanjikan ke pick
                // lain masih berada di cage dan tetap menghalangi bawahnya.
                if ((int) $next->allocated_dus === 0) {
                    $accessibility->removeTop($next, $stacks);
                    $removedAtLocation[$next->location_id] = ($removedAtLocation[$next->location_id] ?? 0) + 1;
                }
                $remaining->forget($next->id);
            }

            if ($remaining->isNotEmpty()) {
                $metadata = $grouping->metadata($remaining->first(), $mode);
                $blocked = [
                    'group_key' => $metadata['key'],
                    'group_label' => $metadata['label'],
                    'blocked_dus' => (int) $remaining->sum(fn (Cage $cage) => $cage->qty_available),
                    'cage_ids' => $remaining->keys()->map(fn ($id) => (int) $id)->values()->all(),
                ];

                break;
            }
        }

        return [
            'cages' => $ordered->values(),
            'reasons' => $reasons,
            'blocked' => $blocked,
        ];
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
     * @return array{lines: array<int, array{outbound_line_id: int, target_dus: int, allocated_dus: int, shortage_dus: int, fifo_warning: ?string}>}
     *                                                                                                                                               shortage_dus > 0 artinya stock cage tidak cukup memenuhi
     *                                                                                                                                               target -- pick list tetap dibuat semaksimal cage yang ada.
     */
    public function generatePickList(OutboundOrder $order): array
    {
        $context = OutboundOrder::query()->findOrFail($order->id, ['id', 'customer_id']);

        return app(StockReservationService::class)->run($context->customer_id, function () use ($context) {
            $freshOrder = OutboundOrder::query()->lockForUpdate()->findOrFail($context->id);
            if ($freshOrder->customer_id !== $context->customer_id) {
                throw new \RuntimeException('stock-context-changed');
            }

            $lines = $freshOrder->lines()->with('product')->orderBy('id')->lockForUpdate()->get();
            $freshOrder->picks()->orderBy('id')->lockForUpdate()->get();
            // Lepas SEMUA alokasi pending order ini sebelum memproses baris
            // pertama, agar alokasi lama baris berikutnya tidak terhitung lagi.
            $freshOrder->picks()->whereNull('picked_at')->delete();
            $summary = [];

            foreach ($lines as $line) {
                $line->setRelation('outboundOrder', $freshOrder);
                $summary[] = $this->generateForLine($line);
            }

            if ($freshOrder->status === 'draft') {
                $freshOrder->update(['status' => 'proses']);
            }

            return ['lines' => $summary];
        });
    }

    /**
     * @return array{outbound_line_id: int, target_dus: int, allocated_dus: int, shortage_dus: int, fifo_warning: ?string}
     */
    protected function generateForLine(OutboundLine $line): array
    {
        $line->update(['fifo_warning' => null]);

        $product = $line->product;
        $targetDus = $this->targetDus($product, (float) $line->qty_diminta, $line->uom);

        $alreadyPicked = (int) $line->picks()->whereNotNull('picked_at')->lockForUpdate()->get()->sum('dus_aktual');
        $remaining = max(0, $targetDus - $alreadyPicked);
        $allocated = $alreadyPicked;

        $plan = $this->buildPickPlan($line->outboundOrder->customer_id, $product->id, lock: true);

        foreach ($plan['cages'] as $cage) {
            if ($remaining <= 0) {
                break;
            }

            $dusFromThisCage = min($remaining, $cage->qty_available);

            if ($dusFromThisCage <= 0) {
                continue;
            }

            Pick::create([
                'outbound_id' => $line->outbound_id,
                'outbound_line_id' => $line->id,
                'cage_id' => $cage->id,
                'dus_rencana' => $dusFromThisCage,
                'fifo_selection_reason' => $plan['reasons'][$cage->id],
                ...app(FifoGroupingService::class)->snapshot($cage),
            ]);

            $remaining -= $dusFromThisCage;
            $allocated += $dusFromThisCage;
        }

        $warning = null;
        if ($remaining > 0 && $plan['blocked']) {
            $warning = "Kelompok {$plan['blocked']['group_label']} masih memiliki {$plan['blocked']['blocked_dus']} dus, tetapi cage yang tersisa terhalang. Kelompok yang lebih baru tidak dipilih.";
            $line->update(['fifo_warning' => $warning]);
        }

        return [
            'outbound_line_id' => $line->id,
            'target_dus' => $targetDus,
            'allocated_dus' => $allocated,
            'shortage_dus' => max(0, $remaining),
            'fifo_warning' => $warning,
        ];
    }
}

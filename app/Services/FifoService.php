<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Dahulukan kedaluwarsa terdekat, lalu kelompok FIFO per customer dan SKU.
 * Di dalam kelompok, periksa akses fisik dan pengaman cage tertimbun.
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
     *     blocked: null|array{group_key: string, group_label: string, blocked_dus: int, cage_ids: array<int, int>},
     *     diagnostics: array<string, int>
     * }
     */
    public function pickPlan(int $customerId, int $productId, string $unit = 'dus'): array
    {
        return $this->buildPickPlan($customerId, $productId, unit: $unit);
    }

    public function availableQuantity(int $customerId, int $productId, string $unit, bool $zoned = false): float
    {
        $weight = in_array($unit, ['kg', 'ton'], true);
        $plan = $this->buildPickPlan($customerId, $productId, unit: $weight ? 'kg' : 'dus', includeCartons: $weight, allowBlocked: $zoned);
        $quantity = (float) $plan['cages']->sum('plan_available');

        return round($unit === 'ton' ? $quantity / 1000 : $quantity, 2);
    }

    protected function buildPickPlan(int $customerId, int $productId, bool $lock = false, ?string $onDate = null, string $unit = 'dus', bool $includeCartons = false, bool $allowBlocked = false, ?int $orderId = null, array $requiredCages = []): array
    {
        if (! in_array($unit, ['dus', 'kg'], true)) {
            throw new \InvalidArgumentException('Satuan alokasi tidak valid.');
        }
        $onDate ??= today()->toDateString();
        $eligibility = app(StockEligibilityService::class);
        $customer = Customer::findOrFail($customerId);
        $product = Product::findOrFail($productId);
        $grouping = app(FifoGroupingService::class);
        $accessibility = app(StackAccessibilityService::class);
        $mode = $grouping->effectiveMode($customer, $product);

        $query = Cage::query()
            ->where('customer_id', $customerId)
            ->where('product_id', $productId)
            ->whereNull('return_pending_at')->whereNull('in_transit_at')->whereHas('product', fn ($q) => $q->where('is_temporary', false))
            ->whereIn('status', [CageStatus::STORED->value, CageStatus::PARTIAL->value])
            ->when($unit === 'kg', fn ($q) => $q->where('net_kg', '>', 0)
                ->when($includeCartons, fn ($q) => $q->where(fn ($q) => $q->whereNull('jumlah_dus_sisa')->orWhere('jumlah_dus_sisa', '>', 0)),
                    fn ($q) => $q->whereNull('jumlah_dus_sisa')),
                fn ($q) => $q->where('jumlah_dus_sisa', '>', 0))
            ->with(['customer', 'product', 'inboundOrder', 'location', 'cageAsset'])
            ->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        $candidates = $query->get();
        $reservations = app(StockReservationService::class);
        $reserved = $unit === 'kg' ? $reservations->pendingKg($candidates->modelKeys(), lock: $lock)
            : $reservations->pendingDus($candidates->modelKeys(), lock: $lock);
        $reservedCartons = $includeCartons ? $reservations->pendingDus($candidates->modelKeys(), lock: $lock) : [];
        $diagnostics = array_fill_keys([
            "physical_{$unit}", "reserved_{$unit}", "unreserved_{$unit}", "hold_{$unit}", "damaged_{$unit}",
            "other_ineligible_{$unit}", "expired_{$unit}", "eligible_{$unit}", "excess_reserved_{$unit}",
            "plannable_{$unit}", "blocked_{$unit}", "fifo_deferred_{$unit}",
        ], 0);
        $eligible = collect();
        foreach ($candidates as $cage) {
            $cage->setAttribute($unit === 'kg' ? 'allocated_kg' : 'allocated_dus', $reserved[$cage->id] ?? 0);
            if ($includeCartons && $cage->jumlah_dus_sisa !== null) {
                $cage->setAttribute('allocated_dus', $reservedCartons[$cage->id] ?? 0);
            }
            $qty = $eligibility->quantities($cage, $onDate);
            if ($includeCartons && $cage->jumlah_dus_sisa !== null) {
                // Planning estimate from THIS cage's current weighed balance,
                // never the product's nominal kg/carton. Actual partial weight
                // still comes exclusively from the mandatory reweigh.
                $kgPerCarton = (float) $cage->net_kg / $cage->jumlah_dus_sisa;
                foreach (['physical', 'reserved', 'unreserved', 'auto_pickable', 'excess_reserved'] as $metric) {
                    $qty[$metric.'_kg'] = round($qty[$metric.'_dus'] * $kgPerCarton, 2);
                }
                $cage->setAttribute('allocated_kg', $qty['reserved_kg']);
            }
            $cage->setAttribute('plan_available', $qty["auto_pickable_{$unit}"]);
            $diagnostics["physical_{$unit}"] += $qty["physical_{$unit}"];
            $diagnostics["reserved_{$unit}"] += min($qty["physical_{$unit}"], $qty["reserved_{$unit}"]);
            $diagnostics["unreserved_{$unit}"] += $qty["unreserved_{$unit}"];
            $diagnostics["excess_reserved_{$unit}"] += $qty["excess_reserved_{$unit}"];
            // Partition the FREE part only; reserved expired/held stock must
            // never be counted a second time as an exclusion.
            $bucket = match (true) {
                $cage->stock_status === 'Hold' => "hold_{$unit}",
                $cage->stock_status === 'Damaged' => "damaged_{$unit}",
                $cage->stock_status !== 'Normal' => "other_ineligible_{$unit}",
                $eligibility->isExpired($cage, $onDate) => "expired_{$unit}",
                default => "eligible_{$unit}",
            };
            $diagnostics[$bucket] += $qty["unreserved_{$unit}"];
            if ($qty["auto_pickable_{$unit}"] > 0) {
                $eligible->push($cage);
            }
        }
        $groupMetadata = $grouping->metadataFor($eligible, $mode);
        // On regeneration, keep a mandatory pick that was already promised to this order.
        $groupsByPriority = $eligible->groupBy(function (Cage $cage) use ($requiredCages, $groupMetadata) {
            $reservationPriority = isset($requiredCages[$cage->id]) ? '0:' : '1:';

            return $reservationPriority.$groupMetadata[$cage->id]['order'];
        })->sortKeys();

        $stacks = $accessibility->buildStacks($eligible);
        $overdue = $accessibility->overdueBurials($stacks, $onDate, Setting::maxBuriedDays());
        $requiredCages += $overdue;
        // Keep the physical snapshot for the order's explanation and legacy picks.
        // Zoned tasks can reserve the rear after this same order clears the front.
        $initiallyAccessible = $eligible->filter(fn (Cage $cage) => $accessibility->isSideAccessible($cage, $stacks))->keyBy('id');
        $ownReservations = [];
        if ($allowBlocked && $orderId) {
            $ownReservations = Pick::where('outbound_id', $orderId)->whereNull('picked_at')
                ->get(['cage_id', 'dus_rencana', 'net_kg_rencana'])->groupBy('cage_id')
                ->map(fn ($picks) => round($picks->sum(fn (Pick $pick) => $pick->dus_rencana ?? $pick->net_kg_rencana), 2))->all();
            if ($ownReservations) {
                foreach ($stacks as $locationId => $stack) {
                    $stacks[$locationId] = array_values(array_filter($stack, fn (Cage $cage) => ! isset($ownReservations[$cage->id])
                        || $ownReservations[$cage->id] < (float) ($cage->jumlah_dus_sisa ?? $cage->net_kg)));
                }
            }
        }
        $ordered = collect();
        $reasons = [];
        $blocked = null;
        $removedAtLocation = [];

        $groups = $groupsByPriority->flatMap(fn (Collection $group) => $this->guardedBatches($group, $requiredCages));

        foreach ($groups as $groupCages) {
            $remaining = $groupCages->keyBy('id');

            while ($remaining->isNotEmpty()) {
                $needsUnstack = false;
                $accessible = $remaining->filter(fn (Cage $cage) => ($allowBlocked || $initiallyAccessible->has($cage->id)) && $accessibility->isAccessible($cage, $stacks));

                if ($accessible->isEmpty()) {
                    if (! $allowBlocked && ! isset($requiredCages[$remaining->first()->id])) {
                        break;
                    }
                    // Vertical unstacking does not make a blocked aisle or offline claim accessible.
                    $accessible = $remaining->filter(fn (Cage $cage) => ($allowBlocked || $initiallyAccessible->has($cage->id))
                        && $accessibility->isSideAccessible($cage, $stacks)
                        && $cage->location_id && $cage->location?->status !== 'blocked'
                        && ! $cage->location?->hasOfflinePutaway()
                        && ! $accessibility->isTop($cage, $stacks));
                    if ($accessible->isEmpty()) {
                        break;
                    }
                    $needsUnstack = true;
                }

                /** @var Cage $next */
                $next = $accessibility->sortAccessible($accessible)->first();
                $ordered->push($next);
                $reasons[$next->id] = match (true) {
                    isset($overdue[$next->id]) => "Pengaman FIFO: cage tertimbun {$overdue[$next->id]} hari. Dahulukan cage ini dan bongkar penghalangnya.",
                    isset($requiredCages[$next->id]) => 'Pengaman FIFO: cage tertua tetap wajib diambil untuk order ini.',
                    $needsUnstack => 'Seluruh sisa cage pada kelompok ini terhalang. Perlu bongkar tumpukan di lokasi '.$next->location->kode.' sebagai pilihan terakhir.',
                    default => $accessibility->selectionReason($next, ($removedAtLocation[$next->location_id] ?? 0) > 0),
                };
                if ($next->expiry_date && ! isset($requiredCages[$next->id])) {
                    $reasons[$next->id] = 'Prioritas kedaluwarsa '.$next->expiry_date->format('d/m/Y').'. '.$reasons[$next->id];
                }

                if (! $initiallyAccessible->has($next->id)) {
                    $reasons[$next->id] .= ' Ambil setelah petak depan pada lajur ini kosong.';
                }

                // Alokasi hanya stok bebas. Bagian yang dijanjikan ke pick
                // lain masih berada di cage dan tetap menghalangi bawahnya.
                $allocated = $next->jumlah_dus_sisa === null ? $next->allocated_kg : $next->allocated_dus;
                if ((float) $allocated <= ($ownReservations[$next->id] ?? 0) && $accessibility->isTop($next, $stacks)) {
                    $accessibility->removeTop($next, $stacks);
                    $removedAtLocation[$next->location_id] = ($removedAtLocation[$next->location_id] ?? 0) + 1;
                }
                $remaining->forget($next->id);
            }

            if ($remaining->isNotEmpty()) {
                $firstBlocked = $remaining->first();
                $metadata = $groupMetadata[$firstBlocked->id];
                $blocked = [
                    'group_key' => $metadata['key'],
                    'group_label' => $firstBlocked->expiry_date ? 'kedaluwarsa '.$firstBlocked->expiry_date->format('d/m/Y') : $metadata['label'],
                    "blocked_{$unit}" => $remaining->sum('plan_available'),
                    'cage_ids' => $remaining->keys()->map(fn ($id) => (int) $id)->values()->all(),
                ];

                break;
            }
        }

        $diagnostics["plannable_{$unit}"] = $ordered->sum('plan_available');
        $diagnostics["blocked_{$unit}"] = $blocked["blocked_{$unit}"] ?? 0;
        $diagnostics["fifo_deferred_{$unit}"] = max(0, $diagnostics["eligible_{$unit}"] - $diagnostics["plannable_{$unit}"] - $diagnostics["blocked_{$unit}"]);

        return [
            'cages' => $ordered->values(),
            'reasons' => $reasons,
            'blocked' => $blocked,
            'diagnostics' => $diagnostics,
            'snapshots' => collect($groupMetadata)->map(fn (array $metadata, int $id) => $grouping->snapshotFromMetadata($metadata)
                + ['fifo_buried_required' => isset($requiredCages[$id])])->all(),
        ];
    }

    /** Within an existing FIFO/FEFO group, exhaust older arrival dates before a guarded pick. */
    private function guardedBatches(Collection $group, array $requiredCages): array
    {
        $lastRequiredDate = $group->filter(fn (Cage $cage) => isset($requiredCages[$cage->id]))->max('tgl_masuk');
        if (! $lastRequiredDate) {
            return [$group];
        }

        return $group->groupBy(function (Cage $cage) use ($requiredCages, $lastRequiredDate) {
            if (! $cage->tgl_masuk || $cage->tgl_masuk->gt($lastRequiredDate)) {
                return 'later';
            }
            // A protected cage gets its own turn, even when a cage above arrived the same day.
            $date = $cage->tgl_masuk->toDateString();

            return isset($requiredCages[$cage->id])
                ? $date.'-0-'.str_pad((string) $cage->id, 20, '0', STR_PAD_LEFT)
                : $date.'-1';
        })->sortKeys()->values()->all();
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

        return $this->pickPlan($customerId, $productId, $selected->jumlah_dus_sisa === null ? 'kg' : 'dus')['cages']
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
        if (in_array($uom, ['kg', 'ton'], true) && (float) $product->berat_per_dus <= 0) {
            throw ValidationException::withMessages(['outboundOrderId' => 'Berat per dus belum tersedia untuk mengonversi stok berdus. Barang tanpa dus memakai alokasi kg langsung.']);
        }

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
     * shortage_dus > 0 means allocation cannot fulfil the request, with a
     * disjoint diagnostic breakdown of reservations and excluded free stock.
     *
     * @return array{lines: array<int, array{outbound_line_id: int, product_code: string, target_dus: int, allocated_dus: int, shortage_dus: int, fifo_warning: ?string, diagnostics: array<string, int>}>}
     */
    public function generatePickList(OutboundOrder $order, array $requiredCages = []): array
    {
        $context = OutboundOrder::query()->findOrFail($order->id, ['id', 'customer_id']);

        return app(StockReservationService::class)->run($context->customer_id, function () use ($context, $requiredCages) {
            $freshOrder = OutboundOrder::query()->lockForUpdate()->findOrFail($context->id);
            if ($freshOrder->customer_id !== $context->customer_id) {
                throw new \RuntimeException('stock-context-changed');
            }

            $lines = $freshOrder->lines()->with('product')->orderBy('id')->lockForUpdate()->get();
            $picks = $freshOrder->picks()->orderBy('id')->lockForUpdate()->get();
            $requiredCages += $picks->whereNull('picked_at')->where('fifo_buried_required', true)->pluck('fifo_buried_required', 'cage_id')->all();
            if ($freshOrder->picks()->whereNotNull('room_prepared_at')->whereNull('gateout_at')->exists()) {
                throw ValidationException::withMessages(['outboundOrderId' => 'Cage sudah disiapkan dari kamar. Selesaikan pemuatan sebelum mengubah alokasi.']);
            }
            if ($freshOrder->picks()->whereNull('picked_at')->whereNotNull('pda_device_id')->exists()) {
                throw ValidationException::withMessages(['outboundOrderId' => 'Pick list masih dikunci ke PDA. Selesaikan atau lepaskan tugas melalui Mode PDA terlebih dahulu.']);
            }
            if ($freshOrder->picks()->whereHas('issues', fn ($query) => $query->whereNull('resolved_at'))->exists()) {
                throw ValidationException::withMessages(['outboundOrderId' => 'Masih ada laporan kendala PDA. Tangani laporan sebelum generate ulang pick list.']);
            }
            // Lepas SEMUA alokasi pending order ini sebelum memproses baris
            // pertama, agar alokasi lama baris berikutnya tidak terhitung lagi.
            $freshOrder->picks()->whereNull('picked_at')->delete();
            $summary = [];

            $onDate = today()->toDateString();
            foreach ($lines as $line) {
                $line->setRelation('outboundOrder', $freshOrder);
                $summary[] = $this->generateForLine($line, $onDate, $requiredCages);
            }

            if ($freshOrder->status === 'draft') {
                $freshOrder->update(['status' => 'proses']);
            }

            return ['lines' => $summary];
        });
    }

    /**
     * @return array{outbound_line_id: int, product_code: string, target_dus: int, allocated_dus: int, shortage_dus: int, fifo_warning: ?string, diagnostics: array<string, int>}
     */
    protected function generateForLine(OutboundLine $line, ?string $onDate = null, array $requiredCages = []): array
    {
        if (! in_array($line->uom, ['dus', 'kg', 'ton'], true) || ! is_finite((float) $line->qty_diminta) || (float) $line->qty_diminta <= 0) {
            throw ValidationException::withMessages(['outboundOrderId' => 'Jumlah permintaan harus positif dengan satuan dus, kg, atau ton.']);
        }
        $line->update(['fifo_warning' => null]);

        if ($line->outboundOrder->dock_finalization && in_array($line->uom, ['kg', 'ton'], true)) {
            return $this->generateWeightForLine($line, $onDate, includeCartons: true, requiredCages: $requiredCages);
        }

        $active = Cage::where('customer_id', $line->outboundOrder->customer_id)->where('product_id', $line->product_id)
            ->whereIn('status', [CageStatus::PENDING, CageStatus::STORED, CageStatus::PARTIAL]);
        $hasWeightStock = (clone $active)->whereNull('jumlah_dus_sisa')->exists();
        $hasCartonStock = (clone $active)->whereNotNull('jumlah_dus_sisa')->exists();
        $hasWeightHistory = $line->picks()->whereNotNull('net_kg_rencana')->exists();
        if ($hasWeightStock && $line->uom === 'dus' && ! $hasCartonStock) {
            throw ValidationException::withMessages(['outboundOrderId' => 'Stok SKU ini hanya tercatat dalam berat. Periksa jumlah dus pada stok dan satuan SKU di master sebelum melanjutkan.']);
        }
        if (in_array($line->uom, ['kg', 'ton'], true)
            && ($hasWeightStock || $hasWeightHistory || (! $hasCartonStock && in_array($line->product->uom, ['kg', 'ton'], true)))) {
            if ($hasWeightStock && $hasCartonStock) {
                throw ValidationException::withMessages(['outboundOrderId' => 'SKU ini memiliki stok berdus dan tanpa dus. Pisahkan cara pencatatan stok sebelum alokasi kg agar urutan FIFO tidak dilewati.']);
            }

            return $this->generateWeightForLine($line, $onDate, requiredCages: $requiredCages);
        }

        $product = $line->product;
        $targetDus = $this->targetDus($product, (float) $line->qty_diminta, $line->uom);

        $alreadyPicked = (int) $line->picks()->whereNotNull('picked_at')->lockForUpdate()->get()->sum('dus_aktual');
        $remaining = max(0, $targetDus - $alreadyPicked);
        $allocated = $alreadyPicked;

        $plan = $this->buildPickPlan($line->outboundOrder->customer_id, $product->id, lock: true, onDate: $onDate, allowBlocked: (bool) $line->outboundOrder->zoned_workflow, orderId: $line->outbound_id, requiredCages: $requiredCages);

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
                ...$plan['snapshots'][$cage->id],
            ]);

            $remaining -= $dusFromThisCage;
            $allocated += $dusFromThisCage;
        }

        $warning = null;
        if ($remaining > 0 && $plan['blocked']) {
            $warning = "Kelompok {$plan['blocked']['group_label']} masih memiliki {$plan['blocked']['blocked_dus']} dus, tetapi cage yang tersisa terhalang. Stok prioritas berikutnya menunggu.";
            $line->update(['fifo_warning' => $warning]);
        }

        return [
            'outbound_line_id' => $line->id,
            'product_code' => $product->kode,
            'target_dus' => $targetDus,
            'allocated_dus' => $allocated,
            'shortage_dus' => max(0, $remaining),
            'fifo_warning' => $warning,
            'diagnostics' => $plan['diagnostics'],
        ];
    }

    protected function generateWeightForLine(OutboundLine $line, ?string $onDate, bool $includeCartons = false, array $requiredCages = []): array
    {
        $target = round((float) $line->qty_diminta * ($line->uom === 'ton' ? 1000 : 1), 2);
        $alreadyPicked = round((float) $line->picks()->whereNotNull('picked_at')->lockForUpdate()->get()->sum('net_kg_keluar'), 2);
        $remaining = round(max(0, $target - $alreadyPicked), 2);
        $allocated = $alreadyPicked;
        $plan = $this->buildPickPlan($line->outboundOrder->customer_id, $line->product_id, lock: true, onDate: $onDate, unit: 'kg', includeCartons: $includeCartons, allowBlocked: (bool) $line->outboundOrder->zoned_workflow, orderId: $line->outbound_id, requiredCages: $requiredCages);
        foreach ($plan['cages'] as $cage) {
            if ($remaining <= 0) {
                break;
            }
            $cartons = null;
            $amount = round(min($remaining, $cage->plan_available), 2);
            if ($amount <= 0) {
                continue;
            }
            if ($cage->jumlah_dus_sisa !== null) {
                $kgPerCarton = (float) $cage->net_kg / $cage->jumlah_dus_sisa;
                $cartons = min($cage->qty_available, (int) ceil(round($amount / $kgPerCarton, 8)));
                $amount = round($cartons * $kgPerCarton, 2);
            }
            Pick::create([
                'outbound_id' => $line->outbound_id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id,
                'dus_rencana' => $cartons, 'net_kg_rencana' => $amount,
                'fifo_selection_reason' => $plan['reasons'][$cage->id],
                ...$plan['snapshots'][$cage->id],
            ]);
            $remaining = round(max(0, $remaining - $amount), 2);
            $allocated = round($allocated + $amount, 2);

        }
        $warning = null;
        if ($remaining > 0 && $plan['blocked']) {
            $warning = "Kelompok {$plan['blocked']['group_label']} masih terhalang tumpukan. Stok prioritas berikutnya menunggu.";
            $line->update(['fifo_warning' => $warning]);
        }

        return [
            'outbound_line_id' => $line->id, 'product_code' => $line->product->kode, 'allocation_uom' => 'kg',
            'target_dus' => null, 'allocated_dus' => null, 'shortage_dus' => null,
            'target_kg' => $target, 'allocated_kg' => $allocated, 'shortage_kg' => $remaining,
            'fifo_warning' => $warning, 'diagnostics' => $plan['diagnostics'],
        ];
    }
}

<?php

namespace App\Services;

use App\CageStatus;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class QuickOutboundService
{
    /** Pin the stock cycle, contents and location the operator actually saw. */
    public static function revision(Cage $cage): string
    {
        return hash('sha256', json_encode([$cage->only([
            'id', 'cage_asset_id', 'receipt_number', 'customer_id', 'product_id', 'lot_no',
            'status', 'stock_status', 'location_id', 'stack_position', 'jumlah_dus_sisa', 'net_kg', 'gross_kg', 'tare_kg',
        ]), $cage->product?->outboundUnit()], JSON_THROW_ON_ERROR));
    }

    public function openOrder(User $user): ?OutboundOrder
    {
        $this->authorizeOperator($user);

        return OutboundOrder::where('dispatch_user_id', $user->id)->where('quick_load_state', 'open')->first();
    }

    public function finish(int $orderId, User $user): OutboundOrder
    {
        $this->authorizeOperator($user);
        $orders = OutboundOrder::where('dispatch_user_id', $user->id)->whereNotNull('quick_load_state');
        $context = (clone $orders)->findOrFail($orderId, ['id', 'customer_id']);

        return app(StockReservationService::class)->run($context->customer_id, function () use ($orders, $orderId) {
            $order = $orders->lockForUpdate()->findOrFail($orderId);
            if ($order->isQuickLoadOpen()) {
                $order->update(['quick_load_state' => 'closed', 'status' => 'selesai']);
            }

            return $order;
        });
    }

    public function saveWhole(int $cageId, string $revision, array $shipment, User $user, string $token, ?int $orderId = null): OutboundOrder
    {
        return $this->save($cageId, $revision, $shipment, $user, $token, $orderId);
    }

    public function savePartial(int $cageId, string $revision, array $shipment, array $weighing, User $user, string $token, ?int $orderId = null): Pick
    {
        $data = validator($weighing, [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'gross_remaining' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'cartons' => ['nullable', 'integer', 'min:0'],
        ], [], ['amount' => 'jumlah diambil', 'gross_remaining' => 'berat kotor sisa',
            'reason' => 'alasan selisih berat', 'cartons' => 'jumlah dus keluar'])->validate();
        $order = $this->save($cageId, $revision, $shipment, $user, $token, $orderId, [
            'amount' => (float) $data['amount'],
            'gross_remaining' => (float) $data['gross_remaining'],
            'reason' => trim($data['reason'] ?? ''),
            'cartons' => isset($data['cartons']) ? (int) $data['cartons'] : null,
        ]);

        return $order->picks()->with(['cage', 'outboundOrder'])->where('cage_id', $cageId)
            ->when($order->quick_load_state !== null, fn ($query) => $query->where('quick_load_token', $token))->sole();
    }

    /** Legacy single-cage quick loads have an audit source but no per-pick token. */
    private function weighedQuickPicks(): Builder
    {
        return Pick::with(['cage', 'outboundOrder'])->whereNotNull('admin_weighed_at')
            ->where(fn ($query) => $query->whereNotNull('quick_load_token')
                ->orWhereExists(ActivityLog::select('id')->whereColumn('activity_logs.record_id', 'picks.outbound_id')
                    ->where('tabel', 'outbound_orders')->where('aksi', 'outbound.buat_order')
                    ->where('metadata->source', 'outbound_cepat')));
    }

    private function pendingFor(User $user): Builder
    {
        $this->authorizeOperator($user);

        return $this->weighedQuickPicks()->whereNull('gateout_at')
            ->whereHas('outboundOrder', fn ($order) => $order->where('dispatch_user_id', $user->id));
    }

    public function pendingPartial(int $cageId, User $user): ?Pick
    {
        return $this->pendingFor($user)->where('cage_id', $cageId)->first();
    }

    public function pendingPartialForOrder(int $orderId, User $user): ?Pick
    {
        return $this->pendingFor($user)->where('outbound_id', $orderId)->first();
    }

    public function confirmPartial(int $pickId, string $token, User $user): Pick
    {
        $this->authorizeOperator($user);
        $context = $this->weighedQuickPicks()->find($pickId);
        if (! $context || $context->outboundOrder->dispatch_user_id !== $user->id
            || ! hash_equals((string) ($context->quick_load_token ?? $context->outboundOrder->dispatch_token), $token)) {
            throw ValidationException::withMessages(['quickSave' => 'Tugas muat tidak sesuai dengan hasil timbang. Scan ulang cage.']);
        }

        return app(StockReservationService::class)->run($context->cage->customer_id, function () use ($context, $user) {
            $pick = $this->weighedQuickPicks()->lockForUpdate()->findOrFail($context->id);
            if ($pick->gateout_at) {
                return $pick;
            }

            return app(AdminDockService::class)->load($pick, $pick->outboundOrder->no, $user)
                ->load(['cage', 'outboundOrder']);
        });
    }

    private function save(int $cageId, string $revision, array $shipment, User $user, string $token, ?int $orderId, ?array $weighing = null): OutboundOrder
    {
        $this->authorizeOperator($user);
        $data = validator(['token' => $token] + $shipment, [
            'token' => ['required', 'uuid'],
            'no_kendaraan' => ['required', 'string', 'max:255'],
            'tujuan' => ['required', 'string', 'max:255'],
            'customer_reference' => ['nullable', 'string', 'max:255'],
            'plugin_jam' => ['nullable', 'numeric', 'min:0', 'max:999999.99', 'decimal:0,2'],
            'overtime_jam' => ['nullable', 'numeric', 'min:0', 'max:999999.99', 'decimal:0,2'],
        ], [], [
            'no_kendaraan' => 'plat truk', 'customer_reference' => 'PO / surat jalan customer',
            'plugin_jam' => 'plug-in', 'overtime_jam' => 'lembur',
        ])->validate();
        $header = $this->shipmentHeader($data);
        $payload = $weighing === null ? ['whole', $cageId, $revision, $header] : ['partial', $cageId, $revision, $header, $weighing];
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        $context = Cage::find($cageId, ['id', 'customer_id']);
        if (! $context) {
            throw ValidationException::withMessages(['quickSave' => 'Cage tidak ditemukan. Scan ulang cage.']);
        }

        return app(StockReservationService::class)->run($context->customer_id, function () use ($context, $token, $hash, $revision, $header, $user, $orderId, $weighing) {
            // Two browser tabs can try to start trucks for different customers at the same time.
            User::whereKey($user->id)->lockForUpdate()->firstOrFail(['id']);
            if ($replay = $this->replayedOrder($token, $hash, $orderId, $user)) {
                return $replay;
            }
            $open = OutboundOrder::where('dispatch_user_id', $user->id)->where('quick_load_state', 'open')->lockForUpdate()->first();
            if ($orderId !== $open?->id) {
                throw ValidationException::withMessages(['quickSave' => 'Order aktif berubah. Muat ulang Outbound Cepat sebelum menyimpan cage.']);
            }
            if ($open) {
                if ($open->customer_id !== $context->customer_id) {
                    throw ValidationException::withMessages(['quickSave' => 'Customer cage berbeda dengan customer order ini. Scan cage milik customer yang sama.']);
                }
                if ($open->picks()->whereNull('gateout_at')->exists()) {
                    throw ValidationException::withMessages(['quickSave' => 'Konfirmasi muatan yang sudah ditimbang sebelum menambah cage lain.']);
                }
                if ($open->picks()->where('cage_id', $context->id)->exists()) {
                    throw ValidationException::withMessages(['quickSave' => 'Cage sudah dimuat di order ini. Scan cage lain.']);
                }
                if ($this->shipmentHeader($open->getAttributes()) !== $header) {
                    throw ValidationException::withMessages(['quickSave' => 'Data pengiriman berbeda dengan order aktif. Muat ulang sebelum melanjutkan.']);
                }
            }

            // Keep the same customer → lane → cage lock order as other stock operations.
            $locationId = Cage::whereKey($context->id)->value('location_id');
            $locations = app(FloorLaneService::class)->lockLocations([$locationId]);
            $cage = Cage::lockForUpdate()->find($context->id);
            $cage?->load(['product' => fn ($query) => $query->sharedLock()]);
            if (! $cage || $cage->customer_id !== $context->customer_id || $cage->location_id !== $locationId || ! hash_equals($revision, self::revision($cage))) {
                throw ValidationException::withMessages(['quickSave' => 'Data cage berubah sejak dipindai. Scan ulang sebelum menyimpan.']);
            }
            $source = $locations->get($cage->location_id);
            if (! $source) {
                throw ValidationException::withMessages(['quickSave' => 'Petak asal cage belum terkonfirmasi. Periksa lokasi dan scan ulang.']);
            }
            $cage->setRelation('location', $source);
            if ($reason = app(StockEligibilityService::class)->pickBlockReason($cage, requireStackAccess: true)) {
                throw ValidationException::withMessages(['quickSave' => $reason]);
            }
            if ($cage->picks()->whereNull('gateout_at')->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages(['quickSave' => 'Cage sedang dipakai order lain. Periksa Daftar Transaksi sebelum melanjutkan.']);
            }

            $cartons = $cage->jumlah_dus_sisa;
            $kg = (float) $cage->net_kg;
            $unit = $cage->product?->outboundUnit();
            if (! $unit || ($unit === 'dus' && $cartons === null)) {
                throw ValidationException::withMessages(['quickSave' => 'Periksa satuan SKU dan saldo cage sebelum menyimpan.']);
            }
            if ($unit !== 'dus' && $kg <= 0) {
                throw ValidationException::withMessages(['quickSave' => 'Cage tidak memiliki saldo berat bersih untuk dikeluarkan.']);
            }
            if ($weighing !== null) {
                $amount = $weighing['amount'];
                $balance = $unit === 'dus' ? $cartons : $kg;
                if ($amount >= $balance || ($unit === 'dus' && floor($amount) !== $amount)) {
                    throw ValidationException::withMessages(['amount' => 'Jumlah diambil harus sesuai satuan dan menyisakan saldo pada cage.']);
                }
                if ($unit === 'dus') {
                    $cartons = (int) $amount;
                    $kg = round((float) $cage->net_kg * $amount / $balance, 2);
                } else {
                    $kg = $amount;
                    if ($cartons !== null) {
                        if ($weighing['cartons'] === null || $weighing['cartons'] > $cartons) {
                            throw ValidationException::withMessages(['cartons' => 'Isi jumlah dus yang keluar sesuai saldo dus. Isi 0 jika barang diambil dari dus terbuka.']);
                        }
                        $cartons = $weighing['cartons'];
                    }
                }
            }
            // Removing the selected cage may uncover an older one. Compare the stack as it stands now.
            $older = $this->olderAvailableCage($cage, $unit, $open?->id);
            $order = $open ?? OutboundOrder::create($header + [
                'customer_id' => $cage->customer_id, 'tanggal' => today(), 'status' => 'proses',
                'quick_load_state' => 'open',
                'dock_finalization' => true, 'dispatch_token' => $token,
                'dispatch_user_id' => $user->id, 'dispatch_payload_hash' => $hash,
            ]);
            // The normal order editor forbids changing lines after a pick. Only this
            // locked loading transaction may append a new line to match its actual cage.
            $line = $order->lines()->createQuietly([
                // Exact scale quantity: two decimal places in tonnes would round away stock.
                'product_id' => $cage->product_id, 'qty_diminta' => $unit === 'dus' ? $cartons : $kg,
                'uom' => $unit === 'dus' ? 'dus' : 'kg',
            ]);
            $pick = $line->picks()->create([
                'outbound_id' => $order->id, 'cage_id' => $cage->id, 'dus_rencana' => $cartons,
                'quick_load_token' => $token, 'quick_load_hash' => $hash,
                'net_kg_rencana' => $kg, 'source_location_code' => $source->kode,
                'source_level' => $cage->stack_position,
            ]);
            if ($weighing === null) {
                $at = now()->startOfSecond();
                app(LoadingDockService::class)->execute(
                    $pick, $cage->labelBarcode(), $cartons, null, $cartons === null ? $kg : null,
                    $user, $at, ['occurred_at' => $at],
                );
            } else {
                app(AdminDockService::class)->weigh(
                    $pick, $cartons ?? $kg, $weighing['gross_remaining'], $cage->labelBarcode(), $weighing['reason'], $user,
                    kgFromCartons: $unit !== 'dus' && $cartons !== null ? $kg : null,
                );
            }
            if (! $open) {
                ActivityLogger::record('outbound.buat_order', 'outbound_orders', $order->id, ['source' => 'outbound_cepat']);
            }
            if ($older) {
                ActivityLogger::record(ActivityLogger::QUICK_FIFO_NOTE, 'picks', $pick->id, [
                    'selected_cage' => $cage->cage_id,
                    'older_cage' => $older->cage_id,
                    'selected_arrival' => $cage->tgl_masuk->toDateString(),
                    'older_arrival' => $older->tgl_masuk->toDateString(),
                    'selected_expiry' => $cage->expiry_date?->toDateString(),
                    'older_expiry' => $older->expiry_date?->toDateString(),
                ]);
            }

            return $order->refresh();
        });
    }

    private function olderAvailableCage(Cage $selected, string $unit, ?int $openOrderId): ?Cage
    {
        if (! $selected->tgl_masuk) {
            return null;
        }

        $eligibility = app(StockEligibilityService::class);
        $candidates = Cage::where('customer_id', $selected->customer_id)->where('product_id', $selected->product_id)
            ->where('tgl_masuk', '<', $selected->tgl_masuk->toDateString())
            ->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL])->whereNotNull('location_id')
            ->where($unit === 'dus' ? 'jumlah_dus_sisa' : 'net_kg', '>', 0)
            ->whereDoesntHave('picks', fn (Builder $picks) => $picks->whereNull('gateout_at')
                ->when($openOrderId, fn (Builder $picks) => $picks->orWhere('outbound_id', $openOrderId)))
            ->orderBy('tgl_masuk')->orderBy('id');

        $match = null;
        $eligibility->excludeExpired($candidates)->chunk(64, function (Collection $batch) use ($selected, $eligibility, &$match) {
            $stacks = app(StackAccessibilityService::class)->buildStacks($batch);
            foreach ($batch as $candidate) {
                $candidate->setRelation('product', $selected->product);
                if ($eligibility->pickBlockReason($candidate, requireStackAccess: true, stacks: $stacks) === null) {
                    $match = $candidate;

                    return false;
                }
            }
        });

        return $match;
    }

    private function authorizeOperator(User $user): void
    {
        abort_unless($user->is_active && $user->role?->canAccessBackOffice(), 403);
        Gate::forUser($user)->authorize('create', OutboundOrder::class);
    }

    private function shipmentHeader(array $data): array
    {
        $reference = trim($data['customer_reference'] ?? '');

        return [
            'no_kendaraan' => trim($data['no_kendaraan']),
            'tujuan' => trim($data['tujuan']),
            'customer_reference' => $reference === '' ? null : $reference,
            'plugin_jam' => (float) ($data['plugin_jam'] ?? 0),
            'overtime_jam' => (float) ($data['overtime_jam'] ?? 0),
        ];
    }

    private function replayedOrder(string $token, string $hash, ?int $orderId, User $user): ?OutboundOrder
    {
        $pick = Pick::where('quick_load_token', $token)->first();
        // Before multi-cage loads the first and only request was recorded on the order.
        $order = $pick?->outboundOrder ?? OutboundOrder::where('dispatch_token', $token)->first();
        if (! $order) {
            return null;
        }
        $expectedTarget = $order->dispatch_token === $token ? null : $order->id;
        if ($order->dispatch_user_id !== $user->id || $expectedTarget !== $orderId
            || ! hash_equals((string) ($pick?->quick_load_hash ?? $order->dispatch_payload_hash), $hash)) {
            throw ValidationException::withMessages(['quickSave' => 'Permintaan ini sudah dipakai untuk pengiriman lain. Periksa Daftar Transaksi.']);
        }

        return $order;
    }
}

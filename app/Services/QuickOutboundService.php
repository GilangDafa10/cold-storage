<?php

namespace App\Services;

use App\Models\Cage;
use App\Models\OutboundOrder;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class QuickOutboundService
{
    /** Pin the stock cycle, contents and location the operator actually saw. */
    public static function revision(Cage $cage): string
    {
        return hash('sha256', json_encode([$cage->only([
            'id', 'cage_asset_id', 'receipt_number', 'customer_id', 'product_id', 'lot_no',
            'status', 'stock_status', 'location_id', 'stack_position', 'jumlah_dus_sisa', 'net_kg',
        ]), $cage->product?->outboundUnit()], JSON_THROW_ON_ERROR));
    }

    public function saveWhole(int $cageId, string $revision, array $shipment, User $user, string $token): OutboundOrder
    {
        abort_unless($user->is_active && $user->role?->canAccessBackOffice(), 403);
        Gate::forUser($user)->authorize('create', OutboundOrder::class);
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
        $reference = trim($data['customer_reference'] ?? '');
        $header = [
            'no_kendaraan' => trim($data['no_kendaraan']),
            'tujuan' => trim($data['tujuan']),
            'customer_reference' => $reference === '' ? null : $reference,
            'plugin_jam' => (float) ($data['plugin_jam'] ?? 0),
            'overtime_jam' => (float) ($data['overtime_jam'] ?? 0),
        ];
        $hash = hash('sha256', json_encode(['whole', $cageId, $revision, $header], JSON_THROW_ON_ERROR));
        $context = Cage::find($cageId, ['id', 'customer_id']);
        if (! $context) {
            throw ValidationException::withMessages(['quickSave' => 'Cage tidak ditemukan. Scan ulang cage.']);
        }

        return app(StockReservationService::class)->run($context->customer_id, function () use ($context, $token, $hash, $revision, $header, $user) {
            $existing = OutboundOrder::where('dispatch_token', $token)->first();
            if ($existing) {
                if ((int) $existing->dispatch_user_id !== $user->id || ! hash_equals((string) $existing->dispatch_payload_hash, $hash)) {
                    throw ValidationException::withMessages(['quickSave' => 'Permintaan ini sudah dipakai untuk pengiriman lain. Periksa Daftar Transaksi.']);
                }

                return $existing;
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
            $order = OutboundOrder::create($header + [
                'customer_id' => $cage->customer_id, 'tanggal' => today(), 'status' => 'proses',
                'dock_finalization' => true, 'dispatch_token' => $token,
                'dispatch_user_id' => $user->id, 'dispatch_payload_hash' => $hash,
            ]);
            $line = $order->lines()->create([
                // Exact scale quantity: two decimal places in tonnes would round away stock.
                'product_id' => $cage->product_id, 'qty_diminta' => $unit === 'dus' ? $cartons : $kg,
                'uom' => $unit === 'dus' ? 'dus' : 'kg',
            ]);
            $pick = $line->picks()->create([
                'outbound_id' => $order->id, 'cage_id' => $cage->id, 'dus_rencana' => $cartons,
                'net_kg_rencana' => $kg, 'source_location_code' => $source->kode,
                'source_level' => $cage->stack_position,
            ]);
            $at = now()->startOfSecond();
            app(LoadingDockService::class)->execute(
                $pick, $cage->labelBarcode(), $cartons, null, $cartons === null ? $kg : null,
                $user, $at, ['occurred_at' => $at],
            );
            ActivityLogger::record('outbound.buat_order', 'outbound_orders', $order->id);

            return $order->refresh();
        });
    }
}

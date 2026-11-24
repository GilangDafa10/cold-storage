<?php

namespace App\Services;

use App\Models\OutboundOrder;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\UserRole;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OutboundDispatchService
{
    public static function usesZonedWorkflowForNewOrder(): bool
    {
        return User::where('role', UserRole::FORKLIFT_DRIVER->value)->where('is_active', true)->whereIn('forklift_zone', ['room', 'dock'])->exists();
    }

    public function save(?int $orderId, array $data, User $user, string $token): OutboundOrder
    {
        abort_unless($user->is_active && $user->role?->canAccessBackOffice(), 403);
        Gate::forUser($user)->authorize('create', OutboundOrder::class);
        validator($data + ['token' => $token], [
            'token' => 'required|uuid', 'customer_id' => 'required|integer|exists:customers,id',
            'tujuan' => 'nullable|string|max:255', 'no_kendaraan' => 'nullable|string|max:255',
            'plugin_jam' => 'nullable|numeric|min:0', 'overtime_jam' => 'nullable|numeric|min:0',
            'lines' => 'required|array|min:1', 'lines.*' => 'array',
            'lines.*.product_id' => 'required|integer',
            'lines.*.qty_diminta' => 'required|numeric|min:0.01|max:9999999999.99|decimal:0,2',
            'lines.*.uom' => 'nullable|string|in:dus,kg,ton',
        ])->validate();
        $data['plugin_jam'] = $data['plugin_jam'] ?? 0;
        $data['overtime_jam'] = $data['overtime_jam'] ?? 0;
        foreach ($data['lines'] as $key => $line) {
            if (($line['uom'] ?? null) === 'dus' && (float) $line['qty_diminta'] !== (float) (int) $line['qty_diminta']) {
                throw ValidationException::withMessages(["lines.{$key}.qty_diminta" => 'Jumlah dus harus berupa bilangan bulat.']);
            }
        }
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        if ($orderId) {
            $context = OutboundOrder::findOrFail($orderId);
            Gate::forUser($user)->authorize('update', $context);

            return app(StockReservationService::class)->run($context->customer_id, function () use ($context, $data) {
                $order = OutboundOrder::lockForUpdate()->findOrFail($context->id);
                if ((int) $data['customer_id'] !== $order->customer_id) {
                    throw ValidationException::withMessages(['customer_id' => 'Mulai outbound baru untuk pelanggan yang berbeda.']);
                }
                if (! $order->dock_finalization) {
                    if ($order->hasConfirmedPicks() || $order->picks()->whereNotNull('pda_device_id')->exists()
                        || $order->picks()->whereHas('issues', fn ($q) => $q->whereNull('resolved_at'))->exists()) {
                        // Preserve active legacy work and its queued events. Header corrections
                        // still use the same stock/claim guards as the existing Data drawer.
                        return app(OutboundOrderEditService::class)->save($order, $data)['order'];
                    }
                    $order->update(['dock_finalization' => true]);
                }
                $result = app(OutboundOrderEditService::class)->save($order, $data);
                $order = $result['order'];
                if (! $order->picks()->whereNull('picked_at')->exists() && $order->hasRemainingDemand()) {
                    $this->allocate($order);
                }

                return $order->fresh();
            });
        }

        return app(StockReservationService::class)->run((int) $data['customer_id'], function () use ($data, $token, $hash, $user) {
            if ($existing = OutboundOrder::where('dispatch_token', $token)->first()) {
                if ((int) $existing->dispatch_user_id !== $user->id || ! hash_equals($existing->dispatch_payload_hash, $hash)) {
                    throw ValidationException::withMessages(['lines' => 'Outbound sudah tersimpan dengan data berbeda. Periksa Data sebelum mengulang.']);
                }

                return $existing;
            }
            self::validateLineProducts((int) $data['customer_id'], $data['lines'], 'lines');
            Setting::whereKey(Setting::current()->id)->lockForUpdate()->firstOrFail();
            $order = OutboundOrder::create(Arr::only($data, ['customer_id', 'tujuan', 'no_kendaraan', 'plugin_jam', 'overtime_jam']) + [
                'tanggal' => today(), 'status' => 'draft', 'dock_finalization' => true,
                'zoned_workflow' => self::usesZonedWorkflowForNewOrder(),
                'dispatch_token' => $token, 'dispatch_payload_hash' => $hash, 'dispatch_user_id' => $user->id,
            ]);
            foreach ($data['lines'] as $line) {
                $order->lines()->create(Arr::only($line, ['product_id', 'qty_diminta', 'uom']));
            }
            $this->allocate($order);
            ActivityLogger::record('outbound.buat_order', 'outbound_orders', $order->id);

            return $order->fresh();
        });
    }

    /** Check the current master in the same transaction as the order and its reservations. */
    public static function validateLineProducts(int $customerId, array $lines, string $path, ?Collection $existing = null): void
    {
        $products = Product::where('customer_id', $customerId)->whereIn('id', array_column($lines, 'product_id'))
            ->orderBy('id')->sharedLock()->get()->keyBy('id');
        foreach ($lines as $key => $line) {
            $product = $products->get($line['product_id']);
            if (! $product) {
                throw ValidationException::withMessages(["{$path}.{$key}.product_id" => 'SKU harus milik pelanggan yang dipilih.']);
            }
            // A shipping-detail correction can include an untouched historical line.
            $previous = $existing?->get($line['id'] ?? null);
            if ($previous && (int) $previous->product_id === (int) $line['product_id']
                && $previous->qty_diminta === $line['qty_diminta'] && $previous->uom === ($line['uom'] ?? null)) {
                continue;
            }
            $unit = $product->outboundUnit();
            if ($unit === null) {
                throw ValidationException::withMessages(["{$path}.{$key}.product_id" => "Lengkapi satuan SKU {$product->kode} di Master Data Produk."]);
            }
            if (($line['uom'] ?? null) !== $unit) {
                throw ValidationException::withMessages(["{$path}.{$key}.uom" => "Satuan SKU {$product->kode} adalah {$unit}. Pilih ulang SKU dan periksa jumlahnya."]);
            }
        }
    }

    /** Caller holds the customer transaction; shortages roll back all allocations. */
    public function allocate(OutboundOrder $order, array $requiredCages = []): void
    {
        $summary = app(FifoService::class)->generatePickList($order, $requiredCages);
        $errors = [];
        foreach ($summary['lines'] as $line) {
            $kg = ($line['allocation_uom'] ?? null) === 'kg';
            $shortage = $kg ? $line['shortage_kg'] : $line['shortage_dus'];
            if ($shortage > 0) {
                $errors[] = $line['product_code'].': kurang '.number_format($shortage, $kg ? 2 : 0, ',', '.').' '.($kg ? 'kg' : 'dus').'. '.($line['fifo_warning'] ?: 'Periksa stok, reservasi, kondisi, expiry, dan akses tumpukan.');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['lines' => implode(' ', $errors)]);
        }
        $order->update(['status' => 'proses']);
        ActivityLogger::record('outbound.alokasi_otomatis', 'outbound_orders', $order->id);
    }
}

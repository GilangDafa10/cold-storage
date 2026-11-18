<?php

namespace App\Services;

use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Setting;
use App\Models\User;
use App\Rules\ContainerNumber;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InboundIntakeService
{
    public function store(?int $orderId, array $data, User $user, string $token): Cage
    {
        abort_unless($user->is_active && $user->role?->canAccessBackOffice(), 403);
        Gate::forUser($user)->authorize('create', InboundOrder::class);
        Validator::make($data + ['intake_token' => $token], [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'handling_billing_timing' => ['nullable', Rule::in(array_keys(Customer::HANDLING_TIMINGS))],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'planned_location_id' => ['required', 'integer', 'exists:locations,id'],
            'intake_token' => ['required', 'uuid'],
            'supplier' => ['nullable', 'string', 'max:255'],
            'container_no' => ['nullable', 'string', 'max:255', ...($orderId ? [] : [new ContainerNumber])],
            'truck_plate' => ['nullable', 'string', 'max:50'],
            'customer_delivery_note_no' => ['nullable', 'string', 'max:255'],
            'asn_no' => ['nullable', 'string', 'max:255'],
            'plugin_jam' => ['nullable', 'numeric', 'min:0'],
            'overtime_jam' => ['nullable', 'numeric', 'min:0'],
            'storage_plans' => ['sometimes', 'array', 'max:100'],
            'untagged_pallet' => ['sometimes', 'boolean'],
        ])->validate();
        $customerId = (int) $data['customer_id'];
        if (array_key_exists('storage_plans', $data)) {
            $data['storage_plans'] = app(InboundStoragePlanService::class)->normalize($customerId, $data['storage_plans']);
        }
        $payload = [];
        foreach (['customer_id', 'product_id', 'planned_location_id', 'pricing_type_id', 'cage_asset_kode', 'gross_kg', 'tare_kg', 'tare_alasan', 'weight_variance_reason', 'jumlah_dus', 'lot_no', 'expiry_date', 'stock_status', 'supplier', 'container_no', 'truck_plate', 'customer_delivery_note_no', 'asn_no', 'plugin_jam', 'overtime_jam'] as $key) {
            $payload[$key] = $data[$key] ?? null;
        }
        if (array_key_exists('storage_plans', $data)) {
            $payload['storage_plans'] = $data['storage_plans'];
        }
        // Preserve the fingerprints of existing tagged-cage retries.
        if (array_key_exists('handling_billing_timing', $data)) {
            $payload['handling_billing_timing'] = $data['handling_billing_timing'];
        }
        if ($data['untagged_pallet'] ?? false) {
            foreach (['untagged_pallet', 'untagged_pallet_type_id', 'untagged_owner'] as $key) {
                $payload[$key] = $data[$key] ?? ($key === 'untagged_owner' ? 'kent' : null);
            }
        }
        $hash = hash('sha256', json_encode([$orderId, $payload], JSON_THROW_ON_ERROR));
        // An already-saved intake that omitted owner used the previous customer default.
        $legacyHash = null;
        if (($data['untagged_pallet'] ?? false) && ! isset($data['untagged_owner'])) {
            $legacyPayload = array_replace($payload, ['untagged_owner' => 'customer']);
            $legacyHash = hash('sha256', json_encode([$orderId, $legacyPayload], JSON_THROW_ON_ERROR));
        }

        return app(StockReservationService::class)->run($customerId, function () use ($orderId, $data, $user, $token, $hash, $legacyHash, $customerId): Cage {
            if ($existing = Cage::where('intake_token', $token)->first()) {
                if ((int) $existing->intake_user_id !== $user->id || (! hash_equals($existing->intake_payload_hash, $hash)
                    && ! ($legacyHash && hash_equals($existing->intake_payload_hash, $legacyHash)))) {
                    throw ValidationException::withMessages(['cage_asset_kode' => 'Penerimaan sudah tersimpan dengan data berbeda. Periksa Data sebelum mengulang.']);
                }

                return $existing;
            }
            if ($orderId) {
                $order = InboundOrder::lockForUpdate()->findOrFail($orderId);
                Gate::forUser($user)->authorize('update', $order);
                if ((int) $order->customer_id !== $customerId) {
                    throw ValidationException::withMessages(['customer_id' => 'Pelanggan berbeda dari penerimaan ini. Mulai penerimaan baru.']);
                }
            } else {
                // Serialize document numbering across customer locks as well.
                Setting::whereKey(Setting::current()->id)->lockForUpdate()->firstOrFail();
                $order = InboundOrder::create([
                    'customer_id' => $customerId, 'tanggal' => today(), 'status' => 'draft',
                    'handling_billing_timing' => $data['handling_billing_timing'] ?? null,
                    'supplier' => $data['supplier'] ?? null, 'container_no' => $data['container_no'] ?? null,
                    'truck_plate' => $data['truck_plate'] ?? null, 'customer_delivery_note_no' => $data['customer_delivery_note_no'] ?? null,
                    'asn_no' => $data['asn_no'] ?? null,
                    'plugin_jam' => $data['plugin_jam'] ?? 0, 'overtime_jam' => $data['overtime_jam'] ?? 0,
                ]);
                ActivityLogger::record('inbound.buat_order', 'inbound_orders', $order->id);
            }
            if (array_key_exists('storage_plans', $data) && ($order->storage_plans ?? []) !== $data['storage_plans']) {
                $before = $order->storage_plans ?? [];
                $order->update(['storage_plans' => $data['storage_plans']]);
                ActivityLogger::record('inbound.storage_plan', 'inbound_orders', $order->id, ['before' => $before, 'after' => $data['storage_plans']]);
            }
            $destination = app(FloorLaneService::class)->lockLocations([(int) $data['planned_location_id']])->get((int) $data['planned_location_id']);
            abort_unless($destination, 404);
            app(FloorLaneService::class)->assertDestination($destination, new Cage(['customer_id' => $customerId, 'product_id' => $data['product_id']]), 'planned_location_id');
            if ($destination->kolom === null || ! $destination->canReceive()) {
                throw ValidationException::withMessages(['planned_location_id' => 'Lokasi tujuan penuh, diblokir, atau belum dipetakan. Pilih tujuan lain.']);
            }
            if (! $destination->allowsCustomer($customerId)) {
                throw ValidationException::withMessages(['planned_location_id' => 'Lokasi ini khusus customer lain. Pilih petak lain.']);
            }
            $cage = app(CreateInboundCage::class)->handle($order, $data);
            $destination->assertCageWeight($cage, 'planned_location_id');
            $cage->update([
                'planned_location_id' => $destination->id, 'planned_location_code' => $destination->kode,
                'intake_token' => $token, 'intake_payload_hash' => $hash, 'intake_user_id' => $user->id,
            ]);
            ActivityLogger::record('inbound.tujuan', 'cages', $cage->id, ['location_code' => $destination->kode]);

            return $cage;
        });
    }
}

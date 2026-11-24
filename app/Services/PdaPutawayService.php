<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Pick;
use App\Models\PutawayEvent;
use App\Models\User;
use App\UserRole;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PdaPutawayService
{
    private function authorize(User $user): void
    {
        abort_unless($user->is_active && $user->role === UserRole::FORKLIFT_DRIVER && $user->canWorkRoom(), 403);
    }

    private function pending(Cage $cage): bool
    {
        return $cage->status === CageStatus::PENDING || ($cage->status === CageStatus::PARTIAL && $cage->return_pending_at);
    }

    public function tasks(User $user, string $device): array
    {
        if ($user->role !== UserRole::FORKLIFT_DRIVER || ! $user->canWorkRoom()) {
            return [];
        }

        return Cage::where(fn ($q) => $q->where('status', CageStatus::PENDING)
            ->orWhere(fn ($q) => $q->where('status', CageStatus::PARTIAL)->whereNotNull('return_pending_at')))
            ->with(['product', 'customer', 'cageAsset', 'inboundOrder', 'plannedLocation', 'location', 'putawayUser'])
            ->orderByRaw('COALESCE(return_pending_at, created_at)')->orderBy('id')->get()
            ->map(fn (Cage $cage) => $this->task($cage, $user, $device))->all();
    }

    public function task(Cage $cage, User $user, string $device): array
    {
        $own = $cage->putaway_claim_token && $cage->putaway_device_id === $device && (int) $cage->putaway_user_id === $user->id;
        $location = $cage->plannedLocation;
        if (! $location && ! $cage->putaway_claim_token) {
            $location = app(LocationSuggestionService::class)->suggest($cage);
        }
        $dependencies = $location?->usesBlockLayout() ? app(FloorLaneService::class)->peers($location)->where('depth', '>', $location->depth)
            ->get()->flatMap(fn ($peer) => $peer->pendingInboundCages()->whereKeyNot($cage->id)->pluck('id'))->unique()->values()->all() : [];

        return [
            'id' => $cage->id, 'code' => $cage->cage_id, 'barcode' => $cage->barcode,
            'receipt_number' => $cage->receipt_number, 'scan_codes' => $cage->scanCodes(),
            'sku' => $cage->product?->kode, 'customer' => $cage->customer?->nama,
            'quantity' => $cage->jumlah_dus_sisa ?? (float) $cage->net_kg,
            'unit' => $cage->jumlah_dus_sisa === null ? 'kg' : 'dus', 'returning' => (bool) $cage->return_pending_at,
            'transit_started_at' => ($cage->return_pending_at ?? $cage->created_at)?->toISOString(),
            'location_id' => $location?->id, 'location' => $location?->kode,
            'source_location' => $cage->location?->kode,
            'claimed' => (bool) $cage->putaway_claim_token, 'own' => (bool) $own,
            'claimed_by_name' => $cage->putaway_claim_token ? ($cage->putawayUser?->name ?? 'Operator tidak tersedia') : null,
            'claim_token' => $own ? $cage->putaway_claim_token : null,
            'dependencies' => $dependencies,
        ];
    }

    public function claim(Cage $context, User $user, string $device): array
    {
        $this->authorize($user);

        return app(StockReservationService::class)->run($context->customer_id, function () use ($context, $user, $device) {
            $candidate = $context->fresh(['product']);
            $locationId = $candidate->planned_location_id;
            if (! $candidate->putaway_claim_token && ($candidate->return_pending_at || ! $locationId)) {
                $locationId = app(LocationSuggestionService::class)->suggest($candidate)?->id;
            }
            // The destination is reserved before the PDA goes offline; overrides use the online screen.
            $locations = app(FloorLaneService::class)->lockLocations([$locationId]);
            $cage = Cage::whereKey($context->id)->lockForUpdate()->firstOrFail();
            if (! $this->pending($cage)) {
                $this->reject(app(FloorLocationService::class)->placementCompletedMessage($cage));
            }
            if ($cage->putaway_claim_token) {
                $this->assertOwner($cage, $user, $device, $cage->putaway_claim_token);
                if (! hash_equals($cage->putaway_snapshot_hash ?? '', $this->fingerprint($cage))) {
                    $this->reject('Data cage berubah. Jangan letakkan barang; periksa bersama Admin.');
                }
            } else {
                $location = $locations->get($locationId);
                if (! $location || $location->kolom === null || ! $location->canReceive($cage->id) || ! $location->allowsCustomer((int) $cage->customer_id) || $location->mixingWarning($cage)) {
                    $this->reject('Tujuan belum tersedia. Pilih atau koreksi lokasi melalui peletakan online.');
                }
                $affected = $location->usesBlockLayout()
                    ? app(FloorLaneService::class)->peers($location)->where('depth', '>=', $location->depth)->pluck('id')->all() : [$location->id];
                if (Pick::whereNull('picked_at')->whereHas('cage', fn ($q) => $q->whereIn('location_id', $affected))->exists()) {
                    $this->reject('Lokasi masih memiliki tugas pengambilan. Selesaikan tugas itu sebelum menyiapkan peletakan offline.');
                }
                if ($location->usesBlockLayout() && app(FloorLaneService::class)->peers($location)->where('depth', '<', $location->depth)
                    ->whereHas('pendingInboundCages', fn ($q) => $q->whereNotNull('putaway_device_id'))->exists()) {
                    $this->reject('Petak depan sedang dikunci untuk peletakan offline. Tunggu sinkronisasi sebelum menyiapkan petak belakang.');
                }
                if ($location->usesBlockLayout() && app(FloorLaneService::class)->peers($location)->where('depth', '>', $location->depth)
                    ->whereHas('pendingInboundCages', fn ($q) => $q->whereNull('putaway_device_id'))->exists()) {
                    $this->reject('Siapkan tugas peletakan petak belakang terlebih dahulu.');
                }
                $location->assertCageWeight($cage, 'location_id');
                app(FloorLaneService::class)->assertDestination($location, $cage, 'location_id');
                $previousLocation = $cage->planned_location_code;
                $cage->fill(['planned_location_id' => $location->id, 'planned_location_code' => $location->kode]);
                $cage->fill([
                    'putaway_user_id' => $user->id, 'putaway_device_id' => $device,
                    'putaway_claim_token' => (string) Str::uuid(), 'putaway_claimed_at' => now(),
                    'putaway_snapshot_hash' => $this->fingerprint($cage),
                ])->save();
                ActivityLogger::record('putaway.pda_claim', 'cages', $cage->id, ['location_code' => $location->kode,
                    'previous_location_code' => $previousLocation, 'returning' => (bool) $cage->return_pending_at]);
            }

            return $this->task($cage->fresh(), $user, $device) + ['server_time' => now()->toISOString()];
        });
    }

    private function assertOwner(Cage $cage, User $user, string $device, string $token): void
    {
        if (! $cage->putaway_claim_token || $cage->putaway_device_id !== $device || (int) $cage->putaway_user_id !== $user->id || $cage->putaway_claim_token !== $token) {
            if ($cage->putaway_claim_token && (int) $cage->putaway_user_id !== $user->id) {
                $this->reject(app(FloorLocationService::class)->placementInProgressMessage($cage));
            }
            $this->reject('Kunci peletakan bukan milik akun dan PDA ini. Antrean tetap disimpan.');
        }
    }

    public function cancel(Cage $context, User $user, string $device, string $token): array
    {
        $this->authorize($user);

        return app(StockReservationService::class)->run($context->customer_id, function () use ($context, $user, $device, $token) {
            app(FloorLaneService::class)->lockLocations([$context->fresh()->planned_location_id]);
            $cage = Cage::whereKey($context->id)->lockForUpdate()->firstOrFail();
            $this->assertOwner($cage, $user, $device, $token);
            if (! $this->pending($cage)) {
                $this->reject('Tugas sudah selesai. Perbarui daftar.');
            }
            $cage->update(['putaway_user_id' => null, 'putaway_device_id' => null, 'putaway_claim_token' => null, 'putaway_claimed_at' => null, 'putaway_snapshot_hash' => null]);
            ActivityLogger::record('putaway.pda_cancel', 'cages', $cage->id, ['physical_not_placed' => true]);

            return ['cage_id' => $cage->id, 'cancelled' => true];
        });
    }

    public function release(Cage $context, User $user, string $reason, string $expectedToken): void
    {
        abort_unless($user->is_active && $user->role === UserRole::SUPERVISOR, 403);
        validator(['reason' => trim($reason), 'claim_token' => $expectedToken], [
            'reason' => 'required|string|min:5|max:1000', 'claim_token' => 'required|uuid',
        ])->validate();

        app(StockReservationService::class)->run($context->customer_id, function () use ($context, $user, $reason, $expectedToken) {
            app(FloorLaneService::class)->lockLocations([$context->fresh()->planned_location_id]);
            $cage = Cage::whereKey($context->id)->lockForUpdate()->firstOrFail();
            if (! $this->pending($cage) || $cage->putaway_claim_token !== $expectedToken) {
                $this->reject('Kunci tugas sudah berubah atau peletakan sudah selesai. Tutup dan buka ulang formulir.');
            }
            $previous = $cage->only(['putaway_user_id', 'putaway_device_id', 'putaway_claimed_at']);
            $cage->update(['putaway_user_id' => null, 'putaway_device_id' => null, 'putaway_claim_token' => null, 'putaway_claimed_at' => null, 'putaway_snapshot_hash' => null]);
            ActivityLogger::record('putaway.release', 'cages', $cage->id, [
                'reason' => trim($reason), 'previous_claim' => $previous, 'physical_verified' => true, 'released_by' => $user->id,
            ]);
        });
    }

    public function synchronize(Cage $context, User $user, array $event): array
    {
        $this->authorize($user);
        $hash = hash('sha256', json_encode([(int) $context->id, $event['device_id'], $event['claim_token'], (int) $event['location_id'], $event['barcode'], $event['location_code'], $event['occurred_at']], JSON_THROW_ON_ERROR));

        return app(StockReservationService::class)->run($context->customer_id, function () use ($context, $user, $event, $hash) {
            // Check the durable receipt before the cage state: this cage can have a later return task.
            if ($existing = PutawayEvent::where('event_id', $event['event_id'])->first()) {
                if ((int) $existing->user_id !== $user->id || ! hash_equals($existing->payload_hash, $hash)) {
                    $this->reject('ID kiriman sudah digunakan untuk data atau operator lain.');
                }

                return $existing->receipt;
            }
            app(FloorLaneService::class)->lockLocations([$context->fresh()->planned_location_id, $event['location_id']]);
            $cage = Cage::whereKey($context->id)->lockForUpdate()->firstOrFail();
            if (! $this->pending($cage)) {
                $this->reject(app(FloorLocationService::class)->placementCompletedMessage($cage));
            }
            $this->assertOwner($cage, $user, $event['device_id'], $event['claim_token']);
            if (! hash_equals($cage->putaway_snapshot_hash ?? '', $this->fingerprint($cage))) {
                $this->reject('Data cage berubah sejak tugas disiapkan. Antrean disimpan; hubungi Admin.');
            }
            $location = $cage->plannedLocation;
            app(CageLookupService::class)->assertReceiptOpen($event['barcode']);
            if (! $location || (int) $event['location_id'] !== $location->id || $event['location_code'] !== $location->kode || ! in_array($event['barcode'], $cage->scanCodes(), true)) {
                $this->reject('Barcode cage atau tujuan peletakan tidak cocok dengan tugas.');
            }
            $at = Carbon::parse($event['occurred_at'])->setTimezone(config('app.timezone'));
            if ($at->lt($cage->putaway_claimed_at) || $at->gt(now()->addSeconds(5))) {
                $this->reject('Waktu peletakan di luar jendela tugas. Antrean disimpan; periksa bersama Admin.');
            }
            $returning = (bool) $cage->return_pending_at;
            $placed = app(FloorLocationService::class)->place($cage->id, $location->id, $user, claimToken: $event['claim_token'], occurredAt: $at);
            $receipt = ['event_id' => $event['event_id'], 'cage_id' => $cage->id, 'location_id' => $location->id,
                'location_code' => $location->kode, 'placed_at' => $placed->placed_at->toISOString(), 'occurred_at' => $at->toISOString(), 'synced_at' => now()->toISOString(), 'returning' => $returning];
            PutawayEvent::create(['event_id' => $event['event_id'], 'cage_id' => $cage->id, 'user_id' => $user->id,
                'device_id' => $event['device_id'], 'payload_hash' => $hash, 'occurred_at' => $at, 'receipt' => $receipt]);
            ActivityLogger::record('putaway.pda_sync', 'cages', $cage->id, $receipt);

            return $receipt;
        });
    }

    public function fingerprint(Cage $cage): string
    {
        return hash('sha256', json_encode([$cage->only(['cage_asset_id', 'customer_id', 'product_id', 'inbound_id', 'status', 'stock_status', 'jumlah_dus_sisa', 'net_kg', 'tare_kg', 'lot_no', 'expiry_date', 'location_id', 'stack_position', 'planned_location_id', 'planned_location_code', 'return_pending_at', 'in_transit_at']), $cage->barcode], JSON_THROW_ON_ERROR));
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['putaway' => $message]);
    }
}

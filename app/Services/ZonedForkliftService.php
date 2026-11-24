<?php

namespace App\Services;

use App\Models\Cage;
use App\Models\ForkliftEvent;
use App\Models\Location;
use App\Models\Pick;
use App\Models\User;
use App\UserRole;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ZonedForkliftService
{
    public function operation(Pick $pick): string
    {
        return $pick->room_prepared_at ? 'dock_exit' : 'room_prepare';
    }

    public function assertZone(Pick $pick, User $user): void
    {
        abort_unless($user->is_active && $user->role === UserRole::FORKLIFT_DRIVER
            && $user->forklift_zone === ($pick->room_prepared_at ? 'dock' : 'room'), 403);
    }

    public function task(Pick $pick, User $user, string $device): array
    {
        $room = ! $pick->room_prepared_at;
        $cage = $pick->cage;
        $own = $pick->pda_device_id === $device && (int) $pick->pda_user_id === $user->id;
        $partial = $pick->admin_weighed_at !== null;
        $full = $pick->isWeightOnly() ? abs((float) $pick->net_kg_rencana - (float) $cage->net_kg) < .005 : $pick->dus_rencana === $cage->jumlah_dus_sisa;
        $block = $pick->issues()->whereNull('resolved_at')->exists() ? 'Kendala menunggu penanganan Admin.' : null;
        if (! $block && ($cage->product?->is_temporary || $cage->stock_status !== 'Normal' || app(StockEligibilityService::class)->isExpired($cage))) {
            $block = 'SKU, kondisi stok, atau expiry perlu diperiksa Admin.';
        }
        $relocations = [];
        if ($room) {
            if (Pick::where('cage_id', $cage->id)->whereKeyNot($pick->id)->whereNull('gateout_at')->whereNotNull('pda_device_id')->exists()) {
                $block ??= 'Cage sedang dikunci tugas lain. Selesaikan dengan operator pemegang tugas.';
            }
            $block ??= app(StockEligibilityService::class)->pickBlockReason($cage, (bool) $pick->fifo_buried_required);
            if ($source = $cage->location) {
                $above = $source->occupyingCages()->where('stack_position', '>', $cage->stack_position)
                    ->with(['cageAsset', 'product'])->orderByDesc('stack_position')->get();
                $usedLocations = collect([$source]);
                foreach ($above as $item) {
                    $destination = $this->relocationDestination($item, $source, $usedLocations);
                    if ($destination) {
                        $usedLocations->push($destination);
                    }
                    $relocations[] = ['code' => $item->cage_id, 'to' => $destination?->kode];
                }
                if (in_array(null, array_column($relocations, 'to'), true)) {
                    $block = trim($block." Belum ada petak kosong yang sesuai di Kamar {$source->chamber}.");
                }
            }
        } elseif (! $partial && ! $full) {
            $block ??= 'Menunggu timbang sisa oleh Admin di bawah.';
        }
        $quantity = $partial ? $pick->actualQuantity() : $pick->plannedQuantity();

        return [
            'id' => $pick->id, 'code' => $cage->cage_id, 'barcode' => $cage->barcode,
            'receipt_number' => $cage->receipt_number,
            'scan_codes' => $partial ? [$pick->outboundOrder->no] : $cage->scanCodes(),
            'scan_code' => $partial ? $pick->outboundOrder->no : $cage->barcode,
            'order_no' => $pick->outboundOrder->no, 'destination' => $pick->outboundOrder->tujuan,
            'sku' => $cage->product?->kode, 'customer' => $cage->customer?->nama, 'location' => $room ? $cage->location?->kode : $pick->source_location_code,
            'level' => $room ? $cage->stack_position : $pick->source_level,
            'finalization' => $room ? 'room_prepare' : 'dock_exit', 'zoned' => true, 'weighed' => $partial,
            'planned' => $quantity, 'unit' => $pick->quantityUnit(), 'estimated_kg' => $pick->net_kg_rencana,
            'remaining' => $room ? ($pick->isWeightOnly() ? (float) $cage->net_kg : $cage->jumlah_dus_sisa) : $quantity,
            'net' => (float) $cage->net_kg, 'tare' => (float) $cage->tare_kg,
            'block_reason' => $block, 'issue_pending' => $pick->issues()->whereNull('resolved_at')->exists(),
            'claimed' => $pick->pda_device_id !== null, 'own' => $own,
            'claimed_by_name' => $pick->pdaUser?->name, 'claim_token' => $own ? $pick->pda_claim_token : null,
            'relocations' => $relocations,
        ];
    }

    /** @param Collection<int, Location> $usedLocations */
    private function relocationDestination(Cage $blocker, Location $source, Collection $usedLocations): ?Location
    {
        $query = Location::forReceiving()->where('chamber', $source->chamber)
            ->where('status', '!=', 'blocked')->whereNotNull('baris')->whereNotNull('kolom')
            ->doesntHave('occupyingCages')->doesntHave('pendingInboundCages')
            ->compatibleWith($blocker)->accessibleFromAisle()->hasRoom();
        $lanes = app(FloorLaneService::class);
        $lanes->offlineFrontClearQuery($query, $blocker);
        $lanes->pendingBackClearQuery($query, $blocker);
        $lanes->rearFirstQuery($query, $blocker);

        // Keep the source lane open and avoid suggesting dependent spots in the same lane.
        return $query->naturalOrder()->get()->reject(fn (Location $candidate) => $usedLocations->contains(
            fn (Location $used) => $candidate->is($used) || ($candidate->usesBlockLayout() && $used->usesBlockLayout()
                && $candidate->block === $used->block && $candidate->lane === $used->lane)
        ))->sortBy(fn (Location $candidate) => $this->relocationProximity($source, $candidate))->first();
    }

    /** Prefer comparable addresses, then rank by the registered aisle or grid. */
    private function relocationProximity(Location $source, Location $candidate): array
    {
        if ($source->usesBlockLayout() && $candidate->usesBlockLayout()) {
            return [0, abs(ord($source->block) - ord($candidate->block)), abs($source->lane - $candidate->lane) + abs($source->depth - $candidate->depth)];
        }
        if (ctype_digit((string) $source->baris) && ctype_digit((string) $candidate->baris)) {
            return [0, 0, abs((int) $source->baris - (int) $candidate->baris) + abs($source->kolom - $candidate->kolom)];
        }

        return [1, 0, 0];
    }

    public function claim(Pick $context, User $user, string $device, bool $forReport = false): array
    {
        return app(StockReservationService::class)->run($context->cage->customer_id, function () use ($context, $user, $device, $forReport) {
            $pick = Pick::with(['cage.product', 'cage.cageAsset', 'cage.location', 'outboundOrder', 'pdaUser'])->lockForUpdate()->findOrFail($context->id);
            $this->assertZone($pick, $user);
            if ($pick->gateout_at || $pick->outboundOrder->status !== 'proses') {
                $this->reject('Tugas sudah selesai. Perbarui daftar.');
            }
            if ($pick->pda_device_id && ($pick->pda_device_id !== $device || (int) $pick->pda_user_id !== $user->id)) {
                $this->reject('Tugas dipegang '.($pick->pdaUser?->name ?? 'operator lain').'.');
            }
            $task = $this->task($pick, $user, $device);
            if ((! $forReport && $task['block_reason']) || $task['issue_pending']) {
                $this->reject($task['block_reason'] ?? 'Kendala belum diselesaikan.');
            }
            if (! $pick->pda_device_id) {
                $pick->update(['pda_device_id' => $device, 'pda_user_id' => $user->id, 'pda_claim_token' => (string) Str::uuid(),
                    'pda_claimed_at' => now()->startOfSecond(), 'pda_snapshot_hash' => $this->fingerprint($pick)]);
                ActivityLogger::record('outbound.pda_claim', 'picks', $pick->id);
            }

            return $this->task($pick, $user, $device);
        });
    }

    public function synchronize(Pick $context, User $user, array $event): array
    {
        return app(StockReservationService::class)->run($context->cage->customer_id, function () use ($context, $user, $event) {
            $pick = Pick::with(['cage.product', 'cage.cageAsset', 'cage.location', 'outboundOrder'])->lockForUpdate()->findOrFail($context->id);
            $hash = hash('sha256', json_encode([$pick->id, $event['operation'] ?? null, $event['barcode'] ?? null, $event['event_id'], $event['device_id'], $event['claim_token'], $event['occurred_at'], (string) $event['quantity'], $event['unit'] ?? 'dus', $event['gross_remaining'] ?? null]));
            if ($saved = ForkliftEvent::where('event_id', $event['event_id'])->first()) {
                if ($saved->user_id !== $user->id || ! hash_equals($saved->payload_hash, $hash)) {
                    $this->reject('ID kiriman sudah dipakai dengan data atau operator berbeda.');
                }

                return $saved->receipt;
            }
            $this->assertZone($pick, $user);
            $operation = $this->operation($pick);
            if (($event['operation'] ?? null) !== $operation || $pick->gateout_at || $pick->outboundOrder->status !== 'proses') {
                $this->reject('Tahap tugas berubah. Perbarui daftar.');
            }
            if ($pick->pda_device_id !== $event['device_id'] || (int) $pick->pda_user_id !== $user->id || $pick->pda_claim_token !== $event['claim_token']) {
                $this->reject('Kunci tugas tidak berlaku untuk operator dan PDA ini.');
            }
            $at = Carbon::parse($event['occurred_at'])->setTimezone(config('app.timezone'))->startOfSecond();
            if ($at->lt($pick->pda_claimed_at) || $at->gt(now()->addSeconds(5))) {
                $this->reject('Waktu kiriman di luar rentang server.');
            }
            app(FloorLaneService::class)->lockLocations([$pick->cage->location_id]);
            $task = $this->task($pick, $user, $event['device_id']);
            if ($task['block_reason'] || $pick->pda_snapshot_hash !== $this->fingerprint($pick)) {
                $this->reject($task['block_reason'] ?? 'Data tugas berubah. Hubungi Supervisor; antrean tetap tersimpan.');
            }
            app(CageLookupService::class)->assertReceiptOpen(trim($event['barcode'] ?? ''));
            if (! in_array(trim($event['barcode'] ?? ''), $task['scan_codes'], true) || abs((float) $event['quantity'] - $task['planned']) > .000001
                || ($event['unit'] ?? 'dus') !== $task['unit'] || filled($event['gross_remaining'] ?? null)) {
                $this->reject('Barcode, jumlah, atau satuan tidak sesuai tugas. Timbang sebagian hanya melalui Admin.');
            }
            $at = $at->min(now()->startOfSecond());
            if ($operation === 'room_prepare') {
                $cage = Cage::lockForUpdate()->findOrFail($pick->cage_id);
                if (! $cage->location_id || $cage->in_transit_at) {
                    $this->reject('Cage sudah dipindahkan. Perbarui daftar.');
                }
                $pick->update(['room_prepared_at' => $at, 'room_prepared_by' => $user->id,
                    'source_location_code' => $cage->location->kode, 'source_level' => $cage->stack_position]);
                $cage->update(['in_transit_at' => $at, 'planned_location_id' => $cage->location_id,
                    'planned_location_code' => $cage->location->kode, 'location_id' => null, 'stack_position' => null]);
                $pick->update(['pda_device_id' => null, 'pda_user_id' => null, 'pda_claim_token' => null, 'pda_claimed_at' => null, 'pda_snapshot_hash' => null]);
                ActivityLogger::record('outbound.siap_dock', 'picks', $pick->id);
            } elseif ($pick->admin_weighed_at) {
                app(GateOutService::class)->recordWeighedDockExit($pick, $user, $at);
            } else {
                app(LoadingDockService::class)->execute($pick, $event['barcode'], $pick->isWeightOnly() ? null : $pick->dus_rencana, null,
                    $pick->isWeightOnly() ? (float) $pick->net_kg_rencana : null, $user, $at,
                    ['device_id' => $event['device_id'], 'claim_token' => $event['claim_token'], 'occurred_at' => $at, 'allow_transit' => true]);
            }
            $pick->refresh();
            $receipt = ['event_id' => $event['event_id'], 'pick_id' => $pick->id, 'quantity' => $task['planned'], 'unit' => $task['unit'],
                'finalization' => $operation, 'picked_at' => $pick->picked_at?->toISOString(), 'gateout_at' => $pick->gateout_at?->toISOString(),
                'room_prepared_at' => $pick->room_prepared_at?->toISOString(), 'recorded_at' => now()->toISOString(), 'net_out' => (float) $pick->net_kg_keluar];
            $saved = ForkliftEvent::create(['event_id' => $event['event_id'], 'pick_id' => $pick->id, 'user_id' => $user->id,
                'device_id' => $event['device_id'], 'operation' => $operation, 'payload_hash' => $hash, 'receipt' => $receipt]);

            return $saved->receipt;
        });
    }

    private function fingerprint(Pick $pick): string
    {
        return hash('sha256', json_encode([$this->operation($pick), $pick->plannedQuantity(), $pick->cage_id,
            $pick->admin_weighed_at ? [$pick->dus_aktual, $pick->net_kg_keluar, $pick->admin_weighed_at->toISOString()]
                : [$pick->cage->net_kg, $pick->cage->jumlah_dus_sisa, $pick->cage->location_id, $pick->cage->stack_position, $pick->cage->stock_status, $pick->cage->expiry_date?->toDateString()]]));
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['task' => $message]);
    }
}

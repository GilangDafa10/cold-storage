<?php

namespace App\Services;

use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\PickIssue;
use App\Models\Setting;
use App\Models\User;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PdaPickService
{
    private const LEGACY_ROOM_BLOCK = 'Order lama sudah memiliki tugas yang diproses atau dikunci. Hubungi Supervisor untuk memeriksa hasil dan antrean lama sebelum melanjutkan.';

    public function snapshot(User $user, string $device): array
    {
        return [
            'user_id' => $user->id,
            'user_username' => $user->username,
            'user_name' => $user->name,
            'forklift_zone' => $user->forklift_zone,
            'can_switch' => $user->role === UserRole::FORKLIFT_DRIVER,
            'supervisor' => $user->role === UserRole::SUPERVISOR,
            'server_time' => now()->toIso8601String(),
            'timezone' => config('app.timezone'),
            'offline_window_minutes' => max((int) config('session.standard_lifetime', 120), (int) config('session.pda_lifetime', 960)),
            'can_putaway' => $user->role === UserRole::FORKLIFT_DRIVER && $user->canWorkRoom(),
            'putaway_tasks' => app(PdaPutawayService::class)->tasks($user, $device),
            'transit_warning_minutes' => Setting::transitWarningMinutes(),
            'tasks' => Pick::whereNull('gateout_at')->whereHas('outboundOrder', fn ($q) => $q->where('status', 'proses'))
                ->with(['cage.product', 'cage.customer', 'cage.location', 'cage.cageAsset', 'latestIssue', 'pdaUser',
                    'outboundOrder' => fn ($query) => $query->when($this->isRoomOperator($user), fn ($order) => $order
                        ->withExists(['picks as has_legacy_pda_work' => $this->legacyPdaWork(...)])),
                ])->orderBy('id')->get()
                ->filter(fn (Pick $pick) => ! $pick->outboundOrder->zoned_workflow ? ! $pick->picked_at
                    : $user->role->canAccessBackOffice() || $user->forklift_zone === ($pick->room_prepared_at ? 'dock' : 'room'))
                ->values()->map(fn (Pick $pick) => $this->task($pick, $user, $device))->all(),
            'locations' => Location::with(['occupyingCages.cageAsset', 'occupyingCages.product'])->naturalOrder()->get()
                ->map(fn (Location $location) => [
                    'code' => $location->kode, 'room' => $location->chamber, 'row' => $location->baris,
                    'column' => $location->kolom, 'capacity' => $location->kapasitas, 'blocked' => $location->status === 'blocked',
                    'block' => $location->block, 'lane' => $location->lane, 'depth' => $location->depth,
                    'rack_code' => $location->rack_code, 'rack_column' => $location->rack_column, 'rack_level' => $location->rack_level,
                    'legacy_code' => $location->legacy_kode,
                    'cages' => $location->occupyingCages->sortByDesc('stack_position')->map(fn ($cage) => [
                        'code' => $cage->cage_id, 'level' => $cage->stack_position, 'sku' => $cage->product?->kode,
                    ])->values()->all(),
                ])->all(),
        ];
    }

    public function task(Pick $pick, User $user, string $device): array
    {
        if ($pick->outboundOrder->zoned_workflow) {
            return app(ZonedForkliftService::class)->task($pick, $user, $device);
        }
        if ($this->isRoomOperator($user) && ! $pick->picked_at) {
            $task = app(ZonedForkliftService::class)->task($pick, $user, $device);
            $hasLegacyWork = $pick->outboundOrder->getAttribute('has_legacy_pda_work')
                ?? $this->hasLegacyPdaWork($pick->outboundOrder);
            if ($hasLegacyWork) {
                $task['block_reason'] = self::LEGACY_ROOM_BLOCK;
            }

            return $task;
        }
        $own = $pick->pda_device_id === $device && (int) $pick->pda_user_id === $user->id;
        $issuePending = $pick->relationLoaded('latestIssue')
            ? ($pick->latestIssue && $pick->latestIssue->resolved_at === null)
            : $pick->issues()->whereNull('resolved_at')->exists();

        return [
            'id' => $pick->id, 'code' => $pick->cage->cage_id, 'barcode' => $pick->cage->barcode,
            'receipt_number' => $pick->cage->receipt_number, 'scan_codes' => $pick->cage->scanCodes(),
            'order_no' => $pick->outboundOrder->no, 'destination' => $pick->outboundOrder->tujuan,
            'sku' => $pick->cage->product?->kode, 'customer' => $pick->cage->customer?->nama, 'location' => $pick->cage->location?->kode,
            'level' => $pick->cage->stack_position, 'finalization' => $pick->outboundOrder->dock_finalization ? 'dock_exit' : 'pick_only', 'planned' => $pick->plannedQuantity(), 'unit' => $pick->quantityUnit(),
            'estimated_kg' => ! $pick->isWeightOnly() && $pick->net_kg_rencana !== null ? (float) $pick->net_kg_rencana : null,
            'remaining' => $pick->isWeightOnly() ? (float) $pick->cage->net_kg : (int) $pick->cage->jumlah_dus_sisa, 'net' => (float) $pick->cage->net_kg,
            'tare' => (float) $pick->cage->tare_kg, 'expiry' => $pick->cage->expiry_date?->toDateString(),
            'block_reason' => $issuePending ? 'Kendala menunggu penanganan Admin.' : app(StockEligibilityService::class)->pickBlockReason($pick->cage, (bool) $pick->fifo_buried_required),
            'issue_pending' => (bool) $issuePending,
            'claimed' => $pick->pda_device_id !== null, 'own' => $own,
            'claimed_by_name' => $pick->pda_device_id !== null ? ($pick->pdaUser?->name ?? 'Operator tidak tersedia') : null,
            'claim_token' => $own ? $pick->pda_claim_token : null,
        ];
    }

    private function isRoomOperator(User $user): bool
    {
        return $user->role === UserRole::FORKLIFT_DRIVER && $user->forklift_zone === 'room';
    }

    private function legacyPdaWork(Builder $query): void
    {
        $query->whereNull('gateout_at')->where(fn (Builder $work) => $work->whereNotNull('pda_device_id')->orWhereNotNull('pda_event_id')
            ->orWhereNotNull('picked_at')->orWhereNotNull('room_prepared_at')->orWhereNotNull('admin_weighed_at'));
    }

    private function hasLegacyPdaWork(OutboundOrder $order): bool
    {
        return $order->picks()->where($this->legacyPdaWork(...))->exists();
    }

    private function locked(Pick $pick, \Closure $work): mixed
    {
        $customer = $pick->cage()->value('customer_id');

        return app(StockReservationService::class)->run($customer, function () use ($pick, $work) {
            return $work(Pick::with(['cage.product', 'cage.location', 'cage.cageAsset', 'outboundOrder'])->lockForUpdate()->findOrFail($pick->id));
        });
    }

    public function claim(Pick $pick, User $user, string $device, bool $forReport = false): array
    {
        if ($pick->outboundOrder->zoned_workflow) {
            return app(ZonedForkliftService::class)->claim($pick, $user, $device, $forReport);
        }

        return $this->locked($pick, function (Pick $fresh) use ($user, $device, $forReport) {
            $order = $fresh->outboundOrder;
            if ($order->zoned_workflow) {
                return app(ZonedForkliftService::class)->claim($fresh, $user, $device, $forReport);
            }
            if ($fresh->picked_at || $fresh->outboundOrder->status !== 'proses') {
                $this->reject('Tugas sudah selesai atau order tidak sedang diproses.');
            }
            if ($this->isRoomOperator($user)) {
                if ($this->hasLegacyPdaWork($order)) {
                    $this->reject(self::LEGACY_ROOM_BLOCK);
                }
                // The customer lock serializes the workflow switch with other claims and stock updates.
                $order->update(['zoned_workflow' => true, 'dock_finalization' => true]);

                return app(ZonedForkliftService::class)->claim($fresh, $user, $device, $forReport);
            }
            if ($fresh->pda_device_id && ($fresh->pda_device_id !== $device || (int) $fresh->pda_user_id !== $user->id)) {
                $this->reject('Tugas sedang dipegang '.($fresh->pdaUser?->name ?? 'operator tidak tersedia').'.');
            }
            if ($fresh->issues()->whereNull('resolved_at')->exists()) {
                $this->reject('Kendala menunggu penanganan Admin.');
            }
            if (! $forReport && ($reason = app(StockEligibilityService::class)->pickBlockReason($fresh->cage, (bool) $fresh->fifo_buried_required))) {
                $this->reject($reason);
            }
            if (! $fresh->pda_device_id) {
                $fresh->update([
                    'pda_device_id' => $device, 'pda_user_id' => $user->id, 'pda_claim_token' => (string) Str::uuid(),
                    'pda_claimed_at' => now(), 'pda_snapshot_hash' => $this->fingerprint($fresh),
                ]);
                ActivityLogger::record('outbound.pda_claim', 'picks', $fresh->id);
            }

            return $this->task($fresh, $user, $device);
        });
    }

    public function report(Pick $pick, User $user, array $event): array
    {
        $event['pick_id'] = $pick->id;

        return $this->locked($pick, function (Pick $fresh) use ($user, $event) {
            $reason = trim($event['reason']);
            $hash = hash('sha256', json_encode([$fresh->id, $event['device_id'], $event['claim_token'], $reason, $event['occurred_at']], JSON_THROW_ON_ERROR));
            if ($receipt = $this->reportedReceipt($user, $event)) {
                return $receipt;
            }
            if ($fresh->outboundOrder->zoned_workflow) {
                app(ZonedForkliftService::class)->assertZone($fresh, $user);
            }
            if (($fresh->picked_at && ! $fresh->admin_weighed_at) || $fresh->pda_device_id !== $event['device_id'] || (int) $fresh->pda_user_id !== $user->id || $fresh->pda_claim_token !== $event['claim_token']) {
                $this->reject('Kunci tugas tidak berlaku untuk laporan ini. Antrean tetap disimpan.');
            }
            $at = Carbon::parse($event['occurred_at'])->setTimezone(config('app.timezone'));
            if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000 || $at->lt($fresh->pda_claimed_at) || $at->gt(now()->addSeconds(5))) {
                $this->reject('Alasan atau waktu laporan tidak valid.');
            }
            $issue = $fresh->issues()->create([
                'event_id' => $event['event_id'], 'payload_hash' => $hash, 'cage_id' => $fresh->cage_id,
                'user_id' => $user->id, 'device_id' => $event['device_id'], 'reason' => $reason, 'occurred_at' => $at,
                'cage_code' => $fresh->cage->cage_id, 'order_no' => $fresh->outboundOrder->no,
            ]);
            $fresh->update(['pda_device_id' => null, 'pda_user_id' => null, 'pda_claim_token' => null, 'pda_claimed_at' => null, 'pda_snapshot_hash' => null]);
            ActivityLogger::record('outbound.pda_issue', 'pick_issues', $issue->id);

            return ['event_id' => $issue->event_id, 'pick_id' => $fresh->id, 'reported' => true];
        });
    }

    public function reportedReceipt(User $user, array $event): ?array
    {
        $existing = PickIssue::where('event_id', $event['event_id'])->first();
        if (! $existing) {
            return null;
        }
        $hash = hash('sha256', json_encode([(int) $event['pick_id'], $event['device_id'], $event['claim_token'], trim($event['reason']), $event['occurred_at']], JSON_THROW_ON_ERROR));
        if ((int) $existing->user_id !== $user->id || ! hash_equals($existing->payload_hash, $hash)) {
            $this->reject('ID laporan sudah digunakan untuk data atau operator lain.');
        }

        return ['event_id' => $existing->event_id, 'pick_id' => (int) $event['pick_id'], 'reported' => true];
    }

    public function resolveIssue(Pick $pick, User $user, string $resolution): void
    {
        abort_unless($user->role->canAccessBackOffice(), 403);
        $resolution = trim($resolution);
        if (mb_strlen($resolution) < 5 || mb_strlen($resolution) > 1000) {
            $this->reject('Catatan penanganan wajib diisi minimal 5 karakter.');
        }
        $this->locked($pick, function (Pick $fresh) use ($user, $resolution) {
            if (($fresh->picked_at && ! ($fresh->outboundOrder->zoned_workflow && $fresh->admin_weighed_at && ! $fresh->gateout_at)) || $fresh->pda_device_id) {
                $this->reject('Tugas sudah diproses atau masih dikunci ke PDA.');
            }
            foreach ($fresh->issues()->whereNull('resolved_at')->get() as $issue) {
                $issue->update(['resolved_at' => now(), 'resolved_by' => $user->id, 'resolution' => $resolution]);
                ActivityLogger::record('outbound.pda_issue_resolved', 'pick_issues', $issue->id);
            }
        });
    }

    public function release(Pick $pick, User $user, string $reason, ?string $expectedClaim = null): void
    {
        abort_unless($user->is_active && $user->role === UserRole::SUPERVISOR, 403);
        validator(['reason' => $reason], ['reason' => 'required|string|min:5|max:1000'])->validate();
        $this->locked($pick, function (Pick $fresh) use ($reason, $expectedClaim) {
            if ($fresh->gateout_at) {
                $this->reject('Tugas sudah keluar. Muat ulang daftar tugas.');
            }
            if ($expectedClaim !== null && ($fresh->pda_claim_token ?? '') !== $expectedClaim) {
                $this->reject('Kunci tugas sudah berubah. Tutup dialog dan muat ulang sebelum melepas kunci.');
            }
            $ownership = ['device_id' => $fresh->pda_device_id, 'user_id' => $fresh->pda_user_id, 'reason' => $reason];
            // Keep the accepted event's owner/hash so a lost receipt can be retried safely.
            $fresh->update(['pda_device_id' => null, 'pda_user_id' => $fresh->pda_event_id ? $fresh->pda_user_id : null, 'pda_claim_token' => null, 'pda_claimed_at' => null, 'pda_snapshot_hash' => null, 'pda_release_reason' => $reason]);
            ActivityLogger::record('outbound.pda_release', 'picks', $fresh->id, $ownership);
        });
    }

    public function synchronize(Pick $pick, User $user, array $event): array
    {
        if ($pick->outboundOrder->zoned_workflow && ! $pick->pda_event_id) {
            return app(ZonedForkliftService::class)->synchronize($pick, $user, $event);
        }

        return $this->locked($pick, function (Pick $fresh) use ($user, $event) {
            // Completed picks may still need their original PDA receipt after the order switches.
            $zoned = $fresh->outboundOrder->zoned_workflow;
            $legacyReplay = $zoned && $fresh->gateout_at && ! $fresh->room_prepared_at && $fresh->pda_event_id === $event['event_id'];
            if ($zoned && ! $legacyReplay) {
                return app(ZonedForkliftService::class)->synchronize($fresh, $user, $event);
            }
            $quantity = $event['quantity'] ?? null;
            if (! is_numeric($quantity) || ! is_finite((float) $quantity) || (float) $quantity <= 0
                || ($event['unit'] ?? ($fresh->isWeightOnly() ? null : 'dus')) !== $fresh->quantityUnit()
                || ($fresh->isWeightOnly() ? abs((float) $quantity - round((float) $quantity, 2)) > 0.000001
                    : (float) $quantity !== (float) (int) $quantity)) {
                $this->reject('Jumlah atau satuan kiriman tidak sesuai dengan tugas.');
            }
            $dock = $legacyReplay ? isset($event['operation']) : (bool) $fresh->outboundOrder->dock_finalization;
            if (! $dock && isset($event['operation'])) {
                $this->reject('Tugas lama menggunakan alur pengambilan sebelumnya. Perbarui daftar tugas.');
            }
            if ($dock && (($event['operation'] ?? null) !== 'dock_exit' || ! filled($event['barcode'] ?? null))) {
                $this->reject('Tugas ini harus difinalisasi dengan scan cage di loading dock. Perbarui tugas PDA.');
            }
            $hash = hash('sha256', json_encode([
                ...($dock ? [$event['operation'], $event['barcode']] : []),
                $event['event_id'], $event['device_id'], $event['claim_token'], $event['occurred_at'],
                ($fresh->isWeightOnly() ? [$event['unit'] ?? null, (float) $event['quantity']] : (int) $event['quantity']), isset($event['gross_remaining']) ? (float) $event['gross_remaining'] : null,
            ], JSON_THROW_ON_ERROR));
            if ($fresh->pda_event_id === $event['event_id']) {
                if ((int) $fresh->pda_user_id !== $user->id || ! hash_equals($fresh->pda_payload_hash, $hash)) {
                    $this->reject('ID kiriman sudah digunakan dengan isi atau pengguna yang berbeda.');
                }

                return $this->receipt($fresh, $dock);
            }
            if ($fresh->picked_at) {
                $this->reject('Tugas sudah dikonfirmasi. Kiriman ini perlu ditinjau Supervisor.');
            }
            if ($fresh->pda_device_id !== $event['device_id'] || (int) $fresh->pda_user_id !== $user->id || $fresh->pda_claim_token !== $event['claim_token']) {
                $this->reject('Kunci tugas tidak berlaku untuk PDA ini. Hubungi Supervisor; antrean tetap disimpan.');
            }
            if ($fresh->outboundOrder->status !== 'proses' || $fresh->pda_snapshot_hash !== $this->fingerprint($fresh)) {
                $this->reject('Data cage atau pick list berubah sejak disiapkan. Hubungi Supervisor; antrean tetap disimpan.');
            }
            $at = Carbon::parse($event['occurred_at'])->setTimezone(config('app.timezone'));
            if ($at->lt($fresh->pda_claimed_at) || $at->gt(now()->addSeconds(5))) {
                $this->reject('Waktu pengambilan di luar rentang waktu server. Hubungi Supervisor.');
            }
            if ($dock) {
                if ($at->isFuture()) {
                    $at = now();
                }
                $at = $at->copy()->startOfSecond();
            }
            $context = ['device_id' => $event['device_id'], 'claim_token' => $event['claim_token'], 'occurred_at' => $at];
            if ($dock) {
                $result = app(LoadingDockService::class)->execute($fresh, $event['barcode'], $fresh->isWeightOnly() ? null : (int) $event['quantity'], isset($event['gross_remaining']) ? (float) $event['gross_remaining'] : null, $fresh->isWeightOnly() ? (float) $event['quantity'] : null, $user, $at, $context);
            } elseif ($fresh->isWeightOnly()) {
                if (($event['unit'] ?? null) !== 'kg' || filled($event['gross_remaining'] ?? null)) {
                    $this->reject('Tugas tanpa dus harus dikirim dalam kg aktual keluar.');
                }
                $result = app(PartialPickService::class)->executeWeight($fresh, (float) $event['quantity'], $user, $context);
            } else {
                if ((float) $event['quantity'] !== (float) (int) $event['quantity'] || ($event['unit'] ?? 'dus') !== 'dus') {
                    $this->reject('Jumlah dus harus berupa bilangan bulat.');
                }
                $result = app(PartialPickService::class)->execute($fresh, (int) $event['quantity'], isset($event['gross_remaining']) ? (float) $event['gross_remaining'] : null, $user, $context);
            }
            $result->update(['pda_event_id' => $event['event_id'], 'pda_payload_hash' => $hash, 'pda_recorded_at' => now()]);

            return $this->receipt($result, $dock);
        });
    }

    private function fingerprint(Pick $pick): string
    {
        $cage = $pick->cage;

        return hash('sha256', json_encode([...($pick->outboundOrder->dock_finalization ? ['dock_exit'] : []), $pick->cage_id, ($pick->isWeightOnly() ? ['kg', (string) $pick->net_kg_rencana] : ($pick->net_kg_rencana !== null ? ['dus', $pick->dus_rencana, (string) $pick->net_kg_rencana] : $pick->dus_rencana)), $cage->jumlah_dus_sisa, (string) $cage->net_kg,
            (string) $cage->tare_kg, $cage->location_id, $cage->stack_position, $cage->status->value, $cage->stock_status, $cage->expiry_date?->toDateString()], JSON_THROW_ON_ERROR));
    }

    private function receipt(Pick $pick, bool $dock): array
    {
        return ['event_id' => $pick->pda_event_id, 'pick_id' => $pick->id, 'quantity' => $pick->actualQuantity(), 'unit' => $pick->quantityUnit(),
            'net_out' => (float) $pick->net_kg_keluar, 'picked_at' => $pick->picked_at->toIso8601String(), 'recorded_at' => $pick->pda_recorded_at?->toIso8601String(), 'gateout_at' => $pick->gateout_at?->toIso8601String(), 'finalization' => $dock ? 'dock_exit' : 'pick_only'];
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['task' => $message]);
    }
}

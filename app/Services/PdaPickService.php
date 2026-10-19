<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Pick;
use App\Models\User;
use App\UserRole;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PdaPickService
{
    public function snapshot(User $user, string $device): array
    {
        return [
            'user_id' => $user->id,
            'supervisor' => $user->role === UserRole::SUPERVISOR,
            'server_time' => now()->toIso8601String(),
            'timezone' => config('app.timezone'),
            'tasks' => Pick::whereNull('picked_at')->whereHas('outboundOrder', fn ($q) => $q->where('status', 'proses'))
                ->with(['cage.product', 'cage.location', 'cage.cageAsset'])->orderBy('id')->get()
                ->map(fn (Pick $pick) => $this->task($pick, $user, $device))->all(),
            'locations' => Location::with(['occupyingCages.cageAsset', 'occupyingCages.product'])->naturalOrder()->get()
                ->map(fn (Location $location) => [
                    'code' => $location->kode, 'room' => $location->chamber, 'row' => $location->baris,
                    'column' => $location->kolom, 'capacity' => $location->kapasitas, 'blocked' => $location->status === 'blocked',
                    'cages' => $location->occupyingCages->sortByDesc('stack_position')->map(fn ($cage) => [
                        'code' => $cage->cage_id, 'level' => $cage->stack_position, 'sku' => $cage->product?->kode,
                    ])->values()->all(),
                ])->all(),
        ];
    }

    public function task(Pick $pick, User $user, string $device): array
    {
        $own = $pick->pda_device_id === $device && (int) $pick->pda_user_id === $user->id;

        return [
            'id' => $pick->id, 'code' => $pick->cage->cage_id, 'barcode' => $pick->cage->barcode,
            'sku' => $pick->cage->product?->kode, 'location' => $pick->cage->location?->kode,
            'level' => $pick->cage->stack_position, 'planned' => (int) $pick->dus_rencana,
            'remaining' => (int) $pick->cage->jumlah_dus_sisa, 'net' => (float) $pick->cage->net_kg,
            'tare' => (float) $pick->cage->tare_kg, 'expiry' => $pick->cage->expiry_date?->toDateString(),
            'block_reason' => app(StockEligibilityService::class)->pickBlockReason($pick->cage),
            'claimed' => $pick->pda_device_id !== null, 'own' => $own,
            'claim_token' => $own ? $pick->pda_claim_token : null,
        ];
    }

    private function locked(Pick $pick, \Closure $work): mixed
    {
        $customer = $pick->cage()->value('customer_id');

        return app(StockReservationService::class)->run($customer, function () use ($pick, $work) {
            return $work(Pick::with(['cage.product', 'cage.location', 'cage.cageAsset', 'outboundOrder'])->lockForUpdate()->findOrFail($pick->id));
        });
    }

    public function claim(Pick $pick, User $user, string $device): array
    {
        return $this->locked($pick, function (Pick $fresh) use ($user, $device) {
            if ($fresh->picked_at || $fresh->outboundOrder->status !== 'proses') {
                $this->reject('Tugas sudah selesai atau order tidak sedang diproses.');
            }
            if ($fresh->pda_device_id && ($fresh->pda_device_id !== $device || (int) $fresh->pda_user_id !== $user->id)) {
                $this->reject('Tugas sudah dikunci ke PDA lain.');
            }
            if ($reason = app(StockEligibilityService::class)->pickBlockReason($fresh->cage)) {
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

    public function release(Pick $pick, User $user, string $reason): void
    {
        abort_unless($user->role === UserRole::SUPERVISOR, 403);
        $this->locked($pick, function (Pick $fresh) use ($reason) {
            if ($fresh->picked_at) {
                $this->reject('Pengambilan sudah selesai dan tidak dapat dilepaskan.');
            }
            $fresh->update(['pda_device_id' => null, 'pda_user_id' => null, 'pda_claim_token' => null, 'pda_claimed_at' => null, 'pda_snapshot_hash' => null, 'pda_release_reason' => $reason]);
            ActivityLogger::record('outbound.pda_release', 'picks', $fresh->id);
        });
    }

    public function synchronize(Pick $pick, User $user, array $event): array
    {
        return $this->locked($pick, function (Pick $fresh) use ($user, $event) {
            $hash = hash('sha256', json_encode([
                $event['event_id'], $event['device_id'], $event['claim_token'], $event['occurred_at'],
                (int) $event['quantity'], isset($event['gross_remaining']) ? (float) $event['gross_remaining'] : null,
            ], JSON_THROW_ON_ERROR));
            if ($fresh->pda_event_id === $event['event_id']) {
                if ((int) $fresh->pda_user_id !== $user->id || ! hash_equals($fresh->pda_payload_hash, $hash)) {
                    $this->reject('ID kiriman sudah digunakan dengan isi atau pengguna yang berbeda.');
                }

                return $this->receipt($fresh);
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
            $result = app(PartialPickService::class)->execute($fresh, (int) $event['quantity'], isset($event['gross_remaining']) ? (float) $event['gross_remaining'] : null, $user,
                ['device_id' => $event['device_id'], 'claim_token' => $event['claim_token'], 'occurred_at' => $at]);
            $result->update(['pda_event_id' => $event['event_id'], 'pda_payload_hash' => $hash, 'pda_recorded_at' => now()]);

            return $this->receipt($result);
        });
    }

    private function fingerprint(Pick $pick): string
    {
        $cage = $pick->cage;

        return hash('sha256', json_encode([$pick->cage_id, $pick->dus_rencana, $cage->jumlah_dus_sisa, (string) $cage->net_kg,
            (string) $cage->tare_kg, $cage->location_id, $cage->stack_position, $cage->status->value, $cage->stock_status, $cage->expiry_date?->toDateString()], JSON_THROW_ON_ERROR));
    }

    private function receipt(Pick $pick): array
    {
        return ['event_id' => $pick->pda_event_id, 'pick_id' => $pick->id, 'quantity' => (int) $pick->dus_aktual,
            'net_out' => (float) $pick->net_kg_keluar, 'picked_at' => $pick->picked_at->toIso8601String(), 'recorded_at' => $pick->pda_recorded_at?->toIso8601String()];
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['task' => $message]);
    }
}

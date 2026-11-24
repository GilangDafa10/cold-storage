<?php

namespace App\Services;

use App\Models\Cage;
use App\Models\Pick;
use App\Models\User;
use App\UserRole;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PdaDeviceService
{
    public const COOKIE = 'kent_pda_device';

    public const RELEASE_HELP = 'Jika PDA asal tidak bisa diakses, minta Supervisor memeriksa tugas dan hasil offline. Jika PDA tercantum di akun, Supervisor dapat melepasnya melalui Users → Tindakan User → Lepaskan PDA aktif.';

    public function idleMinutes(): int
    {
        return max(1, (int) config('session.pda_lock_idle_minutes', 30));
    }

    /** Expire under the same user lock used by every authenticated PDA operation. */
    public function expireInactive(User $user): bool
    {
        return DB::transaction(function () use ($user) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            if ($locked->role !== UserRole::FORKLIFT_DRIVER) {
                return false;
            }
            $picks = Pick::where('pda_user_id', $locked->id)->whereNotNull('pda_device_id')->pendingPdaWork();
            $cages = Cage::where('putaway_user_id', $locked->id)->whereNotNull('putaway_claim_token');
            if (! $locked->pda_device_id && ! (clone $picks)->exists() && ! (clone $cages)->exists()) {
                return false;
            }
            // Legacy claims get a conservative fallback; polling must never extend this deadline.
            $lastActive = $locked->pda_last_active_at ?? collect([
                $locked->pda_device_bound_at, $locked->last_activity_at, $locked->created_at,
                (clone $picks)->max('pda_claimed_at'), (clone $cages)->max('putaway_claimed_at'),
            ])->filter()->map(fn ($at) => Carbon::parse($at))->sort()->last();
            if (! $lastActive || $lastActive->gt(now()->subMinutes($this->idleMinutes()))) {
                return false;
            }
            $reason = 'Kunci otomatis dilepas setelah '.$this->idleMinutes().' menit tanpa aktivitas operator. Periksa kondisi fisik sebelum mengambil tugas kembali.';
            $releasedPicks = [];
            foreach ((clone $picks)->orderBy('id')->lockForUpdate()->get() as $pick) {
                // Accepted receipts and their owner/hash remain available for idempotent retries.
                $pick->update(['pda_device_id' => null, 'pda_user_id' => $pick->pda_event_id ? $pick->pda_user_id : null,
                    'pda_claim_token' => null, 'pda_claimed_at' => null, 'pda_snapshot_hash' => null, 'pda_release_reason' => $reason]);
                $releasedPicks[] = $pick->id;
            }
            $releasedCages = [];
            foreach ((clone $cages)->orderBy('id')->lockForUpdate()->get() as $cage) {
                $cage->update(['putaway_user_id' => null, 'putaway_device_id' => null, 'putaway_claim_token' => null,
                    'putaway_claimed_at' => null, 'putaway_snapshot_hash' => null]);
                $releasedCages[] = $cage->id;
            }
            $device = $locked->pda_device_id;
            $locked->forceFill(['pda_device_id' => null, 'pda_device_bound_at' => null, 'pda_last_active_at' => null,
                'pda_binding_version' => $locked->pda_binding_version + 1])->save();
            ActivityLogger::record('pda.device_expired', 'users', $locked->id, [
                'reason' => $reason, 'idle_minutes' => $this->idleMinutes(), 'last_active_at' => $lastActive->toIso8601String(),
                'device_label' => $device ? substr($device, 0, 8) : null,
                'released_pick_ids' => $releasedPicks, 'released_cage_ids' => $releasedCages,
            ], system: true);

            return true;
        }, 3);
    }

    public function releaseInactive(): int
    {
        $count = 0;
        User::where('role', UserRole::FORKLIFT_DRIVER)->where(function ($query) {
            $query->whereNotNull('pda_device_id')
                ->orWhereIn('id', Pick::select('pda_user_id')->whereNotNull('pda_device_id')->pendingPdaWork())
                ->orWhereIn('id', Cage::select('putaway_user_id')->whereNotNull('putaway_claim_token'));
        })->chunkById(100, function ($users) use (&$count) {
            foreach ($users as $user) {
                $count += (int) $this->expireInactive($user);
            }
        });

        return $count;
    }

    /** Existing offline claims determine the owner when upgrading; never steal them. */
    public function activeDevice(User $user): ?string
    {
        if ($user->pda_device_id) {
            return $user->pda_device_id;
        }
        $devices = Pick::where('pda_user_id', $user->id)->pendingPdaWork()->whereNotNull('pda_device_id')->pluck('pda_device_id')
            ->merge(Cage::where('putaway_user_id', $user->id)->whereNotNull('putaway_claim_token')->whereNotNull('putaway_device_id')->pluck('putaway_device_id'))
            ->unique()->values();
        if ($devices->count() > 1) {
            $this->reject('Akun ini masih memiliki tugas di beberapa PDA lama. Sinkronkan hasil dari PDA asal. Minta Supervisor memeriksa kunci tugas di Inbound atau Outbound.');
        }

        return $devices->first();
    }

    public function assertLoginAllowed(User $user, ?string $device): void
    {
        if ($user->role !== UserRole::FORKLIFT_DRIVER) {
            return;
        }
        $this->expireInactive($user);
        $user->refresh();
        if (($active = $this->activeDevice($user)) && $active !== $device) {
            $this->reject($this->conflictMessage($active));
        }
    }

    /** Serialize device binding with PDA operations and device replacement. */
    public function run(User $user, string $device, Closure $operation, bool $activity = true): mixed
    {
        if ($user->role !== UserRole::FORKLIFT_DRIVER) {
            return $operation();
        }

        // Commit expiry even when the old session is subsequently rejected.
        $this->expireInactive($user);

        return DB::transaction(function () use ($user, $device, $operation, $activity) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($locked->is_active && $locked->role === UserRole::FORKLIFT_DRIVER, 403);
            if ((int) session('pda_binding_version', 0) !== $locked->pda_binding_version) {
                $this->reject('Kunci PDA sudah dilepas karena '.$this->idleMinutes().' menit tidak aktif atau pergantian perangkat. Login kembali; antrean tetap tersimpan. Periksa hasil lama bersama Supervisor sebelum mengambil tugas lagi.');
            }
            $active = $this->activeDevice($locked);
            if ($active && $active !== $device) {
                $this->reject($this->conflictMessage($active));
            }
            if (! $locked->pda_device_id) {
                $locked->forceFill(['pda_device_id' => $device, 'pda_device_bound_at' => now(), 'pda_last_active_at' => now()])->save();
                ActivityLogger::record('pda.device_bound', 'users', $locked->id, ['device_label' => substr($device, 0, 8)]);
            }
            session(['pda_device_id' => $device]);
            Cookie::queue(cookie(self::COOKIE, $device, 525600, '/cold-storage', null, request()->isSecure(), true, false, 'lax'));

            $result = $operation();
            if ($activity || ! $locked->pda_last_active_at) {
                $locked->forceFill(['pda_last_active_at' => now()])->save();
            }

            return $result;
        }, 3);
    }

    public function sessionDevice(): string
    {
        $device = session('pda_device_id');
        if (! is_string($device) || ! Str::isUuid($device)) {
            $this->reject('Buka layar utama Forklift saat online terlebih dahulu untuk menghubungkan PDA akun ini.');
        }

        return $device;
    }

    public function release(User $target, User $actor, string $expectedDevice, string $reason): void
    {
        abort_unless($actor->is_active && ($actor->role === UserRole::SUPERVISOR || ($actor->is($target) && $actor->role === UserRole::FORKLIFT_DRIVER)), 403);
        validator(['reason' => $reason], ['reason' => 'required|string|min:5|max:1000'])->validate();
        DB::transaction(function () use ($target, $actor, $expectedDevice, $reason) {
            $locked = User::lockForUpdate()->findOrFail($target->id);
            if ($this->activeDevice($locked) !== $expectedDevice) {
                $this->reject('PDA aktif sudah berubah. Muat ulang sebelum mengganti PDA.');
            }
            if ($this->hasOpenTasks($locked)) {
                $this->reject('Masih ada tugas terkunci. Sinkronkan hasil dan selesaikan atau batalkan tugas sebelum mengganti PDA.');
            }
            $this->clearBinding($locked, $actor, $expectedDevice, $reason);
        }, 3);
    }

    /** Logout always proceeds; release only a verified, idle owner PDA. */
    public function logoutState(User $user, string $device, bool $queueEmpty): array
    {
        return DB::transaction(function () use ($user, $device, $queueEmpty) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            try {
                $active = $this->activeDevice($locked);
            } catch (ValidationException) {
                return ['released' => false, 'retained' => true];
            }
            if (! $active) {
                return ['released' => false, 'retained' => false];
            }
            if ($locked->role !== UserRole::FORKLIFT_DRIVER || $active !== $device || session('pda_device_id') !== $device
                || (int) session('pda_binding_version', 0) !== $locked->pda_binding_version || ! $queueEmpty || $this->hasOpenTasks($locked)) {
                return ['released' => false, 'retained' => true];
            }
            $this->clearBinding($locked, $user, $device, 'Logout setelah seluruh tugas dan antrean selesai.');

            return ['released' => true, 'retained' => false];
        }, 3);
    }

    private function hasOpenTasks(User $user): bool
    {
        return Pick::where('pda_user_id', $user->id)->whereNotNull('pda_device_id')->pendingPdaWork()->exists()
            || Cage::where('putaway_user_id', $user->id)->whereNotNull('putaway_claim_token')->exists();
    }

    private function clearBinding(User $user, User $actor, string $device, string $reason): void
    {
        $user->forceFill(['pda_device_id' => null, 'pda_device_bound_at' => null, 'pda_last_active_at' => null, 'pda_binding_version' => $user->pda_binding_version + 1])->save();
        ActivityLogger::record('pda.device_released', 'users', $user->id, ['reason' => $reason, 'device_label' => substr($device, 0, 8), 'released_by' => $actor->id]);
    }

    private function conflictMessage(string $device): string
    {
        return 'Akun ini sedang digunakan di PDA '.substr($device, 0, 8).'. Login kembali dari PDA asal. Untuk pindah perangkat, selesaikan tugas, sinkronkan antrean, lalu logout. '.self::RELEASE_HELP;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['pda_device' => $message]);
    }
}

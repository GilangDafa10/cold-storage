<?php

namespace App\Services;

use App\Models\Cage;
use App\Models\Pick;
use App\Models\User;
use App\UserRole;
use Closure;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PdaDeviceService
{
    public const COOKIE = 'kent_pda_device';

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
            $this->reject('Akun ini masih memiliki tugas di beberapa PDA lama. Sinkronkan dan tangani kunci bersama Supervisor sebelum memakai satu PDA aktif.');
        }

        return $devices->first();
    }

    public function assertLoginAllowed(User $user, ?string $device): void
    {
        if ($user->role !== UserRole::FORKLIFT_DRIVER) {
            return;
        }
        if (($active = $this->activeDevice($user)) && $active !== $device) {
            $this->reject($this->conflictMessage($active));
        }
    }

    /** Serialize device binding with PDA operations and device replacement. */
    public function run(User $user, string $device, Closure $operation): mixed
    {
        if ($user->role !== UserRole::FORKLIFT_DRIVER) {
            return $operation();
        }

        return DB::transaction(function () use ($user, $device, $operation) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($locked->is_active && $locked->role === UserRole::FORKLIFT_DRIVER, 403);
            if ((int) session('pda_binding_version', 0) !== $locked->pda_binding_version) {
                $this->reject('PDA akun ini sudah dilepas atau diganti. Login kembali; antrean tersimpan tetap dipertahankan.');
            }
            $active = $this->activeDevice($locked);
            if ($active && $active !== $device) {
                $this->reject($this->conflictMessage($active));
            }
            if (! $locked->pda_device_id) {
                $locked->forceFill(['pda_device_id' => $device, 'pda_device_bound_at' => now()])->save();
                ActivityLogger::record('pda.device_bound', 'users', $locked->id, ['device_label' => substr($device, 0, 8)]);
            }
            session(['pda_device_id' => $device]);
            Cookie::queue(cookie(self::COOKIE, $device, 525600, '/cold-storage', null, request()->isSecure(), true, false, 'lax'));

            return $operation();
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
        $user->forceFill(['pda_device_id' => null, 'pda_device_bound_at' => null, 'pda_binding_version' => $user->pda_binding_version + 1])->save();
        ActivityLogger::record('pda.device_released', 'users', $user->id, ['reason' => $reason, 'device_label' => substr($device, 0, 8), 'released_by' => $actor->id]);
    }

    private function conflictMessage(string $device): string
    {
        return 'Akun ini sedang digunakan di PDA '.substr($device, 0, 8).'. Login kembali dari PDA asal. Untuk pindah perangkat, selesaikan tugas dan sinkronkan antrean lalu logout, atau minta Supervisor membuka Users → Lepaskan PDA aktif.';
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['pda_device' => $message]);
    }
}

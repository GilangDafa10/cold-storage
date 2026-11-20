<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UserAccountService
{
    public const AUDIT_FIELDS = ['name', 'username', 'email', 'role', 'forklift_zone', 'is_active', 'can_create_operational_master'];

    public function create(array $data): User
    {
        abort_unless(auth()->user()?->is_active, 403);
        Gate::authorize('create', User::class);

        return DB::transaction(function () use ($data): User {
            $user = User::create($data);
            ActivityLogger::record('user.buat', 'users', $user->id, [
                'subject' => $this->subject($user),
                'after' => $user->only(self::AUDIT_FIELDS),
            ]);

            return $user;
        });
    }

    public function update(User $record, array $data): User
    {
        abort_unless(auth()->user()?->is_active, 403);

        return DB::transaction(function () use ($record, $data): User {
            $user = User::whereKey($record->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('update', $user);
            $before = $user->only(self::AUDIT_FIELDS);
            $user->fill($data);
            $credentials = [
                'password_changed' => $user->isDirty('password'),
                'pin_changed' => $user->isDirty('pda_pin'),
            ];
            $changed = array_intersect(self::AUDIT_FIELDS, array_keys($user->getDirty()));
            $user->save();
            if ($changed || in_array(true, $credentials, true)) {
                ActivityLogger::record('user.update', 'users', $user->id, [
                    'subject' => $this->subject($user),
                    'before' => array_intersect_key($before, array_flip($changed)),
                    'after' => $user->only($changed),
                    ...$credentials,
                ]);
            }

            return $user;
        });
    }

    public function delete(User $record): bool
    {
        abort_unless(auth()->user()?->is_active, 403);

        return DB::transaction(function () use ($record): bool {
            $user = User::whereKey($record->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('delete', $user);
            $subject = $this->subject($user);
            if (! $user->delete()) {
                return false;
            }
            ActivityLogger::record('user.delete', 'users', $record->id, ['subject' => $subject]);

            return true;
        });
    }

    private function subject(User $user): array
    {
        return ['label' => $user->name.' (@'.$user->username.')'];
    }
}

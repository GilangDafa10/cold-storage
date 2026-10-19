<?php

namespace App\Session;

use App\Models\User;
use App\UserRole;
use Illuminate\Session\DatabaseSessionHandler;

class PdaDatabaseSessionHandler extends DatabaseSessionHandler
{
    protected function pdaMinutes(): int
    {
        return max($this->minutes, (int) config('session.pda_lifetime', 960));
    }

    protected function expired($session)
    {
        if (! parent::expired($session)) {
            return false;
        }

        // The session owner is stored on the server, never supplied by the PDA.
        $isPdaUser = isset($session->user_id) && User::whereKey($session->user_id)
            ->where('role', UserRole::FORKLIFT_DRIVER)->where('is_active', true)->exists();

        return ! $isPdaUser || $session->last_activity < now()->subMinutes($this->pdaMinutes())->getTimestamp();
    }

    public function gc($lifetime): int
    {
        $pdaUsers = User::where('role', UserRole::FORKLIFT_DRIVER)->where('is_active', true)->pluck('id');

        // A normal two-hour request must not sweep a still-valid PDA session.
        return $this->getQuery()->where('last_activity', '<', now()->subMinutes($this->minutes)->getTimestamp())
            ->where(fn ($query) => $query->whereNull('user_id')->orWhereNotIn('user_id', $pdaUsers)
                ->orWhere('last_activity', '<', now()->subMinutes($this->pdaMinutes())->getTimestamp()))
            ->delete();
    }
}

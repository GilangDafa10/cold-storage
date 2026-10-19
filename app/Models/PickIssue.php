<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickIssue extends Model
{
    protected $fillable = ['event_id', 'payload_hash', 'pick_id', 'cage_id', 'user_id', 'cage_code', 'order_no', 'device_id', 'reason', 'occurred_at', 'resolved_at', 'resolved_by', 'resolution'];

    protected $hidden = ['payload_hash'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

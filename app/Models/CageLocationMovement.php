<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CageLocationMovement extends Model
{
    protected $fillable = ['cage_id', 'from_location_id', 'to_location_id', 'from_position', 'to_position', 'user_id', 'reason'];

    public function cage(): BelongsTo
    {
        return $this->belongsTo(Cage::class);
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

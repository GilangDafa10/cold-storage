<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PutawayEvent extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['receipt' => 'array', 'occurred_at' => 'datetime'];
    }
}

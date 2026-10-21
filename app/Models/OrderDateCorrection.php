<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderDateCorrection extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['old_date' => 'date', 'new_date' => 'date', 'recorded_at' => 'datetime'];
    }
}

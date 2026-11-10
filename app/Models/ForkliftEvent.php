<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ForkliftEvent extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['receipt' => 'array'];
    }
}

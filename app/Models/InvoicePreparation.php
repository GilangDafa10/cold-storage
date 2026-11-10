<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoicePreparation extends Model
{
    protected $fillable = ['customer_id', 'billing_month', 'invoice_id', 'status', 'messages', 'processed_at'];

    protected function casts(): array
    {
        return ['billing_month' => 'date', 'messages' => 'array', 'processed_at' => 'datetime'];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use HasFactory;

    protected $fillable = [
        'cage_id',
        'tipe',
        'dus',
        'net_kg',
        'tanggal',
        'ref_type',
        'ref_id',
        'user_id',
        'invoice_line_id',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'net_kg' => 'decimal:2',
        ];
    }

    public function cage(): BelongsTo
    {
        return $this->belongsTo(Cage::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoiceLine(): BelongsTo
    {
        return $this->belongsTo(InvoiceLine::class);
    }

    /**
     * Label ramah untuk kolom "Referensi" di Kartu Stock/Movement Log.
     * `ref_type` TIDAK konsisten formatnya antara sisi A dan B -- Penimbangan
     * (A) menulis nama class penuh (`InboundOrder::class`), PartialPickService
     * (B) menulis string pendek literal (`'pick'`). Bukan bug, cuma dua
     * konvensi berbeda yang sudah ada & dites di masing-masing sisi
     * (tidak diubah di sini, cukup ditangani saat menampilkan).
     */
    public function referenceLabel(): ?string
    {
        if (blank($this->ref_type) || blank($this->ref_id)) {
            return null;
        }

        return match (true) {
            str_contains($this->ref_type, 'InboundOrder') => "Inbound Order #{$this->ref_id}",
            $this->ref_type === 'pick' => "Pick #{$this->ref_id}",
            default => "{$this->ref_type} #{$this->ref_id}",
        };
    }
}

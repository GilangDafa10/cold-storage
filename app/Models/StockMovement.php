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
        'handling_invoice_line_id',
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
     *
     * Review #1 D-4 (2026-08-31): sebelum ini label sudah "ramah" secara
     * kata-kata ("Inbound Order #7") tapi angkanya MASIH `ref_id` mentah
     * (primary key database), bukan nomor dokumen yang dipakai user di
     * layar lain (IN-260826-0002 / OUT-260826-0001) -- setengah perbaikan.
     * Sekarang resolve ke nomor dokumen sungguhan; fallback ke bentuk lama
     * kalau baris rujukannya sudah terhapus (data historis tidak boleh
     * hilang cuma karena lookup gagal).
     */
    public function referenceLabel(): ?string
    {
        if (blank($this->ref_type) || blank($this->ref_id)) {
            return null;
        }

        if (str_contains($this->ref_type, 'InboundOrder')) {
            $no = InboundOrder::find($this->ref_id)?->no;

            return $no ?? "Inbound Order #{$this->ref_id}";
        }

        if ($this->ref_type === 'pick') {
            $no = Pick::find($this->ref_id)?->outboundOrder?->no;

            return $no ?? "Pick #{$this->ref_id}";
        }

        return "{$this->ref_type} #{$this->ref_id}";
    }
}

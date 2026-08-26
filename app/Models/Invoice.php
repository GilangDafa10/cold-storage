<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Invoice $invoice) {
            if (empty($invoice->no)) {
                $invoice->no = static::nextInvoiceNumber();
            }
        });
    }

    /**
     * Format INV-{YYMMDD}-{urutan 4 digit, reset harian} -- konsisten
     * dengan konvensi InboundOrder/OutboundOrder.
     */
    public static function nextInvoiceNumber(): string
    {
        $datePart = now()->format('ymd');
        $count = static::where('no', 'like', "INV-{$datePart}-%")->count();
        $sequence = str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);

        return "INV-{$datePart}-{$sequence}";
    }

    protected $fillable = [
        'no',
        'customer_id',
        'periode_awal',
        'periode_akhir',
        'metode',
        'subtotal',
        'ppn',
        'total',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'periode_awal' => 'date',
            'periode_akhir' => 'date',
            'subtotal' => 'decimal:2',
            'ppn' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function billingPeriods(): HasMany
    {
        return $this->hasMany(BillingPeriod::class);
    }

    /**
     * Total dari baris-baris + PPN — dipanggil ulang setiap kali baris
     * berubah (generate otomatis maupun tambah baris manual, prd.md §5.6
     * "Admin bisa tambah baris manual + diskon").
     */
    public function recalculateTotals(): void
    {
        $subtotal = $this->lines()->sum('jumlah');

        $this->update([
            'subtotal' => $subtotal,
            'total' => $subtotal + $this->ppn,
        ]);
    }
}

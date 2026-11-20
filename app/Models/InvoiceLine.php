<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

class InvoiceLine extends Model
{
    protected static function booted(): void
    {
        static::deleting(function (InvoiceLine $line): void {
            if ($line->hasBillingSource()) {
                throw ValidationException::withMessages(['invoice' => 'Baris otomatis tidak dapat dihapus karena terhubung ke riwayat penagihan. Koreksi nominal pada Draft atau tambahkan baris penyesuaian.']);
            }
        });
    }

    public function hasBillingSource(): bool
    {
        return filled($this->ledger_key) || $this->cage_id !== null || $this->stock_movement_id !== null
            || $this->billingPeriod()->exists() || $this->stockMovement()->exists() || $this->handlingStockMovement()->exists()
            || SundryCharge::where('invoice_line_id', $this->id)->exists()
            || InboundOrder::where('plugin_invoice_line_id', $this->id)->orWhere('overtime_invoice_line_id', $this->id)->exists()
            || OutboundOrder::where('plugin_invoice_line_id', $this->id)->orWhere('overtime_invoice_line_id', $this->id)->exists();
    }

    protected $fillable = [
        'invoice_id',
        'deskripsi',
        'qty',
        'satuan',
        'tarif',
        'jumlah',
        // Billing C2 (spek 9.6) -- baris terstruktur, semua nullable.
        'tanggal',
        'referensi',
        'pallet_no',
        'tipe',
        'lokasi',
        'uom',
        'kg',
        'code',
        'pricing_type_id',
        'basis',
        'hari',
        'cage_id',
        'stock_movement_id',
        'jenis_baris',
        'periode_awal',
        'periode_akhir',
        'manual',
        'ledger_key',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:2',
            'tarif' => 'decimal:2',
            'jumlah' => 'decimal:2',
            'kg' => 'decimal:2',
            'hari' => 'integer',
            'tanggal' => 'date',
            'periode_awal' => 'date',
            'periode_akhir' => 'date',
            'manual' => 'boolean',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function cage(): BelongsTo
    {
        return $this->belongsTo(Cage::class);
    }

    public function pricingType(): BelongsTo
    {
        return $this->belongsTo(PricingType::class);
    }

    public function billingPeriod(): HasOne
    {
        return $this->hasOne(BillingPeriod::class);
    }

    public function stockMovement(): HasOne
    {
        return $this->hasOne(StockMovement::class, 'invoice_line_id');
    }

    public function handlingStockMovement(): HasOne
    {
        return $this->hasOne(StockMovement::class, 'handling_invoice_line_id');
    }

    public function serviceFilterKey(): string
    {
        if ($this->pricing_type_id !== null) {
            return 'pricing:'.$this->pricing_type_id;
        }
        if ($this->manual) {
            return 'manual';
        }

        return filled($this->jenis_baris) ? 'kind:'.$this->jenis_baris : 'other';
    }

    public function serviceName(): string
    {
        return $this->pricingType?->nama ?? match ($this->jenis_baris) {
            'inbound' => 'Inbound',
            'handling' => 'Bongkar muat',
            'outbound' => 'Outbound',
            'plug_in' => 'Plug In',
            'overtime' => 'Overtime',
            'sewa_bulan_penuh', 'sewa_sisa_hari' => 'Penyimpanan bulanan',
            'sewa_harian', 'sewa_harian_sisa' => 'Penyimpanan harian',
            default => $this->manual ? 'Layanan manual' : 'Layanan',
        };
    }

    /**
     * Review 2 Y11 (2026-09-07): "Invoice tidak punya link ke cage/movement
     * yang ditagih" -- satu titik untuk resolve cage sumber baris ini,
     * dari 3 kemungkinan asal (baris sewa periode -> billing_period,
     * baris sewa per_kg_hari ATAU baris handling -> stock_movement).
     * Null untuk baris manual (Tambah Baris Manual) -- memang tidak
     * punya sumber cage, itu bukan bug.
     */
    public function sourceCage(): ?Cage
    {
        // Billing C2: cage_id langsung di baris (baris baru & hasil backfill);
        // penelusuran lewat billing_period/movement dipertahankan sebagai cadangan.
        return $this->cage
            ?? $this->billingPeriod?->cage
            ?? $this->stockMovement?->cage
            ?? $this->handlingStockMovement?->cage;
    }
}

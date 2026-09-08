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
     * Format {PREFIX}-{YYMMDD}-{urutan 4 digit, reset harian} -- struktur
     * tanggal+urutan konsisten dengan konvensi InboundOrder/OutboundOrder.
     *
     * Review 2 Y4 (2026-09-07): prefix ("INV") sekarang bisa diatur dari
     * Pengaturan (Setting::doc_prefix_invoice) -- lihat komentar lengkap
     * di InboundOrder::nextOrderNumber().
     */
    public static function nextInvoiceNumber(): string
    {
        $prefix = Setting::current()->doc_prefix_invoice ?: 'INV';
        $datePart = now()->format('ymd');
        $count = static::where('no', 'like', "{$prefix}-{$datePart}-%")->count();
        $sequence = str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);

        return "{$prefix}-{$datePart}-{$sequence}";
    }

    protected $fillable = [
        'no',
        'customer_id',
        'periode_awal',
        'periode_akhir',
        // Review 3 P2 (2026-09-08): tanggal jatuh tempo PEMBAYARAN --
        // beda dari periode_akhir (akhir periode BILLING yang ditagih).
        // Lihat komentar lengkap di migration add_jatuh_tempo_to_invoices_table.
        'jatuh_tempo',
        'metode',
        'subtotal',
        'diskon',
        'ppn',
        'total',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'periode_awal' => 'date',
            'periode_akhir' => 'date',
            'jatuh_tempo' => 'date',
            'subtotal' => 'decimal:2',
            'diskon' => 'decimal:2',
            'ppn' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    /**
     * Umur piutang dalam hari, dihitung dari jatuh_tempo -- TIDAK PERNAH
     * negatif (lihat Review 3 P2). Null kalau belum jatuh tempo sama
     * sekali (invoice yang jatuh_tempo-nya masih di masa depan) -- caller
     * (LaporanPiutang) tampilkan "Belum jatuh tempo" untuk kasus itu,
     * bukan angka minus. jatuh_tempo null (invoice lama sebelum field ini
     * ada) fallback ke periode_akhir, konsisten dengan definisi lama.
     */
    public function umurPiutangHari(): ?int
    {
        $dueDate = ($this->jatuh_tempo ?? $this->periode_akhir)->startOfDay();
        $today = now()->startOfDay();

        if ($dueDate->isAfter($today)) {
            return null;
        }

        return $dueDate->diffInDays($today, absolute: true);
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
     * Total dari baris-baris — diskon + PPN — dipanggil ulang setiap kali
     * baris ATAU diskon berubah (generate otomatis, tambah baris manual,
     * maupun ubah diskon, prd.md §5.6 "Admin bisa tambah baris manual +
     * diskon"). Review 2 O9 (2026-09-07): diskon nominal Rp, dikurangkan
     * dari subtotal SEBELUM PPN ditambahkan -- PPN sendiri di app ini
     * nominal manual (bukan otomatis %11 dari subtotal, lihat helper
     * text field ppn di InvoiceResource), jadi urutan operasinya murni
     * subtotal - diskon + ppn.
     */
    public function recalculateTotals(): void
    {
        $subtotal = $this->lines()->sum('jumlah');

        $this->update([
            'subtotal' => $subtotal,
            'total' => $subtotal - $this->diskon + $this->ppn,
        ]);
    }
}

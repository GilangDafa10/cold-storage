<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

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

    /** Urutan status maju; indeks dipakai untuk membedakan maju/mundur. */
    public const STATUS_FLOW = ['draft', 'terbit', 'lunas'];

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /**
     * Revisi Billing C1: transisi status yang boleh. Maju satu langkah
     * (draft -> terbit -> lunas); menerbitkan hanya Supervisor,
     * mundur (buka kembali) hanya Supervisor; melompat draft -> lunas tidak
     * boleh. Sama = tidak berubah = boleh.
     */
    public function canTransitionTo(string $to, ?User $user): bool
    {
        $from = array_search($this->status, self::STATUS_FLOW, true);
        $target = array_search($to, self::STATUS_FLOW, true);

        if ($from === false || $target === false) {
            return false;
        }

        if ($target === $from) {
            return true;
        }

        if ($target === $from + 1) {
            return $to !== 'terbit' || ($user?->role?->canIssueInvoice() ?? false);
        }

        return $target < $from && ($user?->role?->canReopenInvoice() ?? false);
    }

    /** @return array<string, string> status => label yang boleh dipilih user ini dari status sekarang. */
    public function statusOptionsFor(?User $user): array
    {
        $labels = ['draft' => 'Draft', 'terbit' => 'Terbit', 'lunas' => 'Lunas'];

        return collect($labels)->filter(fn ($label, $status) => $this->canTransitionTo($status, $user))->all();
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
        'ppn_auto',
        'ppn_rate',
        'dpp_numerator',
        'dpp_denominator',
        'dpp',
        // Billing C7: header invoice bulanan.
        'billing_month',
        'billing_reference',
        'tanggal',
    ];

    protected function casts(): array
    {
        return [
            'periode_awal' => 'date',
            'periode_akhir' => 'date',
            'jatuh_tempo' => 'date',
            'billing_month' => 'date',
            'tanggal' => 'date',
            'subtotal' => 'decimal:2',
            'diskon' => 'decimal:2',
            'ppn' => 'decimal:2',
            'ppn_auto' => 'boolean',
            'ppn_rate' => 'decimal:2',
            'dpp' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    /**
     * Billing C7: awal bulan tagihan untuk tanggal mana pun di bulan itu.
     */
    public static function billingMonthFor(Carbon $date): Carbon
    {
        return $date->copy()->startOfMonth()->startOfDay();
    }

    /**
     * Tanggal terbit = HARI TERAKHIR bulan tagihan. Dihitung dinamis lewat
     * Carbon (28/29 Feb, 30 Apr, 31 Agu) -- tanpa angka hari tetap.
     */
    public static function tanggalTerbitFor(Carbon $month): Carbon
    {
        return $month->copy()->endOfMonth()->startOfDay();
    }

    /** KB10: {kode customer}-{YYYYMM}. */
    public static function billingReferenceFor(Customer $customer, Carbon $month): string
    {
        return $customer->kode.'-'.$month->format('Ym');
    }

    /**
     * Tanggal yang dipakai dokumen/laporan pajak & pendapatan: tanggal terbit
     * (invoice bulanan) -- invoice LAMA (belum punya `tanggal`) jatuh kembali
     * ke tanggal dibuat, sama seperti perilaku sebelum C7.
     */
    public function tanggalTerbit(): Carbon
    {
        return ($this->tanggal ?? $this->created_at)->copy();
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
        $subtotal = (float) $this->lines()->sum('jumlah');
        $basis = $subtotal - (float) $this->diskon;

        if (! $this->ppn_auto) {
            // PPN manual (invoice lama, atau admin mematikan "Hitung PPN
            // otomatis" pada draft): perilaku lama persis.
            $this->update([
                'subtotal' => $subtotal,
                'dpp' => null,
                'total' => $basis + (float) $this->ppn,
            ]);

            return;
        }

        // PPN otomatis (spek 9.9): DPP Nilai Lain = faktor x (subtotal -
        // diskon), PPN = tarif x DPP, semuanya dibulatkan ke rupiah penuh.
        // Pakai snapshot tarif/faktor milik invoice ini (BUKAN Pengaturan
        // terkini) supaya invoice lama tidak bergeser saat tarif diubah.
        $dpp = round($basis * $this->dpp_numerator / max(1, $this->dpp_denominator));
        $ppn = round($dpp * (float) $this->ppn_rate / 100);

        $this->update([
            'subtotal' => $subtotal,
            'dpp' => $dpp,
            'ppn' => $ppn,
            'total' => round($basis + $ppn),
        ]);
    }

    /** DPP untuk pelaporan: DPP Nilai Lain (PPN otomatis) atau subtotal - diskon (PPN manual lama). */
    public function dppUntukPajak(): float
    {
        return $this->ppn_auto && $this->dpp !== null
            ? (float) $this->dpp
            : (float) $this->subtotal - (float) $this->diskon;
    }

    /** Aktifkan PPN otomatis dengan snapshot tarif/faktor dari Pengaturan saat ini (kalau belum punya snapshot). */
    public function snapshotPpnFromSetting(): array
    {
        $setting = Setting::current();

        return [
            'ppn_auto' => true,
            'ppn_rate' => $this->ppn_rate ?? $setting->ppn_rate,
            'dpp_numerator' => $this->dpp_numerator ?? $setting->dpp_numerator,
            'dpp_denominator' => $this->dpp_denominator ?? $setting->dpp_denominator,
        ];
    }
}

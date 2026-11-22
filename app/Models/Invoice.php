<?php

namespace App\Models;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Invoice extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::deleting(function (Invoice $invoice): void {
            if ($invoice->hasBillingSources()) {
                throw ValidationException::withMessages(['invoice' => 'Invoice memiliki sumber tagihan otomatis dan tidak dapat dihapus. Koreksi nominal pada Draft atau tambahkan baris penyesuaian agar riwayat penagihan tetap utuh.']);
            }
        });
        static::updating(function (Invoice $invoice): void {
            if ($invoice->getOriginal('status') === 'draft' && $invoice->isDirty(['subtotal', 'diskon', 'total', 'ppn', 'ppn_auto', 'ppn_rate', 'dpp', 'dpp_numerator', 'dpp_denominator'])) {
                // Posted amounts cannot disable the formula or replace an invoice's tariff snapshot.
                foreach (['ppn_rate', 'dpp_numerator', 'dpp_denominator'] as $field) {
                    $invoice->setAttribute($field, $invoice->getOriginal($field));
                }
                $invoice->fill($invoice->automaticAmounts());
            }
            if ($invoice->isDirty(['diskon', 'ppn', 'subtotal'])) {
                static::validateAmounts((float) $invoice->lines()->sum('jumlah'), (float) $invoice->diskon, (float) $invoice->ppn);
            }
        });
        static::updated(function (Invoice $invoice): void {
            if ($invoice->wasChanged(['ppn_auto', 'ppn', 'dpp', 'ppn_rate', 'dpp_numerator', 'dpp_denominator'])) {
                ActivityLogger::record('invoicing.hitung_ppn', 'invoices', $invoice->id, [
                    'before' => array_intersect_key($invoice->getOriginal(), array_flip(self::BILLING_AUDIT_FIELDS)),
                    'after' => $invoice->billingAuditSnapshot(),
                ]);
            }
        });
        static::creating(function (Invoice $invoice) {
            if (empty($invoice->no)) {
                $invoice->no = static::nextInvoiceNumber();
            }
        });
    }

    /** Urutan status maju; indeks dipakai untuk membedakan maju/mundur. */
    public const STATUS_FLOW = ['draft', 'terbit', 'lunas'];

    private const BILLING_AUDIT_FIELDS = ['status', 'subtotal', 'diskon', 'ppn_auto', 'ppn_rate', 'dpp_numerator', 'dpp_denominator', 'dpp', 'ppn', 'total'];

    public function billingAuditSnapshot(): array
    {
        return $this->only(self::BILLING_AUDIT_FIELDS);
    }

    public function validateCorrectionReason(string $status, ?string $reason): void
    {
        if (array_search($status, self::STATUS_FLOW, true) < array_search($this->status, self::STATUS_FLOW, true)) {
            validator(['correction_reason' => $reason], ['correction_reason' => 'required|string|min:5|max:1000'], [
                'correction_reason.required' => 'Isi alasan membuka kembali invoice untuk koreksi.',
            ])->validate();
        }
    }

    /** One calculation for preview and persisted Draft amounts, using the invoice snapshot. */
    public function automaticAmounts(?float $discount = null): array
    {
        $subtotal = (float) $this->lines()->sum('jumlah');
        $discount ??= (float) $this->diskon;
        static::validateAmounts($subtotal, $discount, 0);
        $snapshot = $this->snapshotPpnFromSetting();
        $basis = $subtotal - $discount;
        $dpp = round($basis * $snapshot['dpp_numerator'] / max(1, $snapshot['dpp_denominator']));
        $tax = round($dpp * (float) $snapshot['ppn_rate'] / 100);

        return $snapshot + ['subtotal' => $subtotal, 'diskon' => $discount, 'dpp' => $dpp, 'ppn' => $tax, 'total' => round($basis + $tax)];
    }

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
        $series = (Setting::current()->doc_prefix_invoice ?: 'INV').'-'.now()->format('ymd').'-';

        return DB::transaction(function () use ($series): string {
            $created = DB::table('invoice_number_sequences')->insertOrIgnore(['series' => $series, 'last_number' => 0]);
            $counter = DB::table('invoice_number_sequences')->where('series', $series)->lockForUpdate()->firstOrFail();
            $number = (int) $counter->last_number;
            if ($created) {
                // Bootstrap a newly seen series from existing/imported exact numeric suffixes.
                foreach (static::whereRaw('substr(no, 1, ?) = ?', [mb_strlen($series), $series])->pluck('no') as $existing) {
                    $suffix = substr($existing, strlen($series));
                    if (strlen($suffix) >= 4 && ctype_digit($suffix)) {
                        $number = max($number, (int) $suffix);
                    }
                }
            }
            do {
                $code = $series.str_pad((string) ++$number, 4, '0', STR_PAD_LEFT);
            } while (static::where('no', $code)->exists());
            DB::table('invoice_number_sequences')->where('series', $series)->update(['last_number' => $number]);

            return $code;
        });
    }

    public function editRevision(): string
    {
        return hash('sha256', json_encode([
            $this->getAttributes(), $this->lines()->orderBy('id')->get()->map->getAttributes()->all(),
        ], JSON_THROW_ON_ERROR));
    }

    public function hasBillingSources(): bool
    {
        return $this->billingPeriods()->exists()
            || $this->lines()->get()->contains(fn (InvoiceLine $line) => $line->hasBillingSource());
    }

    public static function validateAmounts(float $subtotal, float $discount, float $tax): void
    {
        $errors = [];
        if (! is_finite($discount) || $discount < 0 || $discount > $subtotal) {
            $errors['diskon'] = 'Diskon harus antara 0 dan subtotal. Jumlah tagihan setelah diskon tidak boleh negatif.';
        }
        if (! is_finite($tax) || $tax < 0) {
            $errors['ppn'] = 'PPN tidak boleh negatif.';
        }
        if (! is_finite($subtotal) || $subtotal < 0) {
            $errors['diskon'] = 'Jumlah baris tagihan tidak boleh menghasilkan subtotal negatif.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    protected $fillable = [
        'billing_email', 'payment_terms_days', 'withholds_pph23', 'pph23_rate', 'coretax_code',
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
            'payment_terms_days' => 'integer',
            'withholds_pph23' => 'boolean',
            'pph23_rate' => 'decimal:2',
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

    /** Draft uses the locked formula; issued legacy amounts remain historical until reopened. */
    public function recalculateTotals(): void
    {
        if ($this->isDraft()) {
            $this->update($this->automaticAmounts());

            return;
        }
        $subtotal = (float) $this->lines()->sum('jumlah');
        static::validateAmounts($subtotal, (float) $this->diskon, (float) $this->ppn);
        $basis = $subtotal - (float) $this->diskon;

        if (! $this->ppn_auto) {
            // Historical issued/paid invoices retain their recorded tax until explicitly reopened.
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

    /** Informasi saja: tidak mengurangi total invoice. Tarif dibekukan saat dibuat. */
    public function pph23Information(?float $subtotal = null, ?float $discount = null): ?float
    {
        if (! $this->withholds_pph23 || $this->pph23_rate === null) {
            return null;
        }

        return round(max(0, ($subtotal ?? (float) $this->subtotal) - ($discount ?? (float) $this->diskon)) * (float) $this->pph23_rate / 100);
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

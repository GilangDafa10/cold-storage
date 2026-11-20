<?php

namespace App\Models;

use App\CageStatus;
use App\Models\Concerns\GuardsOrderDateCorrections;
use App\Rules\ContainerNumber;
use App\Services\ActivityLogger;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InboundOrder extends Model
{
    use GuardsOrderDateCorrections;
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (InboundOrder $order): void {
            if (! $order->exists && blank($order->handling_billing_timing)) {
                $order->handling_billing_timing = Customer::find($order->customer_id)?->handling_billing_timing ?? 'first_invoice';
            }
            validator($order->getAttributes(), ['handling_billing_timing' => ['required', Rule::in(array_keys(Customer::HANDLING_TIMINGS))]])->validate();
            if ($order->exists && $order->isDirty('handling_billing_timing') && $order->handlingBillingLocked()) {
                throw ValidationException::withMessages(['handling_billing_timing' => 'Perjanjian BM terkunci karena sudah ada tagihan.']);
            }
        });
        static::updated(function (InboundOrder $order): void {
            if ($order->wasChanged('handling_billing_timing')) {
                ActivityLogger::record('inbound.perjanjian_bm', 'inbound_orders', $order->id, [
                    'before' => $order->getRawOriginal('handling_billing_timing'), 'after' => $order->handling_billing_timing,
                ]);
            }
        });
        static::updating(function (InboundOrder $order): void {
            if ($order->isDirty('customer_id') && $order->sundryCharges()->exists()) {
                throw ValidationException::withMessages(['customer_id' => 'Pelanggan terkunci karena order memiliki riwayat Sundries.']);
            }
        });
        static::deleting(function (InboundOrder $order): void {
            if ($order->sundryCharges()->exists()) {
                throw ValidationException::withMessages(['sundries' => 'Order memiliki riwayat Sundries dan tidak dapat dihapus. Batalkan biaya yang belum ditagih melalui order.']);
            }
        });

        static::creating(function (InboundOrder $order) {
            if (empty($order->no)) {
                $order->no = static::nextOrderNumber();
            }
        });
    }

    /**
     * Format {PREFIX}-{YYMMDD}-{urutan 4 digit, reset harian} — struktur
     * tanggal+urutan konsisten dengan konvensi Cage ID (lihat
     * App\Services\CageIdGenerator & PROGRESS.md Fase 0), tapi murni
     * internal Developer A, tidak ada dependency ke B.
     *
     * Review 2 Y4 (2026-09-07): prefix ("IN") sekarang bisa diatur dari
     * Pengaturan (Setting::doc_prefix_inbound_order) — fallback ke "IN"
     * kalau belum diisi. BEDA dari Cage ID yang formatnya sengaja dikunci
     * (lihat CageIdGenerator) — nomor Inbound Order murni administratif,
     * bukan isi barcode yang discan.
     */
    public static function nextOrderNumber(): string
    {
        $series = (Setting::current()->doc_prefix_inbound_order ?: 'IN').'-'.now()->format('ymd').'-';

        return DB::transaction(function () use ($series): string {
            $created = DB::table('inbound_number_sequences')->insertOrIgnore(['series' => $series, 'last_number' => 0]);
            $counter = DB::table('inbound_number_sequences')->where('series', $series)->lockForUpdate()->firstOrFail();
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
            DB::table('inbound_number_sequences')->where('series', $series)->update(['last_number' => $number]);

            return $code;
        });
    }

    protected $fillable = [
        'no',
        'customer_id',
        'handling_billing_timing',
        'supplier',
        'tanggal',
        'date_correction_reason',
        'container_no',
        'truck_plate',
        'customer_delivery_note_no',
        'asn_no',
        'estimasi_jumlah',
        'storage_plans',
        'status',
        'plugin_jam',
        'overtime_jam',
        'plugin_invoice_line_id',
        'overtime_invoice_line_id',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'storage_plans' => 'array',
            'plugin_jam' => 'decimal:2',
            'overtime_jam' => 'decimal:2',
        ];
    }

    public function setContainerNoAttribute(?string $value): void
    {
        $this->attributes['container_no'] = ContainerNumber::normalize($value);
    }

    public function setTruckPlateAttribute(?string $value): void
    {
        $this->attributes['truck_plate'] = filled($value) ? strtoupper(trim($value)) : null;
    }

    public function setCustomerDeliveryNoteNoAttribute(?string $value): void
    {
        $this->attributes['customer_delivery_note_no'] = filled($value) ? trim($value) : null;
    }

    public function defaultLot(?CarbonInterface $enteredAt = null): ?string
    {
        if (filled($this->container_no)) {
            return trim($this->container_no);
        }
        if (filled($this->customer_delivery_note_no)) {
            return trim($this->customer_delivery_note_no);
        }
        if (filled($this->truck_plate)) {
            return preg_replace('/[\s-]+/u', '', strtoupper($this->truck_plate)).'-'.($enteredAt ?? $this->tanggal ?? now())->copy()->setTimezone(config('app.timezone'))->format('Ymd');
        }

        return null;
    }

    public function sundryCharges(): HasMany
    {
        return $this->hasMany(SundryCharge::class, 'inbound_id');
    }

    public function handlingBillingLocked(): bool
    {
        return InvoiceLine::whereIn('cage_id', $this->cages()->select('id'))
            ->where(fn ($query) => $query->where('jenis_baris', 'handling')
                ->orWhere(fn ($query) => $query->whereIn('jenis_baris', ['inbound', 'outbound'])->where('jumlah', '>', 0)))
            ->exists();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function cages(): HasMany
    {
        return $this->hasMany(Cage::class, 'inbound_id');
    }

    /**
     * Review #1 3.3 (2026-08-31): kolom status di InboundOrderResource dan
     * LaporanInbound dulu tampil huruf kecil mentah ("draft", "proses",
     * "selesai") karena tidak ada formatStateUsing() — satu titik label di
     * sini supaya dua tempat itu (dan siapa pun berikutnya) tidak duplikasi
     * match() yang sama.
     */
    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'draft' => 'Draft',
            'proses' => 'Proses',
            'selesai' => 'Selesai',
            default => ucfirst($status),
        };
    }

    /**
     * Review #1 D-7 (2026-08-31): status order dulu 100% dropdown manual --
     * kedelapan order demo yang diperiksa reviewer masih "proses" walau
     * cage-nya sudah keluar semua, karena tidak ada yang gerakkan tangan.
     * Sekarang dihitung dari status cage-cage milik order ini:
     *  - belum ada cage sama sekali -> tidak diapa-apakan (tetap draft
     *    manual, titik mulai sebelum penimbangan pertama)
     *  - masih ada cage berstatus PENDING (dibuat tapi belum di-putaway)
     *    -> 'proses'
     *  - semua cage sudah lewat PENDING (STORED/PARTIAL/PICKED/OUT) ->
     *    'selesai'
     * Dipanggil dari App\Filament\Pages\Penimbangan::create() (cage baru
     * dibuat -- bisa membuka lagi order yang tadinya 'selesai' kalau
     * ternyata ditimbang cage susulan) dan
     * App\Filament\Pages\ScanPutaway::finalizePutaway() (cage di-putaway).
     */
    public function syncStatusFromCages(): void
    {
        if ($this->cages()->doesntExist()) {
            return;
        }

        $newStatus = $this->cages()->where('status', CageStatus::PENDING)->exists() ? 'proses' : 'selesai';

        if ($this->status !== $newStatus) {
            $this->update(['status' => $newStatus]);
        }
    }
}

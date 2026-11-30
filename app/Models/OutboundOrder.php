<?php

namespace App\Models;

use App\Models\Concerns\GuardsOrderDateCorrections;
use App\Services\FifoService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OutboundOrder extends Model
{
    use GuardsOrderDateCorrections;
    use HasFactory;

    public const STOCK_LOCK_MESSAGE = 'Customer dan baris SKU terkunci karena pengambilan sudah dikonfirmasi. Muat ulang halaman. Buat outbound baru untuk kebutuhan barang tambahan.';

    public function isQuickLoadOpen(): bool
    {
        return $this->quick_load_state === 'open';
    }

    public function hasConfirmedPicks(): bool
    {
        return $this->exists && $this->picks()->where(fn ($q) => $q->whereNotNull('picked_at')->orWhereNotNull('room_prepared_at'))->exists();
    }

    protected static function booted(): void
    {
        static::updating(function (OutboundOrder $order): void {
            if ($order->isDirty('customer_id') && $order->sundryCharges()->exists()) {
                throw ValidationException::withMessages(['customer_id' => 'Pelanggan terkunci karena order memiliki riwayat Sundries.']);
            }
        });
        static::deleting(function (OutboundOrder $order): void {
            if ($order->sundryCharges()->exists()) {
                throw ValidationException::withMessages(['sundries' => 'Order memiliki riwayat Sundries dan tidak dapat dihapus. Batalkan biaya yang belum ditagih melalui order.']);
            }
        });

        static::creating(function (OutboundOrder $order) {
            if (empty($order->no)) {
                $order->no = static::nextOrderNumber();
            }
        });
        static::updating(function (OutboundOrder $order) {
            if ($order->isQuickLoadOpen() && $order->isDirty('status') && $order->status !== 'proses') {
                throw ValidationException::withMessages(['data.status' => 'Selesaikan muatan truk melalui Outbound Cepat.']);
            }
            if ($order->isDirty('status') && $order->status === 'selesai'
                && $order->picks()->where(fn ($q) => $q->whereNull('picked_at')->orWhereNull('gateout_at'))->exists()) {
                throw ValidationException::withMessages(['data.status' => 'Order belum dapat diselesaikan karena masih ada tugas yang belum diambil atau dikonfirmasi keluar.']);
            }
            if ($order->isDirty('customer_id') && $order->hasConfirmedPicks()) {
                throw ValidationException::withMessages(['data.customer_id' => self::STOCK_LOCK_MESSAGE]);
            }
        });
        static::deleting(function (OutboundOrder $order) {
            if ($order->dock_finalization && $order->picks()->whereNull('picked_at')->where(fn ($q) => $q->whereNotNull('pda_device_id')->orWhereHas('issues', fn ($q) => $q->whereNull('resolved_at')))->exists()) {
                throw ValidationException::withMessages(['data.lines' => 'Tugas masih dikunci ke PDA atau memiliki kendala. Selesaikan penanganan sebelum menghapus outbound.']);
            }
            if ($order->hasConfirmedPicks()) {
                throw ValidationException::withMessages(['data.lines' => self::STOCK_LOCK_MESSAGE]);
            }
        });
    }

    /**
     * Format {PREFIX}-{YYMMDD}-{urutan 4 digit, reset harian} -- struktur
     * tanggal+urutan konsisten dengan konvensi InboundOrder & Cage ID.
     *
     * Review 2 Y4 (2026-09-07): prefix ("OUT") sekarang bisa diatur dari
     * Pengaturan (Setting::doc_prefix_outbound_order) -- lihat komentar
     * lengkap di InboundOrder::nextOrderNumber().
     */
    public static function nextOrderNumber(): string
    {
        $series = (Setting::current()->doc_prefix_outbound_order ?: 'OUT').'-'.now()->format('ymd').'-';

        return DB::transaction(function () use ($series): string {
            $created = DB::table('outbound_number_sequences')->insertOrIgnore(['series' => $series, 'last_number' => 0]);
            $counter = DB::table('outbound_number_sequences')->where('series', $series)->lockForUpdate()->firstOrFail();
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
            DB::table('outbound_number_sequences')->where('series', $series)->update(['last_number' => $number]);

            return $code;
        });
    }

    /** Snapshot only editable order data; task progress does not invalidate shipping corrections. */
    public function editRevision(): string
    {
        $header = $this->only(['customer_id', 'tanggal', 'tujuan', 'no_kendaraan', 'plugin_jam', 'overtime_jam']);
        $lines = $this->lines()->orderBy('id')->get(['id', 'product_id', 'qty_diminta', 'uom'])->toArray();

        return hash('sha256', json_encode([$header, $lines], JSON_THROW_ON_ERROR));
    }

    protected $fillable = [
        'no',
        'dock_finalization',
        'zoned_workflow',
        'dispatch_token',
        'dispatch_payload_hash',
        'dispatch_user_id',
        'quick_load_state',
        'customer_id',
        'tanggal',
        'date_correction_reason',
        'tujuan',
        'no_kendaraan',
        'customer_reference',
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
            'dock_finalization' => 'boolean',
            'zoned_workflow' => 'boolean',
            'plugin_jam' => 'decimal:2',
            'overtime_jam' => 'decimal:2',
        ];
    }

    public function sundryCharges(): HasMany
    {
        return $this->hasMany(SundryCharge::class, 'outbound_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OutboundLine::class, 'outbound_id');
    }

    public function picks(): HasMany
    {
        return $this->hasMany(Pick::class, 'outbound_id');
    }

    /**
     * Review 2 Y2 (2026-09-07): status Outbound Order dulu 100% manual --
     * order yang semua baris pick-nya sudah discan & gate-out tuntas
     * tetap nyangkut "proses" kalau admin lupa update sendiri (persis
     * OUT-260907-0001 di review). Pola SAMA PERSIS dengan
     * InboundOrder::syncStatusFromCages() (D-7, Review #1) -- dihitung
     * dari status pick/cage-nya, bukan field yang diisi tangan.
     *
     * Setiap pick harus punya waktu pengambilan dan gate-out. Status OUT
     * pada data lama tidak menggantikan konfirmasi keluar yang belum tercatat.
     * Dipanggil setelah pick dan gate-out untuk menjaga status order konsisten.
     */
    public function hasRemainingDemand(): bool
    {
        foreach ($this->lines()->with(['product', 'picks'])->get() as $line) {
            $weight = ($this->dock_finalization && in_array($line->uom, ['kg', 'ton'], true))
                || $line->picks->contains(fn ($pick) => $pick->isWeightOnly());
            $target = $weight ? round((float) $line->qty_diminta * ($line->uom === 'ton' ? 1000 : 1), 2)
                : app(FifoService::class)->targetDus($line->product, (float) $line->qty_diminta, $line->uom);
            $actual = $line->picks->whereNotNull('gateout_at')->sum($weight ? 'net_kg_keluar' : 'dus_aktual');
            if (round((float) $actual, 2) < $target) {
                return true;
            }
        }

        return false;
    }

    public function syncStatusFromPicks(): void
    {
        if ($this->isQuickLoadOpen() || $this->picks()->doesntExist()) {
            return;
        }

        $hasIncomplete = $this->picks()
            ->where(function ($query) {
                $query->whereNull('picked_at')
                    ->orWhere(function ($query2) {
                        $query2->whereNull('gateout_at');
                    });
            })
            ->exists();

        $newStatus = $hasIncomplete || ($this->dock_finalization && $this->hasRemainingDemand()) ? 'proses' : 'selesai';

        if ($this->status !== $newStatus) {
            $this->update(['status' => $newStatus]);
        }
    }
}

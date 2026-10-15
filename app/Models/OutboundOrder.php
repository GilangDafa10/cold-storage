<?php

namespace App\Models;

use App\CageStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class OutboundOrder extends Model
{
    use HasFactory;

    public const STOCK_LOCK_MESSAGE = 'Customer dan baris SKU terkunci karena pengambilan sudah dikonfirmasi. Muat ulang halaman. Buat outbound baru untuk kebutuhan barang tambahan.';

    public function hasConfirmedPicks(): bool
    {
        return $this->exists && $this->picks()->whereNotNull('picked_at')->exists();
    }

    protected static function booted(): void
    {
        static::creating(function (OutboundOrder $order) {
            if (empty($order->no)) {
                $order->no = static::nextOrderNumber();
            }
        });
        static::updating(function (OutboundOrder $order) {
            if ($order->isDirty('customer_id') && $order->hasConfirmedPicks()) {
                throw ValidationException::withMessages(['data.customer_id' => self::STOCK_LOCK_MESSAGE]);
            }
        });
        static::deleting(function (OutboundOrder $order) {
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
        $prefix = Setting::current()->doc_prefix_outbound_order ?: 'OUT';
        $datePart = now()->format('ymd');
        $count = static::where('no', 'like', "{$prefix}-{$datePart}-%")->count();
        $sequence = str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);

        return "{$prefix}-{$datePart}-{$sequence}";
    }

    protected $fillable = [
        'no',
        'customer_id',
        'tanggal',
        'tujuan',
        'no_kendaraan',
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
            'plugin_jam' => 'decimal:2',
            'overtime_jam' => 'decimal:2',
        ];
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
     * Satu pick dianggap "tuntas" kalau picked_at terisi DAN (gateout_at
     * terisi ATAU cage-nya sudah berstatus OUT). Kondisi kedua itu
     * WAJIB -- cage yang habis lewat partial pick (sisa terakhirnya
     * habis) langsung jadi OUT tanpa lewat gate-out sama sekali (lihat
     * PartialPickService), jadi gateout_at pick itu MEMANG akan selalu
     * null selamanya -- mengandalkan gateout_at saja tidak akan pernah
     * menganggap order itu selesai.
     *
     * Dipanggil dari PartialPickService::execute() (pick baru bisa jadi
     * penyelesai kalau ini pick terakhir yang langsung men-depletion-kan
     * cage ke OUT) dan GateOutService::execute() (gate-out biasa).
     */
    public function syncStatusFromPicks(): void
    {
        if ($this->picks()->doesntExist()) {
            return;
        }

        $hasIncomplete = $this->picks()
            ->where(function ($query) {
                $query->whereNull('picked_at')
                    ->orWhere(function ($query2) {
                        $query2->whereNull('gateout_at')
                            ->whereHas('cage', fn ($q) => $q->where('status', '!=', CageStatus::OUT->value));
                    });
            })
            ->exists();

        $newStatus = $hasIncomplete ? 'proses' : 'selesai';

        if ($this->status !== $newStatus) {
            $this->update(['status' => $newStatus]);
        }
    }
}

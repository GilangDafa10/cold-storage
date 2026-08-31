<?php

namespace App\Models;

use App\CageStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InboundOrder extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (InboundOrder $order) {
            if (empty($order->no)) {
                $order->no = static::nextOrderNumber();
            }
        });
    }

    /**
     * Format IN-{YYMMDD}-{urutan 4 digit, reset harian} — konsisten dengan
     * konvensi Cage ID (lihat App\Services\CageIdGenerator & PROGRESS.md
     * Fase 0), tapi murni internal Developer A, tidak ada dependency ke B.
     */
    public static function nextOrderNumber(): string
    {
        $datePart = now()->format('ymd');
        $count = static::where('no', 'like', "IN-{$datePart}-%")->count();
        $sequence = str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);

        return "IN-{$datePart}-{$sequence}";
    }

    protected $fillable = [
        'no',
        'customer_id',
        'supplier',
        'tanggal',
        'container_no',
        'asn_no',
        'estimasi_jumlah',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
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

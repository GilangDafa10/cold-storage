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

    // Separate relations preserve the historical mixed ref_type convention.
    public function inboundReference(): BelongsTo
    {
        return $this->belongsTo(InboundOrder::class, 'ref_id');
    }

    public function pickReference(): BelongsTo
    {
        return $this->belongsTo(Pick::class, 'ref_id');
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
            $order = $this->relationLoaded('inboundReference')
                ? $this->getRelation('inboundReference')
                : InboundOrder::find($this->ref_id);
            $no = $order?->no;

            return $no ?? "Inbound Order #{$this->ref_id}";
        }

        if ($this->ref_type === 'pick') {
            $pick = $this->relationLoaded('pickReference')
                ? $this->getRelation('pickReference')
                : Pick::find($this->ref_id);
            $no = $pick?->outboundOrder?->no;

            return $no ?? "Pick #{$this->ref_id}";
        }

        return "{$this->ref_type} #{$this->ref_id}";
    }

    /**
     * N+1 ditemukan (2026-09-08, investigasi laporan "500 muncul kilat lalu
     * halaman freeze" -- root cause utamanya server `php artisan serve`
     * single-request, lihat PROGRESS.md, tapi tiap query ekstra yang bisa
     * dihindari MEMPERPANJANG waktu request di server yang sudah jadi
     * bottleneck itu): `referenceLabel()` di atas jalanin query terpisah
     * PER BARIS (`InboundOrder::find()` atau `Pick::find()->outboundOrder`).
     * Dipakai di halaman Laporan Movement Log yang bisa nampilin BANYAK
     * baris sekaligus (tabel `stock_movements` numpuk terus seiring
     * operasional jalan -- setiap inbound/putaway/pick/gate-out nulis
     * baris baru) -- N baris jadi N query ekstra kalau tidak di-batch.
     *
     * Method ini resolve SEMUA referensi sekaligus: 1 query `whereIn` untuk
     * semua InboundOrder yang direferensikan + 1 query untuk semua Pick
     * + 1 query outboundOrder -- maksimal 3 query TOTAL berapa pun banyaknya
     * baris, bukan query PER baris. Logic fallback-nya sengaja identik
     * persis dengan `referenceLabel()` individual di atas (baris hilang ->
     * fallback ke bentuk lama, tipe tidak dikenal -> "{tipe} #{id}").
     *
     * `referenceLabel()` individual TETAP ada apa adanya (tidak dihapus)
     * untuk pemakaian lain yang barisnya sedikit (mis.
     * StockMovementsRelationManager, riwayat SATU cage) -- tidak sepadan
     * nambah kerumitan batch-loading di situ.
     *
     * @param  iterable<self>  $movements
     * @return array<int, ?string> Label per id StockMovement.
     */
    public static function preloadReferenceLabels(iterable $movements): array
    {
        $movements = collect($movements);

        $inboundIds = $movements
            ->filter(fn (self $m) => str_contains((string) $m->ref_type, 'InboundOrder'))
            ->pluck('ref_id');

        $pickIds = $movements
            ->filter(fn (self $m) => $m->ref_type === 'pick')
            ->pluck('ref_id');

        $inboundNos = InboundOrder::query()->whereIn('id', $inboundIds)->pluck('no', 'id');

        $pickNos = Pick::query()->whereIn('id', $pickIds)->with('outboundOrder')->get()
            ->mapWithKeys(fn (Pick $pick) => [$pick->id => $pick->outboundOrder?->no]);

        return $movements->mapWithKeys(function (self $m) use ($inboundNos, $pickNos) {
            if (blank($m->ref_type) || blank($m->ref_id)) {
                return [$m->id => null];
            }

            if (str_contains($m->ref_type, 'InboundOrder')) {
                return [$m->id => $inboundNos[$m->ref_id] ?? "Inbound Order #{$m->ref_id}"];
            }

            if ($m->ref_type === 'pick') {
                return [$m->id => $pickNos[$m->ref_id] ?? "Pick #{$m->ref_id}"];
            }

            return [$m->id => "{$m->ref_type} #{$m->ref_id}"];
        })->all();
    }
}

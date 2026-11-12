<?php

namespace App\Services;

use App\Models\CageAsset;
use App\Models\PalletType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Revisi P0 Item 1 (2026-09-22, disetujui user, menggantikan CageIdGenerator
 * lama): generate Cage ID PERMANEN untuk registrasi aset fisik baru --
 * bukan lagi per-inbound. Format "{huruf jenis palet}-{4 digit}" (mis.
 * A-0001) -- huruf dari `pallet_type.letter_prefix` (wajib sudah diisi),
 * 4 digit = urutan PER HURUF (reset per jenis palet, bukan global).
 *
 * Sequence dihitung dari COUNT aset existing untuk huruf itu (pola sama
 * dengan CageIdGenerator lama) -- caller WAJIB retry pendek kalau kena
 * unique constraint (race condition 2 proses generate bersamaan), lihat
 * pemakaian di CageAssetResource.
 */
class CageAssetIdGenerator
{
    /** A durable, locked sequence prevents duplicate identities across customers and deletions. */
    public function generateUntaggedPallet(PalletType $palletType, ?int $ownerCustomerId): CageAsset
    {
        return DB::transaction(function () use ($palletType, $ownerCustomerId): CageAsset {
            $counter = DB::table('pallet_number_sequences')->where('id', 1)->lockForUpdate()->firstOrFail();
            $number = (int) $counter->last_number;
            do {
                if (++$number > 999999) {
                    throw ValidationException::withMessages(['untagged_pallet' => 'Nomor palet sudah mencapai P-999999. Hubungi Supervisor.']);
                }
                $code = 'P-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
            } while (CageAsset::where('kode', $code)->orWhere('barcode', $code)->exists());
            DB::table('pallet_number_sequences')->where('id', 1)->update(['last_number' => $number]);

            return CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $palletType->id,
                'owner_customer_id' => $ownerCustomerId, 'is_untagged_pallet' => true]);
        });
    }

    public function generate(PalletType $palletType): string
    {
        if (! $palletType->letter_prefix) {
            throw new \InvalidArgumentException("Jenis palet '{$palletType->nama}' belum punya kode huruf (letter_prefix) — isi dulu di Master Jenis Palet sebelum generate Cage Asset.");
        }

        $letter = $palletType->letter_prefix;
        $count = CageAsset::where('pallet_type_id', $palletType->id)->count();
        $sequence = str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);

        return "{$letter}-{$sequence}";
    }

    /**
     * Generate massal N aset sekaligus untuk satu jenis palet (kebutuhan
     * eksplisit user: instalasi awal / tambah armada cage) -- hitung nomor
     * awal SEKALI dalam transaksi lalu insert N baris langsung, bukan
     * panggil generate() berulang (hindari overhead & race window per
     * baris). Barcode = kode persis (konvensi sama dengan CageAsset lain).
     *
     * @return Collection<int, CageAsset>
     */
    public function generateBatch(PalletType $palletType, int $count): Collection
    {
        if ($count < 1) {
            throw new \InvalidArgumentException('Jumlah generate massal harus minimal 1.');
        }

        if (! $palletType->letter_prefix) {
            throw new \InvalidArgumentException("Jenis palet '{$palletType->nama}' belum punya kode huruf (letter_prefix) — isi dulu di Master Jenis Palet sebelum generate Cage Asset.");
        }

        return DB::transaction(function () use ($palletType, $count) {
            // PostgreSQL (production) menolak `FOR UPDATE` digabung dengan
            // fungsi agregat (COUNT) -- "FOR UPDATE is not allowed with
            // aggregate functions" -- SQLite (dipakai test suite) diam-diam
            // MENGIZINKAN kombinasi itu, jadi bug ini lolos dari 521 test
            // yang hijau dan baru ketauan di production (2026-09-22,
            // laporan user: generate massal error 500). Fix: kunci baris
            // `pallet_types`-nya sendiri sebagai mutex (serialize concurrent
            // generateBatch() untuk jenis palet yang SAMA), baru hitung
            // COUNT biasa TANPA lock -- aman karena akses konkuren sudah
            // diserialisasi lewat lock baris pallet_type di atas.
            $lockedPalletType = PalletType::where('id', $palletType->id)->lockForUpdate()->firstOrFail();
            $letter = $lockedPalletType->letter_prefix;
            $startingCount = CageAsset::where('pallet_type_id', $palletType->id)->count();

            $created = collect();

            for ($i = 1; $i <= $count; $i++) {
                $sequence = str_pad((string) ($startingCount + $i), 4, '0', STR_PAD_LEFT);
                $kode = "{$letter}-{$sequence}";

                $created->push(CageAsset::create([
                    'kode' => $kode,
                    'barcode' => $kode,
                    'pallet_type_id' => $palletType->id,
                ]));
            }

            return $created;
        });
    }
}

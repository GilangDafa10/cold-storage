<?php

namespace App\Services;

use App\Models\CageAsset;
use App\Models\PalletType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Permanent asset identities share a durable C/P sequence across pallet types. */
class CageAssetIdGenerator
{
    public function generateUntaggedPallet(PalletType $palletType, ?int $ownerCustomerId = null): CageAsset
    {
        if ($palletType->assetCodePrefix() !== 'P') {
            throw ValidationException::withMessages(['untagged_pallet_type_id' => 'Pilih jenis palet plastik dengan kode aset P di Master Data → Jenis Palet.']);
        }

        return DB::transaction(function () use ($palletType, $ownerCustomerId): CageAsset {
            $code = $this->reserve('P', 1)[0];

            return CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $palletType->id,
                'owner_customer_id' => $ownerCustomerId, 'is_untagged_pallet' => true]);
        });
    }

    public function generate(PalletType $palletType): string
    {
        return $this->reserve($this->prefix($palletType), 1)[0];
    }

    /** @return Collection<int, CageAsset> */
    public function generateBatch(PalletType $palletType, int $count): Collection
    {
        if ($count < 1) {
            throw new \InvalidArgumentException('Jumlah generate massal harus minimal 1.');
        }

        return DB::transaction(function () use ($palletType, $count): Collection {
            return collect($this->reserve($this->prefix($palletType), $count))->map(fn (string $code) => CageAsset::create([
                'kode' => $code, 'barcode' => $code, 'pallet_type_id' => $palletType->id,
            ]));
        });
    }

    private function prefix(PalletType $palletType): string
    {
        $prefix = $palletType->assetCodePrefix();
        if (! in_array($prefix, ['C', 'P'], true)) {
            throw ValidationException::withMessages(['pallet_type_id' => 'Pilih kode aset C (cage besi) atau P (palet plastik) di Master Data → Jenis Palet terlebih dahulu.']);
        }

        return $prefix;
    }

    /** @return array<int, string> */
    private function reserve(string $prefix, int $count): array
    {
        return DB::transaction(function () use ($prefix, $count): array {
            $counter = DB::table('asset_number_sequences')->where('prefix', $prefix)->lockForUpdate()->firstOrFail();
            $number = (int) $counter->last_number;
            $codes = [];
            while (count($codes) < $count) {
                if (++$number > 99999) {
                    throw ValidationException::withMessages(['pallet_type_id' => 'Nomor aset '.$prefix.' sudah mencapai '.$prefix.'99999. Hubungi Supervisor.']);
                }
                $code = $prefix.str_pad((string) $number, 5, '0', STR_PAD_LEFT);
                if (! CageAsset::where('kode', $code)->orWhere('barcode', $code)->exists()) {
                    $codes[] = $code;
                }
            }
            DB::table('asset_number_sequences')->where('prefix', $prefix)->update(['last_number' => $number]);

            return $codes;
        });
    }
}

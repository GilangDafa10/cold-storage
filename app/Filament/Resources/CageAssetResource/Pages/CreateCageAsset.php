<?php

namespace App\Filament\Resources\CageAssetResource\Pages;

use App\Filament\Resources\CageAssetResource;
use App\Models\PalletType;
use App\Services\CageAssetIdGenerator;
use Filament\Resources\Pages\CreateRecord;

class CreateCageAsset extends CreateRecord
{
    protected static string $resource = CageAssetResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Tambahkan cage asset dan lengkapi informasi yang diperlukan.';
    }

    /**
     * Kode & barcode SELALU digenerate di sini (tidak pernah dari input
     * form) — konsisten dengan Cage ID lama yang juga tidak pernah diisi
     * manual, cuma sekarang generate-nya terjadi sekali di registrasi
     * aset, bukan tiap inbound.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $palletType = PalletType::findOrFail($data['pallet_type_id']);
        $kode = app(CageAssetIdGenerator::class)->generate($palletType);

        $data['kode'] = $kode;
        $data['barcode'] = $kode;

        return $data;
    }
}

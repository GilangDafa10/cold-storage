<?php

namespace App\Filament\Resources\LocationResource\Pages;

use App\Filament\Resources\LocationResource;
use App\Models\Location;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateLocation extends CreateRecord
{
    protected static string $resource = LocationResource::class;

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Tambahkan lokasi dan lengkapi informasi yang diperlukan.';
    }

    /** Kode titik lantai disusun otomatis dari kamar, baris dan kolom. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['kode'] = Location::composeKode($data['chamber'], $data['baris'], $data['kolom']);

        if (Location::where(fn ($q) => $q->where('kode', $data['kode'])->orWhere('legacy_kode', $data['kode']))->exists()) {
            throw ValidationException::withMessages([
                'data.kolom' => "Lokasi {$data['kode']} sudah ada.",
            ]);
        }
        $data['baris'] = sprintf('%02d', (int) $data['baris']);

        return $data;
    }
}

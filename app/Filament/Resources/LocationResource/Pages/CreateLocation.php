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

    /** Kode disusun otomatis dari Kamar + Level (revisi P2-5), tidak pernah diketik manual. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['kode'] = Location::composeKode($data['chamber'], $data['level']);

        if (Location::where('kode', $data['kode'])->exists()) {
            throw ValidationException::withMessages([
                'data.level' => "Lokasi {$data['kode']} sudah ada.",
            ]);
        }
        $data['level'] = (string) (int) $data['level'];

        return $data;
    }
}

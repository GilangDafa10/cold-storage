<?php

namespace App\Filament\Resources\CageResource\Pages;

use App\Filament\Pages\InboundData;
use App\Filament\Resources\CageResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewCage extends ViewRecord
{
    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen wms-cage-screen'];

    protected static string $resource = CageResource::class;

    protected static string $view = 'filament.resources.cage-resource.pages.view-cage';

    public function getTitle(): string
    {
        return 'Detail Cage';
    }

    public function getSubheading(): string
    {
        return 'Rincian satu siklus isi cage beserta dokumen penerimaan dan riwayat pergerakannya.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('kembaliKeDaftar')
                ->label('Data Inbound')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(InboundData::getUrl(['cage' => $this->getRecord()->id])),
            // Revisi P0 Item 1 (2026-09-22): label sekarang milik
            // CageAsset (aset permanen), bukan Cage (isi/stok) lagi --
            // tombol reprint di sini mengarah ke label ASET-nya, dipakai
            // untuk kasus tag fisik rusak/hilang, bukan cetak baru rutin.
            ...CageResource::drawerActions($this->getRecord()),
        ];
    }
}

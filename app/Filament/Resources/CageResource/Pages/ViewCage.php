<?php

namespace App\Filament\Resources\CageResource\Pages;

use App\Filament\Resources\CageResource;
use App\Models\Cage;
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
                ->label('Daftar Cage')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(CageResource::getUrl('index')),
            // Revisi P0 Item 1 (2026-09-22): label sekarang milik
            // CageAsset (aset permanen), bukan Cage (isi/stok) lagi --
            // tombol reprint di sini mengarah ke label ASET-nya, dipakai
            // untuk kasus tag fisik rusak/hilang, bukan cetak baru rutin.
            Actions\Action::make('cetakLabel')
                ->label('Cetak Label')
                ->icon('heroicon-o-printer')
                ->visible(fn (Cage $record) => $record->cage_asset_id !== null)
                ->url(fn (Cage $record) => route('cage-assets.label', $record->cage_asset_id))
                ->openUrlInNewTab(),
        ];
    }
}

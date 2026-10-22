<?php

namespace App\Filament\Resources\LocationResource\Pages;

use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Imports\LocationImporter;
use App\Filament\Pages\RoomMap;
use App\Filament\Resources\LocationResource;
use App\Filament\Resources\Pages\MasterDataListRecords;
use App\Models\Location;
use App\Services\LocationBatchGenerator;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;

class ListLocations extends MasterDataListRecords
{
    use OpensRecordDrawers;

    protected static string $resource = LocationResource::class;

    protected static string $view = 'filament.resources.master-data.list-records';

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Kelola kamar, baris, kolom, kapasitas tumpukan, dan peta gudang.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('warehouse')->label('Warehouse')->color('primary')->url(fn () => RoomMap::getUrl()),
            Actions\CreateAction::make()->label('+ Lokasi')->modalHeading('Tambah Lokasi')
                ->extraModalFooterActions([$this->generateLocationsAction()])
                ->mutateFormDataUsing(function (array $data): array {
                    $data['kode'] = Location::composeKode($data['chamber'], $data['baris'], $data['kolom']);
                    $data['baris'] = sprintf('%02d', (int) $data['baris']);

                    return $data;
                }),
            Actions\ImportAction::make()
                ->authorize(fn (): bool => LocationResource::canCreate())
                ->label('Import')
                ->color('warning')
                ->modalHeading('Import CSV — Lokasi')
                ->modalDescription('Unggah CSV dan cocokkan kolomnya. Lokasi yang sudah ada diperbarui berdasarkan kode; kapasitas kosong mempertahankan kapasitas lama.')
                ->modalWidth('3xl')
                ->stickyModalHeader()
                ->stickyModalFooter()
                ->importer(LocationImporter::class),
        ];
    }

    protected function generateLocationsAction(): Actions\Action
    {
        return Actions\Action::make('generateMassal')
            ->label('Generate Massal')
            ->color('gray')
            ->modalHeading('Generate lokasi massal')
            ->modalDescription('Buat lokasi untuk satu kamar sekaligus. Kode yang sudah terdaftar akan dilewati.')
            ->modalSubmitActionLabel('Generate lokasi')
            ->modalWidth('2xl')
            ->stickyModalHeader()
            ->stickyModalFooter()
            ->icon('heroicon-o-squares-plus')
            ->form([
                Forms\Components\TextInput::make('kamar')
                    ->label('Kamar')->required()->maxLength(50)->regex(Location::ROOM_NUMBER_PATTERN)
                    ->validationMessages(['regex' => 'Gunakan nomor kamar, contoh 1, tanpa awalan huruf atau nol.'])
                    ->helperText('Contoh: 1'),
                Forms\Components\TextInput::make('jumlah_baris')
                    ->label('Jumlah Baris')->required()->numeric()->integer()->minValue(1)->maxValue(99),
                Forms\Components\TextInput::make('jumlah_kolom')
                    ->label('Jumlah Kolom')->required()->numeric()->integer()->minValue(1)->maxValue(99),
                Forms\Components\TextInput::make('kapasitas')
                    ->label('Kapasitas default (cage per lokasi)')->default(10)->numeric()->integer()->minValue(1)
                    ->placeholder('Tidak dibatasi')
                    ->helperText('Kosongkan = tidak dibatasi.'),
            ])
            ->action(function (array $data): void {
                $hasil = app(LocationBatchGenerator::class)
                    ->generate($data['kamar'], (int) $data['jumlah_baris'], (int) $data['jumlah_kolom'], filled($data['kapasitas'] ?? null) ? (int) $data['kapasitas'] : null);

                Notification::make()
                    ->success()
                    ->title($hasil['created'].' lokasi dibuat'.($hasil['skipped'] ? ', '.$hasil['skipped'].' sudah ada (dilewati)' : ''))
                    ->body($hasil['created'] ? 'Kode: '.$hasil['kode'][0].' s.d. '.end($hasil['kode']) : null)
                    ->send();
            })->authorize(fn (): bool => LocationResource::canCreate());
    }
}

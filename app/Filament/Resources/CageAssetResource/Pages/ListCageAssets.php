<?php

namespace App\Filament\Resources\CageAssetResource\Pages;

use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Imports\CageAssetImporter;
use App\Filament\Resources\CageAssetResource;
use App\Filament\Resources\Pages\MasterDataListRecords;
use App\Models\CageAsset;
use App\Models\PalletType;
use App\Services\CageAssetIdGenerator;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;

class ListCageAssets extends MasterDataListRecords
{
    use OpensRecordDrawers;

    protected static string $resource = CageAssetResource::class;

    protected static string $view = 'filament.resources.master-data.list-records';

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Kelola identitas cage fisik, kondisi aset, dan label barcode.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('generateMassal')
                ->label('Generate')->authorize(fn (): bool => CageAssetResource::canCreate())
                ->color('info')
                ->modalHeading('Generate cage asset massal')
                ->modalDescription('Buat aset milik Kent berdasarkan jenis palet. Kode dan barcode dibuat otomatis; aset customer didaftarkan melalui + Cage.')
                ->modalSubmitActionLabel('Generate cage asset')
                ->modalWidth('2xl')
                ->stickyModalHeader()
                ->stickyModalFooter()
                ->icon('heroicon-o-squares-plus')
                ->form([
                    Forms\Components\Select::make('pallet_type_id')
                        ->label('Jenis Palet')
                        ->options(fn () => PalletType::whereIn('asset_code_prefix', ['C', 'P'])->pluck('nama', 'id'))
                        ->helperText('Atur kode C (cage besi) atau P (palet plastik) di Jenis Palet terlebih dahulu.')
                        ->required()
                        ->searchable(),
                    Forms\Components\TextInput::make('jumlah')
                        ->label('Jumlah')
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->maxValue(500)
                        ->required(),
                ])
                ->action(function (array $data) {
                    $palletType = PalletType::findOrFail($data['pallet_type_id']);
                    $created = app(CageAssetIdGenerator::class)->generateBatch($palletType, (int) $data['jumlah']);

                    Notification::make()
                        ->success()
                        ->title(count($created).' Cage Asset berhasil dibuat')
                        ->body('Kode: '.$created->first()->kode.' s.d. '.$created->last()->kode)
                        ->actions([
                            Action::make('cetakBatch')
                                ->label('Cetak Semua Label')
                                ->url(route('cage-assets.label-batch', ['ids' => $created->pluck('id')->all()]), shouldOpenInNewTab: true)
                                ->button(),
                        ])
                        ->persistent()
                        ->send();
                }),
            Actions\ImportAction::make()
                ->authorize(fn (): bool => CageAssetResource::canCreate())
                ->label('Import')
                ->color('warning')
                ->modalHeading('Import Cage Asset')
                ->modalDescription('Petakan Kode aset untuk mempertahankan kode fisik client, atau Nomor Lama untuk membuat kode baru. Jenis palet menerima kode atau nama master. Tare individual hanya dapat diisi Supervisor; aset yang masih berisi barang tetap dilindungi.')
                ->modalWidth('3xl')
                ->stickyModalHeader()
                ->stickyModalFooter()
                ->importer(CageAssetImporter::class),
            Actions\CreateAction::make()->label('+ Cage')->modalHeading('Tambah Cage Asset')
                ->mutateFormDataUsing(fn (array $data): array => CageAssetResource::prepareNewAssetData($data))
                ->successNotification(fn (CageAsset $record): Notification => CageAssetResource::createdNotification($record))
                ->after(fn () => $this->resetPage()),
        ];
    }
}

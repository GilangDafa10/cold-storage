<?php

namespace App\Filament\Resources\LocationResource\Pages;

use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Imports\LocationImporter;
use App\Filament\Pages\RoomMap;
use App\Filament\Resources\LocationResource;
use App\Filament\Resources\Pages\MasterDataListRecords;
use App\Models\Location;
use App\Services\LocationBatchGenerator;
use App\UserRole;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;

class ListLocations extends MasterDataListRecords
{
    use OpensRecordDrawers;

    protected static string $resource = LocationResource::class;

    protected static string $view = 'filament.resources.master-data.list-records';

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen kent-master-locations'];

    public function getSubheading(): string
    {
        return 'Kelola petak blok, posisi rak, kapasitas, dan lokasi lama.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('warehouse')->label('Warehouse')->color('primary')->url(fn () => RoomMap::getUrl()),
            Actions\CreateAction::make()->label('+ Lokasi')->modalHeading('Tambah Lokasi')
                ->extraModalFooterActions([$this->generateLocationsAction()])
                ->mutateFormDataUsing(function (array $data): array {
                    return LocationResource::normalizeCoordinates($data);
                }),
            Actions\ImportAction::make()
                ->authorize(fn (): bool => LocationResource::canCreate())
                ->label('Import')
                ->color('warning')
                ->modalHeading('Import CSV — Lokasi')
                ->modalDescription('Unggah CSV lokasi lantai atau rak dan cocokkan kolomnya. Ekspor sheet Excel tanpa baris catatan/contoh sebagai CSV terlebih dahulu. Koordinat existing tidak dipindahkan; kapasitas kosong mempertahankan nilai lama. Konfigurasi rak hanya Supervisor.')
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
            ->modalDescription('Buat petak per blok atau posisi rak. Koordinat yang sudah ada dilewati tanpa mengubah kapasitas atau isinya.')
            ->modalSubmitActionLabel('Generate lokasi')
            ->modalWidth('2xl')
            ->stickyModalHeader()
            ->stickyModalFooter()
            ->icon('heroicon-o-squares-plus')
            ->form([
                Forms\Components\Select::make('format')->label('Format lokasi')->required()->live()->default('block')
                    ->options(fn () => ['block' => 'Petak blok'] + (auth()->user()?->role === UserRole::SUPERVISOR ? ['rack' => 'Posisi rak'] : []) + ['legacy' => 'Baris–kolom (lama)']),
                Forms\Components\TextInput::make('kamar')
                    ->label('Kamar')->required()->maxLength(50)->regex(Location::ROOM_NUMBER_PATTERN)
                    ->validationMessages(['regex' => 'Gunakan nomor kamar, contoh 1, tanpa awalan huruf atau nol.'])
                    ->helperText('Contoh: 1'),
                Forms\Components\TextInput::make('blok')->label('Blok')->maxLength(1)->regex('/^[A-HJ-NP-Z]$/iD')
                    ->visible(fn (Forms\Get $get) => $get('format') === 'block')->required(fn (Forms\Get $get) => $get('format') === 'block'),
                Forms\Components\TextInput::make('nomor_awal')->label('Nomor petak awal')->integer()->minValue(1)->maxValue(99)->default(1)
                    ->visible(fn (Forms\Get $get) => $get('format') === 'block')->required(fn (Forms\Get $get) => $get('format') === 'block'),
                Forms\Components\TextInput::make('nomor_akhir')->label('Nomor petak akhir')->integer()->minValue(1)->maxValue(99)->gte('nomor_awal')
                    ->visible(fn (Forms\Get $get) => $get('format') === 'block')->required(fn (Forms\Get $get) => $get('format') === 'block')
                    ->helperText('Nomor ganjil berada di depan, genap di belakang. Gunakan rentang sesuai denah.'),
                Forms\Components\TextInput::make('rak')->label('Kode rak')->maxLength(1)->regex('/^[A-HJ-NP-Z]$/iD')
                    ->visible(fn (Forms\Get $get) => $get('format') === 'rack')->required(fn (Forms\Get $get) => $get('format') === 'rack'),
                Forms\Components\TextInput::make('jumlah_level')->label('Jumlah level rak')->integer()->minValue(1)->maxValue(99)
                    ->visible(fn (Forms\Get $get) => $get('format') === 'rack')->required(fn (Forms\Get $get) => $get('format') === 'rack'),
                Forms\Components\TextInput::make('batas_beban')->label('Batas beban per posisi (kg)')->numeric()->gt(0)->maxValue(99999999.99)->rules(['decimal:0,2'])
                    ->visible(fn (Forms\Get $get) => $get('format') === 'rack')
                    ->helperText('Satu posisi untuk satu palet. Kosongkan jika belum ada data vendor; posisi dibuat Tidak Dapat Digunakan.'),
                Forms\Components\TextInput::make('jumlah_baris')
                    ->label('Jumlah Baris')->numeric()->integer()->minValue(1)->maxValue(99)
                    ->visible(fn (Forms\Get $get) => $get('format') === 'legacy')->required(fn (Forms\Get $get) => $get('format') === 'legacy'),
                Forms\Components\TextInput::make('jumlah_kolom')
                    ->label('Jumlah Kolom')->numeric()->integer()->minValue(1)->maxValue(99)
                    ->visible(fn (Forms\Get $get) => $get('format') !== 'block')->required(fn (Forms\Get $get) => $get('format') !== 'block'),
                Forms\Components\TextInput::make('kapasitas')
                    ->label('Kapasitas default (cage per lokasi)')->default(10)->numeric()->integer()->minValue(1)
                    ->placeholder('Tidak dibatasi')
                    ->helperText('Kosongkan = tidak dibatasi.')
                    ->visible(fn (Forms\Get $get) => $get('format') !== 'rack'),
            ])
            ->action(function (array $data): void {
                $format = $data['format'];
                abort_unless(in_array($format, ['block', 'rack', 'legacy'], true), 422);
                abort_if($format === 'rack' && auth()->user()?->role !== UserRole::SUPERVISOR, 403);
                $generator = app(LocationBatchGenerator::class);
                $capacity = filled($data['kapasitas'] ?? null) ? (int) $data['kapasitas'] : null;
                $hasil = match ($format) {
                    'block' => $generator->generateBlock($data['kamar'], $data['blok'], (int) $data['nomor_awal'], (int) $data['nomor_akhir'], $capacity),
                    'rack' => $generator->generateRack($data['kamar'], $data['rak'], (int) $data['jumlah_kolom'], (int) $data['jumlah_level'], filled($data['batas_beban'] ?? null) ? (float) $data['batas_beban'] : null),
                    default => $generator->generate($data['kamar'], (int) $data['jumlah_baris'], (int) $data['jumlah_kolom'], $capacity),
                };

                Notification::make()
                    ->success()
                    ->title($hasil['created'].' lokasi dibuat'.($hasil['skipped'] ? ', '.$hasil['skipped'].' sudah ada (dilewati)' : ''))
                    ->body($hasil['created'] ? 'Kode: '.$hasil['kode'][0].' s.d. '.end($hasil['kode']) : null)
                    ->send();
            })->authorize(fn (): bool => LocationResource::canCreate());
    }
}

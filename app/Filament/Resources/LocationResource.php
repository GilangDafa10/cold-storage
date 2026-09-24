<?php

namespace App\Filament\Resources;

use App\CageStatus;
use App\Filament\Imports\LocationImporter;
use App\Filament\Resources\LocationResource\Pages;
use App\Filament\Support\GuardedDelete;
use App\Models\Location;
use App\Services\LocationBatchGenerator;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class LocationResource extends Resource
{
    protected static ?string $model = Location::class;

    protected static ?string $navigationIcon = 'heroicon-o-map-pin';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Lokasi';

    protected static ?string $modelLabel = 'Lokasi';

    protected static ?string $pluralModelLabel = 'Lokasi';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                // Revisi P2-5 (spek 4.4): kode dua tingkat Kamar -> Level
                // ("4K-L1"), disusun OTOMATIS dari kamar + level saat
                // dibuat -- tidak diketik manual. Saat edit, kode/kamar/
                // level dikunci: barcode rak fisik sudah terpasang dan
                // Scan Putaway mencari lokasi lewat kode ini. `baris` tidak
                // dipakai lagi (kolom tetap ada, nullable, untuk data lama).
                Forms\Components\TextInput::make('chamber')
                    ->label('Kamar')
                    ->helperText('Huruf besar/angka, contoh: 4K')
                    ->required()
                    ->maxLength(50)
                    ->regex('/^[A-Z0-9]+$/')
                    ->dehydrateStateUsing(fn (?string $state) => strtoupper((string) $state))
                    ->live(onBlur: true)
                    ->disabledOn('edit'),
                Forms\Components\TextInput::make('level')
                    ->label('Level')
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->live(onBlur: true)
                    ->disabledOn('edit'),
                Forms\Components\TextInput::make('kode')
                    ->label('Kode Lokasi')
                    ->helperText('Otomatis dari Kamar + Level (contoh 4K-L1). Kunci lookup saat scan putaway — unik.')
                    ->disabled()
                    ->dehydrated(false)
                    ->placeholder(fn (Get $get) => filled($get('chamber')) && filled($get('level'))
                        ? Location::composeKode((string) $get('chamber'), $get('level'))
                        : 'Isi Kamar dan Level'),
                Forms\Components\TextInput::make('kapasitas')
                    ->label('Kapasitas (cage)')
                    ->helperText('Default 1 cage per lokasi kecuali dikonfigurasi lain')
                    ->required()
                    ->numeric()
                    ->minValue(1)
                    ->default(1),
                Forms\Components\Select::make('status')
                    ->label('Blocked?')
                    ->helperText('"Kosong"/"Terisi" dihitung otomatis dari okupansi cage — bukan diisi manual di sini. Tandai "Blocked" cuma untuk lokasi rusak/maintenance yang sengaja dikecualikan dari saran putaway (prd.md §4.4).')
                    ->options([
                        'normal' => 'Normal',
                        'blocked' => 'Blocked',
                    ])
                    ->required()
                    ->default('normal'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Review #1 D-6: butuh hitungan cage yang menempati untuk
            // menentukan kosong/terisi — lihat Location::occupancyStatus().
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('occupyingCages'))
            ->columns([
                Tables\Columns\TextColumn::make('kode')
                    ->searchable(),
                Tables\Columns\TextColumn::make('chamber')
                    ->searchable(),
                Tables\Columns\TextColumn::make('baris')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('level')
                    ->searchable(),
                Tables\Columns\TextColumn::make('kapasitas')
                    ->numeric()
                    ->sortable(),
                // Review #1 D-6: dulu nampilkan raw status "aktif" untuk
                // SEMUA lokasi (termasuk yang sudah penuh) — sekarang
                // 3-state kosong/terisi/blocked sesuai prd.md §4.4.
                Tables\Columns\TextColumn::make('occupancy_status')
                    ->label('Status')
                    ->state(fn (Location $record) => $record->occupancyStatus())
                    ->formatStateUsing(fn (string $state) => Location::occupancyStatusLabel($state))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'kosong' => 'success',
                        'terisi' => 'warning',
                        'blocked' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('occupancy_status')
                    ->label('Status')
                    ->options([
                        'kosong' => 'Kosong',
                        'terisi' => 'Terisi',
                        'blocked' => 'Blocked',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (blank($value)) {
                            return $query;
                        }

                        if ($value === 'blocked') {
                            return $query->where('status', 'blocked');
                        }

                        // "kosong"/"terisi" dibandingkan terhadap kapasitas
                        // lewat subquery correlated langsung di WHERE --
                        // BUKAN referensi ke alias `occupying_cages_count`
                        // dari withCount() di atas, karena Postgres/MySQL
                        // sama-sama tidak izinkan alias SELECT dipakai di
                        // WHERE (beda dari ORDER BY/GROUP BY).
                        $comparator = $value === 'kosong' ? '<' : '>=';

                        return $query->where('status', '!=', 'blocked')
                            ->whereRaw(
                                "(select count(*) from cages where cages.location_id = locations.id and cages.status != ?) {$comparator} locations.kapasitas",
                                [CageStatus::OUT->value]
                            );
                    }),
            ])
            ->headerActions([
                // Revisi P2-6 (spek 4.4): pilih kamar + jumlah level, semua
                // kode 4K-L1 ... 4K-Lx dibuat sekaligus (idempoten).
                Tables\Actions\Action::make('generateMassal')
                    ->label('Generate Massal')
                    ->icon('heroicon-o-squares-plus')
                    ->form([
                        Forms\Components\TextInput::make('kamar')
                            ->label('Kamar')->required()->maxLength(50)->regex('/^[A-Za-z0-9]+$/')
                            ->helperText('Contoh: 4K'),
                        Forms\Components\TextInput::make('jumlah_level')
                            ->label('Jumlah Level')->required()->numeric()->integer()->minValue(1)->maxValue(100),
                        Forms\Components\TextInput::make('kapasitas')
                            ->label('Kapasitas default (cage per lokasi)')->required()->numeric()->integer()->minValue(1)->default(1),
                    ])
                    ->action(function (array $data): void {
                        $hasil = app(LocationBatchGenerator::class)
                            ->generate($data['kamar'], (int) $data['jumlah_level'], (int) $data['kapasitas']);

                        Notification::make()
                            ->success()
                            ->title($hasil['created'].' lokasi dibuat'.($hasil['skipped'] ? ', '.$hasil['skipped'].' sudah ada (dilewati)' : ''))
                            ->body($hasil['created'] ? 'Kode: '.$hasil['kode'][0].' s.d. '.end($hasil['kode']) : null)
                            ->send();
                    }),
                Tables\Actions\ImportAction::make()
                    ->label('Import CSV')
                    ->importer(LocationImporter::class),
            ])
            ->actions([
                Tables\Actions\Action::make('cetakLabel')
                    ->label('Cetak Label')
                    ->icon('heroicon-o-printer')
                    ->url(fn (Location $record) => route('locations.label', $record))
                    ->openUrlInNewTab(),
                Tables\Actions\EditAction::make(),
                GuardedDelete::action(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('cetakLabel')
                        ->label('Cetak Label')
                        ->icon('heroicon-o-printer')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, $livewire): void {
                            $max = config('print.label_location.max_batch');

                            if ($records->count() > $max) {
                                Notification::make()->danger()
                                    ->title("Maksimal {$max} label per cetak")
                                    ->body('Pilih lebih sedikit lokasi lalu ulangi.')->send();

                                return;
                            }

                            $livewire->js('window.open('.json_encode(route('locations.label-batch', ['ids' => $records->pluck('id')->all()])).', "_blank")');
                        }),
                    GuardedDelete::bulkAction(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLocations::route('/'),
            'create' => Pages\CreateLocation::route('/create'),
            'edit' => Pages\EditLocation::route('/{record}/edit'),
        ];
    }
}

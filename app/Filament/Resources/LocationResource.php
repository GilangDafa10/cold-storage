<?php

namespace App\Filament\Resources;

use App\CageStatus;
use App\Filament\Resources\LocationResource\Pages;
use App\Filament\Resources\LocationResource\RelationManagers;
use App\Filament\Support\GuardedDelete;
use App\Models\Location;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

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
                Forms\Components\TextInput::make('kode')
                    ->label('Kode Lokasi')
                    ->helperText('Kunci lookup saat scan barcode putaway — wajib unik')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('chamber')
                    ->label('Chamber')
                    ->required()
                    ->maxLength(255),
                Forms\Components\TextInput::make('baris')
                    ->label('Baris')
                    ->maxLength(255),
                Forms\Components\TextInput::make('level')
                    ->label('Level')
                    ->maxLength(255),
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
                    ->searchable(),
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
                Tables\Actions\ImportAction::make()
                    ->label('Import CSV')
                    ->importer(\App\Filament\Imports\LocationImporter::class),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                GuardedDelete::action(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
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

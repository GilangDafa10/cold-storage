<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PalletTypeResource\Pages;
use App\Filament\Resources\PalletTypeResource\RelationManagers;
use App\Filament\Support\GuardedDelete;
use App\Models\PalletType;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class PalletTypeResource extends Resource
{
    protected static ?string $model = PalletType::class;

    protected static ?string $navigationIcon = 'heroicon-o-archive-box';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Jenis Palet';

    protected static ?string $modelLabel = 'Jenis Palet';

    protected static ?string $pluralModelLabel = 'Jenis Palet';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('nama')
                    ->label('Nama Jenis Palet')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('tare_kg')
                    ->label('Berat Tare (kg)')
                    ->helperText('Dipakai untuk auto-deduct saat penimbangan cage: net_kg = gross_kg - tare_kg')
                    ->required()
                    ->numeric()
                    ->suffix('kg'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('nama')
                    ->searchable(),
                // Review 3 S3 (2026-09-08): reviewer eksternal lihat kolom
                // ini menampilkan "20" polos (tanpa desimal) sementara
                // dropdown Jenis Palet di Penimbangan menampilkan
                // "Tare: 20.00 kg" -- 2 desimal eksplisit menyamakan
                // keduanya (lihat AppServiceProvider::boot() untuk fix
                // pemisah desimal koma vs titik-nya).
                Tables\Columns\TextColumn::make('tare_kg')
                    ->label('Berat Tare (kg)')
                    ->numeric(2)
                    ->sortable(),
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
                //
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
            'index' => Pages\ListPalletTypes::route('/'),
            'create' => Pages\CreatePalletType::route('/create'),
            'edit' => Pages\EditPalletType::route('/{record}/edit'),
        ];
    }
}

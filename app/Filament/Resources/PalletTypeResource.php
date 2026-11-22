<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PalletTypeResource\Pages;
use App\Filament\Support\GuardedDelete;
use App\Models\PalletType;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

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
                Forms\Components\Section::make('Informasi jenis palet')
                    ->columnSpanFull()
                    ->description('Identitas palet, awalan kode, dan berat kosong.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\TextInput::make('kode')->label('Kode jenis palet')->maxLength(255)->unique(ignoreRecord: true),
                        Forms\Components\TextInput::make('dimensions_cm')->label('Dimensi (cm)')->maxLength(255),
                        Forms\Components\TextInput::make('physical_quantity')->label('Jumlah fisik hasil opname')->integer()->minValue(0)->maxValue(1000000),
                        Forms\Components\Textarea::make('notes')->label('Catatan')->maxLength(5000)->columnSpanFull(),
                        Forms\Components\TextInput::make('nama')
                            ->label('Nama Jenis Palet')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        Forms\Components\Select::make('asset_code_prefix')
                            ->label('Jenis Kode Aset Baru')
                            ->options(['C' => 'C — Cage besi', 'P' => 'P — Palet plastik'])
                            ->formatStateUsing(fn (?string $state, ?PalletType $record) => $state ?? $record?->assetCodePrefix())
                            ->required()->in(['C', 'P'])
                            ->helperText('C00001 / P00001. Urutan dibagi per jenis aset; nomor aset lama tetap berlaku.'),
                        Forms\Components\TextInput::make('tare_kg')
                            ->label('Berat Tare (kg)')
                            ->helperText('Acuan jenis palet; digunakan untuk isi otomatis jika diaktifkan dan tare individual belum ada.')
                            ->required()
                            ->numeric()->minValue(0)->maxValue(999999.99)->rules(['decimal:0,2'])
                            ->suffix('kg'),
                        Forms\Components\TextInput::make('tare_min_kg')->label('Tare min')->numeric()->minValue(0)->maxValue(999999.99)->rules(['decimal:0,2'])->suffix('kg')->nullable()
                            ->helperText('Batas peringatan saja; hasil timbang di luar batas tetap boleh disimpan.'),
                        Forms\Components\TextInput::make('tare_max_kg')->label('Tare max')->numeric()->minValue(0)->maxValue(999999.99)->rules(['decimal:0,2'])->suffix('kg')->nullable()
                            ->rules([fn (Forms\Get $get) => function (string $attribute, $value, \Closure $fail) use ($get): void {
                                if (filled($value) && filled($get('tare_min_kg')) && (float) $value < (float) $get('tare_min_kg')) {
                                    $fail('Tare max harus sama atau lebih besar dari tare min.');
                                }
                            }]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->withoutRecordDrawer()
            ->actionsColumnLabel('Aksi')->actionsAlignment('center')
            ->heading(null)
            ->emptyStateHeading('Tidak ada jenis palet sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter, atau tambahkan data baru melalui tombol + Jenis Palet.')
            ->emptyStateIcon('heroicon-o-folder-open')
            ->searchPlaceholder('Cari jenis palet')
            ->filtersFormWidth('lg')
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            ->columns([
                Tables\Columns\TextColumn::make('nama')
                    ->color('primary')
                    ->weight('semibold')
                    ->wrap()
                    ->searchable(),
                Tables\Columns\TextColumn::make('asset_code_prefix')
                    ->label('Kode Aset Baru')
                    ->placeholder('—')
                    ->badge()->color(fn ($state) => match ($state) {
                        'C' => 'success', 'P' => 'info', default => 'gray',
                    }),
                // Review 3 S3 (2026-09-08): reviewer eksternal lihat kolom
                // ini menampilkan "20" polos (tanpa desimal) sementara
                // dropdown Jenis Palet di Penimbangan menampilkan
                // "Tare: 20.00 kg" -- 2 desimal eksplisit menyamakan
                // keduanya (lihat AppServiceProvider::boot() untuk fix
                // pemisah desimal koma vs titik-nya).
                Tables\Columns\TextColumn::make('tare_kg')
                    ->label('Berat Tare (kg)')
                    ->numeric(2)->alignEnd()
                    ->sortable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\EditAction::make()->label('Ubah')->icon('heroicon-o-pencil-square')->color('gray'),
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

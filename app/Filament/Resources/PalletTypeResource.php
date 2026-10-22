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
                        Forms\Components\TextInput::make('nama')
                            ->label('Nama Jenis Palet')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        // Revisi P0 Item 1 (2026-09-22): kode huruf untuk format
                        // Cage ID permanen "{huruf}-{4 digit}" (mis. A-0001) --
                        // exclude I/O/Q (tertukar 1/0), keputusan eksplisit user.
                        // Nullable secara skema (pallet type lama belum punya),
                        // tapi WAJIB diisi sebelum CageAssetIdGenerator bisa
                        // generate aset untuk jenis palet ini.
                        Forms\Components\TextInput::make('letter_prefix')
                            ->label('Kode Huruf Cage')
                            ->helperText('Satu huruf A-Z (kecuali I, O, Q — tertukar dengan angka 1/0). Dipakai di format Cage ID permanen, mis. "A-0001".')
                            ->maxLength(1)
                            ->regex('/^[A-HJ-NP-Z]$/')
                            ->validationMessages([
                                'regex' => 'Huruf A-Z, kecuali I, O, Q.',
                            ])
                            ->formatStateUsing(fn (?string $state) => $state ? strtoupper($state) : $state)
                            ->dehydrateStateUsing(fn (?string $state) => $state ? strtoupper($state) : $state)
                            ->unique(ignoreRecord: true)
                            ->nullable(),
                        Forms\Components\TextInput::make('tare_kg')
                            ->label('Berat Tare (kg)')
                            ->helperText('Berat kosong palet akan dikurangkan dari hasil timbang bruto.')
                            ->required()
                            ->numeric()
                            ->suffix('kg'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->heading(null)
            ->emptyStateHeading('Tidak ada jenis palet sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter, atau tambahkan data baru melalui tombol Tambah Jenis Palet.')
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
                Tables\Columns\TextColumn::make('letter_prefix')
                    ->label('Kode Huruf')
                    ->placeholder('—')
                    ->badge(),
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
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\EditAction::make()->label('Ubah')->color('gray'),
                Tables\Actions\ActionGroup::make([
                    GuardedDelete::action(),
                ])->label('Tindakan lainnya')->tooltip('Tindakan lainnya')->extraAttributes(['aria-label' => 'Tindakan lainnya'])->icon('heroicon-o-ellipsis-horizontal')->color('gray'),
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

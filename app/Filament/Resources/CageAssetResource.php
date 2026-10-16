<?php

namespace App\Filament\Resources;

use App\CageAssetKondisi;
use App\CageStatus;
use App\Filament\Imports\CageAssetImporter;
use App\Filament\Resources\CageAssetResource\Pages;
use App\Filament\Support\GuardedDelete;
use App\Models\CageAsset;
use App\Models\PalletType;
use App\Services\CageAssetIdGenerator;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Revisi P0 Item 1 (2026-09-22, disetujui user): Master Data untuk aset
 * cage fisik PERMANEN — pengganti "Cage ID digenerate tiap inbound" lama.
 * Kode (mis. A-0001) dibuat SEKALI di sini (manual satu-satu, atau
 * "Generate Massal" untuk instalasi awal/tambah armada), dipakai ulang
 * lintas banyak siklus inbound-outbound sepanjang umur fisiknya.
 */
class CageAssetResource extends Resource
{
    protected static ?string $model = CageAsset::class;

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Cage Asset';

    protected static ?string $modelLabel = 'Cage Asset';

    protected static ?string $pluralModelLabel = 'Cage Asset';

    protected static ?int $navigationSort = 6;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas cage')
                    ->columnSpanFull()
                    ->description('Jenis palet, kondisi fisik, dan nomor referensi aset.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        // Kode & barcode SENGAJA tidak ada di form -- selalu
                        // digenerate otomatis (CageAssetIdGenerator), tidak pernah
                        // diketik manual (konsisten dengan Cage ID lama yang juga
                        // tidak pernah diinput manual).
                        Forms\Components\Select::make('pallet_type_id')
                            ->label('Jenis Palet')
                            ->relationship('palletType', 'nama')
                            ->getOptionLabelFromRecordUsing(fn (PalletType $pt) => $pt->letter_prefix
                                ? "{$pt->nama} (kode: {$pt->letter_prefix}, tare {$pt->tare_kg} kg)"
                                : "{$pt->nama} — BELUM ada kode huruf, isi dulu di Master Jenis Palet"
                            )
                            ->disableOptionWhen(fn (PalletType $pt) => ! $pt->letter_prefix)
                            ->searchable()
                            ->required()
                            ->disabledOn('edit')
                            ->helperText('Kode huruf & tare ikut dari jenis palet ini. Tidak bisa diubah setelah aset dibuat.'),
                        Forms\Components\Select::make('kondisi')
                            ->label('Kondisi')
                            ->options(CageAssetKondisi::options())
                            ->default(CageAssetKondisi::BAIK->value)
                            ->required()
                            ->helperText('Hanya kondisi Baik yang bisa dipakai untuk inbound baru. Cage Rusak/Perbaikan yang sedang berisi tetap aman — isinya tidak terpengaruh.'),
                        Forms\Components\TextInput::make('nomor_lama')
                            ->label('Nomor Lama (opsional)')
                            ->helperText('Referensi nomor cage dari Excel atau pencatatan manual sebelum memakai sistem ini.')
                            ->maxLength(255),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withExists(['cages as has_active_contents' => fn ($cages) => $cages->where('status', '!=', CageStatus::OUT->value)]))
            ->heading('Daftar cage asset')
            ->emptyStateHeading('Tidak ada cage asset sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter, atau tambahkan data baru melalui tombol Tambah Cage Asset.')
            ->emptyStateIcon('heroicon-o-folder-open')
            ->searchPlaceholder('Cari cage asset')
            ->filtersFormWidth('lg')
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            ->columns([
                Tables\Columns\TextColumn::make('kode')
                    ->weight('semibold')
                    ->label('Kode')
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('palletType.nama')
                    ->wrap()
                    ->label('Jenis Palet')
                    ->searchable(),
                Tables\Columns\TextColumn::make('nomor_lama')
                    ->label('Nomor Lama')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                // The correlated EXISTS uses the same active-content definition as scanning.
                Tables\Columns\TextColumn::make('status_terisi')
                    ->label('Status')
                    ->state(fn (CageAsset $record) => $record->has_active_contents ? 'Terisi' : 'Tersedia')
                    ->badge()
                    ->color(fn (string $state) => $state === 'Tersedia' ? 'success' : 'warning'),
                Tables\Columns\TextColumn::make('kondisi')
                    ->label('Kondisi')
                    ->badge()
                    ->formatStateUsing(fn (CageAssetKondisi $state) => $state->label())
                    ->color(fn (CageAssetKondisi $state) => $state->color()),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('kondisi')
                    ->label('Kondisi')
                    ->options(CageAssetKondisi::options()),
                Tables\Filters\SelectFilter::make('pallet_type_id')
                    ->label('Jenis Palet')
                    ->relationship('palletType', 'nama'),
            ])
            ->headerActions([
                // Kebutuhan eksplisit user: generate banyak aset sekaligus
                // untuk instalasi awal / tambah armada cage, lengkap dengan
                // barcode siap cetak langsung setelahnya.
                Tables\Actions\Action::make('generateMassal')
                    ->label('Generate Massal')
                    ->color('gray')
                    ->modalHeading('Generate cage asset massal')
                    ->modalDescription('Buat cage fisik baru berdasarkan jenis palet. Kode dan barcode dibuat otomatis; label tersedia setelah proses selesai.')
                    ->modalSubmitActionLabel('Generate cage asset')
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->icon('heroicon-o-squares-plus')
                    ->form([
                        Forms\Components\Select::make('pallet_type_id')
                            ->label('Jenis Palet')
                            ->options(fn () => PalletType::whereNotNull('letter_prefix')->pluck('nama', 'id'))
                            ->helperText('Cuma jenis palet yang sudah punya kode huruf yang muncul di sini.')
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
                // Revisi P0 Item 1 §10 (2026-09-23): migrasi nomor cage
                // fisik lama (Excel, 001-019) -- lihat komentar lengkap di
                // CageAssetImporter (kode/barcode tetap selalu digenerate
                // sistem, CSV cuma menyuplai nomor_lama + jenis palet).
                Tables\Actions\ImportAction::make()
                    ->label('Import Nomor Lama')
                    ->color('gray')
                    ->modalHeading('Import Nomor Lama — Cage Asset')
                    ->modalDescription('Unggah nomor aset lama beserta jenis palet. Kode dan barcode baru tetap dibuat oleh sistem; nomor lama disimpan sebagai referensi.')
                    ->modalWidth('3xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->importer(CageAssetImporter::class),
                Tables\Actions\CreateAction::make()
                    ->label('Tambah Cage Asset')
                    ->modalHeading('Tambah Cage Asset')
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter(),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->label('Ubah')->color('gray'),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('cetakLabel')
                        ->label('Cetak Label')
                        ->icon('heroicon-o-printer')
                        ->url(fn (CageAsset $record) => route('cage-assets.label', $record))
                        ->openUrlInNewTab(),
                    GuardedDelete::action(),
                ])->label('Tindakan lainnya')->tooltip('Tindakan lainnya')->extraAttributes(['aria-label' => 'Tindakan lainnya'])->icon('heroicon-o-ellipsis-horizontal')->color('gray'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    GuardedDelete::bulkAction(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCageAssets::route('/'),
            'create' => Pages\CreateCageAsset::route('/create'),
            'edit' => Pages\EditCageAsset::route('/{record}/edit'),
        ];
    }
}

<?php

namespace App\Filament\Resources;

use App\CageAssetKondisi;
use App\CageStatus;
use App\Filament\Resources\CageAssetResource\Pages;
use App\Filament\Support\GuardedDelete;
use App\Models\CageAsset;
use App\Models\PalletType;
use App\Services\CageAssetIdGenerator;
use App\UserRole;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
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
                        Forms\Components\Select::make('owner_customer_id')
                            ->label('Pemilik Cage / Palet')
                            ->relationship('ownerCustomer', 'nama')
                            ->placeholder('Kent')->selectablePlaceholder()
                            ->searchable()->preload()->live()
                            ->disabled(fn (?CageAsset $record): bool => $record?->hasActiveContents() ?? false)
                            ->helperText('Kosong = Kent. Aset milik customer hanya boleh dipakai untuk barang customer tersebut.'),
                        Forms\Components\TextInput::make('kode')
                            ->label('Kode Tetap Cage / Palet')
                            ->visible(fn (Get $get, ?CageAsset $record): bool => ! $record && filled($get('owner_customer_id')))
                            ->required()->maxLength(255)->unique(ignoreRecord: true)
                            ->regex('/^[\x20-\x7E]+$/')
                            ->rules(self::fixedTagRules())
                            ->helperText('Gunakan nomor tetap pada aset customer sesuai pelatnya.'),
                        Forms\Components\TextInput::make('barcode')
                            ->label('Barcode Tetap (opsional)')
                            ->visible(fn (Get $get, ?CageAsset $record): bool => ! $record && filled($get('owner_customer_id')))
                            ->maxLength(255)->unique(ignoreRecord: true)->regex('/^[\x20-\x7E]+$/')
                            ->rules(self::fixedTagRules())
                            ->helperText('Isi jika hasil scan berbeda dari kode tetap. Kosong = sama dengan kode.'),
                        // Kent uses generated codes; customer assets retain their existing tags.
                        Forms\Components\Select::make('pallet_type_id')
                            ->label('Jenis Palet')
                            ->relationship('palletType', 'nama')
                            ->getOptionLabelFromRecordUsing(fn (PalletType $pt, Get $get) => filled($get('owner_customer_id'))
                                ? "{$pt->nama} (tare {$pt->tare_kg} kg)"
                                : ($pt->assetCodePrefix()
                                ? "{$pt->nama} (kode: {$pt->assetCodePrefix()}, tare {$pt->tare_kg} kg)"
                                : "{$pt->nama} — atur kode C/P di Jenis Palet"
                                ))
                            ->disableOptionWhen(fn ($value, Get $get): bool => blank($get('owner_customer_id')) && blank(PalletType::find($value)?->assetCodePrefix()))
                            ->searchable()
                            ->preload()
                            ->required()
                            ->disabledOn('edit')
                            ->helperText('Kode baru: C00001 untuk cage besi, P00001 untuk palet plastik. Nomor aset lama tetap berlaku.'),
                        Forms\Components\TextInput::make('individual_tare_kg')
                            ->label('Tare Individual (kg)')->numeric()->minValue(0)->maxValue(99999999.99)->step(.01)->suffix('kg')
                            ->rules(['nullable', 'decimal:0,2'])
                            ->disabled(fn (?CageAsset $record): bool => auth()->user()?->role !== UserRole::SUPERVISOR || ($record?->hasActiveContents() ?? false))
                            ->helperText(fn (?CageAsset $record): string => $record?->hasActiveContents()
                                ? 'Hanya dapat diubah setelah aset kosong.'
                                : 'Supervisor dapat mengubah acuan ini saat aset kosong. Jika belum diisi, tare penerimaan pertama dicatat otomatis.'),
                        Forms\Components\Select::make('kondisi')
                            ->label('Kondisi Aset (Cage / Palet)')
                            ->options(CageAssetKondisi::options())
                            ->default(CageAssetKondisi::BAIK->value)
                            ->required()
                            ->helperText('Rusak/Perbaikan memblokir inbound baru. Untuk menahan barang yang sudah ada, ubah Kondisi Stok menjadi Hold di Inbound → Kerja.'),
                        Forms\Components\Textarea::make('notes')->label('Catatan')->maxLength(5000)->columnSpanFull(),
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
            ->withoutRecordDrawer()
            ->defaultSort('id', 'desc')
            ->actionsColumnLabel('Aksi')->actionsAlignment('center')
            ->modifyQueryUsing(fn ($query) => $query->with('ownerCustomer')->withExists(['cages as has_active_contents' => fn ($cages) => $cages->where('status', '!=', CageStatus::OUT->value)]))
            ->heading(null)
            ->emptyStateHeading('Tidak ada cage asset sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter, atau tambahkan data baru melalui tombol + Cage.')
            ->emptyStateIcon('heroicon-o-folder-open')
            ->searchPlaceholder('Cari cage asset')
            ->filtersFormWidth('lg')
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            ->columns([
                Tables\Columns\TextColumn::make('kode')
                    ->color('primary')
                    ->weight('semibold')
                    ->label('Kode')
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('palletType.nama')
                    ->wrap()
                    ->label('Jenis Palet')
                    ->searchable(),
                Tables\Columns\TextColumn::make('barcode')->label('Barcode')->fontFamily('mono'),
                Tables\Columns\TextColumn::make('individual_tare_kg')->label('Tare Individual (kg)')->numeric(2)->placeholder('Ikut jenis palet'),
                Tables\Columns\TextColumn::make('effective_tare')->label('Tare Berlaku (kg)')
                    ->state(fn (CageAsset $record): float => $record->defaultTareKg())->numeric(2),
                Tables\Columns\TextColumn::make('ownerCustomer.nama')->label('Pemilik Cage / Palet')
                    ->placeholder('Kent')->searchable(),
                Tables\Columns\TextColumn::make('nomor_lama')
                    ->label('Nomor Lama')
                    ->placeholder('—'),
                // The correlated EXISTS uses the same active-content definition as scanning.
                Tables\Columns\TextColumn::make('status_terisi')
                    ->label('Status')
                    ->state(fn (CageAsset $record) => $record->has_active_contents ? 'Terisi' : 'Tersedia')
                    ->badge()
                    ->color(fn (string $state) => $state === 'Tersedia' ? 'success' : 'warning'),
                Tables\Columns\TextColumn::make('kondisi')
                    ->label('Kondisi Aset')
                    ->badge()
                    ->formatStateUsing(fn (CageAssetKondisi $state) => $state->label())
                    ->color(fn (CageAssetKondisi $state) => $state->color()),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('updated_at')->label('Diperbarui')->dateTime('d/m/Y H:i'),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('customer_owned')->label('Kepemilikan')->placeholder('Semua pemilik')
                    ->trueLabel('Milik customer')->falseLabel('Milik Kent')
                    ->queries(true: fn ($query) => $query->whereNotNull('owner_customer_id'), false: fn ($query) => $query->whereNull('owner_customer_id')),
                Tables\Filters\SelectFilter::make('owner_customer_id')->label('Customer Pemilik')->relationship('ownerCustomer', 'nama')->searchable()->preload(),
                Tables\Filters\SelectFilter::make('kondisi')
                    ->label('Kondisi Aset')
                    ->options(CageAssetKondisi::options()),
                Tables\Filters\SelectFilter::make('pallet_type_id')
                    ->label('Jenis Palet')
                    ->relationship('palletType', 'nama'),
            ])

            ->actions([
                Tables\Actions\EditAction::make()->label('Ubah')->icon('heroicon-o-pencil-square')->color('gray'),
                Tables\Actions\Action::make('cetakLabel')
                    ->label('Cetak Label')
                    ->icon('heroicon-o-printer')
                    ->color('warning')
                    ->extraAttributes(['class' => 'kent-master-label-print'], merge: true)
                    ->url(fn (CageAsset $record) => route('cage-assets.label', $record))
                    ->openUrlInNewTab(),
                GuardedDelete::action(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    GuardedDelete::bulkAction(),
                ]),
            ]);
    }

    public static function createdNotification(CageAsset $record): Notification
    {
        return Notification::make()->success()
            ->title('Cage Asset '.$record->kode.' berhasil dibuat')
            ->body('Cetak label aset sebelum digunakan untuk penerimaan.')
            ->actions([
                Action::make('printAssetLabel')->label('Cetak Label')->button()
                    ->url(route('cage-assets.label', $record), shouldOpenInNewTab: true),
            ])->persistent();
    }

    public static function prepareNewAssetData(array $data): array
    {
        if (filled($data['owner_customer_id'] ?? null)) {
            $data['kode'] = trim((string) ($data['kode'] ?? ''));
            $data['barcode'] = filled($data['barcode'] ?? null) ? trim($data['barcode']) : $data['kode'];
        } else {
            $data['kode'] = app(CageAssetIdGenerator::class)->generate(PalletType::findOrFail($data['pallet_type_id']));
            $data['barcode'] = $data['kode'];
        }

        return $data;
    }

    private static function fixedTagRules(): array
    {
        return [fn () => function (string $attribute, mixed $value, \Closure $fail): void {
            $tag = trim((string) $value);
            if (preg_match('/^R\d{8}$/', $tag)) {
                $fail('Awalan R dengan 8 angka khusus nomor penerimaan stok. Gunakan kode aset lain.');

                return;
            }
            if ($tag !== '' && CageAsset::where('kode', $tag)->orWhere('barcode', $tag)->exists()) {
                $fail('Kode atau barcode sudah digunakan oleh aset lain.');
            }
        }];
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

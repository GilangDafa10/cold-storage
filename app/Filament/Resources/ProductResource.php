<?php

namespace App\Filament\Resources;

use App\FifoMode;
use App\Filament\Resources\ProductResource\Pages;
use App\Filament\Support\GuardedDelete;
use App\Models\Product;
use App\Services\MasterDataIdentity;
use App\Services\StorageZoneService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Produk';

    protected static ?string $modelLabel = 'Produk';

    protected static ?string $pluralModelLabel = 'Produk';

    // UI redesign — global search topbar (2026-09-02): lihat catatan
    // panjang di CageResource soal kenapa ini perlu di-set eksplisit.
    protected static ?string $recordTitleAttribute = 'kode';

    public static function getGloballySearchableAttributes(): array
    {
        return ['kode', 'deskripsi'];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas produk')
                    ->columnSpanFull()
                    ->description('Pelanggan pemilik dan informasi SKU.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\Select::make('customer_id')
                            ->label('Pelanggan')
                            ->disabled(fn (?Product $record) => $record?->hasReferences() ?? false)
                            ->helperText(fn (?Product $record) => $record?->hasReferences() ? 'Pelanggan dikunci karena produk sudah dipakai transaksi atau tarif.' : null)
                            ->relationship('customer', 'nama')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(fn (Forms\Set $set) => $set('master_search', null))
                            ->required(),
                        Forms\Components\TextInput::make('master_search')
                            ->label('Cari SKU pelanggan terlebih dahulu')
                            ->helperText('Cari kode atau deskripsi produk milik pelanggan yang dipilih.')
                            ->required()->minLength(2)->maxLength(255)->live(debounce: 400)
                            ->dehydrated(false)
                            ->visible(fn (?Product $record) => $record === null),
                        Forms\Components\Placeholder::make('master_matches')
                            ->label('Hasil pencarian')->columnSpanFull()
                            ->content(fn (Forms\Get $get) => MasterDataIdentity::productMatches($get('customer_id') ? (int) $get('customer_id') : null, (string) $get('master_search')))
                            ->visible(fn (?Product $record) => $record === null),
                        Forms\Components\TextInput::make('kode')
                            ->label('Kode Produk / SKU')
                            ->required()
                            ->maxLength(255)
                            ->rule(fn (Forms\Get $get, ?Product $record) => function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                                if ($record && $value === $record->kode && (int) $get('customer_id') === $record->customer_id) {
                                    return;
                                }
                                try {
                                    MasterDataIdentity::validateSku((int) $get('customer_id'), (string) $value, $record?->id);
                                } catch (ValidationException $error) {
                                    $fail($error->errors()['kode'][0]);
                                }
                            }),
                        Forms\Components\TextInput::make('deskripsi')
                            ->label('Deskripsi')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('brand')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('tipe')
                            ->label('Tipe Potongan')
                            ->maxLength(255),
                    ]),
                Forms\Components\Section::make('Satuan & pengambilan')
                    ->columnSpanFull()
                    ->description('Berat, satuan, dan aturan pengambilan produk.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\TextInput::make('shelf_life_days')->label('Masa simpan (hari)')->integer()->minValue(1)->maxValue(36500)
                            ->helperText('Acuan master produk. Tanggal kedaluwarsa penerimaan tetap mengikuti informasi barang.'),
                        Forms\Components\TextInput::make('berat_per_dus')
                            ->label('Berat / Dus (kg)')
                            ->numeric()->minValue(0)->maxValue(99999999.99)->rules(['decimal:0,2'])
                            ->suffix('kg'),
                        Forms\Components\Select::make('uom')
                            ->label('Satuan SKU')
                            ->options(fn (?Product $record): array => Product::OUTBOUND_UNITS
                                + (filled($record?->uom) ? [$record->uom => $record->uom] : []))
                            ->in(fn (Forms\Components\Select $component) => array_keys($component->getOptions()))
                            ->required()
                            ->helperText('Satuan ini otomatis terkunci di order outbound. Pilih kg untuk SKU yang dipesan per kilogram.')
                            ->default('dus'),
                        // Review 2 O3 (2026-09-07): helper text dulu mengutip
                        // "prd.md §8.1" (referensi dokumen internal) -- dipindah ke
                        // sini. Kolom ini sumber angka "Pallet Denomination" di
                        // Laporan Stock by Location & Aging Stock.
                        Forms\Components\TextInput::make('pallet_denomination')
                            ->label('Pallet Denomination')
                            ->helperText('Jumlah dus standar dalam satu palet untuk produk ini.')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->suffix('dus/palet'),
                        Forms\Components\Select::make('fifo_mode')
                            ->label('Override Urutan Pengambilan')
                            ->options(collect(FifoMode::cases())->mapWithKeys(fn (FifoMode $mode) => [$mode->value => $mode->label()]))
                            ->placeholder('Ikuti pengaturan pelanggan')
                            ->helperText('Opsional. Jika kosong, produk mengikuti aturan pada Master Pelanggan.'),
                    ]),
                Forms\Components\Section::make('Zona penyimpanan')->columnSpanFull()->columns(2)->schema([
                    Forms\Components\Select::make('storage_category')->label('Kategori penyimpanan')
                        ->options(StorageZoneService::CATEGORIES)->placeholder('Belum diklasifikasi')->live()
                        ->afterStateUpdated(function (Forms\Set $set, $state): void {
                            if ($state === 'pork') {
                                $set('halal_status', 'non_halal');
                            }
                        }),
                    Forms\Components\Select::make('halal_status')->label('Status halal')->options(StorageZoneService::HALAL_STATUSES)
                        ->default('unknown')->required()
                        ->rules([fn (Forms\Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                            if ($get('storage_category') === 'pork' && $value === 'halal') {
                                $fail('Kategori babi tidak dapat berstatus Halal.');
                            }
                        }])
                        ->helperText('Dasarkan pada informasi customer. Kategori dan status ini menentukan kamar yang boleh digunakan.'),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->withoutRecordDrawer()
            ->actionsColumnLabel('Aksi')->actionsAlignment('center')
            ->heading(null)
            ->emptyStateHeading('Tidak ada produk sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter, atau tambahkan data baru melalui tombol + Produk.')
            ->emptyStateIcon('heroicon-o-folder-open')
            ->searchPlaceholder('Cari produk')
            ->filtersFormWidth('lg')
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            ->columns([
                Tables\Columns\TextColumn::make('customer.nama')
                    ->wrap()
                    ->label('Pelanggan')
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('kode')
                    ->color('primary')
                    ->weight('semibold')
                    ->label('Kode')
                    ->searchable(),
                Tables\Columns\TextColumn::make('deskripsi')
                    ->wrap()
                    ->searchable(),
                Tables\Columns\TextColumn::make('brand')
                    ->searchable(),
                Tables\Columns\TextColumn::make('tipe')
                    ->searchable(),
                // Review 3 S3 -- 2 desimal eksplisit (lihat AppServiceProvider::boot()).
                Tables\Columns\TextColumn::make('berat_per_dus')
                    ->numeric(2)->alignEnd()
                    ->sortable(),
                Tables\Columns\TextColumn::make('uom')
                    ->label('Satuan SKU')
                    ->searchable(),
                Tables\Columns\TextColumn::make('pallet_denomination')
                    ->label('Pallet Denomination')
                    ->numeric()->alignEnd()
                    ->suffix(' dus/palet')
                    ->placeholder('—')
                    ->sortable(),
                Tables\Columns\TextColumn::make('fifo_mode')
                    ->label('Override Pengambilan')
                    ->badge()
                    ->formatStateUsing(fn (?FifoMode $state) => $state?->label() ?? 'Ikuti Pelanggan')
                    ->placeholder('Ikuti Pelanggan'),
                Tables\Columns\TextColumn::make('storage_category')->label('Kategori penyimpanan')
                    ->formatStateUsing(fn ($state) => StorageZoneService::CATEGORIES[$state] ?? $state)->placeholder('Belum diklasifikasi'),
                Tables\Columns\TextColumn::make('halal_status')->label('Status halal')
                    ->formatStateUsing(fn ($state) => StorageZoneService::HALAL_STATUSES[$state] ?? $state),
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
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}

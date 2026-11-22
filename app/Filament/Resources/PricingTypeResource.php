<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PricingTypeResource\Pages;
use App\Filament\Support\GuardedDelete;
use App\Models\PricingType;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class PricingTypeResource extends Resource
{
    protected static ?string $model = PricingType::class;

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Jenis Tarif';

    protected static ?string $modelLabel = 'Jenis Tarif';

    protected static ?string $pluralModelLabel = 'Jenis Tarif';

    protected static ?int $navigationSort = 5;

    public static function billingBasisOptions(): array
    {
        return [
            'period_based' => 'Berbasis Periode (Bulanan)',
            'per_event_per_day' => 'Per Event / Hari',
            // Billing C6: biaya per kejadian (qty x tarif).
            'transaction' => 'Transaksi (per kejadian)',
        ];
    }

    public static function qtyBasisOptions(?string $trigger = null): array
    {
        if (in_array($trigger, ['plug_in', 'overtime'], true)) {
            return ['flat' => 'Durasi layanan (jam per truk / order)'];
        }

        return [
            'flat' => 'Flat (1 per cage)',
            'net_kg' => 'Berat Bersih (kg)',
        ];
    }

    /** @return array<string, string> */
    public static function unitOptions(): array
    {
        return ['Pallet' => 'Pallet', 'KG' => 'KG', 'Hour' => 'Hour', 'Item' => 'Item', 'Kejadian' => 'Kejadian'];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas jenis tarif')
                    ->columnSpanFull()
                    ->description('Nama dan satuan layanan yang ditagihkan.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\TextInput::make('kode')->label('Kode jenis tarif')->maxLength(255)->unique(ignoreRecord: true),
                        Forms\Components\TextInput::make('nama')
                            ->label('Nama Jenis Tarif')
                            ->required()
                            ->unique(ignoreRecord: true),
                        // Revisi A1 (spek 9.2): unit = Pallet / KG / Hour. Nilai lama
                        // di luar daftar (tipe buatan admin sebelum revisi) tetap
                        // ditampilkan supaya form Ubah tidak kosong.
                        Forms\Components\Select::make('unit')
                            ->label('Unit')
                            ->rules([fn (Forms\Get $get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                                if ($get('trigger') === 'sundries' && ! in_array($value, ['Item', 'KG', 'Kejadian'], true)) {
                                    $fail('Satuan Sundries harus Item, KG, atau Kejadian.');
                                }
                            }])
                            ->options(fn (?PricingType $record) => self::unitOptions()
                                + ($record && $record->unit && ! isset(self::unitOptions()[$record->unit]) ? [$record->unit => $record->unit] : []))
                            ->required(),
                    ]),
                Forms\Components\Section::make('Aturan penagihan')
                    ->columnSpanFull()
                    ->description('Basis perhitungan dan pemicu biaya layanan.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\Select::make('billing_basis')
                            ->label('Basis Hitung')
                            ->live()
                            ->afterStateUpdated(fn ($state, Forms\Set $set) => $state === 'transaction' ? $set('qty_basis', 'flat') : $set('trigger', null))
                            ->helperText('Pilih penagihan bulanan, harian, atau berdasarkan kejadian layanan.')
                            ->options(self::billingBasisOptions())
                            ->required(),
                        // Billing C6: tipe Transaction wajib memilih pemicunya.
                        Forms\Components\Select::make('trigger')
                            ->label('Pemicu Transaksi')
                            ->options([
                                'inbound' => 'Inbound (per cage pada Inbound Order)',
                                'outbound' => 'Outbound (per cage berbeda pada Outbound Order)',
                                'plug_in' => 'Plug In (per jam pada order)',
                                'overtime' => 'Overtime (per jam pada order)',
                                'sundries' => 'Sundries (dipilih pada order)',
                                'handling' => 'Bongkar muat (kg bersih, sesuai perjanjian penerimaan)',
                            ])
                            ->visible(fn (Forms\Get $get) => $get('billing_basis') === 'transaction')
                            ->live()->afterStateUpdated(function ($state, Forms\Set $set): void {
                                if ($state === 'handling') {
                                    $set('qty_basis', 'net_kg');
                                    $set('unit', 'KG');
                                } elseif (in_array($state, ['plug_in', 'overtime'], true)) {
                                    $set('qty_basis', 'flat');
                                    $set('unit', 'Hour');
                                } elseif ($state === 'sundries') {
                                    $set('qty_basis', 'flat');
                                }
                            })
                            ->required(fn (Forms\Get $get) => $get('billing_basis') === 'transaction')
                            ->helperText('Menentukan kejadian yang ditagih. Tarif diisi per customer di Master Tarif; tarif 0 tetap menghasilkan baris.'),
                        Forms\Components\Select::make('qty_basis')
                            ->label('Dasar Kuantitas')
                            ->helperText(fn (Forms\Get $get) => in_array($get('trigger'), ['plug_in', 'overtime'], true) ? 'Jumlah jam layanan diambil dari order, dicatat sekali per truk / order.' : 'Flat = 1 per cage (mis. per palet). Kg = dikalikan berat bersih cage.')
                            ->options(fn (Forms\Get $get) => $get('trigger') === 'handling' ? ['net_kg' => 'Berat Bersih (kg)'] : self::qtyBasisOptions($get('trigger')))
                            ->required(),
                        Forms\Components\TextInput::make('minimum_hari')
                            ->label('Minimum Hari')
                            ->helperText('Berlaku untuk basis harian (per event per hari): hari ditagih = lebih besar dari hari aktual dan angka ini. Kosong = 10.')
                            ->numeric()
                            ->minValue(0)
                            ->nullable(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->withoutRecordDrawer()
            ->actionsColumnLabel('Aksi')->actionsAlignment('center')
            ->heading(null)
            ->emptyStateHeading('Tidak ada jenis tarif sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter, atau tambahkan data baru melalui tombol + Jenis Tarif.')
            ->emptyStateIcon('heroicon-o-folder-open')
            ->searchPlaceholder('Cari jenis tarif')
            ->filtersFormWidth('lg')
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            ->columns([
                Tables\Columns\TextColumn::make('nama')
                    ->color('primary')
                    ->weight('semibold')
                    ->wrap()
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('unit')->label('Unit'),
                Tables\Columns\TextColumn::make('billing_basis')
                    ->label('Basis Hitung')
                    ->formatStateUsing(fn (string $state) => self::billingBasisOptions()[$state] ?? $state),
                Tables\Columns\TextColumn::make('rate_cards_count')
                    ->label('Dipakai di Tarif')
                    ->counts('rateCards'),
                Tables\Columns\TextColumn::make('trigger')->label('Pemicu Transaksi')->placeholder('—')
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'inbound' => 'Inbound', 'outbound' => 'Outbound', 'handling' => 'Bongkar muat (kg)', 'plug_in' => 'Plug In', 'overtime' => 'Overtime', 'sundries' => 'Sundries', default => $state,
                    }),
                Tables\Columns\TextColumn::make('qty_basis')->label('Basis Kuantitas')->placeholder('—')
                    ->formatStateUsing(fn (string $state, PricingType $record) => self::qtyBasisOptions($record->trigger)[$state] ?? $state),
                Tables\Columns\TextColumn::make('minimum_hari')->label('Minimum Hari')->numeric()->placeholder('—'),
                Tables\Columns\TextColumn::make('archived_at')->label('Status katalog')->formatStateUsing(fn ($state) => 'Arsip')->placeholder('Aktif'),
                Tables\Columns\TextColumn::make('created_at')->label('Dibuat')->dateTime('d/m/Y H:i'),
                Tables\Columns\TextColumn::make('updated_at')->label('Diperbarui')->dateTime('d/m/Y H:i'),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('archived_at')->label('Katalog aktif')->nullable()->default(true)
                    ->trueLabel('Aktif')->falseLabel('Arsip')->placeholder('Semua jenis tarif')
                    ->queries(true: fn ($q) => $q->whereNull('archived_at'), false: fn ($q) => $q->whereNotNull('archived_at'), blank: fn ($q) => $q),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->label('Ubah')->icon('heroicon-o-pencil-square')->color('gray'),
                GuardedDelete::action(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPricingTypes::route('/'),
            'create' => Pages\CreatePricingType::route('/create'),
            'edit' => Pages\EditPricingType::route('/{record}/edit'),
        ];
    }
}

<?php

namespace App\Filament\Resources;

use App\FifoMode;
use App\Filament\Resources\CustomerResource\Pages;
use App\Filament\Support\GuardedDelete;
use App\Models\Customer;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationGroup = 'Master Data';

    // Review #1 3.5 (2026-09-02): "Customer" tampil sendirian di antara
    // layar lain yang sudah Indonesia (Produk, Lokasi, dst) -- prd.md
    // sendiri memang literal menyebut "Master Customer" di daftar layar,
    // tapi itu nama dokumen untuk developer, bukan mandat teks yang wajib
    // dilihat user. Ikut prinsip reviewer: Indonesia untuk teks LAYAR,
    // Inggris untuk URL/nama tabel (lihat 3.6) -- jadi cuma label
    // tampilan yang diterjemahkan di sini, route/model/table (`customers`)
    // TIDAK disentuh sama sekali.
    protected static ?string $navigationLabel = 'Pelanggan';

    protected static ?string $modelLabel = 'Pelanggan';

    protected static ?string $pluralModelLabel = 'Pelanggan';

    // UI redesign — global search topbar (2026-09-02): lihat catatan
    // panjang di CageResource soal kenapa ini perlu di-set eksplisit.
    protected static ?string $recordTitleAttribute = 'nama';

    public static function getGloballySearchableAttributes(): array
    {
        return ['nama', 'kode'];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('kode')
                    ->label('Kode Customer')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('nama')
                    ->label('Nama')
                    ->required()
                    ->maxLength(255),
                Forms\Components\Textarea::make('alamat')
                    ->columnSpanFull(),
                Forms\Components\TextInput::make('npwp')
                    ->label('NPWP')
                    ->maxLength(255),
                Forms\Components\TextInput::make('pic')
                    ->label('PIC')
                    ->maxLength(255),
                Forms\Components\TextInput::make('telp')
                    ->label('Telepon')
                    ->tel()
                    ->maxLength(255),
                // Revisi lanjutan #15 (2026-09-23): biaya transaksi
                // otomatis Plug In/Overtime -- flat per customer (bukan
                // per produk/pricing type seperti rate_cards), muncul di
                // invoice otomatis begitu ada Inbound/Outbound Order yang
                // menandai "Pakai Plug In"/"Pakai Overtime". Boleh 0 (tidak
                // ada validasi minimal) -- kalau 0, order tetap boleh
                // ditandai, cuma baris tagihannya Rp 0.
                Forms\Components\TextInput::make('biaya_plugin')
                    ->label('Biaya Plug In (Rp)')
                    ->numeric()
                    ->minValue(0)
                    ->default(0)
                    ->required()
                    ->helperText('Tarif flat sekali pakai per Inbound/Outbound Order yang menandai "Pakai Plug In".'),
                Forms\Components\TextInput::make('biaya_overtime')
                    ->label('Biaya Overtime (Rp)')
                    ->numeric()
                    ->minValue(0)
                    ->default(0)
                    ->required()
                    ->helperText('Tarif flat sekali pakai per Inbound/Outbound Order yang menandai "Pakai Overtime".'),
                // Revisi lanjutan #4 (2026-09-23): urutan pick otomatis
                // per customer -- FIFO (default, perilaku lama) atau FEFO.
                // Lihat App\FifoMode & FifoService::availableCagesFifoOrder().
                // Billing C5 (KB3): default pricing type untuk cage BARU customer ini
                // (dipilih per cage saat Penimbangan). Hanya tipe storage yang sudah
                // punya rate card customer ini.
                Forms\Components\Select::make('default_pricing_type_id')
                    ->label('Pricing Type Default (Storage)')
                    ->options(fn (?Customer $record) => $record
                        ? $record->storagePricingTypes()->pluck('nama', 'id')->all()
                        : [])
                    ->placeholder('Belum dipilih')
                    ->helperText('Cage baru customer ini otomatis memakai tipe ini di Penimbangan (bisa diganti per cage). Hanya tipe yang sudah punya tarif untuk customer ini yang tampil — atur tarif dulu di Master Tarif.'),
                Forms\Components\Select::make('fifo_mode')
                    ->label('Urutan Pick Otomatis')
                    ->options(collect(FifoMode::cases())->mapWithKeys(fn (FifoMode $m) => [$m->value => $m->label()]))
                    ->default(FifoMode::FIFO->value)
                    ->required()
                    ->helperText('Cage PARTIAL (sisa pick sebelumnya) & cage yang sudah lewat expiry tetap mengikuti aturan yang sama di kedua mode -- ini cuma menentukan urutan cage yang MASIH eligible.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('kode')
                    ->searchable(),
                Tables\Columns\TextColumn::make('nama')
                    ->searchable(),
                Tables\Columns\TextColumn::make('npwp')
                    ->label('NPWP')
                    ->searchable(),
                Tables\Columns\TextColumn::make('pic')
                    ->label('PIC')
                    ->searchable(),
                Tables\Columns\TextColumn::make('telp')
                    ->label('Telepon')
                    ->searchable(),
                Tables\Columns\TextColumn::make('fifo_mode')
                    ->label('Urutan Pick')
                    ->badge()
                    ->formatStateUsing(fn (FifoMode $state) => $state->label())
                    ->color(fn (FifoMode $state) => $state === FifoMode::FEFO ? 'warning' : 'gray'),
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
            'index' => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}

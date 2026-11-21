<?php

namespace App\Filament\Resources;

use App\FifoMode;
use App\Filament\Resources\CustomerResource\Pages;
use App\Filament\Support\GuardedDelete;
use App\Models\Customer;
use App\Models\PricingType;
use App\Models\RateCard;
use App\Services\CustomerOutboundSpeedService;
use App\Services\MasterDataIdentity;
use App\Services\StorageZoneService;
use App\UserRole;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
                Forms\Components\Section::make('Identitas pelanggan')
                    ->columnSpanFull()
                    ->description('Kode, nama, alamat, dan identitas perpajakan.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\TextInput::make('master_search')
                            ->label('Cari pelanggan terlebih dahulu')
                            ->helperText('Periksa hasil pencarian sebelum membuat pelanggan baru.')
                            ->required()->minLength(2)->maxLength(255)->live(debounce: 400)
                            ->dehydrated(false)->columnSpanFull()
                            ->visible(fn (?Customer $record) => $record === null),
                        Forms\Components\Placeholder::make('master_matches')
                            ->label('Hasil pencarian')->columnSpanFull()
                            ->content(fn (Forms\Get $get) => MasterDataIdentity::customerMatches((string) $get('master_search')))
                            ->visible(fn (?Customer $record) => $record === null),
                        Forms\Components\TextInput::make('kode')
                            ->label('Kode Customer')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        Forms\Components\TextInput::make('nama')
                            ->label('Nama')
                            ->required()
                            ->maxLength(255)
                            ->rule(fn (?Customer $record) => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                                if ($record && $value === $record->nama) {
                                    return;
                                }
                                try {
                                    MasterDataIdentity::validateCustomer((string) $value, $record?->id);
                                } catch (ValidationException $error) {
                                    $fail($error->errors()['nama'][0]);
                                }
                            }),
                        Forms\Components\Textarea::make('alamat')
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('npwp')
                            ->label('NPWP')
                            ->maxLength(255),
                    ]),
                Forms\Components\Section::make('Kontak pelanggan')
                    ->columnSpanFull()
                    ->description('Penanggung jawab dan nomor yang dapat dihubungi.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\TextInput::make('billing_email')->label('Email tagihan')->email()->maxLength(255),
                        Forms\Components\TextInput::make('pic')
                            ->label('PIC')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('telp')
                            ->label('Telepon')
                            ->tel()
                            ->maxLength(255),
                    ]),
                Forms\Components\Section::make('Aturan operasional')
                    ->columnSpanFull()
                    ->description('Tarif bawaan dan urutan pengambilan barang.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        // Billing C6: biaya Plug In / Overtime / Handling In-Out sekarang tarif bertipe
                        // Transaction di Master Tarif (per customer), bukan kolom di form ini.
                        // Billing C5 (KB3): default pricing type untuk cage BARU customer ini
                        // (dipilih per cage saat Penimbangan). Hanya tipe storage yang sudah
                        // punya rate card customer ini.
                        Forms\Components\TextInput::make('payment_terms_days')->label('Termin pembayaran (hari)')->integer()->minValue(0)->maxValue(3650)
                            ->helperText('Kosong mengikuti termin bawaan Pengaturan. Berlaku untuk invoice baru.'),
                        Forms\Components\Toggle::make('withholds_pph23')->label('Pelanggan memotong PPh 23')->default(false),
                        Forms\Components\Select::make('handling_billing_timing')
                            ->label('Penagihan bongkar muat (BM-KG)')
                            ->options(Customer::HANDLING_TIMINGS)->default('first_invoice')->required()
                            ->helperText('Berlaku untuk penerimaan baru. Perjanjian penerimaan lama tetap dipertahankan.'),
                        Forms\Components\Select::make('default_pricing_type_id')
                            ->label('Pricing Type Default (Storage)')
                            ->rule(fn (?Customer $record) => Rule::exists('pricing_types', 'id')
                                ->whereIn('billing_basis', PricingType::STORAGE_BASES)
                                ->where(fn ($query) => $query->whereIn('id', RateCard::where('customer_id', $record?->id)->select('pricing_type_id'))))
                            ->validationMessages(['exists' => 'Pilih tarif penyimpanan yang sudah memiliki tarif untuk pelanggan ini.'])
                            ->options(fn (?Customer $record) => $record
                                ? $record->storagePricingTypes()->pluck('nama', 'id')->all()
                                : [])
                            ->placeholder('Belum dipilih')
                            ->helperText('Cage baru customer ini otomatis memakai tipe ini di Penimbangan (bisa diganti per cage). Hanya tipe yang sudah punya tarif untuk customer ini yang tampil — atur tarif dulu di Master Tarif.'),
                        Forms\Components\Select::make('fifo_mode')
                            ->label('Urutan Pengambilan Otomatis')
                            ->options(collect(FifoMode::cases())->mapWithKeys(fn (FifoMode $m) => [$m->value => $m->label()]))
                            ->default(FifoMode::ARRIVAL_WINDOW->value)
                            ->required()
                            ->helperText('Default pelanggan. Produk dapat memiliki override sendiri; jika kosong, aturan ini yang digunakan.'),
                        Forms\Components\Select::make('outbound_speed')->label('Kecepatan keluar')->options(StorageZoneService::SPEEDS)
                            ->placeholder('Belum ditentukan')->disabled(fn () => auth()->user()?->role !== UserRole::SUPERVISOR)
                            ->dehydrated(fn () => auth()->user()?->role === UserRole::SUPERVISOR)
                            ->helperText('Diisi Supervisor: Cepat dekat pintu, Lambat jauh dari pintu. Berlaku untuk lajur yang sudah memiliki nomor urutan dari pintu.'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->withoutRecordDrawer()
            ->actionsColumnLabel('Aksi')->actionsAlignment('center')
            ->heading(null)
            ->emptyStateHeading('Tidak ada pelanggan sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter, atau tambahkan data baru melalui tombol + Pelanggan.')
            ->emptyStateIcon('heroicon-o-folder-open')
            ->searchPlaceholder('Cari pelanggan')
            ->filtersFormWidth('lg')
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            ->columns([
                Tables\Columns\TextColumn::make('kode')
                    ->weight('semibold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('nama')
                    ->color('primary')
                    ->weight('semibold')
                    ->wrap()
                    ->searchable(),
                Tables\Columns\TextColumn::make('npwp')
                    ->label('NPWP')
                    ->searchable(),
                Tables\Columns\TextColumn::make('alamat')->label('Alamat')->wrap()->placeholder('—'),
                Tables\Columns\TextColumn::make('pic')
                    ->label('PIC')
                    ->searchable(),
                Tables\Columns\TextColumn::make('telp')
                    ->label('Telepon')
                    ->searchable(),
                Tables\Columns\TextColumn::make('fifo_mode')
                    ->label('Urutan Pengambilan')
                    ->badge()
                    ->formatStateUsing(fn (FifoMode $state) => $state->label())
                    ->color(fn (FifoMode $state) => $state === FifoMode::FEFO ? 'warning' : 'gray'),
                Tables\Columns\TextColumn::make('defaultPricingType.nama')->label('Tarif Default (Storage)')->placeholder('—'),
                Tables\Columns\TextColumn::make('outbound_speed')->label('Kecepatan keluar')
                    ->formatStateUsing(fn ($state) => StorageZoneService::SPEEDS[$state] ?? $state)->placeholder('Belum ditentukan'),
                Tables\Columns\TextColumn::make('latestSpeedReview.suggested_speed')->label('Saran kecepatan')
                    ->badge()->color(fn ($state) => match ($state) {
                        'fast' => 'success', 'medium' => 'warning', 'slow' => 'info', default => 'gray',
                    })
                    ->formatStateUsing(fn ($state) => StorageZoneService::SPEEDS[$state] ?? $state)->placeholder('Belum ada saran'),
                Tables\Columns\TextColumn::make('latestSpeedReview.status')->label('Tinjauan saran')
                    ->formatStateUsing(fn ($state) => ['pending' => 'Menunggu Supervisor', 'approved' => 'Disetujui', 'dismissed' => 'Tidak diterapkan', 'insufficient' => 'Belum ada riwayat keluar'][$state] ?? $state)->placeholder('Belum dihitung'),
                Tables\Columns\TextColumn::make('latestSpeedReview.period_end')->label('Riwayat pengiriman')
                    ->formatStateUsing(fn ($record) => $record->latestSpeedReview ? CustomerOutboundSpeedService::summary($record->latestSpeedReview) : 'Belum dihitung')->wrap(),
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
                Tables\Actions\Action::make('reviewSpeed')->label('Tinjau saran')->icon('heroicon-o-check-badge')->iconButton()->color('success')->tooltip('Tinjau saran kecepatan keluar')
                    ->extraAttributes(['class' => 'kent-master-action kent-master-action--map'])
                    ->visible(fn (Customer $record) => auth()->user()?->role === UserRole::SUPERVISOR && $record->latestSpeedReview?->status === 'pending')
                    ->modalHeading('Tinjau kecepatan keluar')->modalSubmitActionLabel('Simpan keputusan')->modalWidth('lg')
                    ->fillForm(fn (Customer $record) => ['review_id' => $record->latestSpeedReview?->id, 'decision' => 'approve'])
                    ->form([
                        Forms\Components\Hidden::make('review_id')->required(),
                        Forms\Components\Placeholder::make('metrics')->label('Riwayat')->content(fn (Customer $record) => $record->latestSpeedReview ? CustomerOutboundSpeedService::summary($record->latestSpeedReview) : 'Belum ada riwayat'),
                        Forms\Components\Placeholder::make('suggestion')->label('Kelas saat ini → saran')->content(fn (Customer $record) => (StorageZoneService::SPEEDS[$record->outbound_speed] ?? 'Belum ditentukan').' → '.(StorageZoneService::SPEEDS[$record->latestSpeedReview?->suggested_speed] ?? 'Belum ditentukan')),
                        Forms\Components\Select::make('decision')->label('Keputusan')->options(['approve' => 'Setujui saran', 'dismiss' => 'Pertahankan kelas saat ini'])->required(),
                    ])->action(function (Customer $record, array $data, Tables\Actions\Action $action): void {
                        validator($data, ['decision' => 'required|in:approve,dismiss', 'review_id' => 'required|integer'])->validate();
                        try {
                            app(CustomerOutboundSpeedService::class)->decide($record, (int) $data['review_id'], $data['decision'] === 'approve', auth()->user());
                        } catch (ValidationException $error) {
                            Notification::make()->danger()->title(collect($error->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                        Notification::make()->title('Tinjauan kecepatan keluar disimpan')->success()->send();
                    }),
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

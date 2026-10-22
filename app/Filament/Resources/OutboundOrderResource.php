<?php

namespace App\Filament\Resources;

use App\Filament\Pages\PickList;
use App\Filament\Resources\OutboundOrderResource\Pages;
use App\Filament\Support\CompanyIdentityWarning;
use App\Filament\Support\GuardedDelete;
use App\Filament\Support\OrderDateCorrectionFields;
use App\Models\OutboundOrder;
use App\Models\Product;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

class OutboundOrderResource extends Resource
{
    protected static ?string $model = OutboundOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $navigationLabel = 'Outbound Order';

    protected static ?string $modelLabel = 'Outbound Order';

    protected static ?string $pluralModelLabel = 'Outbound Order';

    protected static ?int $navigationSort = 1;

    /**
     * Review 3 P5 (2026-09-08) -- kelas bug SAMA dengan InvoiceResource
     * (lihat catatan lengkap di sana): "Pick List" (App\Filament\Pages\PickList,
     * dibuka dari tombol "Pick List" per baris Outbound Order, sudah
     * dites TIDAK jadi item sidebar sendiri -- lihat
     * SidebarStructureTest::test_pick_list_is_not_a_standalone_sidebar_item)
     * adalah page TERPISAH dari Resource ini, jadi tidak pernah cocok
     * pola default `getRouteBaseName().'.*'`. Sidebar kehilangan status
     * aktif padahal user masih di alur Outbound Order.
     */
    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make(static::getNavigationLabel())
                ->group(static::getNavigationGroup())
                ->parentItem(static::getNavigationParentItem())
                ->icon(static::getNavigationIcon())
                ->activeIcon(static::getActiveNavigationIcon())
                ->isActiveWhen(fn () => request()->routeIs(
                    static::getRouteBaseName().'.*',
                    PickList::getRouteName(),
                ))
                ->badge(static::getNavigationBadge(), color: static::getNavigationBadgeColor())
                ->badgeTooltip(static::getNavigationBadgeTooltip())
                ->sort(static::getNavigationSort())
                ->url(static::getNavigationUrl()),
        ];
    }

    // UI redesign — global search topbar (2026-09-02): lihat catatan
    // panjang di CageResource soal kenapa ini perlu di-set eksplisit.
    protected static ?string $recordTitleAttribute = 'no';

    public static function getGloballySearchableAttributes(): array
    {
        return ['no', 'tujuan', 'no_kendaraan'];
    }

    public static function form(Form $form, bool $drawer = false): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Informasi order')
                    ->columnSpanFull()
                    ->description('Pelanggan, jadwal, dan tujuan pengiriman.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        // 'no' auto-generate di OutboundOrder::booted() (format
                        // OUT-YYMMDD-NNNN), sama pola dengan InboundOrder.
                        Forms\Components\Select::make('customer_id')
                            ->label('Pelanggan')
                            ->relationship('customer', 'nama')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->disabled(fn (?OutboundOrder $record): bool => $record?->hasConfirmedPicks() ?? false)
                            ->helperText(fn (?OutboundOrder $record): ?string => $record?->hasConfirmedPicks()
                                ? 'Customer dan baris SKU terkunci karena pengambilan sudah dikonfirmasi. Tujuan dan nomor kendaraan masih dapat diperbaiki.' : null)
                            ->live(),
                        Forms\Components\DatePicker::make('tanggal')
                            ->label('Tanggal')
                            ->required()
                            ->default(now()),
                        OrderDateCorrectionFields::reason(),
                        Forms\Components\TextInput::make('tujuan')
                            ->label('Tujuan')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('no_kendaraan')
                            ->label('No. Kendaraan')
                            ->maxLength(255),
                        Forms\Components\Select::make('status')
                            ->label('Status')
                            ->options([
                                'draft' => 'Draft',
                                'proses' => 'Proses',
                                'selesai' => 'Selesai',
                            ])
                            ->required()
                            ->default('draft'),
                    ]),
                Forms\Components\Section::make('Layanan tambahan')
                    ->columnSpanFull()
                    ->description('Durasi layanan tambahan untuk order ini.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        // Revisi lanjutan #15 (2026-09-23): lihat komentar lengkap
                        // di InboundOrderResource -- pola sama persis, cuma sisi
                        // Outbound (mis. truk jemput di luar jam kerja).
                        // Billing C6 (KB6): Plug In / Overtime = JAM per order (desimal), menggantikan
                        // centang. Ditagih otomatis sebagai jam x tarif tipe Plug In / Overtime customer
                        // (Master Tarif). 0 = tidak dipakai.
                        Forms\Components\TextInput::make('plugin_jam')
                            ->label('Plug In (jam)')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.25)
                            ->default(0)
                            ->helperText('Lama sumber listrik sementara dipakai. Contoh: 2,5. Isi 0 bila tidak dipakai.'),
                        Forms\Components\TextInput::make('overtime_jam')
                            ->label('Overtime (jam)')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.25)
                            ->default(0)
                            ->helperText('Lama proses outbound di luar jam kerja normal. Isi 0 bila tidak ada.'),
                    ]),
                Forms\Components\Section::make('Produk yang dipesan')
                    ->columnSpanFull()
                    ->description('SKU, jumlah, dan satuan barang yang akan dikeluarkan.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\Repeater::make('lines')
                            ->columnSpanFull()
                            ->label('Baris SKU')
                            ->relationship()
                            // Drawer saves run through the locked order service, never repeater autosave.
                            ->when($drawer, fn ($field) => $field->saveRelationshipsUsing(fn () => null))
                            ->disabled(fn (?OutboundOrder $record): bool => $record?->hasConfirmedPicks() ?? false)
                            ->schema([
                                // Review 2 Y7 (2026-09-07): dulu cuma tampil kode
                                // ("AYM-01"), sementara Penimbangan (layar A) sudah
                                // tampil "AYM-01 — Ayam Fillet Beku" -- disamakan ke
                                // versi yang lebih informatif itu (pola persis sama).
                                Forms\Components\Select::make('product_id')
                                    ->label('Produk')
                                    ->options(function (Forms\Get $get) {
                                        $customerId = $get('../../customer_id');

                                        return $customerId
                                            ? Product::query()->where('customer_id', $customerId)->get()
                                                ->mapWithKeys(fn (Product $p) => [$p->id => "{$p->kode} — {$p->deskripsi}"])
                                            : [];
                                    })
                                    // Render label server-side saat terkunci, tanpa
                                    // menunggu Choices/permintaan label Livewire.
                                    ->searchable(fn (Forms\Components\Select $component): bool => ! $component->isDisabled())
                                    ->required(),
                                Forms\Components\TextInput::make('qty_diminta')
                                    ->label('Jumlah')
                                    ->numeric()
                                    ->minValue(0.01)
                                    ->required(),
                                Forms\Components\Select::make('uom')
                                    ->label('Satuan')
                                    ->options(['dus' => 'Dus', 'kg' => 'Kg', 'ton' => 'Ton'])
                                    ->default('dus')
                                    ->required(),
                            ])
                            ->columns(['default' => 1, 'md' => 3])
                            ->minItems(1)
                            ->required()
                            ->addActionLabel('Tambah Baris SKU'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tanggal', 'desc')
            ->emptyStateHeading('Belum ada outbound order')
            ->emptyStateDescription('Buat order untuk menentukan pelanggan, tujuan, dan barang yang akan dikirim.')
            ->columns([
                Tables\Columns\TextColumn::make('no')
                    ->label('No. Order')
                    ->weight('bold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('customer.nama')
                    ->label('Pelanggan')
                    ->wrap()
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('tanggal')
                    // Review #1 3.1 (sisa, ditemukan 2026-09-02): masih
                    // pakai default Filament "Aug 26, 2026" -- terlewat
                    // saat fix 3.1 sebelumnya cuma menyentuh sisi A
                    // (InboundOrderResource dkk). Samakan ke d/m/Y, format
                    // yang sudah jadi konvensi mayoritas di Invoice/Laporan
                    // Outbound/PDF cetak.
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('tujuan')
                    ->alignLeft()
                    ->wrap()
                    ->formatStateUsing(function (?string $state): HtmlString {
                        $parts = preg_split('/\s+[-–—]\s+/u', $state ?? '', 2);

                        return new HtmlString('<strong>'.e($parts[0]).'</strong>'.(isset($parts[1]) ? ' - '.e($parts[1]) : ''));
                    })
                    ->tooltip(fn (OutboundOrder $record): ?string => $record->tujuan)
                    ->toggleable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('no_kendaraan')
                    ->label('No. Kendaraan')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable(),
                Tables\Columns\TextColumn::make('lines_count')
                    ->label('Baris SKU')
                    ->counts('lines')
                    ->numeric(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    // Review #1 3.3 (sisa, ditemukan 2026-09-02): dulu
                    // tampil mentah "draft"/"proses"/"selesai" -- warna
                    // badge sudah benar (match() di bawah), cuma teksnya
                    // yang belum dilewatkan formatStateUsing(). Pola sama
                    // persis InboundOrder::statusLabel() (sisi A) tapi
                    // tidak reuse method itu -- OutboundOrder pakai
                    // string status literal yang sama tapi model beda,
                    // bukan tipe yang sama.
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'draft' => 'Draft',
                        'proses' => 'Proses',
                        'selesai' => 'Selesai',
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'draft' => 'gray',
                        'proses' => 'warning',
                        'selesai' => 'success',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'proses' => 'Proses',
                        'selesai' => 'Selesai',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('pickList')
                    ->label('Pick List')
                    ->button()
                    ->outlined()
                    ->icon('heroicon-o-clipboard-document-check')
                    ->url(fn (OutboundOrder $record) => PickList::getUrl(['outboundOrderId' => $record->id])),
                Tables\Actions\EditAction::make(),
                Tables\Actions\ActionGroup::make([
                    CompanyIdentityWarning::confirmBeforePrint(
                        Tables\Actions\Action::make('cetakSuratJalan')
                            ->label('Cetak Surat Jalan')
                            ->icon('heroicon-o-printer')
                            ->color('gray')
                            ->url(fn (OutboundOrder $record) => route('outbound-orders.delivery-note', $record))
                            ->openUrlInNewTab()
                    ),
                    GuardedDelete::action(),
                ])
                    ->label('Aksi lainnya')
                    ->tooltip('Aksi lainnya')
                    ->extraAttributes(['aria-label' => 'Aksi lainnya']),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    GuardedDelete::bulkAction()
                        ->before(function (Collection $records, Tables\Actions\DeleteBulkAction $action): void {
                            if ($records->contains(fn (OutboundOrder $record): bool => $record->hasConfirmedPicks())) {
                                Notification::make()->danger()->title('Order tidak bisa dihapus')
                                    ->body(OutboundOrder::STOCK_LOCK_MESSAGE)->send();
                                $action->halt();
                            }
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOutboundOrders::route('/'),
            'create' => Pages\CreateOutboundOrder::route('/create'),
            'edit' => Pages\EditOutboundOrder::route('/{record}/edit'),
        ];
    }
}

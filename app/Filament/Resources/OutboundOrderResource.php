<?php

namespace App\Filament\Resources;

use App\Filament\Pages\PickList;
use App\Filament\Resources\OutboundOrderResource\Pages;
use App\Filament\Support\CompanyIdentityWarning;
use App\Filament\Support\GuardedDelete;
use App\Models\OutboundOrder;
use App\Models\Product;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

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

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                // 'no' auto-generate di OutboundOrder::booted() (format
                // OUT-YYMMDD-NNNN), sama pola dengan InboundOrder.
                Forms\Components\Select::make('customer_id')
                    ->label('Pelanggan')
                    ->relationship('customer', 'nama')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live(),
                Forms\Components\DatePicker::make('tanggal')
                    ->label('Tanggal')
                    ->required()
                    ->default(now()),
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
                Forms\Components\Repeater::make('lines')
                    ->label('Baris SKU')
                    ->relationship()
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
                            ->searchable()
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
                    ->columns(3)
                    ->minItems(1)
                    ->required()
                    ->addActionLabel('Tambah Baris SKU'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('no')
                    ->label('No. Order')
                    ->weight('bold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('customer.nama')
                    ->label('Pelanggan')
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
                    ->searchable(),
                Tables\Columns\TextColumn::make('no_kendaraan')
                    ->label('No. Kendaraan')
                    ->searchable(),
                Tables\Columns\TextColumn::make('lines_count')
                    ->label('Jml Baris')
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
                    ->icon('heroicon-o-clipboard-document-check')
                    ->url(fn (OutboundOrder $record) => PickList::getUrl(['outboundOrderId' => $record->id])),
                Tables\Actions\Action::make('cetakSuratJalan')
                    ->label('Cetak Surat Jalan')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading('Cetak Surat Jalan — DRAFT')
                    // Review 2 O5 (2026-09-07): kalau identitas perusahaan
                    // (Pengaturan) masih kosong, tambahkan barisnya di sini
                    // -- satu modal konfirmasi digabung, bukan dua modal
                    // bertumpuk (Filament cuma dukung satu per action).
                    ->modalDescription(fn () => collect([
                        'Layout Surat Jalan ini belum diverifikasi ke form fisik asli (kertas ungu). Pastikan sudah cocok sebelum dipakai untuk transaksi resmi.',
                        CompanyIdentityWarning::isIncomplete() ? CompanyIdentityWarning::modalDescription() : null,
                    ])->filter()->implode(' '))
                    ->modalSubmitActionLabel('Ya, Lanjutkan Cetak')
                    ->url(fn (OutboundOrder $record) => route('outbound-orders.delivery-note', $record))
                    ->openUrlInNewTab(),
                Tables\Actions\EditAction::make(),
                GuardedDelete::action(),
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
            'index' => Pages\ListOutboundOrders::route('/'),
            'create' => Pages\CreateOutboundOrder::route('/create'),
            'edit' => Pages\EditOutboundOrder::route('/{record}/edit'),
        ];
    }
}

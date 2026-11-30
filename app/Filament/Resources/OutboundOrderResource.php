<?php

namespace App\Filament\Resources;

use App\Filament\Pages\OutboundCepat;
use App\Filament\Pages\OutboundData;
use App\Filament\Pages\OutboundWork;
use App\Filament\Pages\PickList;
use App\Filament\Resources\OutboundOrderResource\Pages;
use App\Filament\Support\CompanyIdentityWarning;
use App\Filament\Support\DrawerEdit;
use App\Filament\Support\GuardedDelete;
use App\Filament\Support\OrderDateCorrectionFields;
use App\Models\OutboundOrder;
use App\Models\Product;
use App\Models\Setting;
use Filament\Actions\StaticAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists\Components\ViewEntry;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class OutboundOrderResource extends Resource
{
    protected static ?string $model = OutboundOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $navigationLabel = 'Outbound';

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
                    OutboundWork::getRouteName(),
                    OutboundCepat::getRouteName(),
                    OutboundData::getRouteName(),
                ))
                ->badge(static::getNavigationBadge(), color: static::getNavigationBadgeColor())
                ->badgeTooltip(static::getNavigationBadgeTooltip())
                ->sort(static::getNavigationSort())
                ->url(static::getNavigationUrl()),
        ];
    }

    public static function getNavigationUrl(): string
    {
        return OutboundWork::getUrl();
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
        // Several field callbacks ask the same UI lock question. Reuse the
        // answer only within this form schema, rebuilt on each Livewire request.
        // Submission guards still query the current picks inside the service.
        $confirmedPicks = [];
        $hasConfirmedPicks = static function (?OutboundOrder $record) use (&$confirmedPicks): bool {
            if (! $record?->exists) {
                return false;
            }

            return $confirmedPicks[$record->getKey()] ??= $record->hasConfirmedPicks();
        };

        $revision = Forms\Components\Hidden::make('edit_revision')
            ->afterStateHydrated(fn (Forms\Components\Hidden $component, ?OutboundOrder $record) => $component->state($record?->editRevision()));
        $schema = [
            Forms\Components\Section::make('Informasi order')
                ->columnSpanFull()
                ->description('Pelanggan, jadwal, dan tujuan pengiriman.')
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    // 'no' auto-generate di OutboundOrder::booted() (format
                    // OUT-YYMMDD-NNNN), sama pola dengan InboundOrder.
                    Forms\Components\Select::make('customer_id')->extraAlpineAttributes(static::selectLifecycleAttributes())
                        ->label('Pelanggan')
                        ->relationship('customer', 'nama')
                        ->searchable()
                        ->preload()
                        ->required()
                        ->disabled($hasConfirmedPicks)
                        ->helperText(fn (?OutboundOrder $record): ?string => $hasConfirmedPicks($record)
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
                        ->disabled(fn (?OutboundOrder $record): bool => $record?->dock_finalization ?? false)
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
                        ->label('Baris SKU')->hiddenLabel()
                        ->relationship()
                        // Drawer saves run through the locked order service, never repeater autosave.
                        ->when($drawer, fn ($field) => $field->saveRelationshipsUsing(fn () => null))
                        ->disabled($hasConfirmedPicks)
                        ->schema([
                            // Review 2 Y7 (2026-09-07): dulu cuma tampil kode
                            // ("AYM-01"), sementara Penimbangan (layar A) sudah
                            // tampil "AYM-01 — Ayam Fillet Beku" -- disamakan ke
                            // versi yang lebih informatif itu (pola persis sama).
                            Forms\Components\Select::make('product_id')->extraAlpineAttributes(static::selectLifecycleAttributes())
                                ->label('Produk')->columnSpan(['default' => 1, 'md' => 2])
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
                                ->live()
                                ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set) {
                                    $unit = Product::find($state)?->outboundUnit();
                                    if ($unit !== $get('uom')) {
                                        $set('qty_diminta', null);
                                    }
                                    $set('uom', $unit);
                                })
                                ->required(),
                            Forms\Components\TextInput::make('qty_diminta')
                                ->label('Jumlah')
                                ->numeric()
                                ->minValue(0.01)
                                ->required(),
                            Forms\Components\TextInput::make('uom')
                                ->label('Satuan')->disabled()->dehydrated()
                                ->suffixIcon('heroicon-o-lock-closed')->placeholder('—'),
                        ])
                        ->columns(['default' => 1, 'md' => 4])
                        ->minItems(1)
                        ->required()
                        ->addActionLabel('Tambah produk')
                        ->addAction(fn (Forms\Components\Actions\Action $action) => $action
                            ->color('primary')
                            ->extraAttributes(['class' => 'kent-outbound-add-product'])),
                ]),
        ];
        $fields = collect($schema[0]->getChildComponents())->keyBy(fn ($field) => $field->getName());
        $schema[0]->heading(null)->description(null)
            ->extraAttributes(['class' => 'kent-outbound-order-fields'])
            ->columns(['default' => 1, 'sm' => 2])
            ->schema([$fields['customer_id']->columnSpanFull(), $fields['tanggal'], $fields['status'], $fields['tujuan'], $fields['no_kendaraan'], $fields['date_correction_reason']]);
        $schema[1]->description(null)->icon('heroicon-o-bolt')->collapsible()->collapsed()
            ->extraAttributes(['class' => 'kent-outbound-service-fields'])
            ->columns(['default' => 1, 'sm' => 2]);
        foreach ($schema[1]->getChildComponents() as $field) {
            $field->helperText(null);
        }
        $schema[2]->description(null)->extraAttributes(['class' => 'kent-outbound-product-fields']);

        return $form->schema([$revision, $schema[0], $schema[2], $schema[1]]);
    }

    private static function selectLifecycleAttributes(): array
    {
        return ['x-init' => <<<'JS'
            const node = $el;
            const state = $data;
            const getOptions = state.getExistingOptions.bind(state);
            state.getExistingOptions = async (config) => {
                if (!node.isConnected || !state.select) return [];
                try {
                    return await getOptions(config);
                } catch (error) {
                    // A pending Choices refresh can finish after its drawer was destroyed.
                    if (!node.isConnected || !state.select) return [];
                    throw error;
                }
            };
        JS];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->header(fn () => view('filament.tables.outbound-order-filters'))
            ->searchable(false)->deferFilters(false)->hiddenFilterIndicators()
            ->recordUrl(null)->recordAction('recordDetails')
            ->defaultSort('tanggal', 'desc')
            ->emptyStateHeading('Belum ada outbound order')
            ->emptyStateDescription('Buat order untuk menentukan pelanggan, tujuan, dan barang yang akan dikirim.')
            ->columns([
                Tables\Columns\TextColumn::make('no')
                    ->label('No. Order')->color('primary')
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
                Tables\Filters\Filter::make('tanggal')->query(fn ($query, array $data) => $query->when($data['value'] ?? null, fn ($query, $date) => $query->whereDate('tanggal', $date))),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'proses' => 'Proses',
                        'selesai' => 'Selesai',
                    ]),
            ])
            ->actions([])
            ->recordOnlyActions([
                Tables\Actions\ViewAction::make('recordDetails')->label('Detail Outbound')
                    ->modalHeading(fn (OutboundOrder $record): string => $record->no)
                    ->modalDescription('Detail Outbound Order')->slideOver()->modalWidth('2xl')
                    ->stickyModalHeader()->stickyModalFooter()->modalCancelAction(false)
                    ->extraModalWindowAttributes(['class' => 'wms-record-detail-drawer wms-inbound-detail-drawer kent-inbound-hybrid kent-outbound-drawer'])
                    ->infolist([ViewEntry::make('summary')->hiddenLabel()->columnSpanFull()->view('filament.outbound.drawer-summary')])
                    ->extraModalFooterActions([
                        static::deliveryNoteAction(),
                        Tables\Actions\Action::make('pickList')->label('Lanjutkan di Kerja')->icon('heroicon-o-arrow-right')
                            ->color('info')->extraAttributes(['class' => 'kent-outbound-pick-list-action'])
                            ->url(fn (OutboundOrder $record) => OutboundWork::getUrl(['order' => $record->id])),
                        DrawerEdit::configure(Tables\Actions\EditAction::make()
                            ->extraModalWindowAttributes(['class' => 'wms-inbound-detail-drawer kent-outbound-edit-drawer']), static::class),
                        GuardedDelete::action()->label('Hapus order')->icon('heroicon-o-trash')->hiddenLabel()->button()
                            ->extraAttributes(['class' => 'kent-drawer-trash', 'aria-label' => 'Hapus order'])->cancelParentActions(),
                    ]),
                static::deliveryNoteAction(),
                Tables\Actions\Action::make('pickList')->label('Lanjutkan di Kerja')->icon('heroicon-o-arrow-right')
                    ->color('info')->extraAttributes(['class' => 'kent-outbound-pick-list-action'])
                    ->url(fn (OutboundOrder $record) => OutboundWork::getUrl(['order' => $record->id])),
                DrawerEdit::configure(Tables\Actions\EditAction::make()
                    ->extraModalWindowAttributes(['class' => 'wms-inbound-detail-drawer kent-outbound-edit-drawer']), static::class),
                GuardedDelete::action(),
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

    public static function deliveryNoteAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('cetakSuratJalan')->label('Cetak Surat Jalan')
            ->icon('heroicon-o-printer')->color('warning')->extraAttributes(['class' => 'kent-drawer-print'])
            ->authorize(fn (OutboundOrder $record): bool => static::canView($record) && ! $record->isQuickLoadOpen())
            ->slideOver()->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
            ->extraModalWindowAttributes(['class' => 'wms-inbound-detail-drawer wms-inbound-document-drawer kent-receipt-drawer'])
            ->modalHeading('Surat Jalan')->modalDescription(fn (OutboundOrder $record): string => $record->no)
            ->modalSubmitAction(false)->modalCancelActionLabel('Kembali')
            ->modalFooterActions(fn ($action, OutboundOrder $record): array => [
                StaticAction::make('unduhSuratJalan')->label('Unduh')->button()->icon('heroicon-o-arrow-down-tray')
                    ->url(route('outbound-orders.delivery-note', $record))->extraAttributes(['download' => '', 'class' => 'kent-receipt-download']),
                StaticAction::make('printSuratJalan')->label('Cetak')->button()->icon('heroicon-o-printer')
                    ->alpineClickHandler('(() => { const frame = $el.closest(".fi-modal-window").querySelector(".wms-inbound-document-frame"); if (frame) { frame.contentWindow.focus(); frame.contentWindow.print(); } })()')
                    ->extraAttributes(['class' => 'kent-receipt-print']),
            ])
            ->modalContent(fn (OutboundOrder $record) => view('filament.inbound.document-preview', [
                'documentUrl' => route('outbound-orders.delivery-note', $record),
                'documentTitle' => 'Surat Jalan '.$record->no,
                'footerControls' => true,
                'identityWarning' => CompanyIdentityWarning::isIncomplete(),
                'documentHtml' => view('pdf.surat-jalan', [
                    'order' => $record->load(['customer', 'picks' => fn ($query) => $query->whereNotNull('picked_at')->when($record->dock_finalization, fn ($q) => $q->whereNotNull('gateout_at'))->with(['cage', 'outboundLine.product'])]),
                    'lembar' => Setting::current()->lembarFor('surat_jalan'),
                ])->render(),
            ]));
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

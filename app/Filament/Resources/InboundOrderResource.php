<?php

namespace App\Filament\Resources;

use App\Filament\Pages\InboundWork;
use App\Filament\Resources\InboundOrderResource\Pages;
use App\Filament\Resources\InboundOrderResource\RelationManagers;
use App\Filament\Support\CompanyIdentityWarning;
use App\Filament\Support\GuardedDelete;
use App\Filament\Support\OrderDateCorrectionFields;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Setting;
use App\Rules\ContainerNumber;
use App\Services\StockReservationService;
use Filament\Actions\StaticAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class InboundOrderResource extends Resource
{
    protected static ?string $model = InboundOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $navigationLabel = 'Inbound Order';

    protected static ?string $modelLabel = 'Inbound Order';

    protected static ?string $pluralModelLabel = 'Inbound Order';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    // UI redesign — global search topbar (2026-09-02): lihat catatan
    // panjang di CageResource soal kenapa ini perlu di-set eksplisit.
    protected static ?string $recordTitleAttribute = 'no';

    public static function getGloballySearchableAttributes(): array
    {
        return ['no', 'container_no', 'truck_plate', 'customer_delivery_note_no', 'asn_no'];
    }

    public static function form(Form $form, bool $compact = false, bool $drawer = false): Form
    {
        $schema = [
            Forms\Components\Section::make('Informasi order')
                ->heading($compact ? null : 'Informasi order')
                ->description($compact ? null : 'Data pelanggan, pengiriman, dan dokumen inbound.')
                ->extraAttributes($compact ? ['class' => 'kent-inbound-create-fields'] : [])
                ->columns($compact ? ['default' => 1, 'sm' => 2] : ['default' => 1, 'md' => 2, 'xl' => 3])
                ->schema([
                    // 'no' sengaja tidak ada di sini — auto-generate di
                    // InboundOrder::booted() (format IN-YYMMDD-NNNN), bukan
                    // input manual. Muncul lagi otomatis di form Edit karena
                    // sudah terisi di record.
                    Forms\Components\Select::make('customer_id')
                        ->label('Pelanggan')
                        ->when(
                            $drawer,
                            fn (Forms\Components\Select $field) => $field->options(Customer::query()->orderBy('nama')->pluck('nama', 'id')->all()),
                            fn (Forms\Components\Select $field) => $field->relationship('customer', 'nama'),
                        )
                        ->searchable()
                        ->preload()
                        ->columnSpan($compact ? 'full' : 1)
                        ->required(),
                    Forms\Components\Select::make('handling_billing_timing')
                        ->label('Penagihan bongkar muat (BM-KG)')->options(Customer::HANDLING_TIMINGS)
                        ->placeholder('Ikuti pengaturan customer')
                        ->required(fn (?InboundOrder $record) => $record !== null)
                        ->disabled(fn (?InboundOrder $record) => $record?->handlingBillingLocked() ?? false)
                        ->helperText('Perjanjian khusus untuk penerimaan ini. Terkunci setelah ada tagihan BM.'),
                    Forms\Components\TextInput::make('supplier')
                        ->label('Supplier')
                        ->maxLength(255),
                    Forms\Components\DatePicker::make('tanggal')
                        ->label('Tanggal')
                        ->required()
                        ->default(now()),
                    OrderDateCorrectionFields::reason(),
                    Forms\Components\TextInput::make('container_no')
                        ->label('Nomor kontainer')->maxLength(255)
                        ->rules(fn (?InboundOrder $record): array => [new ContainerNumber($record?->container_no)]),
                    Forms\Components\TextInput::make('truck_plate')->label('Plat truk')->maxLength(50),
                    Forms\Components\TextInput::make('customer_delivery_note_no')->label('Nomor surat jalan customer')->maxLength(255),
                    Forms\Components\TextInput::make('asn_no')
                        ->label('No. ASN')
                        ->maxLength(255),
                    Forms\Components\TextInput::make('estimasi_jumlah')
                        ->label('Estimasi Jumlah')
                        ->numeric()
                        ->minValue(0),
                    Forms\Components\Select::make('status')
                        ->label('Status')
                        ->columnSpan($compact ? 1 : 'full')
                        ->options([
                            'draft' => 'Draft',
                            'proses' => 'Proses',
                            'selesai' => 'Selesai',
                        ])
                        ->required()
                        ->default('draft')
                        // Review #1 D-7: begitu order punya cage, status
                        // dihitung otomatis dari status cage-nya (lihat
                        // App\Models\InboundOrder::syncStatusFromCages) —
                        // tidak boleh diinjak manual lagi supaya bisa jadi
                        // pegangan. Sebelum cage pertama dibuat, field ini
                        // tetap manual (mis. tandai 'draft').
                        ->disabled(fn (?InboundOrder $record) => $record && $record->cages()->exists())
                        ->helperText(fn (?InboundOrder $record) => $record && $record->cages()->exists()
                            ? 'Otomatis: mengikuti status cage di order ini (proses selama masih ada cage PENDING, selesai setelah semua peletakan dikonfirmasi).'
                            : null),
                ]),
            Forms\Components\Section::make('Layanan tambahan')
                ->description($compact ? null : 'Isi durasi layanan yang digunakan untuk order ini.')
                ->extraAttributes($compact ? ['class' => 'kent-inbound-create-services'] : [])
                ->collapsible(false)
                ->columns($compact ? ['default' => 1, 'sm' => 2] : ['default' => 1, 'md' => 2])
                ->schema([
                    // Billing C6 (KB6): Plug In / Overtime = JAM per order (desimal), menggantikan
                    // centang. Ditagih otomatis sebagai jam x tarif tipe Plug In / Overtime customer
                    // (Master Tarif). 0 = tidak dipakai.
                    Forms\Components\TextInput::make('plugin_jam')
                        ->label('Plug In (jam)')
                        ->numeric()
                        ->minValue(0)
                        ->step(0.25)
                        ->default(0)
                        ->helperText($compact ? 'Isi 0 jika tidak digunakan.' : 'Lama sumber listrik sementara dipakai. Contoh: 2,5. Isi 0 bila tidak dipakai.'),
                    Forms\Components\TextInput::make('overtime_jam')
                        ->label('Overtime (jam)')
                        ->numeric()
                        ->minValue(0)
                        ->step(0.25)
                        ->default(0)
                        ->helperText($compact ? 'Isi 0 jika tidak ada.' : 'Lama proses inbound di luar jam kerja normal. Isi 0 bila tidak ada.'),
                ]),
        ];

        if ($drawer) {
            $fields = collect($schema[0]->getChildComponents())->keyBy(fn ($field) => $field->getName());
            $schema = [
                Forms\Components\Section::make('Ringkasan order')
                    ->extraAttributes(['class' => 'wms-inbound-drawer-summary'])
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([$fields['customer_id']->columnSpanFull(), $fields['tanggal'], $fields['status'], $fields['handling_billing_timing']->columnSpanFull(), $fields['estimasi_jumlah'], $fields['date_correction_reason']]),
                Forms\Components\Section::make('Pengiriman dan dokumen')
                    ->icon('heroicon-o-truck')->collapsible()->collapsed()
                    ->extraAttributes(['class' => 'wms-inbound-drawer-card'])
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([$fields['supplier']->columnSpanFull(), $fields['container_no'], $fields['truck_plate'], $fields['customer_delivery_note_no'], $fields['asn_no']]),
                $schema[1]->icon('heroicon-o-bolt')->collapsible()->collapsed()
                    ->extraAttributes(['class' => 'wms-inbound-drawer-card']),
                Forms\Components\Section::make('Cage dalam order')
                    ->icon('heroicon-o-archive-box')->collapsible()->collapsed()
                    ->extraAttributes(['class' => 'wms-inbound-drawer-card'])
                    ->schema([
                        Forms\Components\ViewField::make('cage_list')->view('filament.inbound.edit-cage-list')->dehydrated(false),
                    ]),
            ];
        }

        return $form->schema($schema);
    }

    public static function table(Table $table): Table
    {
        $edit = Tables\Actions\EditAction::make()->label('Ubah')->button()
            ->slideOver()->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
            ->modalHeading('Ubah Inbound Order')
            ->modalDescription(fn (InboundOrder $record): string => $record->no)
            ->extraModalWindowAttributes(['class' => 'wms-inbound-detail-drawer wms-inbound-edit-drawer'])
            ->modalSubmitActionLabel('Simpan perubahan')
            ->modalCancelActionLabel('Batal')
            ->successNotificationTitle('Inbound order berhasil diperbarui')
            ->using(fn (InboundOrder $record, array $data) => app(StockReservationService::class)->run($record->customer_id, function () use ($record, $data) {
                $record = InboundOrder::lockForUpdate()->findOrFail($record->id);
                $record->update($data);

                return $record;
            }))
            ->databaseTransaction();
        $addCage = Tables\Actions\Action::make('tambahCage')
            ->label('Lanjutkan di Kerja')->icon('heroicon-o-arrow-right')
            ->authorize(fn (InboundOrder $record): bool => static::canEdit($record))
            ->url(fn (InboundOrder $record): string => InboundWork::getUrl(['order' => $record->id]));
        $edit->registerModalActions([$addCage]);
        $print = Tables\Actions\Action::make('cetakTandaTerima')
            ->label('Cetak Tanda Terima')->icon('heroicon-o-printer')->color('warning')->button()
            ->extraAttributes(['class' => 'kent-drawer-print'])
            ->authorize(fn (InboundOrder $record): bool => static::canView($record))
            ->slideOver()->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
            ->modalHeading('Tanda terima')
            ->modalDescription(fn (InboundOrder $record): string => $record->no)
            ->extraModalWindowAttributes(['class' => 'wms-inbound-detail-drawer wms-inbound-document-drawer kent-receipt-drawer'])
            ->modalSubmitAction(false)->modalCancelActionLabel('Kembali')
            ->modalFooterActions(fn ($action, InboundOrder $record): array => [
                StaticAction::make('unduhReceipt')->label('Unduh')->button()
                    ->icon('heroicon-o-arrow-down-tray')->url(route('inbound-orders.receipt', $record))
                    ->extraAttributes(['class' => 'kent-receipt-download', 'download' => '']),
                StaticAction::make('printReceipt')->label('Cetak')->button()
                    ->icon('heroicon-o-printer')
                    ->alpineClickHandler('(() => { const frame = $el.closest(".fi-modal-window").querySelector(".wms-inbound-document-frame"); if (frame) { frame.contentWindow.focus(); frame.contentWindow.print(); } })()')
                    ->extraAttributes(['class' => 'kent-receipt-print']),
                $action->getModalCancelAction()->color('success')->extraAttributes(['class' => 'kent-receipt-back']),
            ])
            ->modalContent(fn (InboundOrder $record) => view('filament.inbound.document-preview', [
                'documentUrl' => route('inbound-orders.receipt', $record),
                'documentTitle' => 'Tanda terima '.$record->no,
                'footerControls' => true,
                'documentHtml' => view('pdf.tanda-terima', [
                    'order' => $record->load(['customer', 'cages' => fn ($query) => $query->withInboundWeight()->with(['product', 'cageAsset'])]),
                    'lembar' => Setting::current()->lembarFor('tanda_terima'),
                ])->render(),
                'identityWarning' => CompanyIdentityWarning::isIncomplete(),
            ]));
        $delete = GuardedDelete::action()->label('Hapus order')->icon('heroicon-o-trash')->hiddenLabel()->button()
            ->extraAttributes(['class' => 'kent-drawer-trash', 'aria-label' => 'Hapus order'])->cancelParentActions();

        return $table
            ->header(fn () => view('filament.tables.inbound-order-filters'))
            ->searchable(false)
            ->deferFilters(false)
            ->hiddenFilterIndicators()
            ->recordUrl(null)
            ->recordAction('detailInbound')
            ->columns([
                Tables\Columns\TextColumn::make('no')
                    ->alignCenter()
                    ->label('No. Order')
                    ->weight('bold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('customer.nama')
                    ->alignStart()
                    ->label('Pelanggan')
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('supplier')
                    ->alignCenter()
                    ->searchable(),
                Tables\Columns\TextColumn::make('tanggal')
                    ->alignCenter()
                    // Review #1 3.1: samakan ke d/m/Y — format yang sudah
                    // jadi konvensi mayoritas di Invoice/Laporan Outbound/
                    // PDF cetak, bukan default Filament "Aug 26, 2026".
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('container_no')
                    ->alignCenter()
                    ->label('No. Container')
                    ->searchable(),
                Tables\Columns\TextColumn::make('truck_plate')->label('Plat truk')->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('customer_delivery_note_no')->label('Surat jalan customer')->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('asn_no')
                    ->alignCenter()
                    ->label('No. ASN')
                    ->searchable(),
                Tables\Columns\TextColumn::make('cages_count')
                    ->alignCenter()
                    ->label('Jumlah Cage')
                    ->counts('cages')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->alignCenter()
                    ->badge()
                    // Review #1 3.3: dulu tampil mentah "draft"/"proses"/
                    // "selesai" (huruf kecil semua, tidak ada formatStateUsing).
                    ->formatStateUsing(fn (string $state) => InboundOrder::statusLabel($state))
                    ->color(fn (string $state): string => match ($state) {
                        'draft' => 'gray',
                        'proses' => 'warning',
                        'selesai' => 'success',
                        default => 'gray',
                    })
                    ->searchable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->alignCenter()
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->alignCenter()
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\Filter::make('tanggal')
                    ->form([Forms\Components\DatePicker::make('value')->label('Tanggal inbound')])
                    ->query(function (Builder $query, array $data): Builder {
                        $date = $data['value'] ?? null;
                        if (blank($date) || validator(['date' => $date], ['date' => 'date_format:Y-m-d'])->fails()) {
                            return $query;
                        }

                        return $query->whereDate('tanggal', $date);
                    }),
            ])
            ->actions([])
            ->recordOnlyActions([
                $edit, $print, $delete, $addCage,
                Tables\Actions\ViewAction::make('detailInbound')
                    ->label('Detail Inbound')
                    ->modalHeading(fn (InboundOrder $record) => new HtmlString(view('filament.inbound.drawer-heading', ['record' => $record])->render()))
                    ->modalDescription('Detail Inbound Order')
                    ->slideOver()
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->extraModalWindowAttributes(['class' => 'wms-inbound-detail-drawer kent-inbound-hybrid'])
                    ->modalCancelAction(false)
                    ->extraModalFooterActions([$addCage, $print, $edit, $delete])
                    ->infolist(static::detailSchema()),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    GuardedDelete::bulkAction(),
                ]),
            ]);
    }

    public static function detailSchema(): array
    {
        return [
            ViewEntry::make('summary')->hiddenLabel()->view('filament.inbound.drawer-summary')->columnSpanFull(),
            Section::make('Pengiriman dan dokumen')->icon('heroicon-o-truck')->collapsible()
                ->description(fn (InboundOrder $record): string => implode(' · ', array_filter([$record->supplier, $record->container_no])))
                ->extraAttributes(['class' => 'wms-inbound-drawer-card'])->columns(['default' => 2, 'sm' => 2])->schema([
                    TextEntry::make('supplier')->label('Supplier')->placeholder('—')->columnSpanFull(),
                    TextEntry::make('container_no')->label('Nomor kontainer')->placeholder('—'),
                    TextEntry::make('truck_plate')->label('Plat truk')->placeholder('—'),
                    TextEntry::make('customer_delivery_note_no')->label('Nomor surat jalan customer')->placeholder('—'),
                    TextEntry::make('asn_no')->label('No. ASN')->placeholder('—'),
                ]),
            Section::make('Layanan tambahan')->icon('heroicon-o-bolt')->collapsible()->collapsed()
                ->description(fn (InboundOrder $record): string => 'Plug In '.$record->plugin_jam.' jam · Overtime '.$record->overtime_jam.' jam')
                ->extraAttributes(['class' => 'wms-inbound-drawer-card'])->columns(['default' => 2, 'sm' => 2])->schema([
                    TextEntry::make('plugin_jam')->label('Plug In')->suffix(' jam'),
                    TextEntry::make('overtime_jam')->label('Overtime')->suffix(' jam'),
                ]),
            Section::make('Cage dalam order')->icon('heroicon-o-archive-box')->collapsible()->collapsed()
                ->description(fn (InboundOrder $record): string => $record->cages()->count().' cage dalam order')
                ->extraAttributes(['class' => 'wms-inbound-drawer-card wms-inbound-drawer-cages'])
                ->schema([
                    ViewEntry::make('cage_list')->hiddenLabel()->view('filament.inbound.preview-cage-list'),
                ]),
            Section::make('Catatan waktu')->icon('heroicon-o-clock')->collapsible()->collapsed()
                ->description(fn (InboundOrder $record): string => 'Diperbarui '.$record->updated_at->format('d/m/Y H:i'))
                ->extraAttributes(['class' => 'wms-inbound-drawer-card'])->columns(['default' => 2, 'sm' => 2])->schema([
                    TextEntry::make('created_at')->label('Dibuat')->dateTime('d/m/Y H:i'),
                    TextEntry::make('updated_at')->label('Diperbarui')->dateTime('d/m/Y H:i'),
                ]),
        ];
    }

    public static function getRelations(): array
    {
        return [
            // Review #1 T-2 (2026-08-31): daftar cage milik order ini,
            // sebelumnya tidak ada di sini sama sekali.
            RelationManagers\CagesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInboundOrders::route('/'),
            'create' => Pages\CreateInboundOrder::route('/create'),
            'edit' => Pages\EditInboundOrder::route('/{record}/edit'),
        ];
    }
}

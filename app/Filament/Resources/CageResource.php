<?php

namespace App\Filament\Resources;

use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Filament\Resources\CageResource\Pages;
use App\Filament\Support\CompanyIdentityWarning;
use App\Filament\Support\OperationalDataTable;
use App\Livewire\RecordDrawer;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Services\BarcodeService;
use App\Services\CageCodeGenerator;
use App\Services\CageManagementService;
use App\Support\LocationCode;
use Filament\Actions\Action;
use Filament\Actions\MountableAction;
use Filament\Actions\StaticAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Infolists\Components\Actions\Action as InfolistAction;
use Filament\Infolists\Components\Section as InfolistSection;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Review #1 T-2 (2026-08-31): "Belum ada halaman Cage — /admin/cages →
 * 404" adalah akar dari sebagian besar keterputusan alur yang ditemukan
 * review (Inbound → Putaway → Outbound → Invoice tidak saling terhubung).
 * Cage adalah objek pusat sistem ini — lahir di Inbound, disimpan lewat
 * Putaway, diambil lewat Outbound, jadi dasar Invoice — tapi sebelum ini
 * cuma muncul sebagai baris di berbagai laporan yang tidak saling menunjuk.
 *
 * Revisi client poin 16: koreksi metadata melalui drawer dan hapus siklus
 * PENDING yang belum diproses. Identitas, stok, lokasi, dan tanggal masuk
 * tetap mengikuti alur operasional; mutasi dijaga CageManagementService.
 *
 * Belum menyambungkan link dari layar Pick List/Invoice (Developer B) ke
 * sini -- itu perlu koordinasi terpisah dengan B (CLAUDE.md §2), TIDAK
 * dikerjakan sepihak di sini. Sudah disambungkan dari layar-layar A:
 * Laporan Stock by Location, Laporan Aging Stock, Cetak Label Cage.
 */
class CageResource extends Resource
{
    protected static ?string $model = Cage::class;

    protected static ?string $navigationIcon = 'heroicon-o-archive-box';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Cage';

    protected static ?string $modelLabel = 'Cage';

    protected static ?string $pluralModelLabel = 'Cage';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    // UI redesign — global search topbar (2026-09-02): default Filament
    // $recordTitleAttribute null di semua Resource kita (belum pernah
    // di-set), jadi getGloballySearchableAttributes() bawaan selalu balik
    // [] -- canGloballySearch() false untuk SEMUA resource, itu sebabnya
    // search bar topbar tidak pernah muncul sama sekali (bukan butuh
    // ->globalSearch() eksplisit di panel, itu sudah true by default,
    // cuma tidak ada satu pun resource yang "boleh dicari"). Cage
    // dicocokkan ke Cage ID (juga isi barcode QR label), barcode, & lot
    // number -- 3 hal yang paling sering diketik manual saat cari cage.
    // Revisi P0 Item 1 (2026-09-22): cage_id/barcode pindah jadi accessor
    // (proxy ke CageAsset, lihat App\Models\Cage) -- aman untuk
    // $recordTitleAttribute (murni property access), TAPI global search
    // butuh kolom DB sungguhan untuk WHERE clause-nya, jadi
    // getGloballySearchableAttributes() harus lewat relasi
    // (dot-notation, didukung Filament) ke cage_assets.
    protected static ?string $recordTitleAttribute = 'cage_id';

    public static function getGloballySearchableAttributes(): array
    {
        return ['cageAsset.kode', 'cageAsset.barcode', 'lot_no', 'nomor_code'];
    }

    public static function form(Form $form): Form
    {
        // Mutasi terbatas memakai action drawer, tanpa halaman create/edit generik.
        return $form->schema([]);
    }

    public static function infolist(Infolist $infolist, bool $linkInbound = true): Infolist
    {
        return $infolist
            ->schema([
                static::detailSection('Identitas & produk', 'cage-identity', 'Identitas cage fisik dan barang dalam siklus penerimaan ini.')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('cage_id')->label('Cage ID')->fontFamily('mono'),
                        TextEntry::make('status')
                            ->label('Status operasional')->badge()
                            ->formatStateUsing(fn (Cage $record) => $record->operationalStatusLabel())
                            ->color(static::statusColor(...)),
                        TextEntry::make('stock_status')->label('Kondisi Stok')->badge()->color(fn (string $state) => match ($state) {
                            'Normal' => 'success', 'Hold' => 'warning', 'Damaged' => 'danger', default => 'gray'
                        }),
                        TextEntry::make('customer.nama')->label('Pelanggan'),
                        TextEntry::make('product.kode')->label('SKU'),
                        TextEntry::make('product.deskripsi')->label('Produk'),
                        TextEntry::make('lot_no')->label('Nomor Lot'),
                        TextEntry::make('nomor_code')->label('Code')
                            ->state(fn (Cage $record) => $record->status === CageStatus::OUT
                                ? $record->nomor_code
                                : app(CageCodeGenerator::class)->forLabel($record))
                            ->placeholder(fn (Cage $record) => $record->status === CageStatus::PENDING ? '— (menunggu peletakan)' : 'Code belum tersedia'),
                        TextEntry::make('pricing_type_id')->label('Jenis Tarif')
                            ->state(fn (Cage $record) => $record->pricingType?->nama)
                            ->placeholder('Belum dipilih — mengikuti aturan pelanggan bila tersedia'),
                    ])->columns(['default' => 1, 'md' => 3]),

                static::detailSection('Saldo & penimbangan', 'cage-balance', 'Saldo dan berat yang tercatat saat ini. Jumlah awal tetap tersedia sebagai pembanding.')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('jumlah_dus_awal')->label('Jumlah Dus Awal')->numeric(),
                        TextEntry::make('jumlah_dus_sisa')->label('Jumlah Dus Sisa')->numeric(),
                        TextEntry::make('net_kg')->label('Berat Bersih (kg)')->numeric(2),
                        TextEntry::make('gross_kg')->label('Berat Kotor (kg)')->numeric(2),
                        TextEntry::make('tare_kg')->label('Tare (kg)')->numeric(2),
                        TextEntry::make('palletType.nama')->label('Jenis Palet'),
                        TextEntry::make('tare_alasan')->label('Alasan ubah tare')
                            ->visible(fn (Cage $record) => filled($record->tare_alasan))
                            ->columnSpanFull(),
                    ])->columns(['default' => 2, 'md' => 3]),

                static::detailSection('Lokasi & dokumen', 'cage-location', 'Tanggal serta dokumen sumber siklus ini. Lokasi tercatat dapat tetap muncul sebagai riwayat setelah cage keluar.')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('inboundOrder.no')
                            ->label('No. Inbound Order')
                            ->extraAttributes(fn (Cage $record): array => $linkInbound && $record->inbound_id ? [
                                'x-on:click' => "\$dispatch('open-record-drawer', { kind: 'inbound', id: ".(int) $record->inbound_id.' })',
                                'x-on:keydown.enter.prevent' => "\$dispatch('open-record-drawer', { kind: 'inbound', id: ".(int) $record->inbound_id.' })',
                                'role' => 'button', 'tabindex' => 0,
                            ] : []),
                        TextEntry::make('location.kode')->formatStateUsing(fn (?string $state) => LocationCode::html($state))->label('Lokasi Tercatat')->placeholder(fn (Cage $record) => $record->isInTransit() ? 'Area transit' : match ($record->status) {
                            CageStatus::PENDING => '— (menunggu peletakan)',
                            CageStatus::OUT => '— (sudah keluar)',
                            default => 'Lokasi belum tersedia',
                        }),
                        TextEntry::make('tgl_masuk')->label('Tanggal Masuk')->date('d/m/Y'),
                        TextEntry::make('stack_position')->label('Level terakhir ditempatkan')->placeholder('—'),
                        TextEntry::make('tgl_keluar')->label('Tanggal Keluar')->date('d/m/Y')->placeholder('— (masih di gudang)'),
                        TextEntry::make('expiry_date')->label('Tanggal Kedaluwarsa')->date('d/m/Y')->placeholder('—'),
                    ])->columns(['default' => 1, 'md' => 3]),
                static::detailSection('Riwayat pergerakan', 'cage-movements', 'Transaksi stok masuk dan keluar pada siklus cage ini. Urutan mengikuti tanggal transaksi, kemudian waktu pencatatan.')
                    ->columnSpanFull()
                    ->schema([
                        ViewEntry::make('movementTimeline')->hiddenLabel()->columnSpanFull()
                            ->state(fn (Cage $record) => $record->stockMovements()
                                ->with(['user', 'inboundReference', 'pickReference.outboundOrder'])
                                ->orderByDesc('tanggal')->orderByDesc('created_at')->orderByDesc('id')->get())
                            ->view('filament.cages.movement-timeline'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withAllocatedDus()->withAllocatedKg()->with('awaitingAdminWeighPicks:id,cage_id'))
            ->header(fn () => view('filament.tables.cage-filters'))
            ->searchable(false)
            ->deferFilters(false)
            ->hiddenFilterIndicators()
            ->emptyStateHeading('Tidak ada cage sesuai pilihan')
            ->emptyStateDescription('Ubah pencarian atau filter untuk melihat catatan cage lainnya.')
            ->emptyStateIcon('heroicon-o-archive-box')
            ->searchPlaceholder('Cari cage, Code, pelanggan, SKU, atau lot')
            ->filtersFormWidth('2xl')
            ->filtersFormColumns(['default' => 1, 'sm' => 2])
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            ->columns([
                Tables\Columns\TextColumn::make('cageAsset.kode')
                    ->label('Cage ID')
                    ->width('152px')
                    ->extraHeaderAttributes(['class' => 'kent-cage-id-heading'])
                    ->extraCellAttributes(['class' => 'kent-cage-id-cell'])
                    ->weight('bold')
                    ->searchable()
                    ->wrap()
                    ->fontFamily('mono'),
                Tables\Columns\TextColumn::make('customer.nama')
                    ->label('Pelanggan')
                    ->width('200px')
                    ->extraCellAttributes(['style' => 'min-width: 200px'])
                    ->wrap()
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('product.kode')
                    ->label('SKU')
                    ->searchable(),
                Tables\Columns\TextColumn::make('lot_no')
                    ->label('Lot')
                    ->placeholder('—')
                    ->searchable(),
                Tables\Columns\TextColumn::make('stock_status')
                    ->label('Kondisi Stok')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Normal' => 'success', 'Hold' => 'warning', 'Damaged' => 'danger', default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('location.kode')->formatStateUsing(fn (?string $state) => LocationCode::html($state))
                    ->label('Lokasi')
                    ->placeholder(fn (Cage $record) => $record->isInTransit() ? 'Area transit' : '—'),
                Tables\Columns\TextColumn::make('stack_position')
                    ->label('Level')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('jumlah_dus_sisa')
                    ->label('Dus Sisa')
                    ->placeholder('—')
                    ->weight('bold')
                    ->numeric()->alignEnd()
                    ->sortable(),
                Tables\Columns\TextColumn::make('tgl_masuk')
                    ->label('Tanggal Masuk')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status operasional')->badge()
                    ->formatStateUsing(fn (Cage $record) => $record->operationalStatusLabel())
                    ->color(static::statusColor(...)),
                Tables\Columns\TextColumn::make('net_kg')
                    ->label('Berat Bersih')
                    ->suffix(' kg')
                    ->numeric(2)->alignEnd()
                    ->sortable(),
                Tables\Columns\TextColumn::make('reserved_qty')
                    ->label('Direservasi')
                    ->state(fn (Cage $record) => (float) ($record->jumlah_dus_sisa === null ? $record->allocated_kg : $record->allocated_dus))
                    ->formatStateUsing(fn ($state, Cage $record) => OperationalDataTable::quantity($state, $record->jumlah_dus_sisa === null ? 'kg' : 'dus'))
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('free_qty')
                    ->label('Bebas Reservasi')
                    ->state(fn (Cage $record) => max(0, (float) ($record->jumlah_dus_sisa ?? $record->net_kg)
                        - (float) ($record->jumlah_dus_sisa === null ? $record->allocated_kg : $record->allocated_dus)))
                    ->formatStateUsing(fn ($state, Cage $record) => OperationalDataTable::quantity($state, $record->jumlah_dus_sisa === null ? 'kg' : 'dus'))
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('nomor_code')
                    ->label('Code')
                    ->formatStateUsing(fn (Cage $record) => $record->status === CageStatus::OUT
                        ? $record->nomor_code
                        : app(CageCodeGenerator::class)->forLabel($record))
                    ->width('240px')
                    ->extraCellAttributes(['style' => 'min-width: 240px'])
                    ->wrap()
                    ->searchable()
                    ->placeholder('—'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('location_id')
                    ->label('Lokasi')
                    ->options(fn () => Location::orderBy('kode')->pluck('kode', 'id')),
                Tables\Filters\SelectFilter::make('stack_position')
                    ->label('Level Tumpukan')
                    ->options(fn () => Cage::whereNotNull('stack_position')->distinct()->orderBy('stack_position')
                        ->pluck('stack_position')->mapWithKeys(fn ($level) => [$level => 'Level '.$level])->all()),
                Tables\Filters\Filter::make('tgl_masuk')
                    ->form([DatePicker::make('value')->label('Tanggal Masuk')])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;
                        $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;

                        return $date && $date->format('Y-m-d') === $value ? $query->whereDate('tgl_masuk', $value) : $query;
                    }),
                Tables\Filters\SelectFilter::make('attention')
                    ->label('Perlu Perhatian')
                    ->options([
                        'expired' => 'Stok Expired',
                        'hold' => 'Cage Hold / Damaged',
                        'near' => 'Mendekati Expiry',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $activeStatuses = [CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED];

                        return match ($data['value'] ?? null) {
                            'expired' => $query->expiredStock(),
                            'hold' => $query->whereIn('status', $activeStatuses)->whereIn('stock_status', ['Hold', 'Damaged']),
                            'near' => $query->whereIn('status', $activeStatuses)
                                ->whereBetween('expiry_date', [today(), today()->addDays(7)]),
                            default => $query,
                        };
                    }),
                Tables\Filters\SelectFilter::make('customer_id')
                    ->searchable()
                    ->label('Pelanggan')
                    ->options(fn () => Customer::pluck('nama', 'id')),
                Tables\Filters\SelectFilter::make('inbound_id')
                    ->searchable()
                    ->label('Inbound Order')
                    ->options(fn () => InboundOrder::pluck('no', 'id')),
                Tables\Filters\SelectFilter::make('status')
                    ->options(fn () => collect(CageStatus::cases())->mapWithKeys(
                        fn (CageStatus $s) => [$s->value => $s->label()]
                    )),
            ])
            ->actions([])
            ->recordOnlyActions([
                Tables\Actions\ViewAction::make('view')->label('Detail')->url(null)
                    ->authorize(fn (Cage $record): bool => static::canView($record))
                    ->slideOver()->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
                    ->extraModalWindowAttributes(['class' => 'wms-record-detail-drawer wms-cage-detail-drawer'])
                    ->modalSubmitAction(false)->modalCancelAction(false)
                    ->extraModalFooterActions(fn (Cage $record): array => static::drawerActions($record, table: true))
                    ->infolist(fn (Infolist $infolist): Infolist => static::infolist($infolist)),
                static::labelPreviewAction(Tables\Actions\Action::make('cetakLabel')),
            ])
            ->recordUrl(null)->recordAction('view')
            ->defaultSort('tgl_masuk', 'desc');
    }

    private static function statusColor(Cage $record): string
    {
        if ($record->isInTransit()) {
            return 'warning';
        }

        return match ($record->status) {
            CageStatus::PENDING => 'gray',
            CageStatus::STORED => 'success',
            CageStatus::PARTIAL, CageStatus::PICKED => 'warning',
            CageStatus::OUT => 'danger',
        };
    }

    private static function detailSection(string $title, string $key, string $description): InfolistSection
    {
        return InfolistSection::make($title)->key($key)->collapsible(false)
            ->extraAttributes(['class' => 'kent-cage-detail-section'])
            ->headerActions([
                InfolistAction::make('information')->label('Informasi '.str_replace('&', 'dan', $title))
                    ->view('filament.actions.info-popover', ['description' => $description]),
            ]);
    }

    public static function drawerActions(Cage $record, bool $table = false): array
    {
        $action = $table ? Tables\Actions\Action::class : Action::class;

        return [
            static::labelPreviewAction($action::make('cetakLabel')->record($record)),
            $action::make('cageWork')->label('Lanjut / Koreksi di Inbound')->color('primary')
                ->url(InboundWork::getUrl(['order' => $record->inbound_id, 'cage' => $record->id]))
                ->authorize(fn () => auth()->user()?->role?->canAccessBackOffice() ?? false),
        ];
    }

    public static function editCageAction(MountableAction $action, bool $withReason = false): MountableAction
    {
        return $action->extraAttributes(['class' => 'kent-cage-edit'])->label('Ubah')->icon('heroicon-o-pencil-square')->button()->color('primary')
            ->authorize(fn (Cage $record): bool => static::canEdit($record))
            ->disabled(fn (Cage $record): bool => app(CageManagementService::class)->editBlockReason($record) !== null)
            ->tooltip(fn (Cage $record): ?string => app(CageManagementService::class)->editBlockReason($record))
            ->slideOver()->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
            ->extraModalWindowAttributes(['class' => 'wms-record-detail-drawer wms-cage-edit-drawer'])
            ->modalHeading(fn (Cage $record): string => 'Ubah Cage '.$record->cage_id)
            ->modalDescription('Koreksi nomor lot, tanggal kedaluwarsa, dan kondisi stok.')
            ->modalSubmitActionLabel('Simpan perubahan')->modalCancelActionLabel('Kembali')
            ->form([
                TextInput::make('lot_no')->label('Nomor Lot')->required()->maxLength(255),
                DatePicker::make('expiry_date')->label('Tanggal Kedaluwarsa')->native(),
                Select::make('stock_status')->label('Kondisi Stok (Barang)')
                    ->options(['Normal' => 'Normal', 'Hold' => 'Hold — Ditahan', 'Damaged' => 'Damaged — Barang rusak'])
                    ->helperText('Hold dan Damaged memblokir alokasi outbound. Kondisi fisik cage/palet diatur di Master Data → Cage Asset.')
                    ->native()->required(),
                Hidden::make('revision')->required(),
                ...($withReason ? [Textarea::make('reason')->label('Alasan koreksi')->required()->minLength(5)->maxLength(1000)] : []),
            ])
            ->fillForm(fn (Cage $record): array => [
                'lot_no' => $record->lot_no, 'expiry_date' => $record->expiry_date?->toDateString(),
                'stock_status' => $record->stock_status,
                'revision' => app(CageManagementService::class)->revision($record),
            ])
            ->action(function (Cage $record, array $data, $livewire): void {
                try {
                    app(CageManagementService::class)->save($record, $data, auth()->user());
                } catch (ValidationException $error) {
                    $form = $livewire instanceof HasTable && $livewire->getMountedTableAction()
                        ? $livewire->getMountedTableActionForm() : $livewire->getMountedActionForm();
                    throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(
                        fn ($messages, $key) => [$form->getStatePath().'.'.($key === 'cage' ? 'lot_no' : $key) => $messages]
                    )->all());
                }
                $record->refresh();
                $livewire->dispatch('cage-record-updated');
                Notification::make()->success()->title('Cage berhasil diperbarui')->send();
            });
    }

    public static function deleteCageAction(MountableAction $action, bool $withReason = false): MountableAction
    {
        return $action->extraAttributes(['class' => 'kent-drawer-trash kent-cage-delete'])->label('Hapus Cage')->icon('heroicon-o-trash')->iconButton()->color('danger')
            ->authorize(fn (Cage $record): bool => static::canDelete($record))
            ->disabled(fn (Cage $record): bool => app(CageManagementService::class)->deleteBlockReason($record) !== null)
            ->tooltip(fn (Cage $record): string => app(CageManagementService::class)->deleteBlockReason($record) ?? 'Hapus Cage')
            ->requiresConfirmation()->modalWidth('md')
            ->modalHeading(fn (Cage $record): string => 'Hapus Cage '.$record->cage_id.'?')
            ->modalDescription('Siklus penerimaan dan catatan stok masuknya akan dihapus. Cage Asset tetap tersimpan.')
            ->modalSubmitActionLabel('Hapus Cage')->modalCancelActionLabel('Batal')
            ->form($withReason ? [Textarea::make('reason')->label('Alasan hapus siklus')->required()->minLength(5)->maxLength(1000)] : [])
            ->cancelParentActions()
            ->action(function (Cage $record, array $data, $livewire, $action): void {
                try {
                    app(CageManagementService::class)->delete($record, auth()->user(), $data['reason'] ?? null);
                } catch (ValidationException $error) {
                    Notification::make()->danger()->title('Cage tidak dapat dihapus')->body($error->validator->errors()->first())->send();
                    $action->halt();
                }
                if ($livewire instanceof RecordDrawer) {
                    $livewire->recordId = null;
                }
                $livewire->dispatch('cage-record-updated');
                Notification::make()->success()->title('Cage berhasil dihapus')->send();
                if ($livewire instanceof Pages\ViewCage) {
                    $livewire->redirect(static::getUrl('index'), navigate: true);
                }
            });
    }

    public static function labelPreviewAction(MountableAction $action): MountableAction
    {
        return $action->label('Cetak Label')->icon('heroicon-o-printer')->color('warning')->button()
            ->extraAttributes(['class' => 'kent-drawer-print kent-cage-drawer-print'])
            ->authorize(fn (Cage $record): bool => static::canView($record))
            ->visible(fn (Cage $record): bool => $record->cage_asset_id !== null)
            ->slideOver()->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
            ->extraModalWindowAttributes([
                'class' => 'wms-record-detail-drawer wms-inbound-document-drawer wms-cage-label-drawer',
                'style' => '--wms-label-paper-width: '.config('print.inbound_label.width_mm').'mm',
            ])
            ->modalHeading('Pratinjau Label Cage')
            ->modalDescription(fn (Cage $record): string => $record->cage_id)
            ->modalSubmitAction(false)->modalCancelActionLabel('Kembali')
            ->modalFooterActions(fn ($action, Cage $record): array => [
                StaticAction::make('unduhLabel')->label('Unduh PDF')->button()->color('warning')
                    ->icon('heroicon-o-arrow-down-tray')->url(route('inbound-cages.label', ['cage' => $record, 'download' => 1]))
                    ->extraAttributes(['download' => '', 'spa-mode' => false, 'class' => 'wms-label-download'])
                    ->alpineClickHandler('$event.preventDefault(); Alpine.$data($el.closest(".fi-modal-window").querySelector(".wms-inbound-document-preview")).downloadLabel($el)'),
                StaticAction::make('printLabel')->label('Cetak')->button()->icon('heroicon-o-printer')
                    ->alpineClickHandler('(() => { const frame = $el.closest(".fi-modal-window").querySelector(".wms-inbound-document-frame"); if (frame) { frame.contentWindow.focus(); frame.contentWindow.print(); } })()'),
            ])
            ->modalContent(fn (Cage $record) => view('filament.inbound.document-preview', [
                'documentUrl' => route('inbound-cages.label', $record),
                'documentTitle' => 'Label Cage '.$record->cage_id,
                'footerControls' => true,
                'fitToWidth' => true,
                'identityWarning' => CompanyIdentityWarning::isIncomplete(),
                'documentHtml' => view('inbound.cage-label', [
                    'embeddedPreview' => true,
                    'cage' => Cage::withInboundWeight()->with(['product', 'customer', 'plannedLocation', 'location', 'cageAsset'])->findOrFail($record->id),
                    'barcodeDataUri' => app(BarcodeService::class)->toSvgDataUri($record->labelBarcode()),
                ])->render(),
            ]));
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCages::route('/'),
            'view' => Pages\ViewCage::route('/{record}'),
        ];
    }
}

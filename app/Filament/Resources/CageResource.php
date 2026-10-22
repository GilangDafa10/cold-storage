<?php

namespace App\Filament\Resources;

use App\CageStatus;
use App\Filament\Resources\CageResource\Pages;
use App\Filament\Resources\CageResource\RelationManagers\StockMovementsRelationManager;
use App\Filament\Support\CompanyIdentityWarning;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Form;
use Filament\Infolists\Components\Livewire;
use Filament\Infolists\Components\Section as InfolistSection;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Review #1 T-2 (2026-08-31): "Belum ada halaman Cage — /admin/cages →
 * 404" adalah akar dari sebagian besar keterputusan alur yang ditemukan
 * review (Inbound → Putaway → Outbound → Invoice tidak saling terhubung).
 * Cage adalah objek pusat sistem ini — lahir di Inbound, disimpan lewat
 * Putaway, diambil lewat Outbound, jadi dasar Invoice — tapi sebelum ini
 * cuma muncul sebagai baris di berbagai laporan yang tidak saling menunjuk.
 *
 * Sengaja READ-ONLY (list + view, TIDAK ada create/edit/delete) — cage
 * cuma boleh lahir lewat Penimbangan dan berubah status lewat Scan
 * Putaway/Pick/Gate-Out/PartialPickService (kontrak state machine di
 * CLAUDE.md §2), bukan lewat form CRUD generik yang bisa menabrak state
 * machine itu. Resource ini murni titik pusat untuk MELIHAT, bukan
 * mengubah.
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

    protected static ?string $navigationGroup = 'Cage';

    protected static ?string $navigationLabel = 'Cage';

    protected static ?string $modelLabel = 'Cage';

    protected static ?string $pluralModelLabel = 'Cage';

    public static function shouldRegisterNavigation(): bool
    {
        return true;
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
        // Sengaja kosong -- tidak ada create/edit page (lihat docblock class).
        return $form->schema([]);
    }

    public static function infolist(Infolist $infolist, bool $linkInbound = true): Infolist
    {
        return $infolist
            ->schema([
                InfolistSection::make('Identitas & produk')
                    ->description('Identitas cage fisik dan barang dalam siklus penerimaan ini.')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('cage_id')->label('Cage ID')->fontFamily('mono'),
                        TextEntry::make('status')
                            ->badge()
                            ->formatStateUsing(fn (CageStatus $state) => $state->label())
                            ->color(fn (CageStatus $state) => match ($state) {
                                CageStatus::PENDING => 'gray',
                                CageStatus::STORED => 'success',
                                CageStatus::PARTIAL, CageStatus::PICKED => 'warning',
                                CageStatus::OUT => 'danger',
                            }),
                        TextEntry::make('stock_status')->label('Kondisi Stok')->badge()->color(fn (string $state) => match ($state) {
                            'Normal' => 'success', 'Hold' => 'warning', 'Damaged' => 'danger', default => 'gray'
                        }),
                        TextEntry::make('customer.nama')->label('Pelanggan'),
                        TextEntry::make('product.kode')->label('SKU'),
                        TextEntry::make('product.deskripsi')->label('Produk'),
                        TextEntry::make('lot_no')->label('Nomor Lot'),
                        TextEntry::make('nomor_code')->label('Code')->placeholder(fn (Cage $record) => $record->status === CageStatus::PENDING ? '— (menunggu peletakan)' : 'Code belum tersedia'),
                        TextEntry::make('pricing_type_id')->label('Jenis Tarif')
                            ->state(fn (Cage $record) => $record->pricingType?->nama)
                            ->placeholder('Belum dipilih — mengikuti aturan pelanggan bila tersedia'),
                    ])->columns(['default' => 1, 'md' => 3]),

                InfolistSection::make('Saldo & penimbangan')
                    ->description('Saldo dan berat yang tercatat saat ini. Jumlah awal tetap tersedia sebagai pembanding.')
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

                InfolistSection::make('Lokasi & dokumen')
                    ->description('Tanggal serta dokumen sumber siklus ini. Lokasi tercatat dapat tetap muncul sebagai riwayat setelah cage keluar.')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('inboundOrder.no')
                            ->label('No. Inbound Order')
                            ->extraAttributes(fn (Cage $record): array => $linkInbound && $record->inbound_id ? [
                                'x-on:click' => "\$dispatch('open-record-drawer', { kind: 'inbound', id: ".(int) $record->inbound_id.' })',
                                'x-on:keydown.enter.prevent' => "\$dispatch('open-record-drawer', { kind: 'inbound', id: ".(int) $record->inbound_id.' })',
                                'role' => 'button', 'tabindex' => 0,
                            ] : []),
                        TextEntry::make('location.kode')->label('Lokasi Tercatat')->placeholder(fn (Cage $record) => match ($record->status) {
                            CageStatus::PENDING => '— (menunggu peletakan)',
                            CageStatus::OUT => '— (sudah keluar)',
                            default => 'Lokasi belum tersedia',
                        }),
                        TextEntry::make('tgl_masuk')->label('Tanggal Masuk')->date('d/m/Y'),
                        TextEntry::make('stack_position')->label('Level terakhir ditempatkan')->placeholder('—'),
                        TextEntry::make('tgl_keluar')->label('Tanggal Keluar')->date('d/m/Y')->placeholder('— (masih di gudang)'),
                        TextEntry::make('expiry_date')->label('Tanggal Kedaluwarsa')->date('d/m/Y')->placeholder('—'),
                    ])->columns(['default' => 1, 'md' => 3]),
                InfolistSection::make('Riwayat pergerakan')->icon('heroicon-o-arrows-right-left')
                    ->collapsible()->collapsed()->columnSpanFull()
                    ->schema([
                        Livewire::make(StockMovementsRelationManager::class, fn (Cage $record): array => [
                            'ownerRecord' => $record, 'pageClass' => Pages\ViewCage::class,
                        ])->key(fn (Cage $record): string => 'cage-drawer-movements-'.$record->id),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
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
                // Revisi P0 Item 1 (2026-09-22): dot-notation ke cage_assets
                // (bukan lagi accessor 'cage_id') -- ->searchable() butuh
                // kolom DB sungguhan, accessor tidak cukup untuk itu.
                Tables\Columns\TextColumn::make('cageAsset.kode')
                    ->label('Cage ID')
                    ->weight('semibold')
                    ->searchable()
                    ->fontFamily('mono'),
                Tables\Columns\TextColumn::make('nomor_code')
                    ->label('Code')
                    ->width('240px')
                    ->extraCellAttributes(['style' => 'min-width: 240px'])
                    ->wrap()
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('customer.nama')
                    ->label('Pelanggan')
                    ->width('220px')
                    ->extraCellAttributes(['style' => 'min-width: 220px'])
                    ->wrap()
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('product.kode')
                    ->label('SKU')
                    ->searchable(),
                Tables\Columns\TextColumn::make('lot_no')
                    ->label('Nomor Lot')
                    ->searchable(),
                Tables\Columns\TextColumn::make('location.kode')
                    ->label('Lokasi')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('jumlah_dus_sisa')
                    ->label('Dus Sisa')
                    ->numeric()->alignEnd()
                    ->sortable(),
                Tables\Columns\TextColumn::make('stack_position')->label('Level Tumpukan')->placeholder('—'),
                // Review 3 S3 -- 2 desimal eksplisit (lihat AppServiceProvider::boot()).
                Tables\Columns\TextColumn::make('net_kg')
                    ->label('Berat Bersih (kg)')
                    ->numeric(2)->alignEnd()
                    ->sortable(),
                Tables\Columns\TextColumn::make('tgl_masuk')
                    ->label('Tanggal Masuk')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (CageStatus $state) => $state->label())
                    ->color(fn (CageStatus $state) => match ($state) {
                        CageStatus::PENDING => 'gray',
                        CageStatus::STORED => 'success',
                        CageStatus::PARTIAL, CageStatus::PICKED => 'warning',
                        CageStatus::OUT => 'danger',
                    }),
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
            ->actions([
                Tables\Actions\ViewAction::make()->label('Detail')->color('gray'),
                // Revisi P0 Item 1 (2026-09-22): mengarah ke label
                // CageAsset (aset permanen) -- reprint tag rusak/hilang,
                // bukan lagi cetak rutin per-inbound.
                CompanyIdentityWarning::confirmBeforePrint(
                    Tables\Actions\Action::make('cetakLabel')
                        ->label('Cetak Label')
                        ->color('gray')
                        ->icon('heroicon-o-printer')
                        ->visible(fn (Cage $record) => $record->cage_asset_id !== null)
                        ->url(fn (Cage $record) => route('cage-assets.label', $record->cage_asset_id))
                        ->openUrlInNewTab()
                ),
            ])
            ->defaultSort('tgl_masuk', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            StockMovementsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCages::route('/'),
            'view' => Pages\ViewCage::route('/{record}'),
        ];
    }
}

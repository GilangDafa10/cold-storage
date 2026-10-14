<?php

namespace App\Filament\Resources;

use App\CageStatus;
use App\Filament\Resources\CageResource\Pages;
use App\Filament\Resources\CageResource\RelationManagers\StockMovementsRelationManager;
use App\Filament\Support\CompanyIdentityWarning;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use Filament\Forms\Form;
use Filament\Infolists\Components\Section as InfolistSection;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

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

    protected static ?string $navigationIcon = 'heroicon-o-archive-box-arrow-down';

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $navigationLabel = 'Daftar Cage';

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
        // Sengaja kosong -- tidak ada create/edit page (lihat docblock class).
        return $form->schema([]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                InfolistSection::make('Identitas')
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
                        TextEntry::make('stock_status')->label('Status Stok'),
                        TextEntry::make('customer.nama')->label('Pelanggan'),
                        TextEntry::make('product.kode')->label('SKU'),
                        TextEntry::make('product.deskripsi')->label('Produk'),
                        TextEntry::make('nomor_code')->label('Code')->placeholder(fn (Cage $record) => $record->status === CageStatus::PENDING ? '— (menunggu peletakan)' : 'Code belum tersedia'),
                        TextEntry::make('lot_no')->label('Nomor Lot'),
                        TextEntry::make('pricing_type_id')->label('Jenis Tarif')
                            ->state(fn (Cage $record) => $record->pricingType?->nama)
                            ->placeholder('— (belum dipilih, tidak ditagih)'),
                        TextEntry::make('tare_kg')->label('Tare')->suffix(' kg'),
                        TextEntry::make('tare_alasan')->label('Alasan ubah tare')
                            ->visible(fn (Cage $record) => filled($record->tare_alasan)),
                        TextEntry::make('expiry_date')->label('Tanggal Kedaluwarsa')->date('d/m/Y')->placeholder('—'),
                        // Review 2 Y8 (2026-09-07): dulu teks biasa --
                        // penelusuran buntu di sini, harus cari manual di
                        // menu Inbound Order.
                        TextEntry::make('inboundOrder.no')
                            ->label('No. Inbound Order')
                            ->url(fn (Cage $record) => $record->inbound_id
                                ? InboundOrderResource::getUrl('edit', ['record' => $record->inbound_id])
                                : null)
                            ->openUrlInNewTab(),
                        TextEntry::make('location.kode')->label('Lokasi Saat Ini')->placeholder(fn (Cage $record) => match ($record->status) {
                            CageStatus::PENDING => '— (menunggu peletakan)',
                            CageStatus::OUT => '— (sudah keluar)',
                            default => 'Lokasi belum tersedia',
                        }),
                    ])->columns(3),

                InfolistSection::make('Isi & Berat')
                    ->schema([
                        TextEntry::make('palletType.nama')->label('Jenis Palet'),
                        TextEntry::make('jumlah_dus_awal')->label('Jumlah Dus Awal'),
                        TextEntry::make('jumlah_dus_sisa')->label('Jumlah Dus Sisa'),
                        TextEntry::make('gross_kg')->label('Berat Kotor (kg)')->numeric(2),
                        TextEntry::make('tare_kg')->label('Tare (kg)')->numeric(2),
                        TextEntry::make('net_kg')->label('Berat Bersih (kg)')->numeric(2),
                        TextEntry::make('tgl_masuk')->label('Tanggal Masuk')->date('d/m/Y'),
                        TextEntry::make('tgl_keluar')->label('Tanggal Keluar')->date('d/m/Y')->placeholder('— (masih di gudang)'),
                    ])->columns(4),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                // Revisi P0 Item 1 (2026-09-22): dot-notation ke cage_assets
                // (bukan lagi accessor 'cage_id') -- ->searchable() butuh
                // kolom DB sungguhan, accessor tidak cukup untuk itu.
                Tables\Columns\TextColumn::make('cageAsset.kode')
                    ->label('Cage ID')
                    ->searchable()
                    ->fontFamily('mono'),
                Tables\Columns\TextColumn::make('nomor_code')
                    ->label('Code')
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('customer.nama')
                    ->label('Pelanggan')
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
                    ->numeric()
                    ->sortable(),
                // Review 3 S3 -- 2 desimal eksplisit (lihat AppServiceProvider::boot()).
                Tables\Columns\TextColumn::make('net_kg')
                    ->label('Berat Bersih (kg)')
                    ->numeric(2)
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
                Tables\Filters\SelectFilter::make('customer_id')
                    ->label('Pelanggan')
                    ->options(fn () => Customer::pluck('nama', 'id')),
                Tables\Filters\SelectFilter::make('inbound_id')
                    ->label('Inbound Order')
                    ->options(fn () => InboundOrder::pluck('no', 'id')),
                Tables\Filters\SelectFilter::make('status')
                    ->options(fn () => collect(CageStatus::cases())->mapWithKeys(
                        fn (CageStatus $s) => [$s->value => $s->label()]
                    )),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                // Revisi P0 Item 1 (2026-09-22): mengarah ke label
                // CageAsset (aset permanen) -- reprint tag rusak/hilang,
                // bukan lagi cetak rutin per-inbound.
                CompanyIdentityWarning::confirmBeforePrint(
                    Tables\Actions\Action::make('cetakLabel')
                        ->label('Cetak Label')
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

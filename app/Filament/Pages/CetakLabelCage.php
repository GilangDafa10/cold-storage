<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Layar Cetak Label Cage (screen 11, prd.md §5.7) sebagai menu tersendiri —
 * Review #1 T-8 (2026-08-31): sebelum ini, tombol "Cetak Label" cuma ada di
 * tabel "Cage Dibuat Sesi Ini" pada App\Filament\Pages\Penimbangan, jadi
 * begitu operator keluar dari sesi penimbangan (atau reload halaman), tidak
 * ada cara lain menemukan cage itu lagi untuk cetak ulang label yang rusak
 * atau lepas di chamber -25°C (prd.md §11.3 membahas ini cukup panjang).
 *
 * Sengaja dibuat sebagai Page read-only sederhana (bukan Resource CRUD
 * penuh) — daftar/detail Cage lintas modul yang lebih lengkap (riwayat
 * movement, dsb — T-2 di review) itu cakupannya lebih besar dan menyentuh
 * alur Developer B (partial pick, invoice) juga, jadi butuh koordinasi
 * terpisah. Layar ini fokus sempit: cari cage, cetak ulang labelnya.
 */
class CetakLabelCage extends Page implements HasTable
{
    use InteractsWithTable;

    /**
     * Layar back office (prd.md §4) — Forklift Driver/Gate Security
     * dibatasi "HANYA" ke layar scan mereka, jadi tidak termasuk ini.
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-printer';

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $navigationLabel = 'Cetak Label Cage';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'cage-labels';

    protected static ?string $title = 'Cetak Label Cage';

    protected static string $view = 'filament.pages.cetak-label-cage';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Cage::query()->with(['product', 'customer', 'inboundOrder']))
            ->columns([
                Tables\Columns\TextColumn::make('cage_id')
                    ->label('Cage ID')
                    ->searchable()
                    ->fontFamily('mono'),
                Tables\Columns\TextColumn::make('customer.nama')
                    ->label('Pelanggan')
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('product.kode')
                    ->label('SKU')
                    ->searchable(),
                Tables\Columns\TextColumn::make('product.deskripsi')
                    ->label('Produk'),
                Tables\Columns\TextColumn::make('lot_no')
                    ->label('Lot Number')
                    ->searchable(),
                Tables\Columns\TextColumn::make('inboundOrder.no')
                    ->label('No. Inbound Order')
                    ->searchable(),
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
                // Review #1 T-2 (2026-08-31): link ke halaman detail Cage
                // baru (identitas, riwayat movement) -- lihat CageResource.
                Tables\Actions\Action::make('lihatDetail')
                    ->label('Lihat Detail')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->url(fn (Cage $record) => \App\Filament\Resources\CageResource::getUrl('view', ['record' => $record])),
                Tables\Actions\Action::make('cetakLabel')
                    ->label('Cetak Label')
                    ->icon('heroicon-o-printer')
                    ->url(fn (Cage $record) => route('cages.label', $record))
                    ->openUrlInNewTab(),
            ])
            ->defaultSort('tgl_masuk', 'desc');
    }
}

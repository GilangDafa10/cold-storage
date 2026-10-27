<?php

namespace App\Filament\Exports;

use App\Models\Cage;
use App\Services\StockEligibilityService;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;

class CageExporter extends Exporter
{
    protected static ?string $model = Cage::class;

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->withAllocatedDus()->with(['product', 'customer', 'location', 'inboundOrder', 'cageAsset']);
    }

    /**
     * Kolom mengikuti prd.md §5.5 tabel "Stock by Location" + kolom umur
     * simpan (aging) untuk laporan Aging Stock — satu exporter dipakai
     * bersama kedua laporan (kolom aging tetap muncul di export Stock by
     * Location, redundan tapi tidak masalah, menghindari duplikasi class).
     */
    public static function getColumns(): array
    {
        return [
            ExportColumn::make('product.kode')->label('Product'),
            ExportColumn::make('product.deskripsi')->label('Description'),
            ExportColumn::make('product.pallet_denomination')->label('Pallet Denomination'),
            ExportColumn::make('jumlah_dus_sisa')->label('Saldo Fisik Tercatat (dus)'),
            ExportColumn::make('reserved_dus')->label('Direservasi (dus)')
                ->state(fn (Cage $record) => app(StockEligibilityService::class)->quantities($record)['reserved_dus']),
            ExportColumn::make('unreserved_dus')->label('Bebas Reservasi (dus)')
                ->state(fn (Cage $record) => app(StockEligibilityService::class)->quantities($record)['unreserved_dus']),
            ExportColumn::make('auto_pickable_dus')->label('Syarat Dasar Auto-pick (dus)')
                ->state(fn (Cage $record) => app(StockEligibilityService::class)->quantities($record)['auto_pickable_dus']),
            ExportColumn::make('reserved_kg')->label('Direservasi tanpa dus (kg)')
                ->state(fn (Cage $record) => app(StockEligibilityService::class)->quantities($record)['reserved_kg'] ?? null),
            ExportColumn::make('unreserved_kg')->label('Bebas Reservasi tanpa dus (kg)')
                ->state(fn (Cage $record) => app(StockEligibilityService::class)->quantities($record)['unreserved_kg'] ?? null),
            // Keep the old key for jobs already queued before this revision.
            ExportColumn::make('qty_available')->enabledByDefault(false)
                ->label('Saldo bebas Normal lama (belum menyaring expiry)')
                ->state(fn (Cage $record) => $record->qty_available),
            ExportColumn::make('cage_id')->label('Cage/Pallet Number'),
            ExportColumn::make('nomor_code')->label('Code'),
            ExportColumn::make('location.kode')->label('Location'),
            ExportColumn::make('product.uom')->label('UOM'),
            ExportColumn::make('stock_status')->label('Stock Status'),
            ExportColumn::make('lot_no')->label('Lot Number'),
            ExportColumn::make('expiry_date')->label('Expiry Date'),
            ExportColumn::make('expiry_status')->label('Status Expiry')
                ->state(fn (Cage $record) => app(StockEligibilityService::class)->expiryLabel($record)),
            ExportColumn::make('stock_definition')->label('Definisi Stok')
                ->state(fn () => StockEligibilityService::REPORT_DEFINITION),
            ExportColumn::make('inboundOrder.tanggal')->label('Document Date'),
            ExportColumn::make('inboundOrder.asn_no')->label('ASN No'),
            ExportColumn::make('net_kg')->label('Berat Bersih'),
            ExportColumn::make('customer.nama')->label('Pelanggan'),
            ExportColumn::make('aging_hari')
                ->label('Aging (Hari)')
                ->state(fn (Cage $record) => $record->tgl_masuk->startOfDay()->diffInDays(now()->startOfDay())),
        ];
    }

    // Review 2 Y3 (2026-09-07): judul notifikasi export dulu bahasa
    // Inggris ("Export completed") sementara isinya (getCompletedNotificationBody
    // di bawah, sudah lama Indonesia) -- default vendor
    // (Exporter::getCompletedNotificationTitle()) tidak pernah di-override
    // di 6 exporter yang sudah ada. spec §16 poin 7: bahasa aplikasi
    // Indonesia.
    public static function getCompletedNotificationTitle(Export $export): string
    {
        return 'Export selesai';
    }

    /**
     * Review 3 S10 (2026-09-08): "diexport" (kata Inggris "export" +
     * imbuhan "di-" Indonesia, campuran, bukan kata baku) diganti
     * "diekspor" (Indonesia baku) -- konsisten dengan notifikasi AWAL
     * "Mulai mengekspor :count baris..." (vendor Filament sendiri,
     * vendor/filament/actions/resources/lang/id/export.php) yang sudah
     * pakai kata dasar "ekspor" yang benar. Sebelum ini dua notifikasi
     * beda kata untuk hal yang sama persis dalam satu alur yang sama.
     */
    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Export selesai, '.number_format($export->successful_rows).' '.str('baris')->plural($export->successful_rows).' berhasil diekspor.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' '.number_format($failedRowsCount).' '.str('baris')->plural($failedRowsCount).' gagal diekspor.';
        }

        return $body;
    }
}

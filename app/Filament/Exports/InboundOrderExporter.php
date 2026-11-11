<?php

namespace App\Filament\Exports;

use App\Models\InboundOrder;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

/**
 * Laporan Inbound (screen 17, prd.md §5.5: "Inbound | Per periode / per
 * order"). Lihat komentar App\Filament\Pages\LaporanInbound untuk kenapa
 * ini DRAFT (prd.md tidak kasih daftar kolom pasti seperti Stock by
 * Location, cuma frasa pendek itu).
 */
class InboundOrderExporter extends Exporter
{
    protected static ?string $model = InboundOrder::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('no')->label('No. Order'),
            ExportColumn::make('customer.nama')->label('Pelanggan'),
            ExportColumn::make('supplier')->label('Supplier'),
            ExportColumn::make('tanggal')->label('Tanggal'),
            ExportColumn::make('container_no')->label('Nomor kontainer'),
            ExportColumn::make('truck_plate')->label('Plat truk'),
            ExportColumn::make('customer_delivery_note_no')->label('Surat jalan customer'),
            ExportColumn::make('asn_no')->label('No. ASN'),
            ExportColumn::make('status')->label('Status'),
            ExportColumn::make('cages_count')->label('Jml Cage'),
            ExportColumn::make('total_dus')->label('Total Dus'),
            ExportColumn::make('total_berat')->label('Total Berat Bersih (kg)'),
        ];
    }

    // Review 2 Y3 (2026-09-07): lihat komentar lengkap di CageExporter.
    public static function getCompletedNotificationTitle(Export $export): string
    {
        return 'Export selesai';
    }

    // Review 3 S10 (2026-09-08): lihat komentar lengkap di CageExporter.
    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Export selesai, '.number_format($export->successful_rows).' '.str('baris')->plural($export->successful_rows).' berhasil diekspor.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' '.number_format($failedRowsCount).' '.str('baris')->plural($failedRowsCount).' gagal diekspor.';
        }

        return $body;
    }
}

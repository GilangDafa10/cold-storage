<?php

namespace App\Filament\Exports;

use App\Models\Pick;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

/**
 * Kolom untuk Laporan Outbound (bagian screen 17, prd.md §5.5: "Outbound |
 * Per periode / per order"). Satu baris = satu pick (satu event
 * pengambilan cage), bukan satu baris per Outbound Order — supaya partial
 * pick (satu order bisa ambil >1 cage, satu cage bisa dipick >1 kali)
 * tetap kelihatan detail per pengambilannya, konsisten dengan cara
 * stock_movements/invoicing per_kg_hari menghitung (AGENTS-developer-B.md
 * §4 poin 10 & 16).
 */
class PickExporter extends Exporter
{
    protected static ?string $model = Pick::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('outboundOrder.no')->label('No. Outbound Order'),
            ExportColumn::make('outboundOrder.customer.nama')->label('Pelanggan'),
            ExportColumn::make('outboundOrder.tujuan')->label('Tujuan'),
            ExportColumn::make('outboundOrder.no_kendaraan')->label('No. Kendaraan'),
            ExportColumn::make('cage.cage_id')->label('Cage Number'),
            ExportColumn::make('outboundLine.product.kode')->label('Product'),
            ExportColumn::make('dus_rencana')->label('Dus Rencana'),
            ExportColumn::make('dus_aktual')->label('Dus Aktual'),
            ExportColumn::make('net_kg_keluar')->label('Berat Keluar (kg)'),
            ExportColumn::make('picked_at')->label('Tanggal Pengambilan'),
            ExportColumn::make('gateout_at')->label('Tanggal Keluar Gudang'),
            ExportColumn::make('alasan_override')->label('Alasan Override'),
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

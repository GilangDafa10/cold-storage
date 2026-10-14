<?php

namespace App\Filament\Exports;

use App\Models\StockMovement;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kartu Stock / Movement Log (screen 17, prd.md §5.5: "Riwayat tiap cage:
 * masuk, pindah, keluar"). Lihat komentar di `App\Filament\Pages\LaporanMovementLog`
 * untuk kenapa cuma "masuk"/"keluar" yang benar-benar ada datanya.
 */
class StockMovementExporter extends Exporter
{
    protected static ?string $model = StockMovement::class;

    public static function modifyQuery(Builder $query): Builder
    {
        // Eager-load instructions survive Filament's queued query serialization.
        return $query->with(['inboundReference', 'pickReference.outboundOrder', 'cage.cageAsset']);
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('tanggal')->label('Tanggal'),
            ExportColumn::make('cage.cage_id')->label('Cage Number'),
            ExportColumn::make('cage.customer.nama')->label('Pelanggan'),
            ExportColumn::make('cage.product.kode')->label('Produk'),
            ExportColumn::make('tipe')
                ->label('Tipe')
                ->state(fn (StockMovement $record) => match ($record->tipe) {
                    'IN' => 'Masuk',
                    'OUT' => 'Keluar',
                    default => $record->tipe,
                }),
            ExportColumn::make('dus')->label('Jumlah Dus'),
            ExportColumn::make('net_kg')->label('Berat (kg)'),
            ExportColumn::make('user.name')->label('User'),
            ExportColumn::make('referensi')->label('Referensi')->state(fn (StockMovement $record) => $record->referenceLabel() ?? '-'),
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

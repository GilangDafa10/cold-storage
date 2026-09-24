<?php

namespace App\Filament\Exports;

use App\Models\InvoiceLine;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

/**
 * Billing C2 (spek 9.6, KB9): export Excel per baris invoice, 14 kolom.
 * Daftar kolom mengikuti field terstruktur baris invoice; PDF invoice
 * tetap memakai kolom ringkas.
 */
class InvoiceLineExporter extends Exporter
{
    protected static ?string $model = InvoiceLine::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('tanggal')->label('Tanggal')->state(fn (InvoiceLine $r) => $r->tanggal?->format('d/m/Y')),
            ExportColumn::make('referensi')->label('Referensi'),
            ExportColumn::make('pallet_no')->label('Pallet No'),
            ExportColumn::make('tipe')->label('Tipe'),
            ExportColumn::make('lokasi')->label('Lokasi'),
            ExportColumn::make('uom')->label('UOM'),
            ExportColumn::make('kg')->label('KG')->state(fn (InvoiceLine $r) => $r->kg !== null ? (float) $r->kg : null),
            ExportColumn::make('code')->label('Code'),
            ExportColumn::make('pricing_type')->label('Pricing Type')->state(fn (InvoiceLine $r) => $r->pricingType?->nama),
            ExportColumn::make('basis')->label('Basis')->state(fn (InvoiceLine $r) => match ($r->basis) {
                'period_based' => 'Month',
                'per_event_per_day' => 'Day',
                'transaction' => 'Transaction',
                default => $r->basis,
            }),
            ExportColumn::make('hari')->label('Hari'),
            ExportColumn::make('qty')->label('Qty')->state(fn (InvoiceLine $r) => (float) $r->qty),
            ExportColumn::make('tarif')->label('Tarif')->state(fn (InvoiceLine $r) => (float) $r->tarif),
            ExportColumn::make('jumlah')->label('Jumlah')->state(fn (InvoiceLine $r) => (float) $r->jumlah),
        ];
    }

    public static function getCompletedNotificationTitle(Export $export): string
    {
        return 'Export selesai';
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return 'Export baris invoice selesai, '.number_format($export->successful_rows).' '.str('baris')->plural($export->successful_rows).' berhasil diekspor.';
    }
}

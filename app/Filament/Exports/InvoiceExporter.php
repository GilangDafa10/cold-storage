<?php

namespace App\Filament\Exports;

use App\Models\Invoice;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

/**
 * Review 2 O7 (2026-09-07): dipakai Laporan Piutang (tab ke-7 grup
 * "Laporan") — invoice status "terbit" (sudah ditagih ke customer,
 * belum dibayar; definisi persis sama dengan AttentionWidget/D-5,
 * BUKAN definisi baru). Kolom mengikuti kebutuhan piutang: siapa,
 * berapa, sejak kapan -- bukan seluruh kolom invoice mentah.
 */
class InvoiceExporter extends Exporter
{
    protected static ?string $model = Invoice::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('no')->label('No. Invoice'),
            ExportColumn::make('customer.nama')->label('Pelanggan'),
            ExportColumn::make('periode_awal')->label('Periode Awal'),
            ExportColumn::make('periode_akhir')->label('Periode Akhir'),
            ExportColumn::make('total')->label('Total (Rp)'),
            // Review 3 P2 (2026-09-08): lihat komentar lengkap di
            // LaporanPiutang -- pakai Invoice::umurPiutangHari() (tidak
            // pernah negatif) yang SAMA dengan tabel di layar, bukan
            // hitung ulang terpisah yang bisa divergen.
            ExportColumn::make('umur_hari')
                ->label('Umur Piutang (Hari)')
                ->state(fn (Invoice $record) => $record->umurPiutangHari() ?? 'Belum jatuh tempo'),
            // Billing C9: invoice bulanan (kolom baru di AKHIR supaya urutan kolom lama tidak bergeser).
            ExportColumn::make('billing_reference')->label('Referensi Tagihan')->state(fn (Invoice $record) => $record->billing_reference ?? '—'),
            ExportColumn::make('tanggal')->label('Tanggal Terbit')->state(fn (Invoice $record) => $record->tanggalTerbit()->format('d/m/Y')),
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

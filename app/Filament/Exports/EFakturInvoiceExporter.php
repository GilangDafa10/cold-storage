<?php

namespace App\Filament\Exports;

use App\Models\Invoice;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

/**
 * Revisi lanjutan #16 (2026-09-23, disetujui user): export invoice untuk
 * kebutuhan upload e-Faktur -- kolom PERSIS sesuai format yang diminta
 * (NPWP, DPP, PPN, No. Invoice, Tanggal), bukan seluruh kolom invoice
 * mentah seperti App\Filament\Exports\InvoiceExporter (itu punya
 * Laporan Piutang, kolomnya beda total: No. Invoice/Pelanggan/Periode/
 * Total/Umur Piutang -- dua exporter ini SENGAJA terpisah, tujuannya
 * beda).
 *
 * Revisi client 18 Nov: kode transaksi Coretax tersedia sebagai kolom opsional
 * dari snapshot invoice baru; lima kolom bawaan dipertahankan.
 *
 * DPP (Dasar Pengenaan Pajak) = subtotal - diskon -- BUKAN subtotal
 * mentah, karena PPN di app ini dihitung SETELAH diskon dikurangkan
 * (lihat Invoice::recalculateTotals(): total = subtotal - diskon + ppn),
 * jadi basis pajak yang benar sudah memperhitungkan diskon.
 *
 * "Tanggal" = tanggal terbit (Billing C7: akhir bulan tagihan; invoice lama = created_at) --
 * BUKAN periode_awal/periode_akhir (itu rentang TRANSAKSI yang ditagih,
 * bukan tanggal faktur itu sendiri, lihat komentar kolom "Periode
 * Transaksi" di InvoiceResource::table()).
 *
 * Invoice berstatus `draft` (belum diterbitkan) SENGAJA dikecualikan --
 * lihat ->modifyQueryUsing() di InvoiceResource, bukan di sini (Exporter
 * tidak punya hook query sendiri, query berasal dari ExportAction yang
 * memanggilnya).
 */
class EFakturInvoiceExporter extends Exporter
{
    protected static ?string $model = Invoice::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('coretax_code')->label('Kode Transaksi Coretax')->enabledByDefault(false),
            ExportColumn::make('customer.npwp')->label('NPWP'),
            ExportColumn::make('dpp')
                ->label('DPP')
                ->state(fn (Invoice $record) => $record->dppUntukPajak()),
            ExportColumn::make('ppn')
                ->label('PPN')
                ->state(fn (Invoice $record) => (float) $record->ppn),
            ExportColumn::make('no')->label('No. Invoice'),
            // Billing C7: tanggal TERBIT (akhir bulan tagihan); invoice lama tanpa
            // `tanggal` jatuh kembali ke tanggal dibuat (perilaku sebelumnya).
            ExportColumn::make('tanggal')
                ->label('Tanggal')
                ->state(fn (Invoice $record) => $record->tanggalTerbit()->format('d/m/Y')),
        ];
    }

    public static function getCompletedNotificationTitle(Export $export): string
    {
        return 'Export selesai';
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Export e-Faktur selesai, '.number_format($export->successful_rows).' '.str('baris')->plural($export->successful_rows).' berhasil diekspor.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' '.number_format($failedRowsCount).' '.str('baris')->plural($failedRowsCount).' gagal diekspor.';
        }

        return $body;
    }
}

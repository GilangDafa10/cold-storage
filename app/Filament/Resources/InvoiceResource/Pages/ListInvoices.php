<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use Filament\Resources\Pages\ListRecords;

/**
 * Tidak ada CreateAction/halaman create — invoice HANYA dibuat lewat tombol
 * "Generate Invoice Bulanan" (App\Services\InvoiceGenerationService), bukan
 * diisi manual dari kosong, supaya baris tagihan otomatis (periode/kg-hari)
 * selalu konsisten dengan billing_periods & stock_movements.
 */
class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;
}

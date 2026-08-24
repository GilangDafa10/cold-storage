<?php

namespace App\Services;

use Picqer\Barcode\BarcodeGeneratorPNG;
use Picqer\Barcode\BarcodeGeneratorSVG;

/**
 * Wrapper Code128 barcode generator (picqer/php-barcode-generator).
 *
 * Shared antara Developer A (Label Cage, Tanda Terima) dan Developer B
 * (Surat Jalan, Invoice bila perlu tampilkan barcode cage) — lihat
 * AGENTS-developer-A.md §7 & AGENTS-developer-B.md §7 titik integrasi no. 4.
 *
 * Format & isi barcode mengikuti prd.md §6: Code128, isi = Cage ID (atau
 * kode lokasi untuk label rak). Jangan generate barcode dari nol di modul
 * lain — reuse service ini.
 */
class BarcodeService
{
    /**
     * SVG string, dipakai untuk render langsung di halaman cetak (PDF via
     * dompdf mendukung <img src="data:image/svg+xml;base64,...">).
     */
    public function toSvg(string $value): string
    {
        $generator = new BarcodeGeneratorSVG;

        return $generator->getBarcode($value, $generator::TYPE_CODE_128);
    }

    /** Data URI siap pakai di atribut <img src="..."> pada Blade/PDF. */
    public function toSvgDataUri(string $value): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($this->toSvg($value));
    }

    /** PNG binary, dipakai kalau butuh raster (mis. thermal printer driver tertentu). */
    public function toPng(string $value): string
    {
        $generator = new BarcodeGeneratorPNG;

        return $generator->getBarcode($value, $generator::TYPE_CODE_128);
    }

    public function toPngDataUri(string $value): string
    {
        return 'data:image/png;base64,'.base64_encode($this->toPng($value));
    }
}

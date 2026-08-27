<?php

namespace App\Services;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Picqer\Barcode\BarcodeGeneratorPNG;
use Picqer\Barcode\BarcodeGeneratorSVG;

/**
 * Wrapper barcode/QR generator (picqer/php-barcode-generator + endroid/qr-code).
 *
 * Shared antara Developer A (Label Cage, Tanda Terima) dan Developer B
 * (Surat Jalan, Invoice bila perlu tampilkan barcode cage) — lihat
 * AGENTS-developer-A.md §7 & AGENTS-developer-B.md §7 titik integrasi no. 4.
 *
 * prd.md §6 literal minta **Code128**, isi = Cage ID (atau kode lokasi
 * untuk label rak) — method toSvg()/toPng()/dst di bawah ini tetap
 * dipertahankan apa adanya untuk siapa pun yang masih pakai Code128.
 *
 * Method toQr*() ditambahkan (2026-08-27) khusus permintaan eksplisit
 * pemilik proyek untuk mengganti simbologi Label Cage dari Code128 ke QR —
 * **deviasi sadar dari prd.md §6**, lihat catatan keputusan & implikasi
 * hardware scanner di PROGRESS.md. Method Code128 di atas TIDAK dihapus —
 * cuma ditambah alternatif, supaya modul lain yang masih andalkan Code128
 * (kalau ada) tidak ikut berubah tanpa sengaja.
 *
 * Jangan generate barcode/QR dari nol di modul lain — reuse service ini.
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

    /**
     * SVG string berisi QR code, isinya persis $value (sama kontrak dengan
     * toSvg() Code128 di atas — cuma ganti simbologi, bukan ganti apa yang
     * disandikan). Error correction level M (default endroid/qr-code) cukup
     * untuk stiker gudang yang berpotensi kotor/tergores ringan.
     */
    public function toQrSvg(string $value, int $sizePx = 300): string
    {
        $result = (new Builder(
            writer: new SvgWriter,
            data: $value,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $sizePx,
            margin: 0,
        ))->build();

        return $result->getString();
    }

    public function toQrSvgDataUri(string $value, int $sizePx = 300): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($this->toQrSvg($value, $sizePx));
    }

    public function toQrPng(string $value, int $sizePx = 300): string
    {
        $result = (new Builder(
            writer: new PngWriter,
            data: $value,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $sizePx,
            margin: 0,
        ))->build();

        return $result->getString();
    }

    public function toQrPngDataUri(string $value, int $sizePx = 300): string
    {
        return 'data:image/png;base64,'.base64_encode($this->toQrPng($value, $sizePx));
    }
}

<?php

namespace Tests\Unit;

use App\Services\BarcodeService;
use PHPUnit\Framework\TestCase;

/**
 * Method Code128 lama (toSvg/toPng/dst) sudah tercakup transitif lewat
 * PenimbanganTest & InboundReceiptControllerTest sejak awal — di sini fokus
 * ke method toQr*() baru (2026-08-27, deviasi sadar dari prd.md §6, lihat
 * komentar App\Services\BarcodeService).
 */
class BarcodeServiceTest extends TestCase
{
    public function test_to_qr_svg_produces_valid_svg_markup(): void
    {
        $svg = (new BarcodeService)->toQrSvg('CG-260827-0001');

        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('xmlns="http://www.w3.org/2000/svg"', $svg);
    }

    public function test_to_qr_svg_encodes_the_exact_input_value_not_something_else(): void
    {
        // Tidak ada decoder QR di-install (khanamiryan/php-qrcode-detector-decoder
        // cuma dependency opsional endroid/qr-code, sengaja tidak ditambah
        // demi 1 package tambahan) — jadi bukti "isi persis" dilakukan tidak
        // langsung: dua value beda HARUS menghasilkan SVG beda (kalau sama,
        // berarti value tidak benar-benar disandikan ke gambar).
        $svc = new BarcodeService;

        $svgA = $svc->toQrSvg('CG-260827-0001');
        $svgB = $svc->toQrSvg('CG-260827-0002');

        $this->assertNotSame($svgA, $svgB);
    }

    public function test_to_qr_svg_data_uri_is_a_valid_embeddable_data_uri(): void
    {
        $uri = (new BarcodeService)->toQrSvgDataUri('CG-260827-0001');

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $uri);

        $decoded = base64_decode(substr($uri, strlen('data:image/svg+xml;base64,')));
        $this->assertStringContainsString('<svg', $decoded);
    }

    public function test_to_qr_png_produces_a_valid_png_binary(): void
    {
        $png = (new BarcodeService)->toQrPng('CG-260827-0001');

        // Magic bytes PNG: 0x89 P N G \r \n 0x1A \n.
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($png, 0, 8));
    }
}

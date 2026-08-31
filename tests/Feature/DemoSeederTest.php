<?php

namespace Tests\Feature;

use App\Models\Cage;
use App\Models\InboundOrder;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Review #1 D-2 (2026-08-31): Expiry Date, No. Container, No. ASN kosong di
 * Laporan Stock by Location & Laporan Inbound -- field-nya sendiri sudah
 * benar di form/kolom laporan, cuma data demo yang tidak mengisinya, bikin
 * fitur yang sebenarnya jalan terlihat seperti belum jalan saat demo.
 * Test ini cuma pastikan seeder sekarang mengisi ketiganya, BUKAN menguji
 * ulang seluruh skenario bisnis DemoSeeder (itu delegasi ke service yang
 * sudah dites masing-masing -- FifoService, PartialPickService, dst).
 */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_cages_and_orders_have_container_asn_and_expiry_filled(): void
    {
        // Prasyarat produksi (lihat komentar DemoSeeder::run() soal $actor):
        // butuh user Supervisor sudah ada dulu sebelum seeder dijalankan.
        User::factory()->supervisor()->create();

        (new DemoSeeder())->run();

        $this->assertGreaterThan(0, InboundOrder::count());
        $this->assertGreaterThan(0, Cage::count());

        $this->assertSame(0, InboundOrder::whereNull('container_no')->count(), 'Semua order demo harus punya No. Container');
        $this->assertSame(0, InboundOrder::whereNull('asn_no')->count(), 'Semua order demo harus punya No. ASN');
        $this->assertSame(0, Cage::whereNull('expiry_date')->count(), 'Semua cage demo harus punya Expiry Date');
    }
}

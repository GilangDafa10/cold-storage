<?php

namespace Tests\Feature;

use App\Models\Cage;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\StockMovement;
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

    /**
     * Review #1 D-3 (2026-08-31): 7 dari 8 cage demo dibuat langsung lewat
     * Cage::create() (melompati Penimbangan), jadi tidak pernah menulis
     * stock_movements tipe IN yang menyertainya -- Movement Log tampil
     * timpang (banyak cage, cuma 1 baris "Masuk"). Setiap cage sekarang
     * harus punya persis 1 baris IN dengan dus/berat yang cocok.
     */
    public function test_every_seeded_cage_has_a_matching_in_movement(): void
    {
        User::factory()->supervisor()->create();

        (new DemoSeeder())->run();

        $cages = Cage::all();
        $this->assertGreaterThan(0, $cages->count());

        foreach ($cages as $cage) {
            $inMovements = StockMovement::where('cage_id', $cage->id)->where('tipe', 'IN')->get();

            $this->assertCount(1, $inMovements, "Cage {$cage->cage_id} harus punya tepat 1 baris movement IN");
            // Bandingkan ke berat SAAT DIBUAT (dus_awal x berat_per_dus),
            // BUKAN net_kg cage saat ini -- itu bisa berubah kalau cage-nya
            // sempat kena partial/full pick di seedOutboundFlow() (perilaku
            // benar: baris IN adalah catatan historis, bukan snapshot live).
            $expectedNetKgSaatMasuk = round($cage->jumlah_dus_awal * (float) $cage->product->berat_per_dus, 2);
            $this->assertEqualsWithDelta($expectedNetKgSaatMasuk, (float) $inMovements->first()->net_kg, 0.01);
        }
    }

    /**
     * Review 3 P10 (2026-09-08): sebelum ini SEMUA invoice demo status
     * 'draft' (memang begitu default generateForCustomer()) -- akibatnya
     * Laporan Piutang & panel "Perlu Perhatian" di Home SELALU kosong
     * ("Tidak ada data yang ditemukan"/"0 piutang"), reviewer eksternal
     * sempat kira fiturnya rusak total padahal cuma tidak ada data yang
     * cocok definisinya (piutang = sudah Terbit, bukan Draft). Set
     * eksplisit di seedInvoices() supaya seed apa pun -- termasuk re-seed
     * ulang setelah insiden kehilangan data production (lihat PROGRESS.md)
     * -- selalu punya contoh Terbit & Lunas, tidak cuma dipatch manual
     * sekali di database yang bisa hilang lagi.
     */
    public function test_seeded_invoices_include_at_least_one_terbit_and_one_lunas(): void
    {
        User::factory()->supervisor()->create();

        (new DemoSeeder())->run();

        $statuses = Invoice::pluck('status');

        $this->assertTrue($statuses->contains('terbit'), 'Data demo harus punya minimal 1 invoice Terbit -- kalau tidak, Laporan Piutang & panel Perlu Perhatian tidak bisa didemokan.');
        $this->assertTrue($statuses->contains('lunas'), 'Data demo harus punya minimal 1 invoice Lunas.');
    }
}

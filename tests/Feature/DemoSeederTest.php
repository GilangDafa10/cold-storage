<?php

namespace Tests\Feature;

use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\GateOutService;
use App\Services\InvoiceGenerationService;
use App\Services\PendingGateOutService;
use App\UserRole;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_account_seeders_reject_production_before_writing(): void
    {
        $this->app->instance('env', 'production');
        foreach ([new \Database\Seeders\DatabaseSeeder, new DemoSeeder] as $seeder) {
            try {
                $seeder->run();
                $this->fail('Seeder akun demo berjalan pada production.');
            } catch (\LogicException $error) {
                $this->assertStringContainsString('hanya tersedia', $error->getMessage());
            }
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_seeded_cages_and_orders_have_container_asn_and_expiry_filled(): void
    {
        // Prasyarat produksi (lihat komentar DemoSeeder::run() soal $actor):
        // butuh user Supervisor sudah ada dulu sebelum seeder dijalankan.
        User::factory()->supervisor()->create();

        (new DemoSeeder)->run();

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

        (new DemoSeeder)->run();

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

        (new DemoSeeder)->run();

        $statuses = Invoice::pluck('status');

        $this->assertTrue($statuses->contains('terbit'), 'Data demo harus punya minimal 1 invoice Terbit -- kalau tidak, Laporan Piutang & panel Perlu Perhatian tidak bisa didemokan.');
        $this->assertTrue($statuses->contains('lunas'), 'Data demo harus punya minimal 1 invoice Lunas.');
    }

    // ---- Billing C9: skenario demo baru

    public function test_seeded_invoices_have_monthly_header_and_transaction_lines(): void
    {
        User::factory()->supervisor()->create();
        (new DemoSeeder)->run();

        $bns = Customer::where('kode', 'BNS')->firstOrFail();
        $invoice = Invoice::where('customer_id', $bns->id)->firstOrFail();

        $this->assertNotNull($invoice->billing_month);
        $this->assertSame('BNS-'.$invoice->billing_month->format('Ym'), $invoice->billing_reference);
        $this->assertSame($invoice->billing_month->copy()->endOfMonth()->toDateString(), $invoice->tanggal->toDateString());
        $jenis = $invoice->lines->pluck('jenis_baris');
        $this->assertTrue($jenis->contains('overtime'), 'BNS: Overtime 1,5 jam pada Outbound Order demo');
        $this->assertTrue($jenis->contains('inbound'), 'BNS: biaya Inbound per cage');
        $this->assertSame(1.5, (float) $invoice->lines->firstWhere('jenis_baris', 'overtime')->qty);
    }

    public static function demoPreviewDates(): array
    {
        return ['early month' => ['2026-10-14'], 'same month' => ['2026-10-20']];
    }

    #[DataProvider('demoPreviewDates')]
    public function test_srf_preview_shows_daily_storage_and_plug_in_hours_for_live_demo(string $date): void
    {
        $this->travelTo(Carbon::parse($date.' 10:00:00'));
        User::factory()->supervisor()->create();
        (new DemoSeeder)->run();

        $customer = Customer::where('kode', 'SRF')->firstOrFail();
        // Di awal bulan, cage demo -15 hari masuk bulan sebelumnya. Selesaikan
        // tagihan periode itu di fixture agar preview ini bukan skenario R9.
        app(InvoiceGenerationService::class)->generateForCustomer($customer, now()->subMonthNoOverflow());
        $preview = app(InvoiceGenerationService::class)->previewForCustomer($customer, now());

        $this->assertStringContainsString('belum dikonfirmasi', $preview['blocked']);
        $this->assertSame([], $preview['lines']);
        // Complete the demonstrated departure before checking the remaining billable lines.
        $user = User::where('role', UserRole::SUPERVISOR->value)->firstOrFail();
        foreach (app(PendingGateOutService::class)->query($customer->id)->with('cage.cageAsset')->get() as $pick) {
            app(GateOutService::class)->execute($pick->cage->barcode, $user);
        }
        $preview = app(InvoiceGenerationService::class)->previewForCustomer($customer, now());
        $jenis = collect($preview['lines'])->pluck('jenis');
        $this->assertTrue($jenis->contains('plugin'), 'SRF: Plug In 2,5 jam');
        $this->assertTrue($jenis->contains('sewa_harian_sisa') || $jenis->contains('sewa_harian'), 'SRF: sewa harian per bulan');
        $plugin = collect($preview['lines'])->firstWhere('jenis', 'plugin');
        $this->assertSame(50000.0, (float) $plugin['jumlah'], '2,5 jam x Rp 20.000');
    }

    public function test_srf_preview_remains_blocked_when_previous_demo_month_is_unbilled(): void
    {
        $this->travelTo(Carbon::parse('2026-10-14 10:00:00'));
        User::factory()->supervisor()->create();
        (new DemoSeeder)->run();

        $preview = app(InvoiceGenerationService::class)->previewForCustomer(Customer::where('kode', 'SRF')->firstOrFail(), now());

        $this->assertSame([], $preview['lines']);
        $this->assertStringContainsString('belum dikonfirmasi', $preview['blocked']);
    }

    public function test_dgs_cage_without_pricing_type_is_not_billed_and_warns(): void
    {
        User::factory()->supervisor()->create();
        (new DemoSeeder)->run();

        $dgs = Customer::where('kode', 'DGS')->firstOrFail();
        $this->assertNull(Cage::where('customer_id', $dgs->id)->firstOrFail()->pricing_type_id);

        $preview = app(InvoiceGenerationService::class)->previewForCustomer($dgs, now());

        $this->assertSame([], $preview['lines']);
        $this->assertStringContainsString('belum punya pricing type', implode(' ', $preview['warnings']));
    }
}

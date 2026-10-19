<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\PalletType;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Billing C8b: layar Generate -- pilihan Bulan Tagihan, Generate Semua Customer, Pratinjau.
 */
class InvoiceGenerateLayarTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-05 09:00:00');
        $this->actingAs(User::factory()->supervisor()->create());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function customer(string $kode, string $masuk, string $type = 'Storage - Pallet'): Customer
    {
        $c = Customer::create(['kode' => $kode, 'nama' => "PT {$kode}"]);
        $p = Product::create(['customer_id' => $c->id, 'kode' => "S{$kode}", 'deskripsi' => 'x', 'uom' => 'dus']);
        RateCard::create(['customer_id' => $c->id, 'product_id' => null, 'pricing_type_id' => PricingType::where('nama', $type)->value('id'), 'tarif' => 150000, 'minimum' => 0]);

        $n = ++$this->n;
        $pallet = PalletType::firstOrCreate(['nama' => 'P'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => "L-{$n}", 'barcode' => "L-{$n}", 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $c->id, 'tanggal' => $masuk]);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $p->id, 'customer_id' => $c->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'lot_no' => 'L', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => $masuk,
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => $masuk]);

        return $c;
    }

    public function test_month_options_cover_current_and_previous_23_months_and_default_is_last_month(): void
    {
        $opsi = InvoiceResource::bulanOptions();

        $this->assertCount(24, $opsi);
        $this->assertSame(['2026-10-01' => 'Oktober 2026', '2026-09-01' => 'September 2026'], array_slice($opsi, 0, 2, true));
        $this->assertArrayHasKey('2024-11-01', $opsi);
    }

    public function test_admin_can_generate_draft_for_the_chosen_month_but_not_an_unfinished_month(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $c = $this->customer('AAA', '2026-09-10');

        Livewire::test(ListInvoices::class)
            ->callTableAction('generate', data: ['customer_id' => $c->id, 'bulan' => '2026-10-01'])
            ->assertNotified('Generate ditolak');
        $this->assertSame(0, Invoice::count());

        Livewire::test(ListInvoices::class)
            ->callTableAction('generate', data: ['customer_id' => $c->id, 'bulan' => '2026-09-01'])
            ->assertNotified();
        $this->assertSame('AAA-202609', Invoice::firstOrFail()->billing_reference);
        $this->assertSame('draft', Invoice::firstOrFail()->status);
    }

    public function test_generate_all_processes_each_customer_and_a_refusal_does_not_stop_the_others(): void
    {
        $a = $this->customer('AAA', '2026-09-10');
        $b = $this->customer('BBB', '2026-08-10'); // Agustus belum di-generate -> September ditolak
        $ok = $this->customer('CCC', '2026-09-12');

        Livewire::test(ListInvoices::class)
            ->callTableAction('generateSemua', data: ['bulan' => '2026-09-01'])
            ->assertNotified('Generate September 2026: 2 invoice dibuat/diperbarui, 1 ditolak');

        $this->assertSame(['AAA', 'CCC'], Invoice::with('customer')->get()->pluck('customer.kode')->sort()->values()->all());
        $this->assertSame(0, Invoice::where('customer_id', $b->id)->count());
    }

    public function test_generate_all_for_an_unfinished_month_refuses_everyone_and_writes_nothing(): void
    {
        $this->customer('AAA', '2026-10-01');
        $this->customer('BBB', '2026-10-02');

        Livewire::test(ListInvoices::class)
            ->callTableAction('generateSemua', data: ['bulan' => '2026-10-01'])
            ->assertNotified('Generate Oktober 2026: 0 invoice dibuat/diperbarui, 2 ditolak');

        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, InvoiceLine::count());
    }

    public function test_preview_action_shows_the_panel_without_saving_and_can_be_closed(): void
    {
        $c = $this->customer('AAA', '2026-10-01'); // Oktober belum berakhir: pratinjau tetap boleh

        $t = Livewire::test(ListInvoices::class)
            ->callTableAction('pratinjau', data: ['customer_id' => $c->id, 'bulan' => '2026-10-01'])
            ->assertSee('Pratinjau Tagihan — Oktober 2026')
            ->assertSee('belum berakhir')
            ->assertSee('Total (perkiraan)')
            ->assertSee('belum disimpan');

        $this->assertNotNull($t->get('preview'));
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, InvoiceLine::count());
        $this->assertNull(Cage::first()->tgl_tertagih_sampai);

        $t->call('tutupPratinjau')->assertDontSee('Pratinjau Tagihan — Oktober 2026');
    }

    public function test_preview_shows_the_blocking_month_message(): void
    {
        $c = $this->customer('AAA', '2026-08-10');

        Livewire::test(ListInvoices::class)
            ->callTableAction('pratinjau', data: ['customer_id' => $c->id, 'bulan' => '2026-09-01'])
            ->assertSee('Agustus 2026')
            ->assertSee('di-generate lebih dulu');
    }

    public function test_preview_totals_equal_what_generate_then_creates(): void
    {
        $c = $this->customer('AAA', '2026-09-10');

        $t = Livewire::test(ListInvoices::class)->callTableAction('pratinjau', data: ['customer_id' => $c->id, 'bulan' => '2026-09-01']);
        $preview = $t->get('preview');

        Livewire::test(ListInvoices::class)->callTableAction('generate', data: ['customer_id' => $c->id, 'bulan' => '2026-09-01']);
        $invoice = Invoice::firstOrFail();

        $this->assertEqualsWithDelta((float) $invoice->subtotal, $preview['subtotal'], 0.01);
        $this->assertEqualsWithDelta((float) $invoice->total, (float) $preview['total'], 1.0);
        $this->assertNull($preview['blocked']);
    }
}

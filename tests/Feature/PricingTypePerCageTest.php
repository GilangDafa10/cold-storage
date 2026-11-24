<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\Penimbangan;
use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\User;
use App\Services\CageAssetIdGenerator;
use App\Services\InvoiceGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Billing C5 (KB3, KB4, R8): pricing type per cage + default customer;
 * satu cage ditagih di SATU tipe.
 */
class PricingTypePerCageTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'x', 'uom' => 'dus']);
    }

    private function type(string $nama): int
    {
        return PricingType::where('nama', $nama)->value('id');
    }

    private function rate(string $type, float $tarif = 100, ?int $productId = null, ?Customer $customer = null): void
    {
        RateCard::create([
            'customer_id' => ($customer ?? $this->customer)->id, 'product_id' => $productId, 'pricing_type_id' => $this->type($type),
            'tarif' => $tarif, 'minimum' => 0,
        ]);
    }

    private function cage(?string $type = null, ?Customer $customer = null): Cage
    {
        $customer ??= $this->customer;
        $n = ++$this->n;
        $pallet = PalletType::firstOrCreate(['nama' => 'P'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => "Z-{$n}", 'barcode' => "Z-{$n}", 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-05-05']);

        return Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $this->product->id, 'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'lot_no' => 'L', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => '2026-05-05',
            'pricing_type_id' => $type ? $this->type($type) : null,
        ]);
    }

    private function generate(?Customer $customer = null)
    {
        $service = app(InvoiceGenerationService::class);
        $invoices = $service->generateForCustomer($customer ?? $this->customer, Carbon::parse('2026-06-15'), strict: false);

        return [$invoices, $service];
    }

    // ---- R8 / bug D3

    public function test_one_cage_is_billed_under_one_pricing_type_only_even_if_customer_has_two(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->rate('Storage - KG Monthly', 500);
        $cage = $this->cage('Storage - Pallet');

        [$invoices] = $this->generate();

        $this->assertCount(1, $invoices);
        $lines = $invoices->first()->lines;
        $this->assertTrue($lines->every(fn ($l) => $l->cage_id === $cage->id));
        $this->assertSame([$this->type('Storage - Pallet')], $lines->pluck('pricing_type_id')->unique()->values()->all(), 'tidak ada baris tipe KG Monthly (bug D3: dobel tagih)');
        $this->assertEqualsWithDelta(150000 + round(150000 / 30 * 26, 2), (float) $invoices->first()->subtotal, 0.01);
    }

    public function test_two_cages_of_one_customer_can_use_different_types(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->rate('Storage - KG Monthly', 500);
        $a = $this->cage('Storage - Pallet');
        $b = $this->cage('Storage - KG Monthly');

        [$invoices] = $this->generate();

        $byCage = $invoices->first()->lines->groupBy('cage_id');
        $this->assertSame([$this->type('Storage - Pallet')], $byCage[$a->id]->pluck('pricing_type_id')->unique()->all());
        $this->assertSame([$this->type('Storage - KG Monthly')], $byCage[$b->id]->pluck('pricing_type_id')->unique()->all());
    }

    public function test_product_override_still_works_within_the_cage_type(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->rate('Storage - Pallet', 999000, $this->product->id); // override produk
        $this->cage('Storage - Pallet');

        [$invoices] = $this->generate();

        $this->assertEquals(999000.0, (float) $invoices->first()->lines()->where('jenis_baris', 'sewa_bulan_penuh')->value('tarif'));
    }

    // ---- KB4: cage tanpa pricing type

    public function test_cage_without_type_is_billed_when_customer_has_exactly_one_storage_type(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage(); // tanpa tipe

        [$invoices, $service] = $this->generate();

        $this->assertCount(1, $invoices);
        $this->assertSame(['BM-KG C1 / SKU1: belum punya tarif; isi Master Tarif.'], $service->warnings);
    }

    public function test_cage_without_type_is_not_billed_and_warned_when_customer_has_two_types(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->rate('Storage - KG Monthly', 500);
        $cage = $this->cage();

        [$invoices, $service] = $this->generate();

        $this->assertCount(0, $invoices);
        $this->assertCount(2, $service->warnings);
        $this->assertStringContainsString($cage->cage_id, $service->warnings[0]);
        $this->assertStringContainsString('belum punya pricing type', $service->warnings[0]);
    }

    public function test_cage_whose_type_has_no_rate_card_is_warned(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage('Storage - KG Daily'); // customer tidak punya tarif KG Daily

        [$invoices, $service] = $this->generate();

        $this->assertCount(0, $invoices);
        $this->assertStringContainsString('belum ada tarif untuk Storage - KG Daily', $service->warnings[0]);
    }

    public function test_fully_billed_out_cage_does_not_warn(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->rate('Storage - KG Monthly', 500);
        $this->cage()->update(['status' => CageStatus::OUT]);

        [, $service] = $this->generate();

        $this->assertSame(['BM-KG C1 / SKU1: belum punya tarif; isi Master Tarif.'], $service->warnings);
    }

    // ---- default customer

    public function test_new_cage_inherits_customer_default_and_explicit_type_wins(): void
    {
        $this->rate('Storage - Pallet');
        $this->customer->update(['default_pricing_type_id' => $this->type('Storage - Pallet')]);

        $this->assertSame($this->type('Storage - Pallet'), $this->cage()->fresh()->pricing_type_id);
        $this->assertSame($this->type('Storage - KG Monthly'), $this->cage('Storage - KG Monthly')->fresh()->pricing_type_id);
    }

    public function test_customer_form_offers_only_storage_types_that_have_a_rate_card(): void
    {
        $this->rate('Storage - Pallet');
        // Inbound/Transaction tidak termasuk; KG Daily tanpa rate card juga tidak

        $t = Livewire::test(EditCustomer::class, ['record' => $this->customer->getRouteKey()]);
        $t->assertFormFieldExists('default_pricing_type_id', fn ($f) => array_values($f->getOptions()) === ['Storage - Pallet']);

        $t->fillForm(['default_pricing_type_id' => $this->type('Storage - Pallet')])->call('save')->assertHasNoFormErrors();
        $this->assertSame($this->type('Storage - Pallet'), $this->customer->fresh()->default_pricing_type_id);
    }

    // ---- Penimbangan

    private function timbang(array $extra = [])
    {
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
        $pallet = PalletType::firstOrCreate(['nama' => 'PB'], ['tare_kg' => 20, 'letter_prefix' => 'B', 'asset_code_prefix' => 'P']);
        $asset = app(CageAssetIdGenerator::class)->generateBatch($pallet, 1)->first();

        return [Livewire::test(Penimbangan::class)
            ->fillForm(array_merge([
                'inbound_id' => $order->id, 'product_id' => $this->product->id, 'jumlah_dus' => 5,
                'cage_asset_kode' => $asset->kode, 'gross_kg' => 100, 'tare_kg' => 20, 'lot_no' => 'L1', 'stock_status' => 'Normal',
            ], $extra)), $asset];
    }

    public function test_penimbangan_prefills_customer_default_and_saves_it_on_the_cage(): void
    {
        $this->rate('Storage - Pallet');
        $this->rate('Storage - KG Daily');
        $this->customer->update(['default_pricing_type_id' => $this->type('Storage - KG Daily')]);

        [$t, $asset] = $this->timbang();
        $t->assertFormSet(['pricing_type_id' => $this->type('Storage - KG Daily')])->call('create')->assertHasNoFormErrors();

        $this->assertSame($this->type('Storage - KG Daily'), Cage::where('cage_asset_id', $asset->id)->value('pricing_type_id'));
    }

    public function test_penimbangan_can_override_type_per_cage(): void
    {
        $this->rate('Storage - Pallet');
        $this->rate('Storage - KG Daily');
        $this->customer->update(['default_pricing_type_id' => $this->type('Storage - KG Daily')]);

        [$t, $asset] = $this->timbang(['pricing_type_id' => $this->type('Storage - Pallet')]);
        $t->call('create')->assertHasNoFormErrors();

        $this->assertSame($this->type('Storage - Pallet'), Cage::where('cage_asset_id', $asset->id)->value('pricing_type_id'));
    }

    public function test_penimbangan_requires_type_when_customer_has_storage_rates_and_rejects_foreign_type(): void
    {
        $this->rate('Storage - Pallet');

        [$t] = $this->timbang(['pricing_type_id' => null]);
        $t->call('create')->assertHasFormErrors(['pricing_type_id']);

        [$t2] = $this->timbang(['pricing_type_id' => $this->type('Storage - KG Monthly')]); // tanpa tarif
        $t2->call('create')->assertHasFormErrors(['pricing_type_id']);
        $this->assertSame(0, Cage::count());
    }

    public function test_penimbangan_does_not_require_type_when_customer_has_no_storage_rate(): void
    {
        [$t, $asset] = $this->timbang();
        $t->call('create')->assertHasNoFormErrors();

        $this->assertNull(Cage::where('cage_asset_id', $asset->id)->value('pricing_type_id'));
    }

    // ---- notifikasi generate

    public function test_generate_preview_shows_warning_for_unbillable_cages(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->rate('Storage - KG Monthly', 500);
        $cage = $this->cage();

        Livewire::test(ListInvoices::class)
            ->mountAction('generate')->setActionData(['customer_id' => $this->customer->id, 'bulan' => '2026-06-01'])
            ->assertSee($cage->cage_id)
            ->assertSee('belum punya pricing type');
        $this->assertDatabaseCount('invoices', 0);
    }

    // ---- migrasi data

    public function test_backfill_fills_only_customers_with_exactly_one_storage_type_and_is_idempotent(): void
    {
        $satu = $this->customer;
        $this->rate('Storage - Pallet');
        $this->rate('Storage - Pallet', 5, $this->product->id); // tipe sama, dua rate card -> tetap satu tipe
        $cageSatu = $this->cage();

        $dua = Customer::create(['kode' => 'C2', 'nama' => 'PT Dua']);
        $this->rate('Storage - Pallet', 1, null, $dua);
        $this->rate('Storage - KG Monthly', 1, null, $dua);
        $cageDua = $this->cage(null, $dua);

        DB::table('cages')->update(['pricing_type_id' => null]);
        DB::table('customers')->update(['default_pricing_type_id' => null]);

        $migration = require database_path('migrations/2026_09_25_040000_add_pricing_type_to_cages_and_customers.php');
        $ref = new \ReflectionMethod($migration, 'backfill');
        $ref->setAccessible(true);
        $ref->invoke($migration);
        $ref->invoke($migration); // idempoten

        $this->assertSame($this->type('Storage - Pallet'), $cageSatu->fresh()->pricing_type_id);
        $this->assertSame($this->type('Storage - Pallet'), $satu->fresh()->default_pricing_type_id);
        $this->assertNull($cageDua->fresh()->pricing_type_id, '2 tipe storage: dibiarkan NULL (tidak menebak)');
        $this->assertNull($dua->fresh()->default_pricing_type_id);
    }
}

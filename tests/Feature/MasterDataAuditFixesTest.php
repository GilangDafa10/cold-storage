<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Resources\CageAssetResource\Pages\ListCageAssets;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\LocationResource\Pages\ListLocations;
use App\Filament\Resources\PalletTypeResource\Pages\ListPalletTypes;
use App\Filament\Resources\PricingTypeResource\Pages\ListPricingTypes;
use App\Filament\Resources\ProductResource\Pages\ListProducts;
use App\Filament\Resources\RateCardResource\Pages\ListRateCards;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\User;
use App\Services\InvoiceGenerationService;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MasterDataAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->supervisor()->create());
    }

    private function customer(string $code): Customer
    {
        return Customer::create(['kode' => $code, 'nama' => 'PT Audit '.$code, 'alamat' => 'Alamat awal', 'telp' => '111']);
    }

    private function product(Customer $customer, string $code = 'SKU-AUDIT'): Product
    {
        return Product::create(['customer_id' => $customer->id, 'kode' => $code, 'deskripsi' => 'Produk audit', 'uom' => 'dus']);
    }

    private function type(): PricingType
    {
        return PricingType::create(['nama' => 'Audit Storage', 'unit' => 'KG', 'billing_basis' => 'per_event_per_day', 'qty_basis' => 'net_kg', 'minimum_hari' => 10]);
    }

    public function test_rate_rejects_product_from_another_customer(): void
    {
        $a = $this->customer('A');
        $b = $this->customer('B');
        $product = $this->product($a);
        $type = $this->type();
        Livewire::test(ListRateCards::class)->callAction('create', data: ['customer_id' => $b->id, 'product_id' => $product->id, 'pricing_type_id' => $type->id, 'tarif' => 25, 'minimum' => 0])->assertHasActionErrors(['product_id']);
        $this->assertSame(0, RateCard::count());

    }

    public function test_customer_default_rejects_transaction_type_not_in_options(): void
    {
        $customer = $this->customer('A');
        $type = PricingType::create(['nama' => 'Audit Event', 'unit' => 'Hour', 'billing_basis' => 'transaction', 'trigger' => 'plug_in', 'qty_basis' => 'flat']);
        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(ListCustomers::class)->callTableAction('edit', $customer, data: ['default_pricing_type_id' => $type->id])->assertHasTableActionErrors(['default_pricing_type_id']);
        $this->assertNull($customer->fresh()->default_pricing_type_id);

    }

    public function test_negative_tare_and_product_weight_are_rejected(): void
    {
        Livewire::test(ListPalletTypes::class)->callAction('create', data: ['nama' => 'Audit Negative', 'asset_code_prefix' => 'C', 'tare_kg' => -20])->assertHasActionErrors(['tare_kg']);
        $customer = $this->customer('A');
        Livewire::test(ListProducts::class)->callAction('create', data: ['customer_id' => $customer->id, 'master_search' => 'Audit weight', 'kode' => 'NEG', 'deskripsi' => 'Audit weight', 'uom' => 'dus', 'berat_per_dus' => -10])->assertHasActionErrors(['berat_per_dus']);
        $this->assertSame(0, PalletType::where('nama', 'Audit Negative')->count());
        $this->assertSame(0, Product::count());
    }

    public function test_deleting_product_preserves_specific_tariff_scope(): void
    {
        $customer = $this->customer('A');
        $product = $this->product($customer);
        $other = $this->product($customer, 'OTHER');
        $type = $this->type();
        $special = RateCard::create(['customer_id' => $customer->id, 'product_id' => $product->id, 'pricing_type_id' => $type->id, 'tarif' => 25, 'minimum' => 0]);
        RateCard::create(['customer_id' => $customer->id, 'product_id' => null, 'pricing_type_id' => $type->id, 'tarif' => 100, 'minimum' => 0]);
        Livewire::test(ListProducts::class)->callTableAction('delete', $product)->assertSuccessful();
        $this->assertModelExists($product);
        $this->assertSame($product->id, $special->fresh()->product_id);
        $this->assertSame(1, RateCard::whereNull('product_id')->count());
        $method = new \ReflectionMethod(InvoiceGenerationService::class, 'findRateCard');
        $selected = $method->invoke(app(InvoiceGenerationService::class), RateCard::orderBy('id')->get(), new Cage(['customer_id' => $customer->id, 'product_id' => $other->id, 'pricing_type_id' => $type->id]));
        $this->assertEquals(100, $selected->tarif);

    }

    public function test_deleting_used_pricing_type_shows_guarded_failure(): void
    {
        $customer = $this->customer('A');
        $type = $this->type();
        RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $type->id, 'tarif' => 100, 'minimum' => 0]);
        Livewire::test(ListPricingTypes::class)->callTableAction('delete', $type)->assertSuccessful();
        $this->assertModelExists($type);
        $this->assertSame(1, RateCard::count());
    }

    public function test_stale_customer_popup_preserves_another_operator_update(): void
    {
        $customer = $this->customer('A');
        $a = Livewire::test(ListCustomers::class)->mountTableAction('edit', $customer);
        $b = Livewire::test(ListCustomers::class)->mountTableAction('edit', $customer);
        $b->setTableActionData(['telp' => '222'])->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->assertSame('222', $customer->fresh()->telp);
        $a->setTableActionData(['alamat' => 'Alamat baru'])->callMountedTableAction()->assertHasTableActionErrors(['_master_revision']);
        $this->assertSame('222', $customer->fresh()->telp);
        $this->assertSame('Alamat awal', $customer->fresh()->alamat);

    }

    public function test_used_product_owner_is_locked_in_form_and_model(): void
    {
        $a = $this->customer('A');
        $b = $this->customer('B');
        $product = $this->product($a);
        $pallet = PalletType::create(['nama' => 'Audit Pallet', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'AUD-01', 'barcode' => 'AUD-01', 'pallet_type_id' => $pallet->id]);
        $inbound = InboundOrder::create(['customer_id' => $a->id, 'tanggal' => today()]);
        $cage = Cage::create(['cage_asset_id' => $asset->id, 'customer_id' => $a->id, 'product_id' => $product->id, 'inbound_id' => $inbound->id, 'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'lot_no' => 'AUDIT', 'tgl_masuk' => today(), 'status' => CageStatus::PENDING]);
        Livewire::test(ListProducts::class)->callTableAction('edit', $product, data: ['customer_id' => $b->id])->assertHasTableActionErrors(['customer_id']);
        $this->assertSame($cage->fresh()->customer_id, $product->fresh()->customer_id);
        $product->refresh();
        $this->expectException(ValidationException::class);
        $product->update(['customer_id' => $b->id]);

    }

    public function test_rate_customer_selector_resets_product(): void
    {
        $a = $this->customer('A');
        $b = $this->customer('B');
        $product = $this->product($a);
        $page = Livewire::test(ListRateCards::class)->mountAction('create')->setActionData(['customer_id' => $a->id, 'product_id' => $product->id]);
        $field = collect($page->instance()->getMountedActionForm()->getFlatComponents())->first(fn ($f) => $f instanceof Select && $f->getName() === 'customer_id');
        $this->assertTrue($field->isLive());
        $page->setActionData(['customer_id' => $b->id]);
        $page->assertActionDataSet(['product_id' => null]);

    }

    public function test_model_guards_reject_cross_customer_rate_and_invalid_default(): void
    {
        $a = $this->customer('A');
        $b = $this->customer('B');
        $product = $this->product($a);
        $type = $this->type();
        foreach ([
            fn () => RateCard::create(['customer_id' => $b->id, 'product_id' => $product->id, 'pricing_type_id' => $type->id, 'tarif' => 20, 'minimum' => 0]),
            fn () => $a->update(['default_pricing_type_id' => $type->id]),
            fn () => $product->update(['berat_per_dus' => -1]),
            fn () => PalletType::create(['nama' => 'Invalid', 'tare_kg' => -1]),
        ] as $save) {
            try {
                $save();
                $this->fail('Invalid master data must be rejected.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, RateCard::count());
        $this->assertNull($a->fresh()->default_pricing_type_id);
    }

    public function test_valid_storage_default_and_weight_boundaries_remain_available(): void
    {
        $customer = $this->customer('A');
        $product = $this->product($customer);
        $type = $this->type();
        RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $type->id, 'tarif' => 100, 'minimum' => 0]);
        Livewire::test(ListCustomers::class)->callTableAction('edit', $customer, data: ['default_pricing_type_id' => $type->id])->assertHasNoTableActionErrors();
        $this->assertSame($type->id, $customer->fresh()->default_pricing_type_id);
        foreach ([null, 0, 99999999.99] as $weight) {
            $product->update(['berat_per_dus' => $weight]);
            $this->assertEquals($weight, $product->fresh()->berat_per_dus);
        }
        PalletType::create(['nama' => 'Zero', 'tare_kg' => 0]);
        $this->assertEquals(0, PalletType::where('nama', 'Zero')->value('tare_kg'));
    }

    public function test_unused_product_owner_can_change_but_tariff_reference_blocks_it(): void
    {
        $a = $this->customer('A');
        $b = $this->customer('B');
        $product = $this->product($a);
        $product->update(['customer_id' => $b->id]);
        $this->assertSame($b->id, $product->fresh()->customer_id);
        RateCard::create(['customer_id' => $b->id, 'product_id' => $product->id, 'pricing_type_id' => $this->type()->id, 'tarif' => 10, 'minimum' => 0]);
        $this->expectException(ValidationException::class);
        $product->update(['customer_id' => $a->id]);
    }

    public function test_every_master_popup_rejects_stale_or_tampered_revision(): void
    {
        $customer = $this->customer('A');
        $product = $this->product($customer);
        $pallet = PalletType::create(['nama' => 'Revision pallet', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);
        $type = $this->type();
        $rate = RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $type->id, 'tarif' => 100, 'minimum' => 0]);
        $location = Location::create(['kode' => '9-01-01', 'chamber' => '9', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 10]);
        $asset = CageAsset::create(['kode' => 'REV-01', 'barcode' => 'REV-01', 'pallet_type_id' => $pallet->id]);
        foreach ([
            [ListCustomers::class, $customer, 'telp', '333'],
            [ListProducts::class, $product, 'deskripsi', 'Baru'],
            [ListPalletTypes::class, $pallet, 'tare_kg', 30],
            [ListPricingTypes::class, $type, 'nama', 'Storage baru'],
            [ListRateCards::class, $rate, 'tarif', 50],
            [ListLocations::class, $location, 'kapasitas', 12],
            [ListCageAssets::class, $asset, 'nomor_lama', 'REV-OLD'],
        ] as [$page, $record, $field, $value]) {
            $popup = Livewire::test($page)->mountTableAction('edit', $record);
            // Raw query keeps updated_at identical, exercising changes within one second.
            DB::table($record->getTable())->where('id', $record->id)->update([$field => $value]);
            $popup->callMountedTableAction()->assertHasTableActionErrors(['_master_revision']);
            $this->assertEquals($value, $record->fresh()->getAttribute($field), $page);
            Livewire::test($page)->mountTableAction('edit', $record->fresh())
                ->setTableActionData(['_master_revision' => 'forged'])
                ->callMountedTableAction()->assertHasTableActionErrors(['_master_revision']);
        }
    }
}

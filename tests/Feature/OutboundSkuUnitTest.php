<?php

namespace Tests\Feature;

use App\Filament\Pages\OutboundWork;
use App\Filament\Resources\OutboundOrderResource\Pages\EditOutboundOrder;
use App\Models\Customer;
use App\Models\OutboundOrder;
use App\Models\Product;
use App\Models\User;
use App\Services\OutboundDispatchService;
use App\Services\OutboundOrderEditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class OutboundSkuUnitTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;
    private Product $cartons;
    private Product $weight;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->customer = Customer::create(['kode' => 'UNIT', 'nama' => 'Customer satuan']);
        $this->cartons = $this->product('DUS', 'dus');
        $this->weight = $this->product('BERAT', 'kg');
    }

    private function product(string $code, string $unit): Product
    {
        return Product::create(['customer_id' => $this->customer->id, 'kode' => $code, 'deskripsi' => $code, 'uom' => $unit]);
    }

    private function legacyOrder(): OutboundOrder
    {
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        $order->lines()->create(['product_id' => $this->cartons->id, 'qty_diminta' => 3.75, 'uom' => 'kg']);

        return $order;
    }

    public function test_primary_and_additional_skus_show_locked_units_and_clear_quantities_when_units_change(): void
    {
        $page = Livewire::test(OutboundWork::class)->set('data.customer_id', $this->customer->id);
        $first = array_key_first($page->get('data.lines'));
        $page->set('data.primary_product_id', $this->cartons->id)
            ->assertSet("data.lines.$first.uom", 'dus')->assertFormFieldIsDisabled("lines.$first.uom")
            ->set("data.lines.$first.qty_diminta", 2)
            ->set('data.primary_product_id', $this->weight->id)
            ->assertSet("data.lines.$first.uom", 'kg')->assertSet("data.lines.$first.qty_diminta", null)
            ->callFormComponentAction('lines', 'add');
        $second = array_key_last($page->get('data.lines'));
        $this->assertNotSame($first, $second);
        $page->set("data.lines.$second.product_id", $this->cartons->id)
            ->assertSet("data.lines.$second.uom", 'dus')->assertFormFieldIsDisabled("lines.$second.uom")
            ->assertSet("data.lines.$first.uom", 'kg');
    }

    public function test_create_rejects_mismatched_units_unknown_master_and_unmarked_temporary_skus_without_saving(): void
    {
        $unknown = $this->product('LAIN', 'pak');
        $temporary = $this->product('SEMENTARA', 'kg');
        $temporary->update(['is_temporary' => true]);
        $cases = [
            [$this->cartons, 'kg', 'uom'], [$this->cartons, 'ton', 'uom'], [$this->weight, 'dus', 'uom'],
            [$unknown, 'dus', 'product_id'], [$temporary, 'kg', 'product_id'],
        ];
        foreach ($cases as [$product, $unit, $field]) {
            try {
                app(OutboundDispatchService::class)->save(null, ['customer_id' => $this->customer->id,
                    'lines' => [['product_id' => $product->id, 'qty_diminta' => 1, 'uom' => $unit]]], $this->admin, (string) Str::uuid());
                $this->fail('Permintaan harus ditolak sebelum alokasi.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('lines.0.'.$field, $e->errors());
            }
        }
        $this->assertDatabaseCount('outbound_orders', 0);
        $this->assertDatabaseCount('picks', 0);
    }

    public function test_open_form_rechecks_master_unit_before_reserving_stock(): void
    {
        $page = Livewire::test(OutboundWork::class)->set('data.customer_id', $this->customer->id)
            ->set('data.primary_product_id', $this->cartons->id);
        $key = array_key_first($page->get('data.lines'));
        $page->set("data.lines.$key.qty_diminta", 6)->assertSet("data.lines.$key.uom", 'dus');
        $this->cartons->update(['uom' => 'kg']);
        $page->call('save')->assertHasFormErrors(["lines.$key.uom"])->assertSee('Pilih ulang SKU');
        $this->assertDatabaseCount('outbound_orders', 0);
        $this->assertDatabaseCount('picks', 0);
    }

    public function test_edit_keeps_historical_unit_for_header_correction_and_checks_new_or_changed_demand(): void
    {
        $order = $this->legacyOrder();
        $line = $order->lines()->sole();
        $key = 'record-'.$line->id;
        Livewire::test(EditOutboundOrder::class, ['record' => $order->id])
            ->assertSet("data.lines.$key.uom", 'kg')->assertFormFieldIsDisabled("lines.$key.uom")
            ->set('data.tujuan', 'Alamat baru')->call('save')->assertHasNoFormErrors();
        $this->assertSame('Alamat baru', $order->fresh()->tujuan);
        $this->assertSame('kg', $line->fresh()->uom);
        $service = app(OutboundOrderEditService::class);
        $row = $line->only(['id', 'product_id', 'qty_diminta', 'uom']);
        foreach ([[$key, array_replace($row, ['qty_diminta' => 5])], ['baru', ['product_id' => $this->cartons->id, 'qty_diminta' => 3, 'uom' => 'kg']]] as [$inputKey, $inputRow]) {
            try {
                $service->save($order, ['lines' => [$key => $row, $inputKey => $inputRow]]);
                $this->fail('Baris baru atau permintaan yang diubah harus mengikuti master.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey("data.lines.$inputKey.uom", $e->errors());
            }
        }
        $this->assertSame('3.75', $line->fresh()->qty_diminta);
        Livewire::test(EditOutboundOrder::class, ['record' => $order->id])
            ->set("data.lines.$key.product_id", $this->weight->id)->assertSet("data.lines.$key.uom", 'kg')
            ->set("data.lines.$key.product_id", $this->cartons->id)->assertSet("data.lines.$key.uom", 'dus')
            ->assertSet("data.lines.$key.qty_diminta", null)
            ->set("data.lines.$key.qty_diminta", 6)->call('save')->assertHasNoFormErrors();
        $this->assertSame('dus', $line->fresh()->uom);
    }

    public function test_repeating_an_order_and_restoring_an_unsaved_draft_require_fresh_quantity_when_unit_changed(): void
    {
        $order = $this->legacyOrder();
        $page = Livewire::test(OutboundWork::class)->set('data.customer_id', $this->customer->id)->call('repeatLastOrder');
        $row = collect($page->get('data.lines'))->sole();
        $this->assertSame('dus', $row['uom']);
        $this->assertNull($row['qty_diminta']);
        $this->assertSame('kg', $order->lines()->sole()->uom);

        session()->put('outbound.work.'.$this->admin->id, ['data' => ['customer_id' => $this->customer->id,
            'lines' => [['product_id' => $this->cartons->id, 'qty_diminta' => 3.75, 'uom' => 'kg']]]]);
        $restored = collect(Livewire::test(OutboundWork::class)->get('data.lines'))->sole();
        $this->assertSame('dus', $restored['uom']);
        $this->assertNull($restored['qty_diminta']);
    }
}

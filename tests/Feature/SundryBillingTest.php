<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundWork;
use App\Filament\Pages\OutboundWork;
use App\Filament\Resources\PricingTypeResource\Pages\CreatePricingType;
use App\Filament\Resources\PricingTypeResource\Pages\ListPricingTypes;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\InvoiceLine;
use App\Models\OutboundOrder;
use App\Models\PricingType;
use App\Models\RateCard;
use App\Models\SundryCharge;
use App\Models\User;
use App\Services\InvoiceGenerationService;
use App\Services\MonthlyInvoiceService;
use App\Services\SundryChargeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SundryBillingTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Customer $customer;

    private InboundOrder $inbound;

    private RateCard $rate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-12 10:00:00', 'Asia/Jakarta'));
        $this->actor = User::factory()->create();
        $this->actingAs($this->actor);
        $this->customer = Customer::create(['kode' => 'SUN', 'nama' => 'PT Sundries']);
        $this->inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-10-01']);
        $type = PricingType::create(['nama' => 'Bungkus plastik', 'unit' => 'Item', 'billing_basis' => 'transaction', 'trigger' => 'sundries', 'qty_basis' => 'flat']);
        $this->rate = RateCard::create(['customer_id' => $this->customer->id, 'pricing_type_id' => $type->id, 'tarif' => 2500, 'minimum' => 0]);
    }

    private function payload(array $extra = []): array
    {
        return $extra + ['request_token' => (string) Str::uuid(), 'rate_card_id' => $this->rate->id, 'quantity' => 2, 'occurred_on' => '2026-10-10'];
    }

    private function add(array $extra = []): SundryCharge
    {
        return app(SundryChargeService::class)->add($this->inbound, $this->payload($extra), $this->actor);
    }

    public function test_snapshot_price_is_used_and_generation_retries_never_charge_twice(): void
    {
        $data = $this->payload();
        $service = app(SundryChargeService::class);
        $first = $service->add($this->inbound, $data, $this->actor);
        $this->assertSame($first->id, $service->add($this->inbound, $data, $this->actor)->id);
        $this->rate->update(['tarif' => 9900]);
        $billing = app(InvoiceGenerationService::class);
        $preview = $billing->previewForCustomer($this->customer, Carbon::parse('2026-10-01'));
        $this->assertSame(5000.0, $preview['subtotal']);
        $invoice = $billing->generateForCustomer($this->customer, Carbon::parse('2026-10-01'))->sole();
        $line = $invoice->lines()->sole();
        $this->assertSame('sundries:'.$first->id, $line->ledger_key);
        $this->assertSame('5000.00', $line->jumlah);
        $this->assertSame($line->id, $first->fresh()->invoice_line_id);
        $this->assertTrue($billing->generateForCustomer($this->customer, Carbon::parse('2026-10-01'))->isEmpty());
        $this->assertSame(1, InvoiceLine::count());
    }

    public function test_cancelled_charges_are_not_billed_and_cancellation_is_idempotent(): void
    {
        $charge = $this->add();
        $service = app(SundryChargeService::class);
        $service->cancel($this->inbound, $charge->id, $this->actor);
        $service->cancel($this->inbound, $charge->id, $this->actor);
        $this->assertNotNull($charge->fresh()->cancelled_at);
        $this->assertTrue(app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-10-01'))->isEmpty());
        $this->assertDatabaseCount('activity_logs', 2);
    }

    public function test_billed_charge_cannot_be_cancelled_from_the_order(): void
    {
        $charge = $this->add();
        app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-10-01'));
        $this->expectException(ValidationException::class);
        app(SundryChargeService::class)->cancel($this->inbound, $charge->id, $this->actor);
    }

    public function test_late_charge_goes_to_next_month_without_changing_issued_invoice(): void
    {
        $this->add();
        $billing = app(InvoiceGenerationService::class);
        $invoice = $billing->generateForCustomer($this->customer, Carbon::parse('2026-10-01'))->sole();
        $invoice->update(['status' => 'terbit']);
        $before = $invoice->fresh()->getAttributes();
        $this->add(['quantity' => 3]);
        $this->assertTrue($billing->generateForCustomer($this->customer, Carbon::parse('2026-10-01'))->isEmpty());
        $this->travelTo(Carbon::parse('2026-12-02'));
        $next = $billing->generateForCustomer($this->customer, Carbon::parse('2026-11-01'))->sole();
        $this->assertSame('7500.00', $next->subtotal);
        $this->assertSame($before, $invoice->fresh()->getAttributes());
    }

    public function test_monthly_review_detects_new_charges_and_requires_reprepare(): void
    {
        $this->add();
        $service = app(MonthlyInvoiceService::class);
        $month = Carbon::parse('2026-10-01');
        $service->prepare($month);
        $row = collect($service->review($month)['rows'])->sole();
        $this->assertSame('ready', $row['status']);
        $this->add(['quantity' => 1]);
        $result = $service->issue($month, [$row['invoice_id'] => $row['fingerprint']], $this->actor);
        $this->assertSame(0, $result['issued']);
        $service->prepare($month);
        $row = collect($service->review($month)['rows'])->sole();
        $this->assertSame(1, $service->issue($month, [$row['invoice_id'] => $row['fingerprint']], $this->actor)['issued']);
        $this->assertSame(2, InvoiceLine::count());
    }

    public function test_other_customer_rates_wrong_units_negative_or_future_inputs_are_rejected(): void
    {
        $other = Customer::create(['kode' => 'SUN2', 'nama' => 'Pelanggan Lain Sundries']);
        $rate = RateCard::create(['customer_id' => $other->id, 'pricing_type_id' => $this->rate->pricing_type_id, 'tarif' => 1]);
        foreach ([['rate_card_id' => $rate->id], ['quantity' => -1], ['quantity' => '1.001'], ['occurred_on' => '2026-12-01'], ['occurred_on' => '2026-09-30']] as $bad) {
            try {
                $this->add($bad);
                $this->fail('Invalid charge accepted');
            } catch (ValidationException) {
                $this->assertSame(0, SundryCharge::count());
            }
        }
        $this->rate->pricingType->update(['unit' => 'Hour']);
        $this->expectException(ValidationException::class);
        $this->add();
    }

    public function test_same_token_cannot_be_reused_with_a_different_payload(): void
    {
        $data = $this->payload();
        app(SundryChargeService::class)->add($this->inbound, $data, $this->actor);
        $this->expectException(ValidationException::class);
        app(SundryChargeService::class)->add($this->inbound, array_replace($data, ['quantity' => 10]), $this->actor);
    }

    public function test_kg_and_event_units_are_billed_for_outbound_too(): void
    {
        $this->rate->pricingType->update(['unit' => 'KG']);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-10-01']);
        $charge = app(SundryChargeService::class)->add($order, $this->payload(['quantity' => 1.25]), $this->actor);
        $this->assertNull($charge->inbound_id);
        $this->assertSame($order->id, $charge->outbound_id);
        $this->assertSame('3125.00', $charge->amount);
        $this->rate->pricingType->update(['unit' => 'Kejadian']);
        $this->add(['quantity' => 1]);
        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-10-01'))->sole();
        $this->assertSame('5625.00', $invoice->subtotal);
        $this->assertSame(['KG', 'Kejadian'], $invoice->lines()->pluck('satuan')->all());
    }

    public function test_admin_can_select_fixed_rate_but_forklift_and_gate_cannot_add_charges(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->assertSame('5000.00', app(SundryChargeService::class)->add($this->inbound, $this->payload(['rate' => 1]), $admin)->amount);
        foreach ([User::factory()->forkliftDriver()->create(), User::factory()->gateSecurity()->create()] as $user) {
            try {
                app(SundryChargeService::class)->add($this->inbound, $this->payload(), $user);
                $this->fail('Unauthorized charge accepted');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_supervisor_can_create_sundry_type_and_admin_adds_it_through_inbound_modal(): void
    {
        Livewire::test(CreatePricingType::class)->fillForm(['nama' => 'Sundries Label', 'unit' => 'Item', 'billing_basis' => 'transaction', 'trigger' => 'sundries', 'qty_basis' => 'flat'])
            ->call('create')->assertHasNoFormErrors();
        Livewire::test(ListPricingTypes::class)->assertCanSeeTableRecords([$this->rate->pricingType]);
        $this->actingAs(User::factory()->admin()->create());
        Livewire::withQueryParams(['order' => $this->inbound->id])->test(InboundWork::class)
            ->callAction('addSundry', $this->payload())->assertHasNoActionErrors()->assertSee('Bungkus plastik');
        $this->assertSame(1, SundryCharge::count());
        Livewire::withQueryParams([])->test(OutboundWork::class)->assertSuccessful();
    }

    public function test_outbound_modal_adds_and_cancels_only_its_own_unbilled_charge(): void
    {
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-10-01']);
        $page = Livewire::withQueryParams(['order' => $order->id])->test(OutboundWork::class)
            ->callAction('addSundry', $this->payload())->assertHasNoActionErrors()->assertSee('Belum ditagih');
        $charge = SundryCharge::sole();
        $this->assertSame($order->id, $charge->outbound_id);
        $page->callAction('cancelSundry', arguments: ['charge' => $charge->id])->assertHasNoActionErrors()->assertSee('Dibatalkan');
        $this->assertNotNull($charge->fresh()->cancelled_at);
    }

    public function test_outbound_inline_sundries_save_cancel_and_header_new_order(): void
    {
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-10-01']);
        $page = Livewire::withQueryParams(['order' => $order->id])->test(OutboundWork::class)
            ->assertSee('Belum ada biaya tambahan')->assertDontSee('wms-dispatch-order-heading', false)
            ->assertActionVisible('newOutbound')->call('beginSundry')->assertSet('showSundryForm', true)
            ->assertSet('sundryDetailsOpen', true)
            ->set('sundryData.rate_card_id', $this->rate->id)->set('sundryData.quantity', 2)
            ->call('saveSundry')->assertHasNoErrors()->assertSet('showSundryForm', false)
            ->assertSee('Rp 5.000,00')->assertSee('1 biaya aktif')->assertSee('Belum ditagih');
        $charge = SundryCharge::sole();
        $this->assertSame($order->id, $charge->outbound_id);
        $page->call('saveSundry');
        $this->assertDatabaseCount('sundry_charges', 1);
        $page->callAction('cancelSundry', arguments: ['charge' => $charge->id])
            ->assertHasNoActionErrors()->assertSee('Tidak ada biaya aktif')->assertSee('0 biaya aktif')->assertSee('Dibatalkan');
        $page->call('beginSundry')->callAction('newOutbound')->assertSet('orderId', null)
            ->assertSet('showSundryForm', false)->assertSet('sundryRequestToken', null)
            ->assertSet('sundryData', [])->assertActionHidden('newOutbound');
    }

    public function test_outbound_inline_sundries_reject_wrong_customer_and_invalid_quantity_and_date(): void
    {
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-10-01']);
        $other = Customer::create(['kode' => 'SUN-X', 'nama' => 'Pelanggan lain']);
        $rate = RateCard::create(['customer_id' => $other->id, 'pricing_type_id' => $this->rate->pricing_type_id, 'tarif' => 100]);
        $page = Livewire::withQueryParams(['order' => $order->id])->test(OutboundWork::class)
            ->call('beginSundry')->set('sundryData.rate_card_id', $rate->id)
            ->call('saveSundry')->assertHasErrors('sundryData.rate_card_id')
            ->set('sundryData.rate_card_id', $this->rate->id)->set('sundryData.quantity', 0)
            ->call('saveSundry')->assertHasErrors('sundryData.quantity')
            ->set('sundryData.quantity', 1)->set('sundryData.occurred_on', '2026-09-30')
            ->call('saveSundry')->assertHasErrors('sundryData.occurred_on')
            ->call('dismissSundry')->call('beginSundry')->assertHasNoErrors();
        $this->assertDatabaseCount('sundry_charges', 0);
    }

    public function test_inbound_inline_sundries_validate_save_once_cancel_and_reset(): void
    {
        $other = Customer::create(['kode' => 'SUN-IN-X', 'nama' => 'Pelanggan lain']);
        $rate = RateCard::create(['customer_id' => $other->id, 'pricing_type_id' => $this->rate->pricing_type_id, 'tarif' => 100]);
        $page = Livewire::withQueryParams(['order' => $this->inbound->id])->test(InboundWork::class)
            ->assertSee('Belum ada biaya tambahan')->assertDontSee('wms-inbound-work-heading', false)
            ->call('beginSundry')->assertSet('showSundryForm', true)->assertSet('sundryDetailsOpen', true)
            ->set('sundryData.rate_card_id', $rate->id)->call('saveSundry')->assertHasErrors('sundryData.rate_card_id')
            ->set('sundryData.rate_card_id', $this->rate->id)->set('sundryData.quantity', 0)
            ->call('saveSundry')->assertHasErrors('sundryData.quantity')
            ->set('sundryData.quantity', 2)->set('sundryData.occurred_on', '2026-09-30')
            ->call('saveSundry')->assertHasErrors('sundryData.occurred_on')
            ->set('sundryData.occurred_on', today()->toDateString())->call('saveSundry')
            ->assertSet('showSundryForm', false)->assertSee('Rp 5.000,00')->assertSee('1 biaya aktif');
        $charge = SundryCharge::sole();
        $this->assertSame($this->inbound->id, $charge->inbound_id);
        $this->assertNull($charge->outbound_id);
        $page->call('saveSundry');
        $this->assertDatabaseCount('sundry_charges', 1);
        $page->callAction('cancelSundry', arguments: ['charge' => $charge->id])
            ->assertHasNoActionErrors()->assertSee('Tidak ada biaya aktif')->assertSee('0 biaya aktif');
        $page->call('beginSundry')->call('newReceipt')->assertSet('orderId', null)
            ->assertSet('showSundryForm', false)->assertSet('sundryDetailsOpen', false)
            ->assertSet('sundryRequestToken', null)->assertSet('sundryData', []);
    }

    public function test_order_with_charge_history_cannot_change_customer_or_be_deleted(): void
    {
        $this->add();
        $other = Customer::create(['kode' => 'SUN3', 'nama' => 'Pelanggan Sundries Ketiga']);
        foreach ([fn () => $this->inbound->fresh()->update(['customer_id' => $other->id]), fn () => $this->inbound->fresh()->delete()] as $operation) {
            try {
                $operation();
                $this->fail('Charge history changed');
            } catch (ValidationException) {
                $this->assertSame($this->customer->id, $this->inbound->fresh()->customer_id);
            }
        }
    }
}

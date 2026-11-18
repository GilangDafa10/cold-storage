<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\InboundOrderResource\Pages\EditInboundOrder;
use App\Filament\Resources\PricingTypeResource\Pages\CreatePricingType;
use App\Filament\Resources\RateCardResource\Pages\CreateRateCard;
use App\Livewire\RecordDrawer;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\InvoiceGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class HandlingBillingTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'BMTEST', 'nama' => 'PT Uji Bongkar Muat']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'BM', 'deskripsi' => 'Muatan', 'uom' => 'kg']);
    }

    private function rate(float $tariff = 100, ?int $productId = null): RateCard
    {
        return RateCard::create(['customer_id' => $this->customer->id, 'product_id' => $productId,
            'pricing_type_id' => PricingType::where('nama', 'BM-KG')->value('id'), 'tarif' => $tariff, 'minimum' => 0]);
    }

    private function cage(?string $timing = null, ?InboundOrder $order = null, string $date = '2026-06-01'): Cage
    {
        $order ??= InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => $date, 'handling_billing_timing' => $timing]);
        $pallet = PalletType::firstOrCreate(['nama' => 'BM pallet'], ['tare_kg' => 20]);
        $code = 'BM-'.++$this->sequence;
        $asset = CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $pallet->id]);
        $cage = Cage::create(['cage_asset_id' => $asset->id, 'inbound_id' => $order->id,
            'customer_id' => $this->customer->id, 'product_id' => $this->product->id, 'pallet_type_id' => $pallet->id,
            'gross_kg' => 1020, 'tare_kg' => 20, 'net_kg' => 1000, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'lot_no' => 'BM', 'tgl_masuk' => $date]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'net_kg' => 1000, 'dus' => 10, 'tanggal' => $date]);

        return $cage;
    }

    private function exit(Cage $cage, float $kg, string $date, ?string $confirmed = null): StockMovement
    {
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => $date]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => $kg, 'uom' => 'kg']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id,
            'dus_rencana' => 1, 'picked_at' => $date.' 08:00:00', 'gateout_at' => $confirmed]);

        return StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'net_kg' => $kg, 'dus' => 1,
            'tanggal' => $date, 'ref_type' => 'pick', 'ref_id' => $pick->id]);
    }

    private function generate(string $month = '2026-06-30')
    {
        return app(InvoiceGenerationService::class)->generateForCustomer($this->customer->fresh(), Carbon::parse($month), strict: false);
    }

    public function test_first_invoice_charges_initial_net_kg_once_despite_partial_exits(): void
    {
        $this->rate();
        $cage = $this->cage();
        $this->exit($cage, 300, '2026-06-10', '2026-06-10 09:00:00');
        $cage->update(['net_kg' => 700, 'status' => CageStatus::PARTIAL]);
        $line = $this->generate()->first()->lines->sole();
        $this->assertSame(1000.0, (float) $line->qty);
        $this->assertSame(100000.0, (float) $line->jumlah);
        $this->assertSame('KG', $line->uom);
        $this->assertSame('handling', $line->jenis_baris);
        $this->assertCount(0, $this->generate());
        $this->exit($cage, 700, '2026-07-10', '2026-07-10 09:00:00');
        $this->assertCount(0, $this->generate('2026-07-31'));
        $this->assertSame(1, InvoiceLine::where('jenis_baris', 'handling')->count());
    }

    public function test_exit_mode_charges_each_confirmed_partial_weight_in_its_month_once(): void
    {
        $this->rate();
        $cage = $this->cage('on_exit');
        $this->assertCount(0, $this->generate());
        $first = $this->exit($cage, 300, '2026-06-10', '2026-06-10 09:00:00');
        $second = $this->exit($cage, 700, '2026-06-20', '2026-07-01 09:00:00');
        $june = $this->generate()->first()->lines->sole();
        $this->assertSame(300.0, (float) $june->qty);
        $this->assertSame($first->id, $june->stock_movement_id);
        $this->assertCount(0, $this->generate());
        $july = $this->generate('2026-07-31')->first()->lines->sole();
        $this->assertSame(700.0, (float) $july->qty);
        $this->assertSame($second->id, $july->stock_movement_id);
        $this->assertSame('2026-07-01', $july->tanggal->format('Y-m-d'));
        $this->assertCount(0, $this->generate('2026-07-31'));
        $this->assertSame(100000.0, (float) InvoiceLine::sum('jumlah'));
    }

    public function test_unconfirmed_exit_is_not_a_billable_bm_event(): void
    {
        $this->rate();
        $this->exit($this->cage('on_exit'), 300, '2026-06-10');
        $preview = app(InvoiceGenerationService::class)->previewForCustomer($this->customer, Carbon::parse('2026-06-30'));
        $this->assertEmpty($preview['lines']);
        $this->assertStringContainsString('belum dikonfirmasi', $preview['blocked']);
    }

    public function test_customer_default_is_snapshotted_and_inbound_override_is_editable_until_billed(): void
    {
        Livewire::test(EditCustomer::class, ['record' => $this->customer->getRouteKey()])
            ->fillForm(['handling_billing_timing' => 'on_exit'])->call('save')->assertHasNoFormErrors();
        $order = $this->cage()->inboundOrder;
        $this->assertSame('on_exit', $order->handling_billing_timing);
        $this->customer->refresh()->update(['handling_billing_timing' => 'first_invoice']);
        $this->assertSame('on_exit', $order->fresh()->handling_billing_timing);
        Livewire::test(EditInboundOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['handling_billing_timing' => 'first_invoice'])->call('save')->assertHasNoFormErrors();
        $this->rate();
        $this->generate();
        $this->assertTrue($order->fresh()->handlingBillingLocked());
        $this->expectException(ValidationException::class);
        $order->refresh()->update(['handling_billing_timing' => 'on_exit']);
    }

    public function test_zero_pallet_charges_do_not_suppress_bm_and_missing_bm_rate_warns(): void
    {
        foreach (['Inbound - Pallet', 'Outbound - Pallet'] as $name) {
            $card = RateCard::create(['customer_id' => $this->customer->id, 'pricing_type_id' => PricingType::where('nama', $name)->value('id'), 'tarif' => 999, 'minimum' => 500]);
            $this->assertSame(0.0, (float) $card->tarif);
            $this->assertSame(0.0, (float) $card->minimum);
        }
        $cage = $this->cage();
        $this->exit($cage, 300, '2026-06-10', '2026-06-10 09:00:00');
        $service = app(InvoiceGenerationService::class);
        $service->generateForCustomer($this->customer, Carbon::parse('2026-06-30'), strict: false);
        $this->assertStringContainsString('belum punya tarif', implode(' ', $service->warnings));
        $this->rate();
        $line = $this->generate()->first()->lines->where('jenis_baris', 'handling')->sole();
        $this->assertSame(100000.0, (float) $line->jumlah);
        $this->assertCount(0, $this->generate());
    }

    public function test_legacy_positive_handling_is_not_billed_again_and_issued_invoice_is_unchanged(): void
    {
        $this->rate();
        $cage = $this->cage();
        $invoice = Invoice::create(['customer_id' => $this->customer->id, 'metode' => 'Lama', 'periode_awal' => '2026-05-01',
            'periode_akhir' => '2026-05-31', 'status' => 'terbit', 'subtotal' => 5000, 'diskon' => 0, 'ppn' => 0, 'total' => 5000, 'ppn_auto' => false]);
        $line = $invoice->lines()->create(['deskripsi' => 'Handling lama', 'qty' => 1, 'satuan' => 'palet', 'tarif' => 5000, 'jumlah' => 5000]);
        $cage->stockMovements()->where('tipe', 'IN')->update(['handling_invoice_line_id' => $line->id]);
        $this->assertCount(0, $this->generate());
        $this->assertSame(5000.0, (float) $invoice->fresh()->total);
        $this->assertSame(1, InvoiceLine::count());
    }

    public function test_product_rate_takes_precedence_and_tariff_changes_cannot_rebill(): void
    {
        $this->rate(100);
        $card = $this->rate(150, $this->product->id);
        $this->cage();
        $this->assertSame(150000.0, (float) $this->generate()->first()->lines->sole()->jumlah);
        $card->update(['tarif' => 200]);
        $this->assertCount(0, $this->generate());
    }

    public function test_later_cage_on_same_receipt_is_not_charged_in_previous_month(): void
    {
        $this->rate();
        $first = $this->cage();
        $this->cage(order: $first->inboundOrder, date: '2026-07-01');
        $this->assertCount(1, $this->generate()->first()->lines);
        $this->assertCount(1, $this->generate('2026-07-31')->first()->lines);
        $this->assertSame(200000.0, (float) InvoiceLine::sum('jumlah'));
    }

    public function test_completed_handling_does_not_warn_about_a_subsequently_removed_rate(): void
    {
        $card = $this->rate(0);
        $this->cage();
        $this->assertSame(0.0, (float) $this->generate()->first()->lines->sole()->jumlah);
        $card->delete();
        $service = app(InvoiceGenerationService::class);
        $this->assertCount(0, $service->generateForCustomer($this->customer, Carbon::parse('2026-07-31'), strict: false));
        $this->assertStringNotContainsString('BM-KG', implode(' ', $service->warnings));
    }

    public function test_multiple_handling_types_warn_instead_of_charging_twice(): void
    {
        $this->rate();
        $type = PricingType::create(['nama' => 'BM tambahan', 'unit' => 'Pallet', 'billing_basis' => 'transaction', 'trigger' => 'handling', 'qty_basis' => 'flat']);
        $this->assertSame('KG', $type->unit);
        $this->assertSame('net_kg', $type->qty_basis);
        RateCard::create(['customer_id' => $this->customer->id, 'pricing_type_id' => $type->id, 'tarif' => 50, 'minimum' => 0]);
        $this->cage();
        $service = app(InvoiceGenerationService::class);
        $this->assertCount(0, $service->generateForCustomer($this->customer, Carbon::parse('2026-06-30'), strict: false));
        $this->assertStringContainsString('lebih dari satu', implode(' ', $service->warnings));
    }

    public function test_tariff_forms_offer_bm_kg_and_reject_paid_pallet_handling(): void
    {
        Livewire::test(CreateRateCard::class)->fillForm(['customer_id' => $this->customer->id,
            'pricing_type_id' => PricingType::where('nama', 'BM-KG')->value('id'), 'tarif' => 125, 'minimum' => 0])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame(125.0, (float) RateCard::sole()->tarif);
        Livewire::test(CreateRateCard::class)->fillForm(['customer_id' => $this->customer->id,
            'pricing_type_id' => PricingType::where('nama', 'Inbound - Pallet')->value('id'), 'tarif' => 100, 'minimum' => 0])
            ->call('create')->assertHasFormErrors(['tarif']);
        Livewire::test(CreatePricingType::class)->fillForm(['nama' => 'BM Khusus', 'unit' => 'KG',
            'billing_basis' => 'transaction', 'trigger' => 'handling', 'qty_basis' => 'net_kg'])
            ->call('create')->assertHasNoFormErrors();
    }

    public function test_data_inbound_drawer_can_save_the_receipt_agreement(): void
    {
        $order = $this->cage()->inboundOrder;
        Livewire::test(RecordDrawer::class)->call('open', 'inbound', $order->id)
            ->callAction(['details', 'edit'], data: ['handling_billing_timing' => 'on_exit'])
            ->assertHasNoActionErrors();
        $this->assertSame('on_exit', $order->fresh()->handling_billing_timing);
    }
}

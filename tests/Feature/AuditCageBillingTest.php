<?php

namespace Tests\Feature;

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
use App\Services\InvoiceGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class AuditCageBillingTest extends TestCase
{
    use RefreshDatabase;

    private function scenario(?string $gateout = null): array
    {
        $this->travelTo(Carbon::parse('2026-10-14'));
        $customer = Customer::create(['kode' => 'AUDIT', 'nama' => 'PT Audit']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU', 'deskripsi' => 'Produk', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Kayu', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'A-0002', 'barcode' => 'A-0002', 'pallet_type_id' => $pallet->id]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-09-16']);
        $type = PricingType::where('nama', 'Storage - KG Daily')->firstOrFail();
        RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $type->id, 'tarif' => 150, 'minimum' => 0]);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $inbound->id, 'customer_id' => $customer->id, 'product_id' => $product->id,
            'pallet_type_id' => $pallet->id, 'pricing_type_id' => $type->id,
            'jumlah_dus_awal' => 25, 'jumlah_dus_sisa' => 3, 'gross_kg' => 50, 'tare_kg' => 20, 'net_kg' => 30,
            'status' => 'PARTIAL', 'stock_status' => 'Normal', 'lot_no' => 'LOT', 'tgl_masuk' => '2026-09-16',
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 25, 'net_kg' => 250, 'tanggal' => '2026-09-16']);
        $outbound = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-09-23']);
        $line = OutboundLine::create(['outbound_id' => $outbound->id, 'product_id' => $product->id, 'qty_diminta' => 22, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $outbound->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 22,
            'dus_aktual' => 22, 'net_kg_keluar' => 220, 'picked_at' => '2026-09-23 08:00:00', 'gateout_at' => $gateout]);
        $out = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 22, 'net_kg' => 220, 'tanggal' => '2026-09-23', 'ref_type' => 'pick', 'ref_id' => $pick->id]);

        return [$customer, $cage, $out];
    }

    private function audit(): array
    {
        $this->assertSame(0, Artisan::call('cold-storage:audit-billing', ['cage' => 'A-0002', '--month' => '2026-09', '--json' => true]));

        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_partial_pick_not_gated_out_preserves_all_weight_and_audit_is_read_only(): void
    {
        [$customer, $cage] = $this->scenario();
        $before = [$cage->fresh()->toArray(), StockMovement::count(), Invoice::count(), InvoiceLine::count()];
        $audit = $this->audit();
        $this->assertSame(250, $audit['net_kg_masuk']);
        $this->assertSame(250, $audit['kg_tersimpan_akhir_bulan_billing']);
        $this->assertNull($audit['movements'][1]['tanggal_keluar_billing']);
        $this->assertSame(562500, $audit['pending_preview_lines_for_cycle'][0]['jumlah']);
        $this->assertSame($before, [$cage->fresh()->toArray(), StockMovement::count(), Invoice::count(), InvoiceLine::count()]);
    }

    public function test_september_gate_out_preview_matches_generated_invoice_and_minimum_days(): void
    {
        [$customer] = $this->scenario('2026-09-25 08:00:00');
        $audit = $this->audit();
        $this->assertSame('2026-09-25', $audit['movements'][1]['tanggal_keluar_billing']);
        $this->assertSame(30, $audit['kg_tersimpan_akhir_bulan_billing']);
        $this->assertEquals([330000, 67500], array_column($audit['pending_preview_lines_for_cycle'], 'jumlah'));
        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($customer, Carbon::parse('2026-09-01'))->sole();
        $this->assertSame(397500.0, (float) $invoice->subtotal);
        $this->assertEquals([330000, 67500], $invoice->lines->pluck('jumlah')->map(fn ($v) => (float) $v)->all());
        $this->assertSame([], $this->audit()['pending_preview_lines_for_cycle']);
    }

    public function test_gate_out_in_october_does_not_reduce_september_weight(): void
    {
        $this->scenario('2026-10-02 08:00:00');
        $audit = $this->audit();
        $this->assertSame(250, $audit['kg_tersimpan_akhir_bulan_billing']);
        $this->assertSame(562500, $audit['pending_preview_lines_for_cycle'][0]['jumlah']);
    }

    public function test_audit_pdf_example_can_be_pending_remainder_when_legacy_exit_was_already_billed(): void
    {
        [$customer, $cage, $out] = $this->scenario();
        $legacyInvoice = Invoice::create(['customer_id' => $customer->id, 'metode' => 'Lama', 'periode_awal' => '2026-09-16',
            'periode_akhir' => '2026-09-23', 'subtotal' => 330000, 'ppn' => 0, 'total' => 330000, 'status' => 'terbit']);
        $legacyLine = InvoiceLine::create(['invoice_id' => $legacyInvoice->id, 'deskripsi' => 'Keluar lama', 'qty' => 220,
            'satuan' => 'kg', 'tarif' => 150, 'jumlah' => 330000]);
        $out->update(['invoice_line_id' => $legacyLine->id]);
        $audit = $this->audit();

        $this->assertTrue($audit['movements'][1]['legacy_billed']);
        $this->assertSame($legacyInvoice->no, $audit['movements'][1]['invoice_no']);
        $this->assertSame(30, $audit['kg_tersimpan_akhir_bulan_billing']);
        $this->assertSame(67500, $audit['pending_preview_lines_for_cycle'][0]['jumlah']);
        $this->assertStringContainsString('rumus lama', implode(' ', $audit['warnings']));
        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($customer, Carbon::parse('2026-09-01'))->sole();
        $this->assertSame(67500.0, (float) $invoice->subtotal);
        $this->assertSame(330000.0, (float) $legacyInvoice->fresh()->subtotal);
        $this->assertSame($legacyLine->id, $out->fresh()->invoice_line_id);
    }

    public function test_ambiguous_asset_cycles_and_invalid_month_are_rejected(): void
    {
        [, $cage] = $this->scenario();
        $this->artisan('cold-storage:audit-billing', ['cage' => 'A-0002', '--month' => '2026-13'])->assertFailed();
        $copy = $cage->replicate();
        $copy->save();
        $this->artisan('cold-storage:audit-billing', ['cage' => 'A-0002', '--month' => '2026-09'])->assertFailed();
        $this->artisan('cold-storage:audit-billing', ['cage' => 'A-0002', '--cycle' => $cage->id, '--month' => '2026-09'])->assertSuccessful();
    }
}

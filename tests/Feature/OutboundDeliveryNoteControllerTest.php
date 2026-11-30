<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\BarcodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cetak Surat Jalan — DRAFT (lihat komentar OutboundDeliveryNoteController).
 * Test ini cuma memastikan route/role-gating/PDF generation jalan teknis,
 * BUKAN klaim bahwa layoutnya sudah benar/final. Pola sama persis dengan
 * InboundReceiptControllerTest (Developer A, Tanda Terima).
 */
class OutboundDeliveryNoteControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_delivery_preview_returns_html_with_the_same_order_and_enforces_access(): void
    {
        config(['print.paper' => 'a4']);
        $order = $this->makeOrderWithPick();
        $url = route('outbound-orders.delivery-note', ['outboundOrder' => $order, 'preview' => 1]);
        $this->actingAs(User::factory()->supervisor()->create());
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8')
            ->assertSee($order->no)->assertSee('SKU1')->assertSee('name="preview-width" content="794"', false)
            ->assertDontSee('PO / surat jalan customer');
        $order->update(['customer_reference' => 'PO-KENT-3011']);
        $this->get($url)->assertOk()->assertSeeInOrder(['PO / surat jalan customer', 'PO-KENT-3011']);
        $this->actingAs(User::factory()->forkliftDriver()->create(['forklift_zone' => 'dock']));
        $this->get($url)->assertForbidden();
        $this->get(route('outbound-orders.delivery-note', $order))->assertForbidden();
    }

    protected function makeOrderWithPick(int $pickedCartons = 10): OutboundOrder
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'tujuan' => 'Jakarta', 'no_kendaraan' => 'B 1234 CD']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => $pickedCartons, 'uom' => 'dus']);

        $cage = Cage::create([
            'cage_id' => 'CG-1234567',
            'barcode' => 'CG-1234567',
            'inbound_id' => $inbound->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'lot_no' => 'LOT1',
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10 - $pickedCartons,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => $pickedCartons < 10 ? 20 + (10 - $pickedCartons) * 10 : 0,
            'tare_kg' => 20,
            'net_kg' => (10 - $pickedCartons) * 10,
            'status' => $pickedCartons < 10 ? CageStatus::PARTIAL : CageStatus::PICKED,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->subDays(3),
        ]);

        Pick::create([
            'outbound_id' => $order->id,
            'outbound_line_id' => $line->id,
            'cage_id' => $cage->id,
            'dus_rencana' => $pickedCartons,
            'dus_aktual' => $pickedCartons,
            'net_kg_keluar' => $pickedCartons * 10,
            'picked_at' => now(),
        ]);

        return $order;
    }

    public function test_weighed_partial_pick_has_the_order_number_qr_on_each_copy_before_loading(): void
    {
        config(['print.company.logo_path' => null]);
        Setting::current()->update([
            'copies_surat_jalan' => 2,
            'lembar_labels_surat_jalan' => 'Customer,Sopir',
            'doc_prefix_outbound_order' => 'KIRIM',
        ]);
        $this->actingAs(User::factory()->admin()->create());
        $order = $this->makeOrderWithPick(pickedCartons: 4);
        $order->update(['dock_finalization' => true, 'zoned_workflow' => true, 'status' => 'proses']);
        $pick = $order->picks()->sole();
        $pick->update(['room_prepared_at' => now()->subMinute(), 'admin_weighed_at' => $pick->picked_at]);

        $url = route('outbound-orders.delivery-note', $order);
        $preview = $this->get($url.'?preview=1')->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8')
            ->assertSee('Pratinjau: belum ada finalisasi muat')->assertDontSee('SKU1');
        $expectedQr = app(BarcodeService::class)->toQrPngDataUri($order->no);
        $preview->assertSeeInOrder(['Lembar 1 / Customer', 'src="'.$expectedQr.'"', 'Lembar 2 / Sopir', 'src="'.$expectedQr.'"'], false);
        $this->assertSame(2, substr_count($preview->getContent(), $expectedQr));

        $pdf = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertSame(2, preg_match_all('#/Type\s*/Page\b#', $pdf));
        // The logo is disabled in this fixture, so the PDF's image object must be the order QR.
        $this->assertMatchesRegularExpression('#/Subtype\s*/Image\b#', $pdf);
        $this->assertNull($pick->fresh()->gateout_at);

        $pick->update(['gateout_at' => now()]);
        $this->get($url.'?preview=1')->assertOk()->assertSee('SKU1')->assertSee($expectedQr, false);
    }

    public function test_supervisor_can_print_delivery_note(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $order = $this->makeOrderWithPick();

        $response = $this->get(route('outbound-orders.delivery-note', $order));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_gate_security_is_blocked(): void
    {
        $this->actingAs(User::factory()->gateSecurity()->create());
        $order = $this->makeOrderWithPick();

        $response = $this->get(route('outbound-orders.delivery-note', $order));

        $response->assertForbidden();
    }

    public function test_delivery_note_copies_and_labels_follow_settings(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $order = $this->makeOrderWithPick();
        Setting::current()->update(['copies_surat_jalan' => 3, 'lembar_labels_surat_jalan' => 'Customer,Sopir']);
        $html = view('pdf.surat-jalan', ['order' => $order->load(['customer', 'picks.cage', 'picks.outboundLine.product'])])->render();
        foreach (['Lembar 1 / Customer', 'Lembar 2 / Sopir', 'Lembar 3 / Salinan 3'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
        $response = $this->get(route('outbound-orders.delivery-note', $order))->assertOk();
        $this->assertSame(3, preg_match_all('#/Type\s*/Page[^s]#', $response->getContent()));

        Setting::current()->update(['copies_surat_jalan' => 1]);
        $response = $this->get(route('outbound-orders.delivery-note', $order))->assertOk();
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $response->getContent()));
    }
}

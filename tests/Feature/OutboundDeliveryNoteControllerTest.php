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
            ->assertSee($order->no)->assertSee('SKU1')->assertSee('name="preview-width" content="794"', false);
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->get($url)->assertForbidden();
    }

    protected function makeOrderWithPick(): OutboundOrder
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'tujuan' => 'Jakarta', 'no_kendaraan' => 'B 1234 CD']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']);

        $cage = Cage::create([
            'cage_id' => 'CG-1234567',
            'barcode' => 'CG-1234567',
            'inbound_id' => $inbound->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'lot_no' => 'LOT1',
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 0,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 0,
            'tare_kg' => 20,
            'net_kg' => 0,
            'status' => CageStatus::PICKED->value,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->subDays(3),
        ]);

        Pick::create([
            'outbound_id' => $order->id,
            'outbound_line_id' => $line->id,
            'cage_id' => $cage->id,
            'dus_rencana' => 10,
            'dus_aktual' => 10,
            'net_kg_keluar' => 100,
            'picked_at' => now(),
        ]);

        return $order;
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

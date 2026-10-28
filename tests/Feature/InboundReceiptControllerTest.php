<?php

namespace Tests\Feature;

use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cetak Tanda Terima — DRAFT (lihat komentar InboundReceiptController).
 * Test ini cuma memastikan route/role-gating/PDF generation jalan teknis,
 * BUKAN klaim bahwa layoutnya sudah benar/final.
 */
class InboundReceiptControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function makeOrderWithCage(): InboundOrder
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'supplier' => 'Supplier Uji']);

        Cage::create([
            'cage_id' => 'CG-1234567',
            'barcode' => 'CG-1234567',
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'lot_no' => 'LOT1',
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 120,
            'tare_kg' => 20,
            'net_kg' => 100,
            'status' => 'PENDING',
            'stock_status' => 'Normal',
            'tgl_masuk' => now(),
        ]);

        return $order;
    }

    public function test_supervisor_can_print_receipt(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $order = $this->makeOrderWithCage();

        $response = $this->get(route('inbound-orders.receipt', $order));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_forklift_driver_is_blocked(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $order = $this->makeOrderWithCage();

        $response = $this->get(route('inbound-orders.receipt', $order));

        $response->assertForbidden();
    }

    public function test_receipt_preview_returns_html_with_the_same_order_and_enforces_access(): void
    {
        config(['print.paper' => 'a4']);
        $order = $this->makeOrderWithCage();
        $url = route('inbound-orders.receipt', ['inboundOrder' => $order, 'preview' => 1]);
        $this->actingAs(User::factory()->supervisor()->create());
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8')
            ->assertSee($order->no)->assertSee('SKU1')->assertSee('name="preview-width" content="794"', false);
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->get($url)->assertForbidden();
    }

    public function test_receipt_copies_follow_settings_and_reprint_uses_inbound_weight(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $order = $this->makeOrderWithCage();
        $cage = $order->cages()->firstOrFail();
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => today()]);
        $cage->update(['net_kg' => 30, 'gross_kg' => 50, 'jumlah_dus_sisa' => 3, 'status' => 'PARTIAL']);
        Setting::current()->update(['copies_tanda_terima' => 2, 'lembar_labels_tanda_terima' => 'Customer,Arsip']);

        $html = view('pdf.tanda-terima', ['order' => $order->load(['customer', 'cages' => fn ($q) => $q->withInboundWeight()->with('product')])])->render();
        $this->assertStringContainsString('Lembar 1 / Customer', $html);
        $this->assertStringContainsString('Lembar 2 / Arsip', $html);
        $this->assertStringContainsString('100.00', $html);
        $this->assertStringContainsString('120.00', $html);
        $this->assertStringContainsString('Code belum tersedia', $html);
        $this->assertStringNotContainsString('30.00', $html);
        $response = $this->get(route('inbound-orders.receipt', $order))->assertOk();
        $this->assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $response->getContent()));

        Setting::current()->update(['copies_tanda_terima' => 1]);
        $response = $this->get(route('inbound-orders.receipt', $order))->assertOk();
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $response->getContent()));
    }

    // Tidak ada test "guest ditolak" di sini -- ditemukan (bukan diasumsikan)
    // bahwa middleware `auth` bawaan Laravel di routes/web.php ini (dipakai
    // juga oleh cages.label/invoices.print yang sudah live, bukan cuma
    // controller baru ini) mencoba redirect ke route bernama `login` yang
    // TIDAK PERNAH didaftarkan di app ini (cuma ada `filament.admin.auth.login`)
    // -- request guest ke rute mana pun yang pakai `middleware('auth')` polos
    // di routes/web.php akan 500 ("Route [login] not defined"), bukan
    // redirect bersih ke halaman login. Bug pre-existing, di luar scope
    // controller ini (sudah dicatat di PROGRESS.md, bukan diperbaiki di sini).
}

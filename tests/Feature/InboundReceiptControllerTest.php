<?php

namespace Tests\Feature;

use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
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

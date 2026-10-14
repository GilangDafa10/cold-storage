<?php

namespace Tests\Feature;

use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use App\Services\PickOverrideService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PickOverrideServiceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = Customer::create(['kode' => 'OVERRIDE', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU', 'deskripsi' => 'Produk', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Kayu', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $cages = [];
        foreach (['A-0001', 'A-0002'] as $code) {
            $asset = CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $pallet->id]);
            $cages[] = Cage::create(['cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'customer_id' => $customer->id,
                'product_id' => $product->id, 'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
                'net_kg' => 100, 'gross_kg' => 120, 'tare_kg' => 20, 'tgl_masuk' => today(), 'status' => 'STORED', 'stock_status' => 'Normal', 'lot_no' => 'LOT']);
        }
        $outbound = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $line = OutboundLine::create(['outbound_id' => $outbound->id, 'product_id' => $product->id, 'qty_diminta' => 5, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $outbound->id, 'outbound_line_id' => $line->id, 'cage_id' => $cages[0]->id, 'dus_rencana' => 5]);

        return [$pick, $cages[1]];
    }

    private function assertRejected(Pick $pick, Cage $candidate, string $reason = 'Alasan sah'): void
    {
        $before = $pick->fresh()->toArray();
        try {
            app(PickOverrideService::class)->replace($pick, $candidate->id, $reason);
            $this->fail('Override invalid harus ditolak oleh server.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->assertSame($before, $pick->fresh()->toArray());
        $this->assertDatabaseCount('activity_logs', 0);
    }

    public function test_rejects_other_customer_and_other_sku_even_if_id_is_submitted_directly(): void
    {
        [$pick, $candidate] = $this->fixture();
        $otherCustomer = Customer::create(['kode' => 'OTHER', 'nama' => 'PT Lain']);
        $candidate->update(['customer_id' => $otherCustomer->id]);
        $this->assertRejected($pick, $candidate);
        $otherProduct = Product::create(['customer_id' => $pick->outboundOrder->customer_id, 'kode' => 'OTHER-SKU', 'deskripsi' => 'Lain', 'uom' => 'dus']);
        $candidate->update(['customer_id' => $pick->outboundOrder->customer_id, 'product_id' => $otherProduct->id]);
        $this->assertRejected($pick, $candidate);
    }

    public function test_rejects_invalid_status_hold_and_insufficient_quantity_without_silently_shrinking_plan(): void
    {
        [$pick, $candidate] = $this->fixture();
        foreach (['PENDING', 'PICKED', 'OUT'] as $status) {
            $candidate->update(['status' => $status]);
            $this->assertRejected($pick, $candidate);
        }
        $candidate->update(['status' => 'STORED', 'stock_status' => 'Hold']);
        $this->assertRejected($pick, $candidate);
        $candidate->update(['stock_status' => 'Damaged']);
        $this->assertRejected($pick, $candidate);
        $candidate->update(['stock_status' => 'Normal', 'jumlah_dus_sisa' => 4]);
        $this->assertRejected($pick, $candidate);
    }

    public function test_reservations_are_rechecked_and_expired_manual_override_remains_allowed_with_reason(): void
    {
        [$pick, $candidate] = $this->fixture();
        $candidate->update(['expiry_date' => today()->subDay()]);
        $reservation = $pick->replicate();
        $reservation->fill(['cage_id' => $candidate->id, 'dus_rencana' => 6])->save();
        $this->assertRejected($pick, $candidate);
        $reservation->update(['dus_rencana' => 5]);

        app(PickOverrideService::class)->replace($pick, $candidate->id, 'Persetujuan QC untuk expired');
        $this->assertSame($candidate->id, $pick->fresh()->cage_id);
        $this->assertSame(5, $pick->fresh()->dus_rencana);
        $this->assertNotNull($pick->fresh()->fifo_group_label);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'outbound.override_cage', 'record_id' => $pick->id]);
    }

    public function test_blank_reason_and_pick_confirmed_after_modal_open_are_rejected(): void
    {
        [$pick, $candidate] = $this->fixture();
        $this->assertRejected($pick, $candidate, '   ');
        $pick->update(['picked_at' => now()]);
        $this->assertRejected($pick, $candidate);
    }

    public function test_scan_only_role_cannot_call_override_service(): void
    {
        [$pick, $candidate] = $this->fixture();
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->expectException(HttpException::class);
        app(PickOverrideService::class)->replace($pick, $candidate->id, 'Alasan');
    }
}

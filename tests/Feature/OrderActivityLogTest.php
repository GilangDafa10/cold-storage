<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundWork;
use App\Filament\Pages\OutboundWork;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrderActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private function receiveStock(): Cage
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'LOG', 'nama' => 'PT Audit Order']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'LOG', 'deskripsi' => 'Audit', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Audit', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'LOG-001', 'barcode' => 'LOG-001', 'pallet_type_id' => $pallet->id]);
        $location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 10, 'status' => 'normal']);
        Livewire::test(InboundWork::class)->fillForm([
            'customer_id' => $customer->id, 'product_id' => $product->id, 'cage_asset_kode' => $asset->kode,
            'gross_kg' => 120, 'tare_kg' => 20, 'jumlah_dus' => 10, 'lot_no' => 'LOG', 'stock_status' => 'Normal', 'planned_location_id' => $location->id,
        ])->call('save')->assertHasNoFormErrors();

        return Cage::sole();
    }

    public function test_creating_inbound_order_writes_activity_log(): void
    {
        $cage = $this->receiveStock();
        $log = ActivityLog::where('aksi', 'inbound.buat_order')->where('tabel', 'inbound_orders')->where('record_id', $cage->inbound_id)->sole();
        $this->assertSame(auth()->id(), $log->user_id);
    }

    public function test_creating_outbound_order_writes_activity_log(): void
    {
        $cage = $this->receiveStock();
        $cage->update(['status' => 'STORED', 'location_id' => $cage->planned_location_id, 'stack_position' => 1, 'placed_at' => now()]);
        Livewire::test(OutboundWork::class)->fillForm([
            'customer_id' => $cage->customer_id,
            'lines' => [['product_id' => $cage->product_id, 'qty_diminta' => 10, 'uom' => 'dus']],
        ])->call('save')->assertHasNoFormErrors();
        $order = OutboundOrder::sole();
        $log = ActivityLog::where('aksi', 'outbound.buat_order')->where('tabel', 'outbound_orders')->where('record_id', $order->id)->sole();
        $this->assertSame(auth()->id(), $log->user_id);
        $this->assertSame(1, $order->picks()->count());
    }
}

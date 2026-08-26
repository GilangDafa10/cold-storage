<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanGateOut;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScanGateOutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    protected function makePickedCage(): Cage
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A']);

        $cage = Cage::create([
            'cage_id' => 'CG-TEST-1',
            'barcode' => 'CG-TEST-1',
            'inbound_id' => $inbound->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 0,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 0,
            'tare_kg' => 20,
            'net_kg' => 0,
            'lot_no' => 'LOT1',
            'status' => CageStatus::PICKED->value,
            'location_id' => $location->id,
            'tgl_masuk' => now()->subDays(5),
        ]);

        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 20, 'uom' => 'dus']);
        Pick::create([
            'outbound_id' => $order->id,
            'outbound_line_id' => $line->id,
            'cage_id' => $cage->id,
            'dus_rencana' => 20,
            'dus_aktual' => 20,
            'net_kg_keluar' => 400,
            'picked_by' => auth()->id(),
            'picked_at' => now(),
        ]);

        return $cage;
    }

    public function test_scan_picked_cage_completes_gate_out(): void
    {
        $cage = $this->makePickedCage();

        Livewire::test(ScanGateOut::class)
            ->call('scan', 'CG-TEST-1')
            ->assertSet('status', 'success');

        $cage->refresh();
        $this->assertSame(CageStatus::OUT, $cage->status);
        $this->assertNull($cage->location_id);
    }

    public function test_scan_unknown_barcode_shows_error(): void
    {
        Livewire::test(ScanGateOut::class)
            ->call('scan', 'TIDAK-ADA')
            ->assertSet('status', 'error');
    }

    public function test_scan_cage_not_yet_picked_is_rejected(): void
    {
        $cage = $this->makePickedCage();
        $cage->update(['status' => CageStatus::STORED->value]);

        Livewire::test(ScanGateOut::class)
            ->call('scan', 'CG-TEST-1')
            ->assertSet('status', 'error');

        $this->assertSame(CageStatus::STORED, $cage->fresh()->status);
    }

    public function test_double_scan_same_cage_is_rejected_idempotently(): void
    {
        $this->makePickedCage();

        $component = Livewire::test(ScanGateOut::class);
        $component->call('scan', 'CG-TEST-1')->assertSet('status', 'success');
        $component->call('scan', 'CG-TEST-1')->assertSet('status', 'error');
    }
}

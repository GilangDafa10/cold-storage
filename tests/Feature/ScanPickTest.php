<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanPick;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\User;
use App\Services\FifoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScanPickTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected OutboundOrder $order;

    protected Cage $cage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $this->customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = \App\Models\Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A']);

        $this->cage = Cage::create([
            'cage_id' => 'CG-TEST-1',
            'barcode' => 'CG-TEST-1',
            'inbound_id' => $inbound->id,
            'product_id' => $product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'location_id' => $location->id,
            'tgl_masuk' => now()->subDays(5),
        ]);

        $this->order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'status' => 'proses']);
        OutboundLine::create(['outbound_id' => $this->order->id, 'product_id' => $product->id, 'qty_diminta' => 12, 'uom' => 'dus']);
        app(FifoService::class)->generatePickList($this->order->fresh());
    }

    public function test_scan_wrong_barcode_shows_error_and_blocks(): void
    {
        Livewire::test(ScanPick::class, ['outboundOrderId' => $this->order->id])
            ->call('scan', 'BARCODE-TIDAK-ADA')
            ->assertSet('status', 'error')
            ->assertSet('step', 'cage');

        $this->assertNull(Pick::first()->picked_at);
    }

    public function test_scan_matching_cage_then_full_dus_completes_without_reweigh(): void
    {
        // Order minta 12, cage punya 20 -- driver ambil semua 20 (bukan
        // cuma 12 rencana) supaya tidak perlu bolak-balik.
        Livewire::test(ScanPick::class, ['outboundOrderId' => $this->order->id])
            ->call('scan', 'CG-TEST-1')
            ->assertSet('step', 'confirm-dus')
            ->set('dusAktual', 20)
            ->call('confirmDus')
            ->assertSet('status', 'success');

        $pick = Pick::where('cage_id', $this->cage->id)->firstOrFail();
        $this->assertSame(20, $pick->dus_aktual);
        $this->assertNotNull($pick->picked_at);

        $this->cage->refresh();
        $this->assertSame(CageStatus::PICKED, $this->cage->status);
        $this->assertSame(0, $this->cage->jumlah_dus_sisa);
    }

    public function test_scan_matching_cage_then_partial_dus_requires_reweigh(): void
    {
        Livewire::test(ScanPick::class, ['outboundOrderId' => $this->order->id])
            ->call('scan', 'CG-TEST-1')
            ->set('dusAktual', 12)
            ->call('confirmDus')
            ->assertSet('step', 'reweigh')
            ->set('grossBaru', 190)
            ->call('confirmReweigh')
            ->assertSet('status', 'success')
            ->assertSet('step', 'cage');

        $pick = Pick::where('cage_id', $this->cage->id)->firstOrFail();
        $this->assertSame(12, $pick->dus_aktual);
        $this->assertEquals(230.00, $pick->net_kg_keluar); // 400 - (190-20)

        $this->cage->refresh();
        $this->assertSame(CageStatus::PARTIAL, $this->cage->status);
        $this->assertSame(8, $this->cage->jumlah_dus_sisa);
        $this->assertSame('CG-TEST-1', $this->cage->cage_id);
    }

    public function test_reweigh_without_value_is_rejected(): void
    {
        Livewire::test(ScanPick::class, ['outboundOrderId' => $this->order->id])
            ->call('scan', 'CG-TEST-1')
            ->set('dusAktual', 12)
            ->call('confirmDus')
            ->assertSet('step', 'reweigh')
            ->set('grossBaru', null)
            ->call('confirmReweigh')
            ->assertSet('status', 'error')
            ->assertSet('step', 'reweigh');

        $this->assertNull(Pick::where('cage_id', $this->cage->id)->first()->picked_at);
    }

    public function test_dus_aktual_exceeding_sisa_is_rejected_before_reaching_service(): void
    {
        Livewire::test(ScanPick::class, ['outboundOrderId' => $this->order->id])
            ->call('scan', 'CG-TEST-1')
            ->set('dusAktual', 999)
            ->call('confirmDus')
            ->assertSet('status', 'error')
            ->assertSet('step', 'confirm-dus');
    }

    public function test_scanning_cage_not_in_this_orders_pick_list_is_rejected(): void
    {
        $otherOrder = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'status' => 'proses']);

        Livewire::test(ScanPick::class, ['outboundOrderId' => $otherOrder->id])
            ->call('scan', 'CG-TEST-1')
            ->assertSet('status', 'error')
            ->assertSet('step', 'cage');
    }
}

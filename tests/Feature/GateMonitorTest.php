<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanGateOut;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use App\Services\GateOutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class GateMonitorTest extends TestCase
{
    use RefreshDatabase;

    private Pick $ready;

    private Pick $out;

    private Pick $legacy;

    private User $gate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->gate = User::factory()->gateSecurity()->create();
        $this->actingAs($this->gate);
        $customer = Customer::create(['kode' => 'MONITOR', 'nama' => 'PT Pantauan']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'MON', 'deskripsi' => 'Barang pantauan', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Pantauan', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        foreach (['ready', 'out', 'legacy'] as $i => $state) {
            $asset = CageAsset::create(['kode' => 'MON-'.$i, 'barcode' => 'MON-'.$i, 'pallet_type_id' => $pallet->id]);
            $cage = Cage::create(['customer_id' => $customer->id, 'product_id' => $product->id, 'inbound_id' => $inbound->id, 'cage_asset_id' => $asset->id, 'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'lot_no' => 'MON', 'tgl_masuk' => today(), 'status' => CageStatus::STORED]);
            $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(), 'status' => $state === 'out' ? 'selesai' : 'proses', 'dock_finalization' => $state !== 'legacy', 'no_kendaraan' => 'B-MON-'.$i]);
            $line = $order->lines()->create(['product_id' => $product->id, 'qty_diminta' => 1, 'uom' => 'dus']);
            $this->{$state} = Pick::create(['cage_id' => $cage->id, 'outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'dus_rencana' => 1, 'dus_aktual' => $state === 'ready' ? null : 1, 'picked_at' => $state === 'ready' ? null : now()->subHour(), 'gateout_at' => $state === 'out' ? now() : null, 'net_kg_keluar' => $state === 'ready' ? null : 10, 'gateout_by' => $state === 'out' ? $this->gate->id : null]);
        }
    }

    public function test_gate_has_read_only_waiting_and_completed_monitor_with_details(): void
    {
        $page = Livewire::test(ScanGateOut::class)->assertSee('Pantauan Keluar')->assertSee('Siap dimuat')->assertDontSee('Konfirmasi Keluar Sekarang')->assertDontSee('Pindai barcode')->assertSee('MON-0');
        $page->call('setMonitorStage', 'out')->assertSee('MON-1')->assertDontSee('MON-0')
            ->call('openMonitorPick', $this->out->id)->assertDispatched('open-modal', id: 'gate-monitor-detail')->assertSee('B-MON-1');
        $this->assertSame(2, $page->instance()->monitorCounts['waiting']);
        $this->assertSame(1, $page->instance()->monitorCounts['legacy']);
    }

    public function test_gate_cannot_bypass_hidden_controls_using_livewire_actions(): void
    {
        foreach ([['scan', ['MON-2']], ['confirmExit', []], ['selectPending', [$this->legacy->id]], ['confirmActualExit', []], ['acknowledgeReview', [$this->legacy->id]]] as [$method,$args]) {
            Livewire::test(ScanGateOut::class)->call($method, ...$args)->assertForbidden();
        }
        $this->assertNull($this->legacy->fresh()->gateout_at);
    }

    public function test_gate_cannot_execute_exit_service_or_pda_sync(): void
    {
        $this->postJson(url('cold-storage/pda/api/sync'), [])->assertForbidden();
        try {
            app(GateOutService::class)->execute($this->legacy->cage->barcode, $this->gate);
            $this->fail('Gate mutated stock');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertNull($this->legacy->fresh()->gateout_at);
    }

    public function test_search_and_legacy_filter_do_not_modify_transactions(): void
    {
        Livewire::test(ScanGateOut::class)->set('monitorSearch', 'B-MON-0')->assertSee('MON-0')->assertDontSee('MON-2')
            ->set('monitorSearch', '')->call('setMonitorStage', 'legacy')->assertSee('MON-2')->assertSee('Perlu rekonsiliasi Admin')->assertDontSee('MON-0');
        $this->assertSame(3, Pick::count());
    }
}

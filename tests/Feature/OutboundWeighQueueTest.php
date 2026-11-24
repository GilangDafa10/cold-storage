<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\OutboundWork;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\AdminDockService;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class OutboundWeighQueueTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $customer;

    private PalletType $pallet;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs($this->admin = User::factory()->admin()->create());
        $this->customer = Customer::create(['kode' => 'ANTRE', 'nama' => 'Customer antrean']);
        $this->pallet = PalletType::create(['nama' => 'Palet uji', 'tare_kg' => 20]);
        $this->location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 8]);
    }

    private function preparedPick(string $code, float $quantity = 4, string $unit = 'dus'): Pick
    {
        $product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU-'.$code, 'deskripsi' => 'Produk '.$code, 'uom' => $unit]);
        $asset = CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $this->pallet->id]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'customer_id' => $this->customer->id, 'product_id' => $product->id,
            'inbound_id' => $inbound->id, 'pallet_type_id' => $this->pallet->id, 'lot_no' => 'LOT-'.$code,
            'tgl_masuk' => today()->subDay(), 'status' => CageStatus::STORED, 'stock_status' => 'Normal',
            'net_kg' => 100, 'gross_kg' => 120, 'tare_kg' => 20,
            'jumlah_dus_awal' => $unit === 'dus' ? 10 : null, 'jumlah_dus_sisa' => $unit === 'dus' ? 10 : null,
            'in_transit_at' => now(), 'planned_location_id' => $this->location->id, 'planned_location_code' => $this->location->kode,
        ]);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'status' => 'proses',
            'dock_finalization' => true, 'zoned_workflow' => true]);
        $line = $order->lines()->create(['product_id' => $product->id, 'uom' => $unit, 'qty_diminta' => $quantity]);

        return $order->picks()->create(['outbound_line_id' => $line->id, 'cage_id' => $cage->id,
            'source_location_code' => $this->location->kode, 'room_prepared_at' => now(),
            'dus_rencana' => $unit === 'dus' ? $quantity : null, 'net_kg_rencana' => $unit === 'kg' ? $quantity : null]);
    }

    public function test_only_prepared_partial_picks_appear_above_the_order_form_across_orders(): void
    {
        $cartons = $this->preparedPick('W-DUS');
        $weight = $this->preparedPick('W-KG', 22.5, 'kg');
        $this->preparedPick('FULL-DUS', 10);
        $this->preparedPick('FULL-KG', 100, 'kg');
        $this->preparedPick('BELUM-SIAP')->update(['room_prepared_at' => null]);
        $this->preparedPick('SUDAH-TIMBANG')->update(['admin_weighed_at' => now(), 'picked_at' => now()]);
        $this->preparedPick('DIKUNCI-PDA')->update(['pda_device_id' => (string) Str::uuid(), 'pda_claim_token' => (string) Str::uuid()]);
        $blocked = $this->preparedPick('ADA-KENDALA');
        $blocked->issues()->create(['cage_id' => $blocked->cage_id, 'user_id' => $this->admin->id,
            'order_no' => $blocked->outboundOrder->no, 'cage_code' => $blocked->cage->cage_id,
            'device_id' => (string) Str::uuid(), 'event_id' => (string) Str::uuid(),
            'payload_hash' => hash('sha256', 'kendala'), 'reason' => 'Periksa cage', 'occurred_at' => now()]);

        $page = Livewire::test(OutboundWork::class);
        $page->assertSeeHtmlInOrder(['aria-label="Menunggu timbang"', 'id="outbound-order-form"'])
            ->assertSee([$cartons->outboundOrder->no, $weight->outboundOrder->no, 'W-DUS', 'W-KG'])
            ->assertDontSee(['FULL-DUS', 'FULL-KG', 'BELUM-SIAP', 'SUDAH-TIMBANG', 'DIKUNCI-PDA', 'ADA-KENDALA']);
        $dom = new DOMDocument;
        $dom->loadHTML($page->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $queue = '//section[@aria-label="Menunggu timbang"]';
        $button = 'button[normalize-space(.)="Timbang"]';
        $this->assertCount(2, $xpath->query($queue.'//'.$button));
        foreach ([$cartons, $weight] as $pick) {
            $row = $queue.'//li[contains(., "'.$pick->cage->cage_id.'")]';
            $buttons = $xpath->query($row.'//'.$button);
            $this->assertCount(1, $buttons);
            $this->assertMatchesRegularExpression('/weighWaiting.*\bpick\s*:\s*'.$pick->id.'\b/', $buttons->item(0)->getAttribute('wire:click'));
        }
    }

    public function test_admin_can_weigh_each_queued_cage_and_keep_an_unsaved_outbound_draft(): void
    {
        $cartons = $this->preparedPick('P-ANTRE');
        $weight = $this->preparedPick('K-ANTRE', 22.5, 'kg');
        $page = Livewire::test(OutboundWork::class)->set('data.tujuan', 'Tujuan draf');

        $page->mountAction('weighWaiting', ['pick' => $weight->id])->assertActionMounted('weighWaiting')
            ->assertActionDataSet(['barcode' => 'K-ANTRE', 'cartons' => 22.5])
            ->setActionData(['gross_remaining' => 97.5])->callMountedAction()->assertHasNoActionErrors()
            ->assertSet('lastLabel.code', 'K-ANTRE')->assertSee('P-ANTRE');
        $this->assertNotNull($weight->fresh()->admin_weighed_at);
        $this->assertNull($cartons->fresh()->picked_at);
        $this->assertSame('77.50', $weight->cage->fresh()->net_kg);

        $page->mountAction('weighWaiting', ['pick' => $cartons->id])->assertActionMounted('weighWaiting')
            ->assertActionDataSet(['barcode' => 'P-ANTRE', 'cartons' => 4])
            ->setActionData(['gross_remaining' => 80])->callMountedAction()->assertHasNoActionErrors()
            ->assertSet('lastLabel.code', 'P-ANTRE')->assertDontSeeHtml('aria-label="Menunggu timbang"')
            ->assertSet('data.tujuan', 'Tujuan draf')->assertSet('orderId', null);
        $this->assertSame(6, $cartons->cage->fresh()->jumlah_dus_sisa);
        $this->assertNull($cartons->fresh()->gateout_at);
        $this->assertNull($weight->fresh()->gateout_at);
        $this->assertSame(2, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_stale_queue_click_and_open_modal_cannot_repeat_a_completed_weighing(): void
    {
        $pick = $this->preparedPick('P-STALE');
        $list = Livewire::test(OutboundWork::class)->assertSee('P-STALE');
        $modal = Livewire::test(OutboundWork::class)
            ->mountAction('weighWaiting', ['pick' => $pick->id])->assertActionMounted('weighWaiting')
            ->setActionData(['gross_remaining' => 80]);
        app(AdminDockService::class)->weigh($pick, 4, 80, 'P-STALE', null, $this->admin);

        $list->call('mountAction', 'weighWaiting', ['pick' => $pick->id])->assertActionNotMounted('weighWaiting')
            ->assertNotified('Cage sudah tidak menunggu timbang')->assertDontSeeHtml('aria-label="Menunggu timbang"');
        $modal->call('callMountedAction')->assertNotified('Cage sudah tidak menunggu timbang')
            ->assertNotDispatched('outbound-label-requested')->assertDontSeeHtml('aria-label="Menunggu timbang"');
        $this->assertSame(6, $pick->cage->fresh()->jumlah_dus_sisa);
        $this->assertSame(2, $pick->cage->fresh()->label_revision);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
    }
}

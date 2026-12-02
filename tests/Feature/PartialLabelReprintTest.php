<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\OutboundData;
use App\Filament\Pages\OutboundWork;
use App\Filament\Pages\OutboundCepat;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\AdminDockService;
use App\Services\CageCodeGenerator;
use App\Services\FloorLocationService;
use App\Services\OperationalDataQuery;
use App\Services\OutboundDispatchService;
use App\Services\PdaPickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PartialLabelReprintTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Cage $cage;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now()->startOfSecond());
        $this->actingAs($this->admin = User::factory()->admin()->create());
        $customer = Customer::create(['kode' => 'LABEL', 'nama' => 'Customer label']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU-LABEL', 'deskripsi' => 'Produk label', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Cage label', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'C00013', 'barcode' => 'C00013', 'pallet_type_id' => $pallet->id]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $this->location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 10]);
        $this->cage = Cage::create(['cage_asset_id' => $asset->id, 'pallet_type_id' => $pallet->id, 'customer_id' => $customer->id,
            'product_id' => $product->id, 'inbound_id' => $inbound->id, 'gross_kg' => 420, 'tare_kg' => 20, 'net_kg' => 400,
            'jumlah_dus_awal' => 40, 'jumlah_dus_sisa' => 40, 'lot_no' => 'LOT-LABEL', 'tgl_masuk' => today()->subDay(),
            'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'location_id' => $this->location->id, 'stack_position' => 1, 'placed_at' => now()]);
    }

    private function task(float $quantity = 8, string $unit = 'dus'): Pick
    {
        $order = app(OutboundDispatchService::class)->save(null, ['customer_id' => $this->cage->customer_id,
            'tujuan' => 'Karawang', 'lines' => [['product_id' => $this->cage->product_id, 'qty_diminta' => $quantity, 'uom' => $unit]]], $this->admin, (string) Str::uuid());

        return $order->picks()->sole();
    }

    private function weigh(Pick $pick, float $quantity = 8, float $gross = 340): Pick
    {
        return app(AdminDockService::class)->weigh($pick, $quantity, $gross, $this->cage->receipt_number, null, $this->admin);
    }

    public function test_quick_partial_prints_the_current_balance_and_reprints_without_another_stock_movement(): void
    {
        app(CageCodeGenerator::class)->assign($this->cage);
        $originalCode = $this->cage->nomor_code;
        $receipt = $this->cage->receipt_number;
        $page = Livewire::test(OutboundCepat::class)->call('scan', $receipt);
        $token = $page->get('wholeScan')['token'];
        $shipment = ['no_kendaraan' => 'B LABEL QA', 'tujuan' => 'Karawang'];
        $url = route('inbound-cages.label', ['cage' => $this->cage, 'revision' => 2]);
        $page->call('weighPartial', $token, $shipment, 5, 370)
            ->assertSet('saveError', '')->assertDispatched('outbound-label-requested', url: $url)
            ->assertSee('Cetak ulang label sisa');
        $this->cage->refresh();
        $this->assertSame(35, $this->cage->jumlah_dus_sisa);
        $this->assertSame($receipt, $this->cage->labelBarcode());
        $this->assertSame($originalCode, $this->cage->nomor_code);
        $labelCode = app(CageCodeGenerator::class)->forLabel($this->cage);
        $this->assertStringEndsWith('.C00013.1.35', $labelCode);
        $this->get($url)->assertOk()->assertSee($labelCode)->assertSee('350.00 kg');
        $before = $this->cage->getRawOriginal();
        $this->get(route('inbound-cages.label', $this->cage))->assertOk()->assertSee($labelCode);
        $pdf = $this->get(route('inbound-cages.label', ['cage' => $this->cage, 'download' => 1]))->assertOk()->getContent();
        $this->assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
        $page->call('weighPartial', $token, $shipment, 5, 370)->assertNotDispatched('outbound-label-requested');
        $this->assertSame($before, $this->cage->fresh()->getRawOriginal());
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
        $page->call('loadPartial', $token)->assertNotDispatched('outbound-label-requested');
        Livewire::test(OutboundCepat::class)->assertSee('Cetak ulang label sisa');
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_quick_invalid_weighing_never_requests_a_label_or_changes_stock(): void
    {
        $page = Livewire::test(OutboundCepat::class)->call('scan', $this->cage->receipt_number);
        $page->call('weighPartial', $page->get('wholeScan')['token'],
            ['no_kendaraan' => 'B LABEL QA', 'tujuan' => 'Karawang'], 5, 450)
            ->assertSet('partialPick', null)->assertNotDispatched('outbound-label-requested')
            ->assertDontSee('Cetak ulang label sisa');
        $this->assertSame(40, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertSame(1, $this->cage->fresh()->label_revision);
        $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_admin_confirmation_dispatches_print_for_updated_balance_with_same_receipt(): void
    {
        $pick = $this->task();
        $receipt = $this->cage->receipt_number;
        $url = route('inbound-cages.label', ['cage' => $this->cage, 'revision' => 2]);
        $page = Livewire::withQueryParams(['order' => $pick->outbound_id])->test(OutboundWork::class);
        $page->mountAction('weighPartial', ['pick' => $pick->id])
            ->setActionData(['barcode' => $receipt, 'cartons' => 8, 'gross_remaining' => 340])
            ->callMountedAction()->assertHasNoActionErrors()->assertDispatched('outbound-label-requested', url: $url)
            ->assertSee('Cetak ulang label')->assertSee('Unduh label');
        $this->cage->refresh();
        $this->assertSame(2, $this->cage->label_revision);
        $this->assertSame($receipt, $this->cage->receipt_number);
        $this->assertSame(32, $this->cage->jumlah_dus_sisa);
        $this->assertSame('320.00', $this->cage->net_kg);
        $this->get($url)->assertOk()->assertSee('Cetak ulang 2')->assertSee('TARE 20.00 kg')->assertSee('320.00 kg')->assertSee($receipt);
        $this->assertNull($pick->fresh()->gateout_at);
        $page->call('newOrder')->assertSet('lastLabel', null);
    }

    public function test_data_drawer_weighing_returns_to_tasks_and_preserves_unsaved_order_details(): void
    {
        $pick = $this->task();
        $receipt = $this->cage->receipt_number;
        $row = OperationalDataQuery::outbound()->where('order_id', $pick->outbound_id)->firstOrFail();
        $page = Livewire::test(OutboundData::class)->mountAction('editDataOrder', ['row' => $row->id])
            ->set('mountedActionsData.0.tujuan', 'Tujuan belum disimpan')->call('toggleOutboundTasks')
            ->call('mountAction', 'weighPartial', ['pick' => $pick->id])
            ->set('mountedActionsData.1.barcode', $receipt)->set('mountedActionsData.1.cartons', 8)
            ->set('mountedActionsData.1.gross_remaining', 340)->call('callMountedAction')
            ->assertSet('mountedActions', ['editDataOrder', 'loadWeighed'])->assertSee('Dus sudah naik truk')->assertSee('Nanti')
            ->assertSet('mountedActionsData.0.tujuan', 'Tujuan belum disimpan')
            ->assertDispatched('outbound-label-requested', url: route('inbound-cages.label', ['cage' => $this->cage, 'revision' => 2]))
            ->unmountAction()->assertSet('mountedActions', ['editDataOrder'])->assertSet('showOrderTasks', true)
            ->assertSee('Cetak ulang label')->assertSee('Unduh label')->assertNoRedirect();
        $this->assertSame('320.00', $this->cage->fresh()->net_kg);
        $this->assertSame(32, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertSame(2, $this->cage->fresh()->label_revision);
        $this->assertSame($receipt, $this->cage->fresh()->receipt_number);
        $this->assertNull($pick->fresh()->gateout_at);
        $this->assertSame('Karawang', $pick->outboundOrder->fresh()->tujuan);
        $page->call('toggleOutboundTasks')->assertActionDataSet(['tujuan' => 'Tujuan belum disimpan']);
    }

    public function test_repeat_weigh_request_does_not_increment_revision_or_deduct_stock_again(): void
    {
        $pick = $this->task();
        $this->weigh($pick);
        try {
            $this->weigh($pick);
            $this->fail('Repeated weighing accepted');
        } catch (ValidationException) {
            $this->assertSame(2, $this->cage->fresh()->label_revision);
            $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
        }
    }

    public function test_next_partial_is_revision_three_and_old_queued_url_is_rejected(): void
    {
        $pick = $this->task();
        $this->weigh($pick);
        $oldUrl = route('inbound-cages.label', ['cage' => $this->cage, 'revision' => 2]);
        app(AdminDockService::class)->load($pick->fresh(), $pick->outboundOrder->no, $this->admin);
        app(FloorLocationService::class)->place($this->cage->id, $this->cage->fresh()->planned_location_id, $this->admin);
        $second = $this->task();
        $this->weigh($second, 8, 260);
        $this->assertSame(3, $this->cage->fresh()->label_revision);
        $this->get($oldUrl)->assertStatus(409);
        $this->get(route('inbound-cages.label', ['cage' => $this->cage, 'revision' => [2]]))->assertStatus(409);
        $this->get(route('inbound-cages.label', $this->cage))->assertOk()->assertSee('Cetak ulang 3')->assertSee('240.00 kg');
        $this->assertSame(2, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_invalid_admin_confirmation_never_dispatches_print_or_changes_revision(): void
    {
        $pick = $this->task();
        Livewire::withQueryParams(['order' => $pick->outbound_id])->test(OutboundWork::class)
            ->mountAction('weighPartial', ['pick' => $pick->id])
            ->setActionData(['barcode' => 'WRONG', 'cartons' => 8, 'gross_remaining' => 340])
            ->callMountedAction()->assertHasActionErrors(['barcode'])->assertNotDispatched('outbound-label-requested')
            ->assertActionMounted('weighPartial')->assertDontSee('Dus sudah naik truk');
        $this->assertSame(1, $this->cage->fresh()->label_revision);
        $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_manual_reprint_preview_and_pdf_keep_revision_and_stock_unchanged(): void
    {
        $this->weigh($this->task());
        Setting::current()->update(['copies_inbound_label' => 2]);
        $before = $this->cage->fresh()->getRawOriginal();
        foreach ([[], ['preview' => 1], ['download' => 1]] as $query) {
            $response = $this->get(route('inbound-cages.label', ['cage' => $this->cage] + $query))->assertOk();
            if (isset($query['download'])) {
                $this->assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $response->getContent()));
            } else {
                $this->assertSame(2, substr_count($response->getContent(), 'Cetak ulang 2'));
            }
        }
        $this->assertSame($before, $this->cage->fresh()->getRawOriginal());
    }

    public function test_full_loading_does_not_create_a_partial_label_revision(): void
    {
        $pick = $this->task(40);
        app(AdminDockService::class)->load($pick, $this->cage->barcode, $this->admin);
        $this->assertSame(1, $this->cage->fresh()->label_revision);
        $this->assertSame(CageStatus::OUT, $this->cage->fresh()->status);
    }

    public function test_weight_only_remaining_label_uses_kg_and_captured_individual_tare(): void
    {
        $this->cage->update(['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null, 'tare_kg' => 17.5, 'gross_kg' => 417.5]);
        $this->cage->product->update(['uom' => 'kg']);
        $this->weigh($this->task(80, 'kg'), 80, 337.5);
        $this->get(route('inbound-cages.label', $this->cage))->assertOk()->assertSee('Tanpa dus')
            ->assertSee('320.00')->assertSee('TARE 17.50 kg')->assertSee('Cetak ulang 2');
        $this->assertSame(2, $this->cage->fresh()->label_revision);
        $this->assertNull($this->cage->fresh()->jumlah_dus_sisa);
    }

    public function test_long_revised_labels_retain_all_fields_and_one_page_per_copy(): void
    {
        app(CageCodeGenerator::class)->assign($this->cage);
        $this->weigh($this->task());
        $name = str_repeat('Customer panjang ', 14);
        $description = str_repeat('Deskripsi produk ', 14);
        $lot = str_repeat('LOT-PANJANG-', 20);
        $this->cage->customer->update(['nama' => $name]);
        $this->cage->product->update(['deskripsi' => $description]);
        $this->cage->update(['lot_no' => $lot]);
        $this->get(route('inbound-cages.label', $this->cage))->assertOk()->assertSee($name)->assertSee($description)->assertSee($lot)
            ->assertSee('Cetak ulang 2')->assertSee('QTY (DUS)')->assertSee('TARE 20.00 kg')->assertSee('height:26mm', false);
        $pdf = $this->get(route('inbound-cages.label', ['cage' => $this->cage, 'download' => 1]))->assertOk()->getContent();
        file_put_contents('/tmp/kent-partial-long-label.pdf', $pdf);
        $this->assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
    }

    public function test_migration_preserves_pending_pda_claim_and_its_fingerprint(): void
    {
        $pick = $this->task(40);
        $driver = User::factory()->forkliftDriver()->create();
        $device = (string) Str::uuid();
        $task = app(PdaPickService::class)->claim($pick, $driver, $device);
        $before = $pick->fresh()->getRawOriginal();
        $migration = require database_path('migrations/2026_11_12_120230_add_label_revision_to_cages.php');
        $migration->down();
        $migration->up();
        $this->assertSame($before, $pick->fresh()->getRawOriginal());
        $this->assertSame(1, $this->cage->fresh()->label_revision);
        $this->assertSame($task['claim_token'], $pick->fresh()->pda_claim_token);
    }

    public function test_partial_variance_uses_remaining_weight_and_rejects_without_reason_atomically(): void
    {
        // 36/40 cartons leave: expected remaining 40 kg, actual 48 kg = 20%.
        $pick = $this->task(36);
        try {
            $this->weigh($pick, 36, 68);
            $this->fail('20% remaining-weight variance must require a reason.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }
        $this->assertSame('400.00', $this->cage->fresh()->net_kg);
        $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());
        app(AdminDockService::class)->weigh($pick, 36, 68, $this->cage->receipt_number, 'Sudah timbang ulang', $this->admin);
        $this->assertSame('48.00', $this->cage->fresh()->net_kg);
        $this->assertSame('Sudah timbang ulang', $pick->fresh()->weight_variance_reason);
    }

    public function test_partial_variance_within_remaining_tolerance_does_not_require_reason(): void
    {
        // Expected remaining 360; actual 344 (4.44%), although outgoing varies 40%.
        $this->weigh($this->task(4), 4, 364);
        $this->assertSame('344.00', $this->cage->fresh()->net_kg);
    }

    public function test_partial_variance_obeys_configured_threshold_and_boundary(): void
    {
        Setting::current()->update(['partial_weight_tolerance_percent' => 5]);
        $pick = $this->task(36);
        try {
            $this->weigh($pick, 36, 62.01);
            $this->fail('Above configured 5% must require reason.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }
        $this->weigh($pick, 36, 62);
        $this->assertSame('42.00', $this->cage->fresh()->net_kg);
    }
}

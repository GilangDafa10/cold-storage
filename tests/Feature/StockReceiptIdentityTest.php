<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Filament\Pages\MoveCage;
use App\Filament\Pages\OutboundCepat;
use App\Filament\Pages\ScanPick;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\CageAssetResource\Pages\CreateCageAsset;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use App\Services\AdminDockService;
use App\Services\BarcodeService;
use App\Services\CageLookupService;
use App\Services\FloorLocationService;
use App\Services\InboundIntakeService;
use App\Services\OutboundDispatchService;
use App\Services\PdaPutawayService;
use App\Services\QuickOutboundService;
use App\Services\ZonedForkliftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class StockReceiptIdentityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $customer;

    private Product $product;

    private PalletType $pallet;

    private Location $location;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now()->startOfSecond());
        $this->actingAs($this->admin = User::factory()->admin()->create());
        $this->customer = Customer::create(['kode' => 'RECEIPT', 'nama' => 'PT Penerimaan Unik']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'REC-SKU', 'deskripsi' => 'Produk Receipt', 'uom' => 'dus']);
        $this->pallet = PalletType::create(['nama' => 'Palet receipt', 'letter_prefix' => 'A', 'tare_kg' => 20]);
        $this->location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 20]);
    }

    private function asset(): CageAsset
    {
        $code = 'A-'.str_pad((string) ++$this->sequence, 4, '0', STR_PAD_LEFT);

        return CageAsset::create(['kode' => $code, 'barcode' => 'PLATE-'.$code, 'pallet_type_id' => $this->pallet->id]);
    }

    private function data(CageAsset $asset): array
    {
        return ['customer_id' => $this->customer->id, 'product_id' => $this->product->id, 'cage_asset_kode' => $asset->barcode,
            'gross_kg' => 120, 'tare_kg' => 20, 'jumlah_dus' => 10, 'lot_no' => 'RECEIPT-LOT', 'planned_location_id' => $this->location->id];
    }

    private function intake(?CageAsset $asset = null, ?string $token = null): Cage
    {
        return app(InboundIntakeService::class)->store(null, $this->data($asset ?? $this->asset()), $this->admin, $token ?? (string) Str::uuid());
    }

    private function room(): User
    {
        return User::factory()->create(['role' => 'forklift_driver', 'forklift_zone' => 'room']);
    }

    private function quickShipment(): array
    {
        return ['no_kendaraan' => 'B 1001 QA', 'tujuan' => 'Bekasi', 'customer_reference' => 'PO-321',
            'plugin_jam' => 1.25, 'overtime_jam' => 2];
    }

    public function test_receipt_is_unique_for_each_stock_cycle_even_when_asset_is_reused(): void
    {
        $asset = $this->asset();
        $first = $this->intake($asset);
        $first->update(['status' => CageStatus::OUT]);
        $second = $this->intake($asset);
        $third = $this->intake();
        $this->assertMatchesRegularExpression('/^R[0-9]{8}$/D', $first->receipt_number);
        $sequence = (int) substr($first->receipt_number, 1);
        $this->assertGreaterThan(0, $sequence);
        $this->assertSame('R'.str_pad((string) ($sequence + 1), 8, '0', STR_PAD_LEFT), $second->receipt_number);
        $this->assertSame('R'.str_pad((string) ($sequence + 2), 8, '0', STR_PAD_LEFT), $third->receipt_number);
        $this->assertSame($first->cage_asset_id, $second->cage_asset_id);
        $this->assertSame($first->barcode, $second->barcode);
        $this->assertSame($second->receipt_number, $second->labelBarcode());
        $this->assertSame($asset->barcode, $asset->fresh()->barcode);
    }

    public function test_plate_and_label_resolve_the_same_active_stock_but_closed_receipt_never_resolves_new_cycle(): void
    {
        $asset = $this->asset();
        $first = $this->intake($asset);
        $first->update(['status' => CageStatus::OUT, 'tgl_keluar' => today()->subDay()]);
        $second = $this->intake($asset);
        $lookup = app(CageLookupService::class);
        foreach ([$asset->kode, $asset->barcode, $second->receipt_number] as $code) {
            $this->assertSame($second->id, $lookup->resolveActiveCage($code)->id);
        }
        $this->assertNull($lookup->resolveActiveCage($first->receipt_number));
        $this->assertNull($lookup->findAsset($first->receipt_number));
        $this->assertStringContainsString(today()->subDay()->format('d/m/Y'), $lookup->closedReceiptMessage($first->receipt_number));
    }

    public function test_receipt_cannot_be_changed_by_partial_updates_or_manual_override(): void
    {
        $cage = $this->intake();
        $number = $cage->receipt_number;
        $cage->update(['net_kg' => 80, 'jumlah_dus_sisa' => 8, 'status' => CageStatus::PARTIAL]);
        $this->assertSame($number, $cage->fresh()->receipt_number);
        try {
            $cage->receipt_number = 'R99999999';
            $cage->save();
            $this->fail('Receipt identity changed');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('receipt_number', $error->errors());
        }
        $this->assertSame($number, $cage->fresh()->receipt_number);
    }

    public function test_intake_retry_has_one_receipt_and_invalid_save_leaves_no_stock_or_allocation(): void
    {
        $asset = $this->asset();
        try {
            app(InboundIntakeService::class)->store(null, array_replace($this->data($asset), ['gross_kg' => 5]), $this->admin, (string) Str::uuid());
            $this->fail('Invalid weight accepted');
        } catch (ValidationException) {
            $this->assertDatabaseCount('receipt_number_allocations', 0);
            $this->assertDatabaseCount('cages', 0);
        }
        $token = (string) Str::uuid();
        $first = $this->intake($asset, $token);
        $this->assertSame($first->id, $this->intake($asset, $token)->id);
        $this->assertDatabaseCount('receipt_number_allocations', 1);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_deleted_pending_cycle_does_not_reuse_its_receipt_number(): void
    {
        $first = $this->intake();
        $number = $first->receipt_number;
        $first->stockMovements()->delete();
        $first->delete();
        $this->assertNotSame($number, $this->intake()->receipt_number);
    }

    public function test_label_encodes_receipt_and_keeps_large_asset_text_and_reprint_identity(): void
    {
        $cage = $this->intake();
        $html = $this->get(route('inbound-cages.label', $cage))->assertOk()
            ->assertSee('PENERIMAAN '.$cage->receipt_number)->assertSee('class="cage-code">'.$cage->cage_id, false)->getContent();
        $this->assertStringContainsString(app(BarcodeService::class)->toSvgDataUri($cage->receipt_number), $html);
        $this->assertStringNotContainsString(app(BarcodeService::class)->toSvgDataUri($cage->barcode), $html);
        $cage->update(['status' => CageStatus::PARTIAL, 'net_kg' => 70, 'jumlah_dus_sisa' => 7]);
        $this->get(route('inbound-cages.label', $cage))->assertOk()->assertSee($cage->receipt_number)->assertSee('70.00 kg');
        $this->assertDatabaseCount('receipt_number_allocations', 1);
    }

    public function test_putaway_pick_and_move_scan_accept_receipt_and_closed_labels_show_exit_date(): void
    {
        $cage = $this->intake();
        Livewire::test(ScanPutaway::class)->call('selectCage', $cage->receipt_number)->assertSet('scannedCageId', $cage->id);
        app(FloorLocationService::class)->place($cage->id, $this->location->id, $this->admin);
        Livewire::test(MoveCage::class)->set('barcode', $cage->receipt_number)->call('findCage')->assertSet('cageId', $cage->id);
        $order = app(OutboundDispatchService::class)->save(null, ['customer_id' => $this->customer->id, 'tujuan' => 'Karawang',
            'no_kendaraan' => 'B-REC', 'lines' => [['product_id' => $this->product->id, 'qty_diminta' => 10, 'uom' => 'dus']]], $this->admin, (string) Str::uuid());
        $order->update(['dock_finalization' => false, 'zoned_workflow' => false]);
        Livewire::test(ScanPick::class)->call('scan', $cage->receipt_number)->assertSet('scannedPickId', $order->picks()->sole()->id);
        $cage->update(['status' => CageStatus::OUT]);
        $date = $cage->fresh()->tgl_keluar->format('d/m/Y');
        Livewire::test(ScanPutaway::class)->call('selectCage', $cage->receipt_number)->assertSet('status', 'error')->assertSee($date);
        Livewire::test(ScanPick::class)->call('scan', $cage->receipt_number)->assertSet('status', 'error')->assertSee($date);
        Livewire::test(MoveCage::class)->set('barcode', $cage->receipt_number)->call('findCage')->assertHasErrors(['barcode']);
    }

    public function test_inbound_cannot_receive_old_closed_label_as_new_contents_of_reused_asset(): void
    {
        $asset = $this->asset();
        $old = $this->intake($asset);
        $old->update(['status' => CageStatus::OUT]);
        Livewire::test(InboundWork::class)->fillForm(array_replace($this->data($asset), ['cage_asset_kode' => $old->receipt_number]))
            ->call('save')->assertHasFormErrors(['cage_asset_kode'])->assertSee('Stok ini sudah keluar pada');
        $this->assertDatabaseCount('cages', 1);
    }

    public function test_pda_lookup_is_read_only_and_reports_old_receipt_while_plate_opens_new_stock(): void
    {
        $asset = $this->asset();
        $old = $this->intake($asset);
        $old->update(['status' => CageStatus::OUT]);
        $new = $this->intake($asset);
        $this->actingAs($this->room());
        $device = (string) Str::uuid();
        foreach ([$asset->barcode, $new->receipt_number] as $code) {
            $this->postJson('/cold-storage/pda/api/scan-identity', ['device_id' => $device, 'barcode' => $code])
                ->assertOk()->assertJsonPath('data.cage_id', $new->id);
        }
        $this->postJson('/cold-storage/pda/api/scan-identity', ['device_id' => $device, 'barcode' => $old->receipt_number])
            ->assertUnprocessable()->assertJsonPath('status', 'error')->assertJsonPath('message', app(CageLookupService::class)->closedReceiptMessage($old->receipt_number));
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertNull($new->fresh()->putaway_claim_token);
    }

    public function test_quick_outbound_reads_the_current_cartons_and_refreshes_the_same_receipt(): void
    {
        $cage = $this->intake();
        $cage->update(['status' => CageStatus::PARTIAL, 'location_id' => $this->location->id, 'jumlah_dus_sisa' => 7]);
        $page = Livewire::test(OutboundCepat::class)->call('scan', $cage->receipt_number)
            ->assertSet('scannedCage', [
                'id' => $cage->id,
                'code' => $cage->cage_id,
                'customer' => $this->customer->nama,
                'sku' => $this->product->kode,
                'product' => $this->product->deskripsi,
                'lot' => $cage->lot_no,
                'origin' => $this->location->kode,
                'pick_unit' => 'dus',
                'pick_balance' => 7,
                'balance' => '7 dus',
                'gross_kg' => 120,
                'tare_kg' => 20,
                'net_kg' => 100,
                'tolerance_percent' => 10,
                'cartons' => 7,
            ]);

        $cage->update(['jumlah_dus_sisa' => 0]);
        $page->call('scan', $cage->receipt_number)->assertSet('scannedCage.balance', '0 dus')->assertSet('scannedCage.pick_balance', 0)
            ->call('scan', 'TIDAK-ADA')->assertSet('scannedCage', null)
            ->assertSet('scannedCageCode', null)->assertSet('scanStatus', 'Cage tidak ditemukan.');
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('outbound_orders', 0);
        $this->assertDatabaseCount('picks', 0);
    }

    public static function quickOutboundBalances(): array
    {
        return [
            'kg with optional cartons' => ['kg', false, 8, 'kg', 87.5, '87,5 kg'],
            'ton measured in kg' => ['ton', false, 8, 'ton', 87.5, '87,5 kg'],
            'carton count missing' => ['dus', false, null, 'dus', null, '—'],
            'legacy SKU with cartons' => ['pcs', false, 8, null, null, '8 dus'],
            'temporary SKU without cartons' => ['kg', true, null, null, null, '87,5 kg'],
        ];
    }

    #[DataProvider('quickOutboundBalances')]
    public function test_quick_outbound_uses_the_sku_unit_for_pick_quantity(
        string $uom, bool $temporary, ?int $cartons, ?string $unit, ?float $quantity, string $display,
    ): void
    {
        $cage = $this->intake();
        $this->product->update(['uom' => $uom, 'is_temporary' => $temporary]);
        $cage->update(['jumlah_dus_sisa' => $cartons, 'net_kg' => 87.5]);

        Livewire::test(OutboundCepat::class)->call('scan', $cage->receipt_number)
            ->assertSet('scannedCage.id', $cage->id)->assertSet('scannedCage.pick_unit', $unit)
            ->assertSet('scannedCage.pick_balance', $quantity)->assertSet('scannedCage.balance', $display);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('outbound_orders', 0);
    }

    public function test_quick_outbound_reports_net_kg_and_rejects_closed_receipts_on_reused_cages(): void
    {
        $asset = $this->asset();
        $closed = $this->intake($asset);
        $closed->update(['status' => CageStatus::OUT, 'tgl_keluar' => today()->subDay()]);
        $kgProduct = Product::create(['customer_id' => $this->customer->id, 'kode' => 'REC-KG', 'deskripsi' => 'Produk kg', 'uom' => 'kg']);
        $weight = app(InboundIntakeService::class)->store(null, array_replace($this->data($asset), [
            'product_id' => $kgProduct->id, 'jumlah_dus' => null, 'gross_kg' => 107.5,
        ]), $this->admin, (string) Str::uuid());
        $weight->update(['status' => CageStatus::PARTIAL, 'in_transit_at' => now()]);

        $page = Livewire::test(OutboundCepat::class)->call('scan', $asset->barcode)
            ->assertSet('scannedCage.balance', '87,5 kg')->assertSet('scannedCage.sku', 'REC-KG')
            ->assertSet('scannedCage.origin', 'Area transit')
            ->call('scan', $closed->receipt_number)->assertSet('scannedCage', null)->assertSet('scannedCageCode', null)
            ->assertSet('scanStatus', app(CageLookupService::class)->closedReceiptMessage($closed->receipt_number));
        $page->call('scan', $weight->receipt_number)->assertSet('scannedCage.balance', '87,5 kg');
        $this->assertSame('87.50', $weight->fresh()->net_kg);
        $this->assertNull($weight->fresh()->location_id);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseCount('outbound_orders', 0);
    }

    public function test_quick_outbound_loads_only_the_top_cage_and_retries_the_same_delivery_note(): void
    {
        foreach ([1, 2, 3] as $level) {
            $top = $this->intake();
            $top->update(['status' => CageStatus::STORED, 'location_id' => $this->location->id, 'stack_position' => $level]);
        }
        $top->update(['status' => CageStatus::PARTIAL, 'jumlah_dus_sisa' => 7, 'net_kg' => 62.5]);
        $page = Livewire::test(OutboundCepat::class)->call('scan', $top->receipt_number);
        $scan = $page->get('wholeScan');
        $this->assertCount(3, $this->location->occupyingCages()->get());
        $page->call('saveWhole', $scan['token'], $this->quickShipment())
            ->assertNotDispatched('quick-delivery-note-requested')->assertSee('Tambah cage lain ke order ini');

        $order = OutboundOrder::sole();
        $this->assertSame($order->no, $page->get('loadedOrder.no'));
        $this->assertSame('proses', $order->status);
        $this->assertSame('PO-321', $order->customer_reference);
        $this->assertSame('1.25', $order->plugin_jam);
        $this->assertSame(CageStatus::OUT, $top->fresh()->status);
        $this->assertNull($top->fresh()->location_id);
        $this->assertSame(0, $top->fresh()->jumlah_dus_sisa);
        $this->assertSame('0.00', $top->fresh()->net_kg);
        $this->assertEquals([1, 2], $this->location->occupyingCages()->orderBy('stack_position')->pluck('stack_position')->all());
        $pick = $order->picks()->sole();
        $this->assertSame($this->location->kode, $pick->source_location_code);
        $this->assertEquals(3, $pick->source_level);
        $this->assertNotNull($pick->gateout_at);
        $this->assertDatabaseHas('stock_movements', ['tipe' => 'OUT', 'ref_id' => $pick->id, 'cage_id' => $top->id, 'dus' => 7, 'net_kg' => 62.5]);

        $page->call('saveWhole', $scan['token'], $this->quickShipment())->assertNotDispatched('quick-delivery-note-requested');
        $resumed = Livewire::test(OutboundCepat::class)
            ->assertSet('loadedOrder.no', $order->no)->assertSet('loadedOrder.cages.0.quantity', '7 dus')
            ->assertSet('loadedOrder.reference', 'PO-321')->assertDontSee('Cetak ulang surat jalan');
        $resumed->call('addCage');
        foreach ($top->scanCodes() as $code) {
            $resumed->call('scan', $code)->assertSet('wholeScan', null)
                ->assertSet('scanStatus', "Cage {$top->cage_id} sudah dimuat di order {$order->no}.");
        }
        $nextCycle = $this->intake($top->cageAsset);
        $resumed->call('scan', $top->barcode)->assertSet('scannedCage.id', $nextCycle->id)
            ->call('finishOrder')->assertNotDispatched('quick-delivery-note-requested')
            ->call('cancelAdd');
        $resumed->call('finishOrder')->assertDispatched('quick-delivery-note-requested')->assertSee('Cetak ulang surat jalan')
            ->call('finishOrder')->assertNotDispatched('quick-delivery-note-requested');
        $page->call('finishOrder')->assertNotDispatched('quick-delivery-note-requested')->assertSet('loadedOrder.closed', true);
        $this->assertSame('selesai', $order->fresh()->status);
        $replay = app(QuickOutboundService::class)->saveWhole($top->id, $scan['revision'], $this->quickShipment(), $this->admin, $scan['token']);
        $this->assertSame($order->id, $replay->id);
        $this->assertFalse($replay->wasRecentlyCreated);
        $this->assertDatabaseCount('outbound_orders', 1);
        $this->assertDatabaseCount('picks', 1);
        $this->assertSame(1, $top->stockMovements()->where('tipe', 'OUT')->count());
    }

    public function test_quick_outbound_clears_the_last_weight_only_cage_and_rejects_conflicting_replays(): void
    {
        $kgProduct = Product::create(['customer_id' => $this->customer->id, 'kode' => 'REC-KG', 'deskripsi' => 'Cumi', 'uom' => 'kg']);
        $cage = app(InboundIntakeService::class)->store(null, array_replace($this->data($this->asset()), [
            'product_id' => $kgProduct->id, 'jumlah_dus' => null, 'gross_kg' => 107.5,
        ]), $this->admin, (string) Str::uuid());
        $cage->update(['status' => CageStatus::STORED, 'location_id' => $this->location->id, 'stack_position' => 1]);
        $service = app(QuickOutboundService::class);
        $revision = $service::revision($cage->refresh());
        $token = (string) Str::uuid();
        $header = $this->quickShipment();
        $order = $service->saveWhole($cage->id, $revision, $header, $this->admin, $token);
        $this->assertSame(0, $this->location->occupyingCages()->count());
        $this->assertSame(CageStatus::OUT, $cage->fresh()->status);
        $this->assertSame('kg', $order->lines()->sole()->uom);
        $this->assertSame('87.50', $order->lines()->sole()->qty_diminta);
        $this->assertDatabaseHas('stock_movements', ['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => null, 'net_kg' => 87.5]);

        foreach ([[$header, User::factory()->admin()->create()], [array_replace($header, ['tujuan' => 'Bogor']), $this->admin]] as [$shipment, $actor]) {
            try {
                $service->saveWhole($cage->id, $revision, $shipment, $actor, $token);
                $this->fail('Permintaan berbeda memakai kembali surat jalan yang sudah selesai.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('quickSave', $error->errors());
            }
        }
        $this->assertDatabaseCount('outbound_orders', 1);
        $this->assertDatabaseCount('picks', 1);
        $this->assertSame(1, $cage->stockMovements()->where('tipe', 'OUT')->count());
    }

    public function test_old_single_cage_browser_summary_recovers_its_completed_delivery_note(): void
    {
        $cage = $this->intake();
        $cage->update(['status' => CageStatus::STORED, 'location_id' => $this->location->id, 'stack_position' => 1]);
        $service = app(QuickOutboundService::class);
        $token = (string) Str::uuid();
        $order = $service->saveWhole($cage->id, $service::revision($cage->refresh()), $this->quickShipment(), $this->admin, $token);
        $order->update(['quick_load_state' => null, 'status' => 'selesai']);

        $page = app(OutboundCepat::class);
        $page->loadedOrder = ['token' => $token, 'no' => $order->no];
        $page->hydrate();

        $this->assertTrue($page->loadedOrder['closed']);
        $this->assertSame($cage->cage_id, $page->loadedOrder['cages'][0]['code']);
        $this->assertSame(route('outbound-orders.delivery-note', ['outboundOrder' => $order, 'preview' => 1]), $page->loadedOrder['url']);
    }

    #[TestWith(['kg'])]
    #[TestWith(['ton'])]
    public function test_quick_outbound_weight_skus_keep_actual_cartons_and_exact_measured_weight(string $unit): void
    {
        $cage = $this->intake();
        $cage->update(['location_id' => $this->location->id, 'status' => CageStatus::PARTIAL, 'jumlah_dus_sisa' => 7, 'net_kg' => 87.5]);
        $this->product->update(['uom' => $unit]);
        $service = app(QuickOutboundService::class);
        $order = $service->saveWhole($cage->id, $service::revision($cage->refresh()), $this->quickShipment(), $this->admin, (string) Str::uuid());
        $this->assertSame('proses', $order->status);
        $this->assertDatabaseHas('outbound_lines', ['outbound_id' => $order->id, 'uom' => 'kg', 'qty_diminta' => 87.5]);
        $this->assertDatabaseHas('picks', ['outbound_id' => $order->id, 'dus_aktual' => 7, 'net_kg_keluar' => 87.5]);
        $this->assertDatabaseHas('stock_movements', ['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 7, 'net_kg' => 87.5]);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_quick_fifo_records_the_oldest_accessible_cage_once_at_stock_exit(bool $partial): void
    {
        $otherCell = Location::create(['kode' => '1-02-01', 'chamber' => '1', 'baris' => '02', 'kolom' => 1, 'kapasitas' => 20]);
        $blocked = $this->intake();
        $older = $this->intake();
        $chosen = $this->intake();
        $blocked->update(['status' => CageStatus::STORED, 'location_id' => $this->location->id,
            'stack_position' => 1, 'tgl_masuk' => today()->subDays(9)]);
        $older->update(['status' => CageStatus::STORED, 'location_id' => $otherCell->id,
            'stack_position' => 1, 'tgl_masuk' => today()->subDays(4), 'expiry_date' => null]);
        $chosen->update(['status' => CageStatus::STORED, 'location_id' => $this->location->id,
            'stack_position' => 2, 'tgl_masuk' => today(), 'expiry_date' => today()->addDays(3)]);

        $page = Livewire::test(OutboundCepat::class)->call('scan', $chosen->receipt_number);
        $scan = $page->get('wholeScan');
        $notes = ActivityLog::where('aksi', 'outbound.cepat_cage_lebih_lama');
        $this->assertFalse($notes->exists());
        $save = fn () => $partial
            ? $page->call('weighPartial', $scan['token'], $this->quickShipment(), 2, 100, '')
            : $page->call('saveWhole', $scan['token'], $this->quickShipment());

        $save()->assertSet('saveError', '')->assertDontSee('Ada cage lebih lama');
        $pick = OutboundOrder::sole()->picks()->sole();
        $event = $notes->sole();
        $this->assertSame('picks', $event->tabel);
        $this->assertEquals($pick->id, $event->record_id);
        $this->assertFalse(ActivityLog::visibleTo($this->admin)->whereKey($event->id)->exists());
        $this->assertTrue(ActivityLog::visibleTo(User::factory()->supervisor()->create())->whereKey($event->id)->exists());
        $this->assertSame($chosen->cage_id, $event->metadata['selected_cage']);
        $this->assertSame($older->cage_id, $event->metadata['older_cage']);
        $this->assertSame(today()->toDateString(), $event->metadata['selected_arrival']);
        $this->assertSame(today()->subDays(4)->toDateString(), $event->metadata['older_arrival']);
        $this->assertSame(today()->addDays(3)->toDateString(), $event->metadata['selected_expiry']);
        $this->assertNull($event->metadata['older_expiry']);
        $older->update(['expiry_date' => today()->addYear()]);

        $save();
        if ($partial) {
            $this->assertNull($pick->gateout_at);
            $page->call('loadPartial', $scan['token'])->assertSet('saveError', '');
        }
        $page->call('finishOrder');
        $this->assertNotNull($pick->fresh()->gateout_at);
        $this->assertSame($event->metadata, $notes->sole()->metadata);
        $this->assertSame(1, $chosen->stockMovements()->where('tipe', 'OUT')->count());
    }

    public function test_quick_fifo_skips_same_day_and_unavailable_older_stock(): void
    {
        $chosen = $this->intake();
        $chosen->update(['status' => CageStatus::STORED, 'location_id' => $this->location->id, 'stack_position' => 1]);
        $candidates = [
            ['tgl_masuk' => $chosen->tgl_masuk],
            ['stock_status' => 'Hold'],
            ['expiry_date' => today()->subDay()],
            ['return_pending_at' => now()],
            ['jumlah_dus_sisa' => 0, 'net_kg' => 0],
        ];
        foreach ($candidates as $i => $overrides) {
            $cell = Location::create(['kode' => 'L-'.($i + 3), 'chamber' => '1', 'baris' => (string) ($i + 3), 'kolom' => 1, 'kapasitas' => 20]);
            $this->intake()->update($overrides + ['status' => CageStatus::STORED, 'location_id' => $cell->id,
                'stack_position' => 1, 'tgl_masuk' => today()->subWeek()]);
        }

        $reserved = $this->intake();
        $reservedCell = Location::create(['kode' => 'L-RES', 'chamber' => '1', 'baris' => '09', 'kolom' => 1]);
        $reserved->update(['status' => CageStatus::STORED, 'location_id' => $reservedCell->id, 'stack_position' => 1,
            'tgl_masuk' => today()->subDays(8)]);
        $regularOrder = app(OutboundDispatchService::class)->save(null, ['customer_id' => $this->customer->id,
            'lines' => [['product_id' => $this->product->id, 'qty_diminta' => 1, 'uom' => 'dus']]], $this->admin, (string) Str::uuid());
        $this->assertEquals($reserved->id, $regularOrder->picks()->sole()->cage_id);

        $service = app(QuickOutboundService::class);
        $service->saveWhole($chosen->id, $service::revision($chosen->refresh()), $this->quickShipment(), $this->admin, (string) Str::uuid());
        $this->assertDatabaseMissing('activity_logs', ['aksi' => 'outbound.cepat_cage_lebih_lama']);
    }

    public function test_quick_truck_saves_each_load_and_issues_one_completed_manifest(): void
    {
        $second = $this->intake();
        $second->update(['status' => CageStatus::STORED, 'location_id' => $this->location->id, 'stack_position' => 1]);
        $first = $this->intake();
        $first->update(['status' => CageStatus::STORED, 'location_id' => $this->location->id, 'stack_position' => 2]);
        $service = app(QuickOutboundService::class);
        $header = $this->quickShipment();
        $order = $service->saveWhole($first->id, $service::revision($first->refresh()), $header, $this->admin, (string) Str::uuid());
        $this->assertSame('proses', $order->status);
        $this->assertTrue($order->isQuickLoadOpen());
        $this->assertSame($order->id, $service->openOrder($this->admin)->id);
        $this->assertSame([$second->id], $this->location->occupyingCages()->pluck('id')->all());
        $this->get(route('outbound-orders.delivery-note', $order))->assertConflict();

        $token = (string) Str::uuid();
        $revision = $service::revision($second->refresh());
        foreach ([1, 2] as $attempt) {
            $result = $service->saveWhole($second->id, $revision, $header, $this->admin, $token, $order->id);
            $this->assertSame($order->id, $result->id);
            $this->assertTrue($result->isQuickLoadOpen());
        }
        $this->assertSame(0, $this->location->occupyingCages()->count());
        $this->assertDatabaseCount('outbound_orders', 1);
        $this->assertCount(2, $order->picks()->exited()->get());
        $this->assertSame(2, DB::table('stock_movements')->where('tipe', 'OUT')->count());
        $this->assertSame('1.25', $order->fresh()->plugin_jam);
        $this->assertSame('2.00', $order->fresh()->overtime_jam);
        $finished = $service->finish($order->id, $this->admin);
        $this->assertSame('selesai', $finished->status);
        $this->assertTrue($finished->wasChanged('quick_load_state'));
        $this->assertFalse($service->finish($order->id, $this->admin)->wasChanged('quick_load_state'));
        $this->assertNull($service->openOrder($this->admin));
        $this->get(route('outbound-orders.delivery-note', ['outboundOrder' => $order, 'preview' => 1]))
            ->assertOk()->assertSee($order->no)->assertSee($first->cage_id)->assertSee($second->cage_id);
        $this->assertSame($order->id, $service->saveWhole($second->id, $revision, $header, $this->admin, $token, $order->id)->id);
        $this->assertSame(2, DB::table('stock_movements')->where('tipe', 'OUT')->count());
    }

    public function test_quick_truck_appends_partial_goods_only_to_the_manifest_after_loading_confirmation(): void
    {
        $service = app(QuickOutboundService::class);
        $header = $this->quickShipment();
        $whole = $this->intake();
        app(FloorLocationService::class)->place($whole->id, $this->location->id, $this->admin);
        $order = $service->saveWhole($whole->id, $service::revision($whole->refresh()), $header, $this->admin, (string) Str::uuid());
        $partial = $this->intake();
        app(FloorLocationService::class)->place($partial->id, $this->location->id, $this->admin);
        $token = (string) Str::uuid();
        $revision = $service::revision($partial->refresh());
        $weighing = ['amount' => 4, 'gross_remaining' => 80];
        $pick = $service->savePartial($partial->id, $revision, $header, $weighing, $this->admin, $token, $order->id);
        $this->assertSame($pick->id, $service->savePartial($partial->id, $revision, $header, $weighing, $this->admin, $token, $order->id)->id);
        $this->assertSame($pick->id, $service->pendingPartialForOrder($order->id, $this->admin)->id);
        $otherAdmin = User::factory()->admin()->create();
        $this->assertNull($service->pendingPartial($partial->id, $otherAdmin));
        $this->assertSame(1, $order->picks()->exited()->count());
        try {
            $service->finish($order->id, $this->admin);
            $this->fail('Pesanan ditutup saat konfirmasi sebagian masih tertunda.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('data.status', $error->errors());
        }
        $this->get(route('outbound-orders.delivery-note', $order))->assertConflict();
        foreach ([[$order->dispatch_token, $this->admin], [$token, $otherAdmin]] as [$wrongToken, $operator]) {
            try {
                $service->confirmPartial($pick->id, $wrongToken, $operator);
                $this->fail('Konfirmasi harus memakai token cage dan operator order.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('quickSave', $error->errors());
            }
        }
        $service->confirmPartial($pick->id, $token, $this->admin);
        $this->assertNotNull($service->confirmPartial($pick->id, $token, $this->admin)->gateout_at);
        $this->assertSame(2, $order->picks()->exited()->count());
        $this->assertNull($service->pendingPartialForOrder($order->id, $this->admin));
        $this->assertSame(6, $partial->fresh()->jumlah_dus_sisa);
        $this->assertSame('60.00', $partial->fresh()->net_kg);
        app(FloorLocationService::class)->place($partial->id, $this->location->id, $this->admin);
        try {
            $service->saveWhole($partial->id, $service::revision($partial->refresh()), $header, $this->admin, (string) Str::uuid(), $order->id);
            $this->fail('Cage sebagian yang sudah dikonfirmasi dimasukkan dua kali.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('quickSave', $error->errors());
        }
        $this->assertTrue($order->fresh()->isQuickLoadOpen());
        $service->finish($order->id, $this->admin);
        $this->get(route('outbound-orders.delivery-note', ['outboundOrder' => $order, 'preview' => 1]))
            ->assertOk()->assertSee($whole->cage_id)->assertSee($partial->cage_id);
        $this->assertSame(2, DB::table('stock_movements')->where('tipe', 'OUT')->count());
    }

    public function test_quick_truck_recovers_a_legacy_pending_partial_from_its_original_order_token(): void
    {
        $partial = $this->intake();
        app(FloorLocationService::class)->place($partial->id, $this->location->id, $this->admin);
        $service = app(QuickOutboundService::class);
        $token = (string) Str::uuid();
        $pick = $service->savePartial($partial->id, $service::revision($partial->refresh()), $this->quickShipment(),
            ['amount' => 4, 'gross_remaining' => 80], $this->admin, $token);
        // Point 11 stored its source in the creation audit and its single token on the order.
        $pick->update(['quick_load_token' => null, 'quick_load_hash' => null]);
        $pick->outboundOrder->update(['quick_load_state' => null]);
        $this->assertSame($pick->id, $service->pendingPartial($partial->id, $this->admin)->id);
        $this->assertNotNull($service->confirmPartial($pick->id, $token, $this->admin)->gateout_at);
        $this->assertSame('selesai', $pick->outboundOrder->fresh()->status);
        $this->assertNull($service->pendingPartial($partial->id, $this->admin));
        $this->assertSame(1, $partial->stockMovements()->where('tipe', 'OUT')->count());
    }

    public function test_quick_truck_rejects_conflicting_loads_without_changing_the_other_cage(): void
    {
        $first = $this->intake();
        $first->update(['status' => CageStatus::STORED, 'location_id' => $this->location->id, 'stack_position' => 1]);
        $service = app(QuickOutboundService::class);
        $header = $this->quickShipment();
        $order = $service->saveWhole($first->id, $service::revision($first->refresh()), $header, $this->admin, (string) Str::uuid());
        $otherAdmin = User::factory()->admin()->create();
        $second = $this->intake();
        $second->update(['status' => CageStatus::STORED, 'location_id' => $this->location->id, 'stack_position' => 1]);
        $otherCustomer = Customer::create(['kode' => 'OTHER', 'nama' => 'Customer lain']);
        $otherProduct = Product::create(['customer_id' => $otherCustomer->id, 'kode' => 'OTHER-SKU', 'deskripsi' => 'SKU lain', 'uom' => 'dus']);
        $foreign = app(InboundIntakeService::class)->store(null, array_replace($this->data($this->asset()), [
            'customer_id' => $otherCustomer->id, 'product_id' => $otherProduct->id,
        ]), $this->admin, (string) Str::uuid());
        foreach ([
            [$foreign, $order->id, $this->admin, $header],
            [$second, null, $this->admin, $header], // stale tab starting another truck
            [$second, $order->id, $otherAdmin, $header],
            [$second, $order->id, $this->admin, array_replace($header, ['tujuan' => 'Bogor'])],
        ] as [$cage, $id, $user, $shipment]) {
            try {
                $service->saveWhole($cage->id, $service::revision($cage->refresh()), $shipment, $user, (string) Str::uuid(), $id);
                $this->fail('Konflik muatan harus ditolak.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('quickSave', $error->errors());
            }
        }
        $this->assertNull($service->openOrder($otherAdmin));
        try {
            $order->update(['status' => 'selesai']);
            $this->fail('Order hanya boleh ditutup dari Outbound Cepat.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('data.status', $error->errors());
        }
        $service->finish($order->id, $this->admin);
        try {
            $service->saveWhole($second->id, $service::revision($second->refresh()), $header, $this->admin, (string) Str::uuid(), $order->id);
            $this->fail('Order tertutup tidak boleh menerima cage tambahan.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('quickSave', $error->errors());
        }
        $this->assertSame(CageStatus::STORED, $second->fresh()->status);
        $this->assertDatabaseCount('outbound_orders', 1);
        $this->assertDatabaseCount('picks', 1);
        $this->assertDatabaseCount('outbound_lines', 1);
        $this->assertSame(1, DB::table('stock_movements')->where('tipe', 'OUT')->count());
    }

    public function test_quick_outbound_requires_the_scanned_unit_to_still_be_valid(): void
    {
        $cage = $this->intake();
        $cage->update(['location_id' => $this->location->id, 'status' => CageStatus::STORED]);
        $page = Livewire::test(OutboundCepat::class)->call('scan', $cage->receipt_number);
        $this->product->update(['uom' => 'unit-lama']);
        $page->call('saveWhole', $page->get('wholeScan.token'), $this->quickShipment())
            ->assertSet('saveError', 'Data cage berubah sejak dipindai. Scan ulang sebelum menyimpan.')
            ->assertNotDispatched('quick-delivery-note-requested');
        $page->call('scan', $cage->receipt_number)->call('saveWhole', $page->get('wholeScan.token'), $this->quickShipment())
            ->assertSet('saveError', 'Periksa satuan SKU dan saldo cage sebelum menyimpan.')
            ->assertNotDispatched('quick-delivery-note-requested');
        $this->assertDatabaseCount('outbound_orders', 0);
    }

    public function test_quick_outbound_rejects_a_stale_scan_changed_stock_and_an_existing_reservation_without_printing(): void
    {
        $cage = $this->intake();
        $cage->update(['status' => CageStatus::STORED, 'location_id' => $this->location->id, 'stack_position' => 1]);
        $page = Livewire::test(OutboundCepat::class)->call('scan', $cage->barcode);
        $oldToken = $page->get('wholeScan.token');
        $page->call('scan', $cage->receipt_number)
            ->call('saveWhole', $oldToken, $this->quickShipment())
            ->assertSet('saveError', 'Hasil scan sudah berubah. Periksa cage sebelum menyimpan.')
            ->assertNotDispatched('quick-delivery-note-requested');

        $cage->update(['jumlah_dus_sisa' => 8]);
        $page->call('saveWhole', $page->get('wholeScan.token'), $this->quickShipment())
            ->assertSet('saveError', 'Data cage berubah sejak dipindai. Scan ulang sebelum menyimpan.')
            ->assertNotDispatched('quick-delivery-note-requested');
        $this->assertDatabaseCount('outbound_orders', 0);

        $page->call('scan', $cage->barcode);
        $regularOrder = app(OutboundDispatchService::class)->save(null, ['customer_id' => $this->customer->id,
            'lines' => [['product_id' => $this->product->id, 'qty_diminta' => 3, 'uom' => 'dus']]], $this->admin, (string) Str::uuid());
        $page->call('saveWhole', $page->get('wholeScan.token'), $this->quickShipment())
            ->assertSet('saveError', 'Cage sedang dipakai order lain. Periksa Daftar Transaksi sebelum melanjutkan.')
            ->assertNotDispatched('quick-delivery-note-requested');
        $this->assertSame($regularOrder->id, OutboundOrder::sole()->id);
        $this->assertNull($regularOrder->picks()->sole()->picked_at);
        $this->assertSame(8, $cage->fresh()->jumlah_dus_sisa);
        $this->assertSame(0, $cage->stockMovements()->where('tipe', 'OUT')->count());
    }

    #[TestWith(['dus', 32, 340, 8, 260, 80, 24])]
    #[TestWith(['kg', null, 107.5, 12.5, 95, 12.5, null])]
    #[TestWith(['ton', null, 1220, 250.25, 969.75, 250.25, null])]
    public function test_quick_partial_enqueues_the_remainder_at_weighing_and_confirms_loading_once(
        string $unit, ?int $cartons, float $initialGross, float $take, float $grossRemaining, float $kgOut, ?int $remainingCartons,
    ): void {
        $this->product->update(['uom' => $unit]);
        $cage = app(InboundIntakeService::class)->store(null, array_replace($this->data($this->asset()), [
            'jumlah_dus' => $cartons, 'gross_kg' => $initialGross,
        ]), $this->admin, (string) Str::uuid());
        app(FloorLocationService::class)->place($cage->id, $this->location->id, $this->admin);
        $initialDate = $cage->tgl_masuk->toDateString();
        $page = Livewire::test(OutboundCepat::class)->call('scan', $cage->receipt_number);
        $scan = $page->get('wholeScan');
        $page->call('weighPartial', $scan['token'], $this->quickShipment(), $take, $grossRemaining, '')
            ->assertSet('saveError', '')->assertSet('partialPick.loaded', false)
            ->assertSee($unit === 'dus' ? 'Dus sudah naik truk' : 'Barang sudah naik truk');

        $order = OutboundOrder::sole();
        $pick = $order->picks()->sole();
        $this->assertSame('proses', $order->status);
        $this->assertEquals($this->quickShipment(), $order->only(array_keys($this->quickShipment())));
        $this->assertDatabaseHas('outbound_lines', ['outbound_id' => $order->id, 'uom' => $unit === 'dus' ? 'dus' : 'kg', 'qty_diminta' => $take]);
        $this->assertNotNull($pick->admin_weighed_at);
        $this->assertNull($pick->gateout_at);
        $this->assertSame(CageStatus::PARTIAL, $cage->refresh()->status);
        $this->assertSame($remainingCartons, $cage->jumlah_dus_sisa);
        $this->assertEquals($grossRemaining, $cage->gross_kg);
        $this->assertEquals($grossRemaining - 20, $cage->net_kg);
        $this->assertSame($initialDate, $cage->tgl_masuk->toDateString());
        $this->assertNull($cage->location_id);
        $driver = $this->room();
        $returns = app(PdaPutawayService::class)->tasks($driver, (string) Str::uuid());
        $this->assertCount(1, $returns);
        $this->assertTrue($returns[0]['returning']);
        $this->assertSame($cage->receipt_number, $returns[0]['receipt_number']);
        $this->assertDatabaseHas('stock_movements', [
            'tipe' => 'OUT', 'cage_id' => $cage->id, 'ref_id' => $pick->id, 'dus' => $cartons === null ? null : $take, 'net_kg' => $kgOut,
        ]);

        // Replay the weighing request even if its first response never reached the client.
        $replayed = app(QuickOutboundService::class)->savePartial($cage->id, $scan['revision'], $this->quickShipment(),
            ['amount' => $take, 'gross_remaining' => $grossRemaining, 'reason' => ''], $this->admin, $scan['token']);
        $this->assertSame($pick->id, $replayed->id);
        $page->call('scan', 'KODE-LAIN')->assertSet('partialPick.token', $scan['token'])
            ->assertSet('scannedCage.id', $cage->id);
        app(FloorLocationService::class)->place($cage->id, $this->location->id, $driver);
        $resumed = Livewire::test(OutboundCepat::class)
            ->assertSet('partialPick.token', $scan['token'])->assertSet('partialPick.loaded', false)
            ->assertSet('loadedOrder.cages', [])->assertSeeHtml('data-quick-load-partial')
            ->call('finishOrder')->assertNotDispatched('quick-delivery-note-requested');
        $resumed->call('loadPartial', $scan['token'])->assertSet('saveError', '')->assertSet('partialPick.loaded', true)
            ->assertNotDispatched('quick-delivery-note-requested')->assertSet('loadedOrder.cages.0.code', $cage->cage_id);
        $page->call('loadPartial', $scan['token'])->assertSet('saveError', '')->assertSet('partialPick.loaded', true);
        $this->assertSame('proses', $order->fresh()->status);
        $resumed->call('finishOrder')->assertDispatched('quick-delivery-note-requested');
        $this->assertSame('selesai', $order->fresh()->status);
        $this->assertNotNull($pick->fresh()->gateout_at);
        $this->assertEquals($grossRemaining - 20, $cage->fresh()->net_kg);
        $this->assertSame($this->location->id, $cage->fresh()->location_id);
        $this->assertDatabaseCount('outbound_orders', 1);
        $this->assertDatabaseCount('picks', 1);
        $this->assertSame(1, $cage->stockMovements()->where('tipe', 'OUT')->count());
        $this->assertSame(1, DB::table('activity_logs')->where('aksi', 'outbound.muat_admin')->where('record_id', $pick->id)->count());
    }

    public function test_quick_partial_first_can_be_followed_by_another_whole_cage_on_the_same_truck(): void
    {
        $partial = $this->intake();
        app(FloorLocationService::class)->place($partial->id, $this->location->id, $this->admin);
        $page = Livewire::test(OutboundCepat::class)->call('scan', $partial->barcode);
        $token = $page->get('wholeScan.token');
        $page->call('weighPartial', $token, $this->quickShipment(), 2, 100)
            ->assertSet('partialPick.loaded', false)->call('addCage')->assertSet('addingCage', false)
            ->call('loadPartial', $token)->assertSet('loadedOrder.cages.0.quantity', '2 dus')
            ->assertNotDispatched('quick-delivery-note-requested');

        $orderNo = $page->get('loadedOrder.no');
        $whole = $this->intake();
        app(FloorLocationService::class)->place($whole->id, $this->location->id, $this->admin);
        $page->call('addCage')->assertSet('partialPick', null)->call('scan', $whole->barcode);
        $page->call('saveWhole', $page->get('wholeScan.token'), $this->quickShipment())
            ->assertSet('loadedOrder.no', $orderNo)->assertSet('loadedOrder.cages.1.quantity', '10 dus')
            ->assertNotDispatched('quick-delivery-note-requested')
            ->call('finishOrder')->assertDispatched('quick-delivery-note-requested');
        $this->assertSame(2, OutboundOrder::sole()->picks()->whereNotNull('gateout_at')->count());
        $this->assertSame(8, $partial->fresh()->jumlah_dus_sisa);
        $this->assertSame(2, DB::table('stock_movements')->where('tipe', 'OUT')->count());
    }

    public function test_quick_partial_rejects_invalid_cartons_or_gross_before_saving_a_variance(): void
    {
        $cage = $this->intake();
        app(FloorLocationService::class)->place($cage->id, $this->location->id, $this->admin);
        $page = Livewire::test(OutboundCepat::class)->call('scan', $cage->receipt_number);
        $token = $page->get('wholeScan.token');
        foreach ([[2.5, 95], [10, 50], [2, 20], [2, 120], [2, 65]] as [$take, $gross]) {
            $page->call('weighPartial', $token, $this->quickShipment(), $take, $gross, '')
                ->assertSet('partialPick', null)->assertSet('saveError', fn ($error) => filled($error));
            $this->assertDatabaseCount('outbound_orders', 0);
            $this->assertDatabaseCount('picks', 0);
            $this->assertSame(0, $cage->stockMovements()->where('tipe', 'OUT')->count());
            $this->assertNull($cage->fresh()->return_pending_at);
        }
        $page->call('weighPartial', $token, $this->quickShipment(), 2, 65, 'Dus yang keluar lebih berat')
            ->assertSet('saveError', '')->assertSet('partialPick.loaded', false);
        $this->assertDatabaseHas('picks', ['cage_id' => $cage->id, 'weight_variance_reason' => 'Dus yang keluar lebih berat']);
        $this->assertSame('45.00', $cage->fresh()->net_kg);
    }

    public function test_quick_partial_weight_mismatch_and_unrelated_scan_tokens_preserve_stock(): void
    {
        $this->product->update(['uom' => 'kg']);
        $cage = app(InboundIntakeService::class)->store(null, array_replace($this->data($this->asset()), ['jumlah_dus' => null]),
            $this->admin, (string) Str::uuid());
        app(FloorLocationService::class)->place($cage->id, $this->location->id, $this->admin);
        $page = Livewire::test(OutboundCepat::class)->call('scan', $cage->barcode);
        $scan = $page->get('wholeScan');
        $page->call('weighPartial', $scan['token'], $this->quickShipment(), 15, 100, '')
            ->assertSet('saveError', fn ($error) => filled($error))->assertSet('partialPick', null);
        $page->call('weighPartial', (string) Str::uuid(), $this->quickShipment(), 20, 100, '')
            ->assertSet('saveError', fn ($error) => filled($error))->assertSet('partialPick', null);
        $this->assertDatabaseCount('outbound_orders', 0);
        $this->assertSame('100.00', $cage->fresh()->net_kg);
        $this->assertNull($cage->fresh()->return_pending_at);
    }

    #[TestWith(['kg', 0])]
    #[TestWith(['ton', 2])]
    #[TestWith(['kg', 10])]
    public function test_quick_partial_weight_skus_preserve_cartons_using_the_physical_count(string $unit, int $takenCartons): void
    {
        $this->product->update(['uom' => $unit]);
        $cage = $this->intake();
        app(FloorLocationService::class)->place($cage->id, $this->location->id, $this->admin);
        $page = Livewire::test(OutboundCepat::class)->call('scan', $cage->receipt_number);
        $token = $page->get('wholeScan.token');
        $page->call('weighPartial', $token, $this->quickShipment(), 5.5, 114.5, '', $takenCartons)
            ->assertSet('saveError', '')->assertSee('Barang sudah naik truk');
        $this->assertSame($takenCartons === 10 ? null : 10 - $takenCartons, $cage->fresh()->jumlah_dus_sisa);
        $this->assertSame('94.50', $cage->fresh()->net_kg);
        $this->assertDatabaseHas('stock_movements', ['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => $takenCartons, 'net_kg' => 5.5]);
        $page->call('loadPartial', $token)->assertSet('partialPick.loaded', true)
            ->assertNotDispatched('quick-delivery-note-requested')->call('finishOrder')->assertDispatched('quick-delivery-note-requested');
        $this->assertSame('selesai', OutboundOrder::sole()->status);
    }

    public function test_prepared_putaway_accepts_receipt_and_retry_has_one_receipt(): void
    {
        $cage = $this->intake();
        $this->actingAs($driver = $this->room());
        $device = (string) Str::uuid();
        $claim = app(PdaPutawayService::class)->claim($cage, $driver, $device);
        $this->assertContains($cage->receipt_number, $claim['scan_codes']);
        $event = ['event_id' => (string) Str::uuid(), 'cage_id' => $cage->id, 'device_id' => $device, 'claim_token' => $claim['claim_token'],
            'location_id' => $claim['location_id'], 'location_code' => $claim['location'], 'barcode' => $cage->receipt_number, 'occurred_at' => now()->toISOString()];
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk();
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk();
        $this->assertDatabaseCount('putaway_events', 1);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_zoned_room_and_full_loading_accept_receipt_while_partial_loading_still_requires_order(): void
    {
        $cage = $this->intake();
        app(FloorLocationService::class)->place($cage->id, $this->location->id, $this->admin);
        $order = app(OutboundDispatchService::class)->save(null, ['customer_id' => $this->customer->id, 'tujuan' => 'Karawang',
            'no_kendaraan' => 'B-REC', 'lines' => [['product_id' => $this->product->id, 'qty_diminta' => 10, 'uom' => 'dus']]], $this->admin, (string) Str::uuid());
        $order->update(['zoned_workflow' => true]);
        $pick = $order->picks()->sole();
        $service = app(ZonedForkliftService::class);
        foreach (['room', 'dock'] as $zone) {
            $driver = User::factory()->create(['role' => 'forklift_driver', 'forklift_zone' => $zone]);
            $this->actingAs($driver);
            $device = (string) Str::uuid();
            $claim = $service->claim($pick->fresh(), $driver, $device);
            $event = ['event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $claim['claim_token'],
                'operation' => $claim['finalization'], 'barcode' => $cage->receipt_number, 'quantity' => 10, 'unit' => 'dus',
                'gross_remaining' => null, 'occurred_at' => now()->toISOString()];
            $service->synchronize($pick, $driver, $event);
        }
        $this->assertSame(CageStatus::OUT, $cage->fresh()->status);
        $this->assertNotNull($pick->fresh()->gateout_at);
        $this->assertDatabaseCount('forklift_events', 2);
    }

    public function test_admin_partial_weigh_accepts_receipt_without_replacing_it(): void
    {
        $cage = $this->intake();
        app(FloorLocationService::class)->place($cage->id, $this->location->id, $this->admin);
        $order = app(OutboundDispatchService::class)->save(null, ['customer_id' => $this->customer->id, 'tujuan' => 'Karawang',
            'no_kendaraan' => 'B-REC', 'lines' => [['product_id' => $this->product->id, 'qty_diminta' => 2, 'uom' => 'dus']]], $this->admin, (string) Str::uuid());
        $pick = $order->picks()->sole();
        app(AdminDockService::class)->weigh($pick, 2, 100, $cage->receipt_number, null, $this->admin);
        $this->assertSame($cage->receipt_number, $cage->fresh()->receipt_number);
        Livewire::test(OutboundCepat::class)->call('scan', $cage->barcode)->assertSet('partialPick', null);
        $order->update(['zoned_workflow' => true]);
        $task = app(ZonedForkliftService::class)->task($pick->fresh(), $this->room(), (string) Str::uuid());
        $this->assertSame([$order->no], $task['scan_codes']);
    }

    public function test_receipt_namespace_cannot_be_registered_as_a_new_asset(): void
    {
        Livewire::test(CreateCageAsset::class)->fillForm(['owner_customer_id' => $this->customer->id, 'pallet_type_id' => $this->pallet->id,
            'kode' => 'R00000001', 'kondisi' => 'baik'])->call('create')->assertHasFormErrors(['kode']);
    }

    public function test_backfill_preserves_pending_offline_claim_and_accepts_its_old_asset_barcode_event(): void
    {
        $cage = $this->intake();
        $this->actingAs($driver = $this->room());
        $device = (string) Str::uuid();
        $claim = app(PdaPutawayService::class)->claim($cage, $driver, $device);
        $before = $cage->fresh()->getRawOriginal();
        unset($before['receipt_number']);
        $migration = require database_path('migrations/2026_11_12_104619_add_stock_receipt_numbers.php');
        $migration->down();
        DB::table('cage_assets')->insert(['kode' => 'R00000001', 'barcode' => 'LEGACY-R', 'pallet_type_id' => $this->pallet->id, 'kondisi' => 'baik']);
        $migration->up();
        $fresh = $cage->fresh();
        $after = $fresh->getRawOriginal();
        unset($after['receipt_number']);
        $this->assertSame($before, $after);
        $this->assertSame('R00000002', $fresh->receipt_number);
        $event = ['event_id' => (string) Str::uuid(), 'cage_id' => $cage->id, 'device_id' => $device, 'claim_token' => $claim['claim_token'],
            'location_id' => $claim['location_id'], 'location_code' => $claim['location'], 'barcode' => $cage->barcode, 'occurred_at' => now()->toISOString()];
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk();
    }
}

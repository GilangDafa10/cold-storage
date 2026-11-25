<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Filament\Pages\RoomMap;
use App\Filament\Resources\CageResource;
use App\Filament\Resources\CageResource\Pages\ListCages;
use App\Filament\Resources\CageResource\Pages\ViewCage;
use App\Filament\Resources\InboundOrderResource;
use App\Filament\Resources\InboundOrderResource\Pages\EditInboundOrder;
use App\Filament\Resources\InboundOrderResource\RelationManagers\CagesRelationManager;
use App\Livewire\RecordDrawer;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\OperationalDataQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review #1 T-2 (2026-08-31): "Belum ada halaman Cage — /admin/cages →
 * 404" adalah akar dari sebagian besar keterputusan alur yang ditemukan
 * review. CageResource ini list+detail read-only (identitas, riwayat
 * movement, tombol cetak label) — tidak menyentuh alur create/update
 * cage sama sekali (itu tetap murni Penimbangan/Scan Putaway/Pick/Gate-Out).
 */
class CageResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_keeps_matching_lot_and_code_with_the_compact_column_layout(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $match = $this->makeCage(['lot_no' => 'LOT-SEARCH-UNIQUE', 'nomor_code' => 'CODE-SEARCH-UNIQUE']);
        $other = $this->makeCage(['lot_no' => 'LOT-OTHER', 'nomor_code' => 'CODE-OTHER']);

        $page = Livewire::test(ListCages::class);
        foreach ([$match->lot_no, $match->nomor_code, $match->cageAsset->kode] as $search) {
            $this->assertNotEmpty($search);
            $page->searchTable($search)
                ->assertCanSeeTableRecords([$match])
                ->assertCanNotSeeTableRecords([$other]);
        }

        $page->searchTable('')->assertCanSeeTableRecords([$match, $other]);
    }

    public function test_row_drawer_keeps_rich_cage_details_and_full_detail_link(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $cage = $this->makeCage();
        $page = Livewire::test(ListCages::class)->mountTableAction('view', $cage)
            ->assertTableActionMounted('view')->assertSee('Identitas &amp; produk', false);
        $this->assertTrue($page->instance()->getMountedTableAction()->isModalSlideOver());
    }

    public function test_related_cage_opens_drawer_with_scoped_record(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $cage = $this->makeCage();
        Livewire::test(CagesRelationManager::class, [
            'ownerRecord' => $cage->inboundOrder,
            'pageClass' => EditInboundOrder::class,
        ])->mountTableAction('recordDetails', $cage)->assertTableActionMounted('recordDetails');
    }

    public function test_attention_filters_match_dashboard_categories_and_exclude_outbound_stock(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $expired = $this->makeCage(['expiry_date' => today()->subDay()]);
        $hold = $this->makeCage(['stock_status' => 'Hold']);
        $damaged = $this->makeCage(['stock_status' => 'Damaged']);
        $today = $this->makeCage(['expiry_date' => today()]);
        $soon = $this->makeCage(['expiry_date' => today()->addDays(7)]);
        $excluded = collect([
            $this->makeCage(['expiry_date' => today()->addDays(8)]),
            $this->makeCage(['expiry_date' => today()->subDay(), 'jumlah_dus_sisa' => 0]),
            $this->makeCage(['expiry_date' => today()->subDay(), 'status' => CageStatus::PENDING]),
            $this->makeCage(['stock_status' => 'Hold', 'expiry_date' => today()->addDay(), 'status' => CageStatus::OUT]),
        ]);
        $all = collect([$expired, $hold, $damaged, $today, $soon])->merge($excluded);

        foreach (['expired' => [$expired], 'hold' => [$hold, $damaged], 'near' => [$today, $soon]] as $category => $records) {
            Livewire::withQueryParams(['activeTab' => 'all', 'tableFilters' => ['attention' => ['value' => $category]]])
                ->test(ListCages::class)
                ->assertCanSeeTableRecords($records)
                ->assertCanNotSeeTableRecords($all->reject(fn ($cage) => in_array($cage->id, array_column($records, 'id'))));
        }
    }

    protected function makeCage(array $overrides = []): Cage
    {
        $customer = $overrides['customer'] ?? Customer::firstOrCreate(['nama' => 'PT Uji'], ['kode' => 'C'.rand(1000, 9999)]);
        $product = $overrides['product'] ?? Product::firstOrCreate(['customer_id' => $customer->id, 'kode' => 'SKU1'], ['deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.(PalletType::count() + 1), 'tare_kg' => 20]);
        $order = $overrides['inboundOrder'] ?? InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        unset($overrides['customer'], $overrides['product'], $overrides['inboundOrder']);

        $cageAsset = CageAsset::create(['kode' => 'CG-'.rand(100000, 999999), 'barcode' => 'CG-'.rand(100000, 999999), 'pallet_type_id' => $pallet->id]);

        $defaults = [
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 220,
            'tare_kg' => 20,
            'net_kg' => 200,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->toDateString(),
        ];

        return Cage::create(array_merge($defaults, $overrides));
    }

    public function test_back_office_user_can_list_and_view_cage(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $cage = $this->makeCage();

        Livewire::test(ListCages::class)->assertCanSeeTableRecords([$cage]);

        $this->get(CageResource::getUrl('view', ['record' => $cage]))->assertRedirect(CageResource::getUrl('index', [
            'activeTab' => 'all', 'tableAction' => 'view', 'tableActionRecord' => $cage->id,
        ]));
    }

    public function test_cage_detail_does_not_infer_transit_from_a_missing_location(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->admin()->create());
        foreach (['STORED' => 'Lokasi belum tersedia', 'PENDING' => '— (menunggu peletakan)'] as $status => $expectedLocation) {
            $cage = $this->makeCage(['status' => CageStatus::from($status)]);
            $this->get(CageResource::getUrl('view', ['record' => $cage, 'fullPage' => 1]))
                ->assertOk()->assertSee($cage->cage_id.' · '.$cage->status->label())->assertSee($expectedLocation)
                ->assertDontSee('Area transit')->assertDontSee('Menunggu timbang Admin');
        }
    }

    public function test_full_page_picked_cage_explains_released_capacity_and_historical_location(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->supervisor()->create());
        $location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 3]);
        $cage = $this->makeCage(['status' => CageStatus::PICKED, 'location_id' => $location->id, 'stack_position' => 1]);
        $this->get(CageResource::getUrl('view', ['record' => $cage, 'fullPage' => 1]))
            ->assertOk()->assertSee('wms-warehouse-cage-detail', false)
            ->assertSee('Posisi penyimpanan sudah dibebaskan')->assertSee('riwayat')
            ->assertDontSee('Cage masih menempati lokasi');
        $this->assertSame(0, $cage->location->occupyingCages()->count());
    }

    public function test_warehouse_list_separates_active_stock_and_history_without_merging_reused_asset_cycles(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $stored = $this->makeCage(['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null]);
        $partial = $this->makeCage(['status' => CageStatus::PARTIAL]);
        $picked = $this->makeCage(['status' => CageStatus::PICKED]);
        $pending = $this->makeCage(['status' => CageStatus::PENDING]);
        $old = $this->makeCage(['cage_asset_id' => $stored->cage_asset_id, 'status' => CageStatus::OUT, 'jumlah_dus_sisa' => 0, 'net_kg' => 0]);

        $page = Livewire::test(ListCages::class)->assertSet('activeTab', 'active')
            ->assertSee('Detail Cage')->assertSee('Stok Aktif')->assertSee('Semua Riwayat')->assertSee('Peta Kamar')->assertSee('Pindah Lokasi')
            ->assertCanSeeTableRecords([$stored, $partial, $picked])->assertCanNotSeeTableRecords([$pending, $old]);
        $this->assertSame(3, $page->instance()->getTabs()['active']->getBadge());
        $page->set('activeTab', 'all')->assertCanSeeTableRecords([$stored, $partial, $picked, $pending, $old])
            ->mountTableAction('view', $old)->assertTableActionMounted('view')->assertSee($old->inboundOrder->no);
        $this->assertSame(5, Cage::count());
        $this->assertSame(4, CageAsset::has('cages')->count());
        $this->assertNull($stored->fresh()->jumlah_dus_sisa);
    }

    public function test_warehouse_columns_show_lot_condition_and_pending_reservations_in_the_correct_units(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $cartons = $this->makeCage(['lot_no' => 'LOT-DUS']);
        $loose = $this->makeCage(['lot_no' => 'LOT-KG', 'stock_status' => 'Hold', 'jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null, 'net_kg' => 30]);
        $order = OutboundOrder::create(['customer_id' => $cartons->customer_id, 'tanggal' => today(), 'status' => 'proses']);
        $line = $order->lines()->create(['product_id' => $cartons->product_id, 'qty_diminta' => 50, 'uom' => 'kg']);
        $order->picks()->create(['outbound_line_id' => $line->id, 'cage_id' => $cartons->id, 'dus_rencana' => 3]);
        $order->picks()->create(['outbound_line_id' => $line->id, 'cage_id' => $cartons->id, 'dus_rencana' => 2, 'picked_at' => now()]);
        $order->picks()->create(['outbound_line_id' => $line->id, 'cage_id' => $loose->id, 'dus_rencana' => null, 'net_kg_rencana' => 5.5]);

        $page = Livewire::test(ListCages::class)->assertCanSeeTableRecords([$cartons, $loose])
            ->assertSee('LOT-DUS')->assertSee('LOT-KG')->assertSee('Hold')
            ->assertSee('3 dus')->assertSee('7 dus')->assertSee('5.50 kg')->assertSee('24.50 kg');
        foreach (['lot_no', 'stock_status', 'reserved_qty', 'free_qty'] as $column) {
            $page->assertCanRenderTableColumn($column);
        }
        $expected = OperationalDataQuery::stock()->get()->keyBy('cage_id');
        foreach ($page->instance()->getTableRecords() as $record) {
            foreach (['reserved_qty', 'free_qty'] as $name) {
                $column = $page->instance()->getTable()->getColumn($name)->record($record);
                $this->assertEquals($expected[$record->id]->$name, $column->getState());
            }
        }
    }

    public function test_warehouse_menu_opens_map_with_reordered_tabs_and_preserves_role_access(): void
    {
        foreach (['admin', 'supervisor'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create());
            $this->assertSame(RoomMap::getUrl(), RoomMap::getNavigationUrl());
            $this->get(RoomMap::getUrl())->assertOk()->assertSeeInOrder(['Peta Kamar', 'Pindah Lokasi', 'Detail Cage']);
            $this->get(CageResource::getUrl('index'))->assertOk()->assertSee('data-testid="warehouse-tabs"', false);
        }
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->assertSame(RoomMap::getUrl(), RoomMap::getNavigationUrl());
        $this->get(CageResource::getUrl('index'))->assertForbidden();
    }

    public function test_forklift_driver_is_blocked(): void
    {
        $driver = User::factory()->forkliftDriver()->create();
        $cage = $this->makeCage();

        $this->actingAs($driver)->get(CageResource::getUrl('index'))->assertForbidden();
        $this->actingAs($driver)->get(CageResource::getUrl('view', ['record' => $cage]))->assertForbidden();
    }

    /**
     * Review 2 Y13 (2026-09-07): halaman "Cetak Label Cage" tersendiri
     * dihapus -- fungsinya (cari cage, filter customer/inbound/status,
     * tombol Cetak Label) SUDAH 100% ada di sini (Daftar Cage) sejak
     * awal, cuma dobel. Dua test ini dipindah dari
     * CetakLabelCageTest (dihapus) supaya cakupannya tidak hilang.
     */
    public function test_cetak_label_opens_preview_before_printing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $cage = $this->makeCage();

        $page = Livewire::test(ListCages::class)->mountTableAction('cetakLabel', $cage)
            ->assertTableActionMounted('cetakLabel')
            ->assertSee('Pratinjau Label Cage')
            ->assertSeeHtml('srcdoc=')
            ->assertSee(route('inbound-cages.label', $cage), false)
            ->assertSee('Unduh PDF')->assertSee('Cetak');
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$page->html());
        $frame = $document->getElementsByTagName('iframe')->item(0);
        $this->assertNotNull($frame);
        $labelHtml = $frame->getAttribute('srcdoc');
        $this->assertStringNotContainsString('<button', $labelHtml);
        $this->assertStringContainsString('name="preview-width"', $labelHtml);
        $this->assertSame($cage->cageAsset->inboundLabelCopies(), substr_count($labelHtml, 'data-label-copy='));
        $this->get(route('inbound-cages.label', $cage))->assertOk()->assertSee('onclick="window.print()"', false);
        $this->assertNull($page->instance()->getMountedTableAction()->getUrl());
        $this->assertTrue($page->instance()->getMountedTableAction()->isModalSlideOver());
        $this->assertSame(10, $cage->fresh()->jumlah_dus_sisa);
    }

    public function test_shared_cage_drawer_keeps_label_access_limited_to_back_office(): void
    {
        $cage = $this->makeCage();
        foreach (['admin' => 2, 'supervisor' => 2, 'forkliftDriver' => 0] as $factoryState => $expectedActions) {
            $this->actingAs(User::factory()->{$factoryState}()->create());
            $page = Livewire::test(RecordDrawer::class)
                ->call('open', 'cage', $cage->id)->assertActionMounted('details');
            $action = $page->instance()->getMountedAction();
            $this->assertCount($expectedActions, array_filter($action->getExtraModalFooterActions(), fn ($footer) => $footer->isVisible()));
            $this->assertNull($action->getModalCancelAction());
        }
    }

    public function test_customer_filter_narrows_results(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $customerA = Customer::create(['kode' => 'CA', 'nama' => 'Customer A']);
        $customerB = Customer::create(['kode' => 'CB', 'nama' => 'Customer B']);

        $cageA = $this->makeCage(['customer' => $customerA]);
        $cageB = $this->makeCage(['customer' => $customerB]);

        Livewire::test(ListCages::class)
            ->filterTable('customer_id', $customerA->id)
            ->assertCanSeeTableRecords([$cageA])
            ->assertCanNotSeeTableRecords([$cageB]);
    }

    public function test_no_create_or_edit_pages_are_registered(): void
    {
        $this->assertArrayNotHasKey('create', CageResource::getPages());
        $this->assertArrayNotHasKey('edit', CageResource::getPages());
    }

    /**
     * Review 2 Y8 (2026-09-07): No. Inbound Order di Detail Cage dulu
     * teks biasa -- penelusuran buntu di situ.
     */
    public function test_cage_drawer_opens_its_inbound_in_another_drawer(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $cage = $this->makeCage();
        Livewire::test(ListCages::class)->mountTableAction('view', $cage)
            ->assertSee('open-record-drawer', false)
            ->assertDontSee(InboundOrderResource::getUrl('edit', ['record' => $cage->inbound_id]), false)
            ->assertSee('Riwayat pergerakan');
    }

    public function test_drawer_shows_all_movements_without_nested_table_or_pagination(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $cage = $this->makeCage();
        $other = $this->makeCage();
        foreach (range(1, 14) as $day) {
            StockMovement::create([
                'cage_id' => $cage->id, 'tipe' => $day % 2 ? 'IN' : 'OUT', 'dus' => $day,
                'net_kg' => $day * 10, 'tanggal' => today()->subDays($day),
                'ref_type' => InboundOrder::class, 'ref_id' => $cage->inbound_id,
            ]);
        }
        $otherMovement = StockMovement::create([
            'cage_id' => $other->id, 'tipe' => 'IN', 'dus' => 99, 'net_kg' => 999,
            'tanggal' => today(),
        ]);
        $page = Livewire::test(ListCages::class)->mountTableAction('view', $cage)
            ->assertSeeHtml('data-testid="cage-movement-timeline"')
            ->assertDontSeeHtml('data-movement-id="'.$otherMovement->id.'"');
        $components = $page->instance()->getMountedTableAction()->getInfolist()->getComponents();
        foreach ($components as $section) {
            $this->assertFalse($section->isCollapsible());
            $this->assertFalse($section->isCollapsed());
            $this->assertNull($section->getDescription());
            $this->assertCount(1, $section->getHeaderActions());
        }
        $this->assertNull($page->instance()->getMountedTableAction()->getModalCancelAction());
        $movements = $cage->stockMovements()->orderByDesc('tanggal')->get();
        foreach ($movements as $movement) {
            $page->assertSeeHtml('data-movement-id="'.$movement->id.'"');
        }
        Livewire::test(ViewCage::class, ['record' => $cage->getRouteKey()])
            ->assertSeeHtml('data-testid="cage-movement-timeline"');
    }

    /**
     * Review #1 T-2: link dari Inbound Order edit page ke daftar cage-nya
     * -- sebelumnya form Inbound Order tidak menampilkan cage sama sekali.
     */
    public function test_cages_relation_manager_shows_on_inbound_order(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $order = InboundOrder::create(['customer_id' => Customer::create(['kode' => 'C1', 'nama' => 'PT Uji'])->id, 'tanggal' => now()]);
        $cage = $this->makeCage(['inboundOrder' => $order]);

        Livewire::test(CagesRelationManager::class, [
            'ownerRecord' => $order,
            'pageClass' => EditInboundOrder::class,
        ])->assertCanSeeTableRecords([$cage]);
    }

    public function test_admin_can_add_cage_from_inbound_order_workspace(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $customer = Customer::create(['kode' => 'C2', 'nama' => 'PT Workspace']);
        $product = Product::create([
            'customer_id' => $customer->id,
            'kode' => 'SKU-W',
            'deskripsi' => 'Produk Workspace',
            'uom' => 'dus',
        ]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'draft']);
        $pallet = PalletType::create(['nama' => 'Palet Workspace', 'letter_prefix' => 'W', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'W-0001', 'barcode' => 'W-0001', 'pallet_type_id' => $pallet->id]);

        $location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 2, 'status' => 'normal']);
        Livewire::withQueryParams(['order' => $order->id])->test(InboundWork::class)->fillForm([
            'customer_id' => $customer->id, 'planned_location_id' => $location->id,
            'product_id' => $product->id,
            'pricing_type_id' => null,
            'jumlah_dus' => 12,
            'cage_asset_kode' => $asset->kode,
            'tare_kg' => 20,
            'gross_kg' => 220,
            'lot_no' => 'LOT-W',
            'expiry_date' => null,
            'stock_status' => 'Normal',
        ])->call('save')->assertHasNoFormErrors();

        $cage = Cage::whereBelongsTo($order, 'inboundOrder')->firstOrFail();
        $this->assertSame($asset->id, $cage->cage_asset_id);
        $this->assertSame('200.00', (string) $cage->net_kg);
        $this->assertSame('proses', $order->fresh()->status);
        $this->assertDatabaseHas('stock_movements', ['cage_id' => $cage->id, 'tipe' => 'IN']);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'inbound.buat_cage', 'record_id' => $cage->id]);
    }

    public function test_status_summary_follows_filters_search_and_all_table_pages(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $first = $this->makeCage();
        for ($i = 1; $i < 13; $i++) {
            $this->makeCage([
                'customer' => $first->customer,
                'product' => $first->product,
                'status' => $i < 11 ? CageStatus::STORED : CageStatus::OUT,
            ]);
        }

        $page = Livewire::test(ListCages::class)->set('tableRecordsPerPage', 10);
        $this->assertSame(13, $page->instance()->statusSummary['total']);
        $this->assertSame(11, $page->instance()->statusSummary['stored']);
        $this->assertSame(2, $page->instance()->statusSummary['out']);

        $page->filterTable('status', CageStatus::OUT->value);
        $this->assertSame(2, $page->instance()->statusSummary['total']);
        $this->assertSame(0, $page->instance()->statusSummary['stored']);

        $page->resetTableFilters()->searchTable($first->cage_id);
        $this->assertSame(1, $page->instance()->statusSummary['total']);
        $page->searchTable('TIDAK-ADA-CAGE');
        $this->assertSame(0, $page->instance()->statusSummary['total']);
    }

    public function test_compact_cards_filter_records_reset_pagination_and_keep_peer_counts_available(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $stored = collect(range(1, 11))->map(fn () => $this->makeCage());
        $pending = $this->makeCage(['status' => CageStatus::PENDING]);
        $out = $this->makeCage(['status' => CageStatus::OUT]);

        $page = Livewire::test(ListCages::class)
            ->set('tableRecordsPerPage', 10)
            ->set('paginators.page', 2)
            ->set('activeTab', CageStatus::PENDING->value)
            ->assertSet('paginators.page', 1)
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords($stored->push($out));
        $this->assertSame(13, $page->instance()->statusSummary['total']);
        $this->assertSame(11, $page->instance()->statusSummary['stored']);
        $this->assertSame(1, $page->instance()->statusSummary['pending']);
        $this->assertSame(1, $page->instance()->statusSummary['out']);

        $page->set('activeTab', 'OUT')->assertCanSeeTableRecords([$out])->assertCanNotSeeTableRecords([$pending]);
        $page->searchTable($pending->cage_id)->assertCanNotSeeTableRecords([$out]);
        $this->assertSame(1, $page->instance()->statusSummary['total']);
        $this->assertSame(1, $page->instance()->statusSummary['pending']);
        $page->set('activeTab', 'PENDING')->assertCanSeeTableRecords([$pending]);
        $page->searchTable('')->set('activeTab', 'all');
        $this->assertSame(13, $page->instance()->statusSummary['total']);

        Livewire::withQueryParams(['activeTab' => 'OUT'])->test(ListCages::class)
            ->assertSet('activeTab', 'OUT')
            ->assertCanSeeTableRecords([$out])->assertCanNotSeeTableRecords([$pending]);
    }

    public function test_visible_cage_filters_combine_and_reset_search_status_and_pagination(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $a = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1]);
        $b = Location::create(['kode' => '1-01-02', 'chamber' => '1', 'baris' => '01', 'kolom' => 2]);
        $match = $this->makeCage(['location_id' => $a->id, 'stack_position' => 2, 'tgl_masuk' => '2026-10-20']);
        $otherLocation = $this->makeCage(['location_id' => $b->id, 'stack_position' => 2, 'tgl_masuk' => '2026-10-20']);
        $otherLevel = $this->makeCage(['location_id' => $a->id, 'stack_position' => 1, 'tgl_masuk' => '2026-10-20']);
        $otherDate = $this->makeCage(['location_id' => $a->id, 'stack_position' => 2, 'tgl_masuk' => '2026-10-19']);
        $page = Livewire::test(ListCages::class)->set('activeTab', 'STORED')
            ->filterTable('location_id', $a->id)->filterTable('stack_position', 2)
            ->filterTable('tgl_masuk', ['value' => '2026-10-20'])
            ->searchTable($match->cage_id)->assertCanSeeTableRecords([$match])
            ->assertCanNotSeeTableRecords([$otherLocation, $otherLevel, $otherDate]);
        $this->assertSame(1, $page->instance()->statusSummary['total']);
        $page->call('resetCageFilters')->assertSet('activeTab', 'all')->assertSet('tableSearch', '')
            ->assertCanSeeTableRecords([$match, $otherLocation, $otherLevel, $otherDate]);
        $this->assertSame(4, $page->instance()->statusSummary['total']);
    }

    public function test_invalid_cage_filter_date_does_not_break_the_query(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $cage = $this->makeCage();
        Livewire::test(ListCages::class)->filterTable('tgl_masuk', ['value' => '2026-99-99'])
            ->assertCanSeeTableRecords([$cage]);
    }
}

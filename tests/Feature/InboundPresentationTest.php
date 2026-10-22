<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\CageResource;
use App\Filament\Resources\InboundOrderResource;
use App\Filament\Resources\InboundOrderResource\Pages\CreateInboundOrder;
use App\Filament\Resources\InboundOrderResource\Pages\EditInboundOrder;
use App\Filament\Resources\InboundOrderResource\Pages\ListInboundOrders;
use App\Filament\Resources\InboundOrderResource\RelationManagers\CagesRelationManager;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\UserRole;
use Filament\Infolists\Components\ViewEntry;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InboundPresentationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
    }

    public function test_home_shortcut_renders_the_existing_inbound_popup_with_the_list(): void
    {
        $this->get(Dashboard::getUrl())->assertOk()
            ->assertSee(InboundOrderResource::getUrl('index', ['action' => 'create']), false);

        Livewire::withQueryParams(['action' => 'create'])->test(ListInboundOrders::class)
            ->assertActionMounted('create')
            ->assertSee('Inbound Order baru')
            ->assertSee('Simpan inbound');
    }

    public function test_inbound_presentation_is_scoped_without_restyling_home(): void
    {
        $customer = Customer::create(['kode' => 'UI', 'nama' => 'Pelanggan UI']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        foreach ([
            InboundOrderResource::getUrl('index'),
            InboundOrderResource::getUrl('create'),
            InboundOrderResource::getUrl('edit', ['record' => $order]),
            CageResource::getUrl('index'),
            ScanPutaway::getUrl(),
        ] as $url) {
            $this->followingRedirects()->get($url)->assertOk()->assertSee('wms-inbound-screen', false);
        }

        $this->get(Dashboard::getUrl())->assertOk()->assertDontSee('wms-inbound-screen', false);
    }

    public function test_grouped_order_form_keeps_the_original_state_and_redirect_to_weighing(): void
    {
        $customer = Customer::create(['kode' => 'UI', 'nama' => 'Pelanggan UI']);

        Livewire::test(CreateInboundOrder::class)
            ->assertSee('Informasi order')->assertSee('Layanan tambahan')
            ->fillForm([
                'customer_id' => $customer->id,
                'supplier' => 'Supplier UI',
                'tanggal' => '2026-10-15',
                'container_no' => 'CONT-UI',
                'asn_no' => 'ASN-UI',
                'estimasi_jumlah' => 50,
                'status' => 'draft',
                'plugin_jam' => 2.5,
                'overtime_jam' => 1.25,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(InboundOrderResource::getUrl('edit', ['record' => InboundOrder::firstOrFail()]));

        $this->assertDatabaseHas('inbound_orders', [
            'customer_id' => $customer->id,
            'container_no' => 'CONT-UI',
            'plugin_jam' => 2.5,
            'overtime_jam' => 1.25,
        ]);
    }

    public function test_row_actions_move_into_the_detail_drawer(): void
    {
        $customer = Customer::create(['kode' => 'UI', 'nama' => 'Pelanggan UI']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        Livewire::test(ListInboundOrders::class)
            ->assertDontSee('aria-label="Aksi lainnya"', false)
            ->assertTableActionExists('edit')
            ->assertTableActionExists('cetakTandaTerima')
            ->assertTableActionExists('delete')
            ->mountTableAction('detailInbound', $order)
            ->assertTableActionMounted('detailInbound')
            ->assertSee('Pelanggan UI')
            ->assertSee('Cetak Tanda Terima');
    }

    public function test_cage_code_is_validated_on_update_without_submitting_the_drawer(): void
    {
        $customer = Customer::create(['kode' => 'UI', 'nama' => 'Pelanggan UI']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'UI', 'deskripsi' => 'Produk UI', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet UI', 'letter_prefix' => 'U', 'tare_kg' => 20]);
        $available = CageAsset::create(['kode' => 'U-0001', 'barcode' => 'U-0001', 'pallet_type_id' => $pallet->id]);
        $occupied = CageAsset::create(['kode' => 'U-0002', 'barcode' => 'U-0002', 'pallet_type_id' => $pallet->id]);
        Cage::create(['cage_asset_id' => $occupied->id, 'customer_id' => $customer->id, 'product_id' => $product->id,
            'inbound_id' => $order->id, 'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'lot_no' => 'UI', 'status' => CageStatus::PENDING, 'tgl_masuk' => today()]);

        Livewire::test(CagesRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditInboundOrder::class])
            ->mountTableAction('tambahCage')
            ->set('mountedTableActionsData.0.cage_asset_kode', 'UNKNOWN-CAGE')
            ->assertHasErrors(['mountedTableActionsData.0.cage_asset_kode'])
            ->assertSee('Kode Cage tidak ditemukan di Master Data Cage Asset.')
            ->set('mountedTableActionsData.0.cage_asset_kode', $occupied->kode)
            ->assertHasErrors(['mountedTableActionsData.0.cage_asset_kode'])
            ->assertSee('sedang terisi')
            ->set('mountedTableActionsData.0.cage_asset_kode', $available->kode)
            ->assertHasNoErrors()
            ->assertSet('mountedTableActionsData.0.tare_kg', 20.0)
            ->assertSee('Jenis Palet: Palet UI');

        $this->assertSame(1, Cage::count());
        $this->assertSame(0, StockMovement::count());
    }

    public function test_hybrid_drawer_keeps_summary_visible_documents_open_and_other_sections_collapsed(): void
    {
        $customer = Customer::create(['kode' => 'CARD', 'nama' => 'Pelanggan Kartu']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $page = Livewire::test(ListInboundOrders::class)->mountTableAction('detailInbound', $order);
        $sections = $page->instance()->getMountedTableAction()->getInfolist()->getComponents();

        $this->assertCount(5, $sections);
        $this->assertInstanceOf(ViewEntry::class, $sections[0]);
        foreach (array_slice($sections, 1) as $index => $section) {
            $this->assertTrue($section->isCollapsible());
            $this->assertSame($index !== 0, $section->isCollapsed());
            $this->assertNotNull($section->getIcon());
        }
        $page->assertSee('Cage dalam order')->assertSeeHtml('data-cage-mode="preview"');
    }

    public function test_admin_and_supervisor_edit_inside_drawer_and_return_to_updated_detail(): void
    {
        $customer = Customer::create(['kode' => 'EDIT', 'nama' => 'Pelanggan Edit']);
        foreach ([UserRole::ADMIN, UserRole::SUPERVISOR] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
            $page = Livewire::test(ListInboundOrders::class)
                ->mountTableAction(['detailInbound', 'edit'], $order)->assertNoRedirect();
            $action = $page->instance()->getMountedTableAction();
            $this->assertNull($action->getUrl());
            $this->assertTrue($action->isModalSlideOver());
            $sections = $page->instance()->getMountedTableActionForm()->getComponents();
            $this->assertFalse($sections[0]->isCollapsible());
            $this->assertTrue($sections[1]->isCollapsed());
            $this->assertTrue($sections[2]->isCollapsed());

            $page->setTableActionData([
                'customer_id' => $customer->id, 'tanggal' => today()->subDay()->toDateString(),
                'date_correction_reason' => 'Tanggal penerimaan disesuaikan dengan dokumen asli',
                'supplier' => 'Supplier Baru', 'container_no' => 'EDIT-CONT', 'asn_no' => 'EDIT-ASN',
                'estimasi_jumlah' => 12, 'status' => 'proses', 'plugin_jam' => 2.5, 'overtime_jam' => 1.25,
            ])->callMountedTableAction()->assertHasNoTableActionErrors()->assertNoRedirect()
                ->assertTableActionMounted('detailInbound')->assertSee('Supplier Baru');
            $this->assertDatabaseHas('inbound_orders', [
                'id' => $order->id, 'supplier' => 'Supplier Baru', 'container_no' => 'EDIT-CONT',
                'asn_no' => 'EDIT-ASN', 'status' => 'proses', 'estimasi_jumlah' => 12,
                'plugin_jam' => 2.5, 'overtime_jam' => 1.25,
            ]);
        }
    }

    public function test_invalid_drawer_edit_stays_open_and_cancel_does_not_save(): void
    {
        $customer = Customer::create(['kode' => 'INVALID', 'nama' => 'Pelanggan Validasi']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(), 'supplier' => 'Awal']);
        $page = Livewire::test(ListInboundOrders::class)
            ->callTableAction(['detailInbound', 'edit'], $order, data: [
                'customer_id' => null, 'tanggal' => null, 'supplier' => 'Tidak tersimpan',
                'plugin_jam' => -1, 'overtime_jam' => -1,
            ])->assertHasTableActionErrors(['customer_id' => 'required', 'tanggal' => 'required', 'plugin_jam' => 'min', 'overtime_jam' => 'min'])
            ->assertTableActionMounted(['detailInbound', 'edit'])->assertNoRedirect();
        $page->unmountTableAction()->assertTableActionMounted('detailInbound');
        $this->assertSame('Awal', $order->fresh()->supplier);
    }

    public function test_receipt_preview_stays_in_drawer_with_print_download_and_identity_warning(): void
    {
        config(['print.company.name' => 'Nama Perusahaan', 'print.company.logo_path' => public_path('images/logo-pt-kent.png')]);
        $customer = Customer::create(['kode' => 'PRINT', 'nama' => 'Pelanggan Cetak']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $page = Livewire::test(ListInboundOrders::class)
            ->mountTableAction(['detailInbound', 'cetakTandaTerima'], $order)
            ->assertNoRedirect()->assertSee('Unduh')->assertSee('Cetak')->assertSee('Kembali')
            ->assertSee('kent-receipt-drawer')->assertDontSee('wms-inbound-document-actions')
            ->assertSee('Identitas perusahaan belum diisi')->assertSee('srcdoc=', false)
            ->assertSee('data:image/png;base64,', false);
        $this->assertNull($page->instance()->getMountedTableAction()->getUrl());
        $this->assertTrue($page->instance()->getMountedTableAction()->isModalSlideOver());
        $page->unmountTableAction()->assertTableActionMounted('detailInbound');
    }

    public function test_grouped_cage_drawer_keeps_tare_validation_and_records_the_same_weights(): void
    {
        $customer = Customer::create(['kode' => 'UI', 'nama' => 'Pelanggan UI']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'UI', 'deskripsi' => 'Produk UI', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet UI', 'letter_prefix' => 'U', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'U-0001', 'barcode' => 'U-0001', 'pallet_type_id' => $pallet->id]);
        $page = Livewire::test(CagesRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditInboundOrder::class, 'inDrawer' => true]);
        $action = $page->instance()->getTable()->getHeaderActions()[0];

        $this->assertTrue($action->isModalSlideOver());
        $this->assertTrue($action->isModalFooterSticky());
        $this->assertTrue($action->isModalHeaderSticky());
        $this->assertSame(MaxWidth::TwoExtraLarge, $action->getModalWidth());

        $data = [
            'product_id' => $product->id, 'pricing_type_id' => null,
            'jumlah_dus' => 10, 'cage_asset_kode' => $asset->kode,
            'gross_kg' => 120, 'tare_kg' => 25, 'tare_alasan' => '',
            'lot_no' => 'LOT-UI', 'stock_status' => 'Normal',
        ];

        $page->callTableAction('tambahCage', data: $data)
            ->assertHasTableActionErrors(['tare_alasan' => 'required'])
            ->assertSee('Produk & cage')->assertSee('Lot & kondisi barang');
        $this->assertSame(0, Cage::count());

        $page->callTableAction('tambahCage', data: array_replace($data, ['tare_alasan' => 'Hasil timbang aktual']))
            ->assertHasNoTableActionErrors();

        $cage = Cage::firstOrFail();
        $this->assertSame('95.00', (string) $cage->net_kg);
        $this->assertSame('25.00', (string) $cage->tare_kg);
        $this->assertSame('Hasil timbang aktual', $cage->tare_alasan);
        $this->assertDatabaseHas('stock_movements', ['cage_id' => $cage->id, 'tipe' => 'IN']);
        Livewire::test(ListInboundOrders::class)
            ->callTableAction(['detailInbound', 'edit'], $order, data: ['status' => 'draft', 'supplier' => 'Status tetap otomatis'])
            ->assertHasNoTableActionErrors()->assertNoRedirect();
        $this->assertSame('proses', $order->fresh()->status);

        $page->assertDispatched('inbound-cages-updated')
            ->mountTableAction('recordDetails', $cage)->assertNoRedirect()->assertSee('Produk UI');
        $this->assertNull($page->instance()->getMountedTableAction()->getUrl());
        $page->unmountTableAction()->mountTableAction('cetakLabel', $cage)
            ->assertNoRedirect()->assertSee('Unduh PDF')->assertSee('srcdoc=', false);
        $this->assertNull($page->instance()->getMountedTableAction()->getUrl());

        $this->followingRedirects()->get(CageResource::getUrl('view', ['record' => $cage]))
            ->assertOk()->assertSee('wms-inbound-screen', false);
    }

    public function test_preview_cage_list_has_no_table_and_rejects_add_action(): void
    {
        $customer = Customer::create(['kode' => 'PREVIEW', 'nama' => 'Preview']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        Livewire::test(ListInboundOrders::class)->mountTableAction('detailInbound', $order)
            ->assertSeeHtml('data-cage-mode="preview"')
            ->assertDontSee('Tambah Cage')
            ->assertTableActionHidden('tambahCage');
        $this->assertSame(0, Cage::count());
    }

    public function test_add_cage_from_edit_drawer_saves_and_returns_to_edit(): void
    {
        $customer = Customer::create(['kode' => 'NESTED', 'nama' => 'Pelanggan Edit']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'EDIT-SKU', 'deskripsi' => 'Produk Edit', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Edit Palet', 'letter_prefix' => 'E', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'E-0001', 'barcode' => 'E-0001', 'pallet_type_id' => $pallet->id]);
        Livewire::test(ListInboundOrders::class)
            ->mountTableAction(['detailInbound', 'edit', 'tambahCage'], $order)
            ->assertTableActionMounted(['detailInbound', 'edit', 'tambahCage'])
            ->setTableActionData(['product_id' => $product->id, 'cage_asset_kode' => $asset->kode, 'jumlah_dus' => 25, 'gross_kg' => 270, 'tare_kg' => 20, 'lot_no' => 'EDIT-LOT', 'stock_status' => 'Normal'])
            ->callMountedTableAction()->assertHasNoTableActionErrors()
            ->assertTableActionMounted(['detailInbound', 'edit'])->assertSee('E-0001');
        $this->assertSame(1, $order->cages()->count());
        $this->assertSame('250.00', (string) $order->cages()->first()->net_kg);
    }
}

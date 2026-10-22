<?php

namespace Tests\Feature;

use App\Filament\Resources\InboundOrderResource\Pages\ListInboundOrders;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Regresi untuk tombol "Cetak Tanda Terima" baru (DRAFT, lihat
 * InboundReceiptController) -- memastikan list page tidak crash gara-gara
 * closure ->url() di action baru itu (pola bug yang sama seperti
 * relationship() crash Penimbangan: closure yang salah bisa lolos review
 * tapi crash begitu benar-benar dirender).
 */
class InboundOrderResourceListTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_opens_a_centered_modal_with_visible_additional_services(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $page = Livewire::test(ListInboundOrders::class)
            ->assertActionHasLabel('create', 'Inbound Order')
            ->assertActionHasIcon('create', 'heroicon-o-plus')
            ->mountAction('create')
            ->assertActionMounted('create')
            ->assertSee('Inbound Order baru')
            ->assertSee('Layanan tambahan')
            ->assertSee('Plug In (jam)')
            ->assertSee('Overtime (jam)');

        $action = $page->instance()->getMountedAction();
        $this->assertNull($action->getUrl());
        $this->assertFalse($action->isModalSlideOver());
        $this->assertFalse($action->canCreateAnother());
        $sections = $page->instance()->getMountedActionForm()->getComponents();
        $this->assertFalse($sections[1]->isCollapsible());
        $this->assertFalse($sections[1]->isCollapsed());
        $this->assertDatabaseCount('inbound_orders', 0);
    }

    public function test_admin_and_supervisor_can_save_from_the_modal_without_leaving_the_list(): void
    {
        $customer = Customer::create(['kode' => 'MODAL', 'nama' => 'Pelanggan Modal']);

        foreach ([UserRole::ADMIN, UserRole::SUPERVISOR] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user);

            $page = Livewire::test(ListInboundOrders::class)
                ->callAction('create', data: [
                    'customer_id' => $customer->id,
                    'supplier' => 'Supplier '.$role->value,
                    'tanggal' => '2026-10-21',
                    'container_no' => 'CONT-MODAL',
                    'asn_no' => 'ASN-MODAL',
                    'estimasi_jumlah' => 25,
                    'status' => 'draft',
                    'plugin_jam' => 2.5,
                    'overtime_jam' => 1.25,
                ])
                ->assertHasNoActionErrors()
                ->assertActionNotMounted('create')
                ->assertNoRedirect();

            $order = InboundOrder::where('supplier', 'Supplier '.$role->value)->sole();
            $page->assertCanSeeTableRecords([$order]);
            $this->assertMatchesRegularExpression('/^IN-\d{6}-\d{4}$/', $order->no);
            $this->assertSame($customer->id, $order->customer_id);
            $this->assertSame('2026-10-21', $order->tanggal->toDateString());
            $this->assertSame('CONT-MODAL', $order->container_no);
            $this->assertSame('ASN-MODAL', $order->asn_no);
            $this->assertSame(25, $order->estimasi_jumlah);
            $this->assertSame('draft', $order->status);
            $this->assertSame('2.50', $order->plugin_jam);
            $this->assertSame('1.25', $order->overtime_jam);
            $log = ActivityLog::where('aksi', 'inbound.buat_order')->where('record_id', $order->id)->sole();
            $this->assertSame('inbound_orders', $log->tabel);
            $this->assertSame($user->id, $log->user_id);
        }

        $this->assertDatabaseCount('inbound_orders', 2);
        $this->assertSame(2, InboundOrder::distinct()->count('no'));
    }

    public function test_modal_validation_keeps_the_form_open_without_creating_an_order(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ListInboundOrders::class)
            ->callAction('create', data: [
                'customer_id' => null,
                'tanggal' => null,
                'plugin_jam' => -1,
                'overtime_jam' => -1,
            ])
            ->assertHasActionErrors([
                'customer_id' => 'required',
                'tanggal' => 'required',
                'plugin_jam' => 'min',
                'overtime_jam' => 'min',
            ])
            ->assertActionMounted('create')
            ->assertNoRedirect();

        $this->assertDatabaseCount('inbound_orders', 0);
        $this->assertSame(0, ActivityLog::where('aksi', 'inbound.buat_order')->count());
    }

    public function test_search_date_and_status_tabs_combine_and_reset_together(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = Customer::create(['kode' => 'FILTER', 'nama' => 'Pelanggan Filter']);
        $matching = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-10-20', 'supplier' => 'Supplier Uji', 'status' => 'proses']);
        $otherDate = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-10-19', 'supplier' => 'Supplier Uji', 'status' => 'proses']);
        $otherStatus = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-10-20', 'supplier' => 'Supplier Uji', 'status' => 'selesai']);
        $otherSupplier = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-10-20', 'supplier' => 'Lainnya', 'status' => 'proses']);
        $orders = [$matching, $otherDate, $otherStatus, $otherSupplier];

        Livewire::test(ListInboundOrders::class)
            ->searchTable('Supplier Uji')
            ->filterTable('tanggal', ['value' => '2026-10-20'])
            ->set('activeTab', 'proses')
            ->assertCanSeeTableRecords([$matching])
            ->assertCanNotSeeTableRecords([$otherDate, $otherStatus, $otherSupplier])
            ->call('resetInboundFilters')
            ->assertSet('tableSearch', '')
            ->assertSet('tableFilters.tanggal.value', null)
            ->assertSet('activeTab', 'all')
            ->assertCanSeeTableRecords($orders);

        $this->assertDatabaseCount('inbound_orders', 4);
        $this->assertSame('proses', $matching->fresh()->status);
    }

    public function test_status_tab_counts_and_records_follow_existing_order_statuses(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = Customer::create(['kode' => 'TABS', 'nama' => 'Pelanggan Tab']);
        $orders = collect(['draft', 'proses', 'selesai'])->mapWithKeys(fn ($status) => [$status => InboundOrder::create([
            'customer_id' => $customer->id, 'tanggal' => today(), 'status' => $status,
        ])]);
        $page = Livewire::test(ListInboundOrders::class);
        $tabs = $page->instance()->getTabs();
        $this->assertSame(3, $tabs['all']->getBadge());
        foreach ($orders as $status => $order) {
            $this->assertSame(1, $tabs[$status]->getBadge());
            $page->set('activeTab', $status)->assertCanSeeTableRecords([$order])
                ->assertCanNotSeeTableRecords($orders->except($status));
        }
    }

    public function test_inline_date_filter_rejects_invalid_dates_without_a_database_error(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = Customer::create(['kode' => 'DATE', 'nama' => 'Pelanggan Tanggal']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-10-20']);
        Livewire::test(ListInboundOrders::class)->filterTable('tanggal', ['value' => '2026-02-31'])
            ->assertCanSeeTableRecords([$order])->assertHasNoErrors();
    }

    public function test_list_restores_status_tabs_and_removes_the_status_dropdown(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $page = Livewire::test(ListInboundOrders::class)->assertSee('kent-inbound-filters', false)
            ->assertSee('inbound-filter-date', false)->assertDontSee('inbound-filter-status', false)
            ->assertSee('Reset')->assertDontSee('Klik baris untuk melihat detail dan tindakan inbound.');
        $this->assertSame(['all', 'draft', 'proses', 'selesai'], array_keys($page->instance()->getTabs()));
        $this->assertSame(['Semua', 'Perlu ditimbang', 'Putaway', 'Selesai'], array_values(array_map(fn ($tab) => $tab->getLabel(), $page->instance()->getTabs())));
        $this->assertNull($page->instance()->getTable()->getFilter('status'));
        $this->assertFalse($page->instance()->getTable()->hasDeferredFilters());
    }

    public function test_drawer_footer_respects_delete_permission_and_keeps_table_action_column_empty(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::ADMIN]));
        $customer = Customer::create(['kode' => 'DRAWER', 'nama' => 'Pelanggan Drawer']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $component = Livewire::test(ListInboundOrders::class)->mountTableAction('detailInbound', $order);
        $table = $component->instance()->getTable();
        $action = $component->instance()->getMountedTableAction();

        $this->assertSame([], $table->getActions());
        $this->assertTrue($action->isModalSlideOver());
        $this->assertSame('detailInbound', $table->getRecordAction($order));
        $footer = $action->getModalFooterActions();
        $this->assertTrue($footer['edit']->isVisible());
        $this->assertTrue($footer['cetakTandaTerima']->isVisible());
        $this->assertFalse($footer['delete']->isVisible());
        $component->assertSee('Pelanggan Drawer');
    }

    public function test_supervisor_can_delete_from_drawer_confirmation(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'DELETE', 'nama' => 'Pelanggan Drawer']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        Livewire::test(ListInboundOrders::class)->callTableAction(['detailInbound', 'delete'], $order);

        $this->assertModelMissing($order);
    }

    public function test_list_page_renders_with_receipt_action(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        Livewire::test(ListInboundOrders::class)->assertSuccessful();
    }

    /**
     * Review #1 3.1/3.3 (2026-08-31): kolom tanggal dulu format default
     * Filament ("Aug 26, 2026"), kolom status tampil huruf kecil mentah
     * ("proses") tanpa label.
     */
    public function test_tanggal_and_status_columns_are_formatted_not_raw(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-08-26', 'status' => 'proses']);

        Livewire::test(ListInboundOrders::class)
            ->assertTableColumnFormattedStateSet('tanggal', '26/08/2026', $order)
            ->assertTableColumnFormattedStateSet('status', 'Proses', $order);
    }
}

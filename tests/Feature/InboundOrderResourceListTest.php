<?php

namespace Tests\Feature;

use App\Filament\Resources\InboundOrderResource\Pages\ListInboundOrders;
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

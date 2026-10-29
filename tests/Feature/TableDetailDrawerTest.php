<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanInbound;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\LocationResource\Pages\ListLocations;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Tests\TestCase;

class TableDetailDrawerTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_drawer_keeps_actions_and_switches_to_correct_record(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $first = Customer::create(['kode' => 'DRAWER-A', 'nama' => 'Pelanggan A', 'alamat' => 'Alamat lengkap pelanggan A']);
        $second = Customer::create(['kode' => 'DRAWER-B', 'nama' => 'Pelanggan B']);
        $page = Livewire::test(ListCustomers::class)->mountTableAction('recordDetails', $first)
            ->assertTableActionMounted('recordDetails')->assertSee('Alamat lengkap pelanggan A');
        $this->assertSame([], $page->instance()->getTable()->getActions());
        $footer = $page->instance()->getMountedTableAction()->getModalFooterActions();
        $this->assertTrue($footer['edit']->isVisible());
        $this->assertTrue($footer['delete']->isVisible());
        $this->assertTrue($page->instance()->getMountedTableAction()->isModalSlideOver());
        $page->call('unmountTableAction')->mountTableAction('recordDetails', $second);
        $this->assertSame($second->id, $page->instance()->getMountedTableActionRecord()->id);
    }

    public function test_admin_cannot_delete_from_drawer(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::ADMIN]));
        $customer = Customer::create(['kode' => 'ADMIN', 'nama' => 'Pelanggan']);
        $page = Livewire::test(ListCustomers::class)->mountTableAction('recordDetails', $customer);
        $footer = $page->instance()->getMountedTableAction()->getModalFooterActions();
        $this->assertArrayNotHasKey('delete', $footer);
        $this->assertNull($page->instance()->getTable()->getAction(['recordDetails', 'delete']));
        $this->assertModelExists($customer);
    }

    public function test_drawer_preserves_guarded_delete_for_customer_in_use(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'USED', 'nama' => 'Pelanggan']);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        Livewire::test(ListCustomers::class)->mountTableAction('recordDetails', $customer)
            ->callTableAction(['recordDetails', 'delete'], $customer)->assertSuccessful();
        $this->assertModelExists($customer);
    }

    public function test_location_header_actions_are_not_copied_into_record_footer(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $location = Location::create(['kode' => 'DRAWER-LOC', 'chamber' => 'A', 'level' => 1, 'status' => 'normal']);
        $page = Livewire::test(ListLocations::class)->mountTableAction('recordDetails', $location);
        $footer = $page->instance()->getMountedTableAction()->getModalFooterActions();
        $this->assertArrayHasKey('cetakLabel', $footer);
        $this->assertArrayNotHasKey('generateMassal', $footer);
        $this->assertArrayNotHasKey('import', $footer);
    }

    public function test_supervisor_can_delete_unused_customer_from_drawer(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'UNUSED', 'nama' => 'Pelanggan']);
        Livewire::test(ListCustomers::class)->mountTableAction('recordDetails', $customer)
            ->callTableAction(['recordDetails', 'delete'], $customer);
        $this->assertModelMissing($customer);
    }

    public function test_reports_use_explicit_read_actions_without_a_record_drawer(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'REPORT', 'nama' => 'Pelanggan']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $page = Livewire::test(LaporanInbound::class)->assertTableActionDoesNotExist('recordDetails');
        $table = $page->instance()->getTable();
        $this->assertNull($table->getRecordAction($order));
        $this->assertNull($table->getRecordUrl($order));
        $this->assertSame(['tandaTerima', 'bukaOrder'], array_map(fn ($action) => $action->getName(), $table->getActions()));
    }

    public function test_manual_table_drawer_renders_text_safely_with_native_modal(): void
    {
        $html = Blade::render('<x-table-row-details><table><thead><tr><th>Kode</th><th>Nama</th></tr></thead><tbody><tr><td>A</td><td>Uji</td></tr></tbody></table></x-table-row-details>');
        $this->assertStringContainsString('x-text="entry.value"', $html);
        $this->assertStringContainsString('fi-modal-slide-over-window', $html);
        $this->assertStringContainsString('wms-record-detail-drawer', $html);
    }
}

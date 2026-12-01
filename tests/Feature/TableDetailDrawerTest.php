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

    public function test_customer_edit_modal_switches_to_correct_record(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $first = Customer::create(['kode' => 'DRAWER-A', 'nama' => 'Pelanggan A', 'alamat' => 'Alamat lengkap pelanggan A']);
        $second = Customer::create(['kode' => 'DRAWER-B', 'nama' => 'Pelanggan B']);
        $page = Livewire::test(ListCustomers::class)->assertTableActionDoesNotExist('recordDetails');
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$page->html());
        $targets = [];
        foreach ($document->getElementsByTagName('button') as $button) {
            if (! str_contains($button->getAttribute('class'), 'wms-table-action')) {
                continue;
            }
            $click = $button->getAttribute('wire:click');
            $this->assertNotSame('', $click);
            $this->assertSame($click, $button->getAttribute('wire:target'));
            $this->assertSame('wms-table-action-loading', $button->getAttribute('wire:loading.class'));
            foreach ($button->getElementsByTagName('svg') as $svg) {
                if (str_contains($svg->getAttribute('class'), 'animate-spin')) {
                    $this->assertSame($click, $svg->getAttribute('wire:target'));
                }
            }
            $targets[] = $click;
        }
        $this->assertCount(4, array_unique($targets), 'Edit/delete for two customers must each have a distinct loading target.');
        $page->mountTableAction('edit', $first)->assertTableActionMounted('edit')
            ->assertTableActionDataSet(['alamat' => 'Alamat lengkap pelanggan A']);
        $this->assertFalse($page->instance()->getMountedTableAction()->isModalSlideOver());
        $page->call('unmountTableAction')->mountTableAction('edit', $second);
        $this->assertSame($second->id, $page->instance()->getMountedTableActionRecord()->id);
    }

    public function test_admin_cannot_delete_from_table(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::ADMIN]));
        $customer = Customer::create(['kode' => 'ADMIN', 'nama' => 'Pelanggan']);
        Livewire::test(ListCustomers::class)->assertTableActionHidden('delete', $customer);
        $this->assertModelExists($customer);
    }

    public function test_table_preserves_guarded_delete_for_customer_in_use(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'USED', 'nama' => 'Pelanggan']);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        Livewire::test(ListCustomers::class)->callTableAction('delete', $customer)->assertSuccessful();
        $this->assertModelExists($customer);
    }

    public function test_location_bulk_actions_are_not_exposed_as_record_actions(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $location = Location::create(['kode' => 'DRAWER-LOC', 'chamber' => 'A', 'level' => 1, 'status' => 'normal']);
        Livewire::test(ListLocations::class)->assertTableActionExists('cetakLabel')
            ->assertTableActionDoesNotExist('generateMassal')->assertTableActionDoesNotExist('import')
            ->assertTableActionDoesNotExist('recordDetails')->mountTableAction('edit', $location)->assertTableActionMounted('edit');
    }

    public function test_supervisor_can_delete_unused_customer_from_table(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'UNUSED', 'nama' => 'Pelanggan']);
        Livewire::test(ListCustomers::class)->callTableAction('delete', $customer);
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
        $this->assertStringContainsString('return (entry.value)', $html);
        $this->assertStringContainsString('x-text="missing ? \'\' : displayValue"', $html);
        $this->assertStringContainsString('wms-empty-value', $html);
        $this->assertStringNotContainsString('x-html=', $html);
        $this->assertStringContainsString('fi-modal-slide-over-window', $html);
        $this->assertStringContainsString('wms-record-detail-drawer', $html);
    }
}

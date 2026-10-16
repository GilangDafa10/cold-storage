<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ScanPick;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\InboundOrderResource;
use App\Filament\Resources\OutboundOrderResource\Pages\ListOutboundOrders;
use App\Filament\Resources\ProductResource;
use App\Models\Customer;
use App\Models\OutboundOrder;
use App\Models\User;
use App\Tables\KentTable;
use App\UserRole;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SilverlineNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tables_use_plain_headers_without_selection_and_keep_native_filter_dropdown(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $component = Livewire::test(InboundOrderResource\Pages\ListInboundOrders::class);
        $table = $component->instance()->getTable();

        $this->assertInstanceOf(KentTable::class, $table);
        $this->assertFalse($table->isSelectionEnabled());
        $this->assertFalse($table->hasToggleableColumns());
        $this->assertSame([], $table->getBulkActions());
        foreach ($table->getColumns() as $column) {
            $this->assertFalse($column->isSortable());
        }
        $this->assertSame(FiltersLayout::Dropdown, $table->getFiltersLayout());
        $this->assertSame('Filter', $table->getFiltersTriggerAction()->getLabel());
        $component->filterTable('status', 'draft')->assertSet('tableFilters.status.value', 'draft');
    }

    public function test_main_layout_keeps_settings_in_footer_and_dashboard_actions_authorized(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $html = $this->get(Dashboard::getUrl())->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//*[contains(@class,"kent-sidebar-footer")]//a[@aria-label="Pengaturan"]')->length);
        $this->assertSame(0, $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' fi-sidebar-nav ')]//a[@aria-label='Pengaturan']")->length);
        $this->assertStringContainsString('Gudang Jakarta', $html);
        $this->assertStringContainsString('Analisis stok', $html);
        $this->assertStringContainsString(InboundOrderResource::getUrl('create'), $html);
        $this->assertSame(['command+k', 'ctrl+k'], filament()->getGlobalSearchKeyBindings());
    }

    public function test_mobile_only_role_does_not_receive_back_office_dashboard_actions(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::FORKLIFT_DRIVER]));
        $html = $this->get(Dashboard::getUrl())->assertOk()->getContent();
        $this->assertStringNotContainsString('Analisis stok', $html);
        $this->assertStringNotContainsString('Buat inbound', $html);
        $this->assertStringContainsString(ScanPutaway::getUrl(), $html);
        $this->assertStringContainsString(ScanPick::getUrl(), $html);
    }

    public function test_status_tabs_filter_existing_records_and_combine_with_search_without_writing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = Customer::create(['kode' => 'TEST', 'nama' => 'PT Uji']);
        $draft = OutboundOrder::create(['customer_id' => $customer->id, 'no' => 'OUT-TEST-1', 'tanggal' => now(), 'status' => 'draft']);
        $finished = OutboundOrder::create(['customer_id' => $customer->id, 'no' => 'OUT-TEST-2', 'tanggal' => now(), 'status' => 'selesai']);

        $this->get(ListOutboundOrders::getUrl())->assertOk();

        Livewire::test(ListOutboundOrders::class)
            ->assertCanSeeTableRecords([$draft, $finished])
            ->set('activeTab', 'draft')
            ->assertSee('Navigasi Outbound')
            ->assertCanSeeTableRecords([$draft])
            ->assertCanNotSeeTableRecords([$finished])
            ->set('activeTab', 'selesai')
            ->assertCanSeeTableRecords([$finished])
            ->assertCanNotSeeTableRecords([$draft])
            ->searchTable('OUT-TEST-1')
            ->assertCanNotSeeTableRecords([$draft, $finished]);

        $this->assertDatabaseCount('outbound_orders', 2);
        $this->assertSame('draft', $draft->fresh()->status);
        $this->assertSame('selesai', $finished->fresh()->status);
    }

    public function test_master_data_links_remain_reachable_in_module_tabs_after_sidebar_is_simplified(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $html = $this->get(CustomerResource::getUrl())->assertOk()->getContent();
        $this->assertStringContainsString('Jenis master data', $html);
        $this->assertStringContainsString(ProductResource::getUrl(), $html);
        $this->assertStringNotContainsString('Navigasi Pengaturan', $html);
    }
}

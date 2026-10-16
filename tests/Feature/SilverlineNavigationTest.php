<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\OutboundOrderResource\Pages\ListOutboundOrders;
use App\Filament\Resources\ProductResource;
use App\Models\Customer;
use App\Models\OutboundOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SilverlineNavigationTest extends TestCase
{
    use RefreshDatabase;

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
        $this->assertStringContainsString('Navigasi Master Data', $html);
        $this->assertStringContainsString(ProductResource::getUrl(), $html);
        $this->assertStringNotContainsString('Navigasi Pengaturan', $html);
    }
}

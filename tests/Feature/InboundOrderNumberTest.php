<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InboundOrderNumberTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 20)->startOfDay());
        $this->customer = Customer::create(['kode' => 'NUMBER', 'nama' => 'Uji nomor inbound']);
    }

    private function order(?string $number = null): InboundOrder
    {
        return InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'status' => 'draft', 'no' => $number]);
    }

    public function test_deleting_an_earlier_or_latest_order_never_reuses_a_number(): void
    {
        $first = $this->order();
        $this->order();
        $latest = $this->order();
        $first->delete();
        $this->assertSame('IN-261120-0004', $this->order()->no);
        $latest->delete();
        InboundOrder::where('no', 'IN-261120-0004')->firstOrFail()->delete();
        $this->assertSame('IN-261120-0005', $this->order()->no);
    }

    public function test_reservations_are_distinct_before_either_order_is_inserted(): void
    {
        $a = InboundOrder::nextOrderNumber();
        $b = InboundOrder::nextOrderNumber();
        $this->assertNotSame($a, $b);
        $this->assertSame($b, $this->order($b)->no);
        $this->assertSame($a, $this->order($a)->no);
        $this->assertSame('IN-261120-0003', $this->order()->no);
    }

    public function test_existing_numeric_suffixes_bootstrap_a_series_and_support_five_digits(): void
    {
        $this->order('IN-261120-0002');
        $this->order('IN-261120-9999');
        $this->order('IN-261120-demo');
        $this->assertSame('IN-261120-10000', $this->order()->no);
    }

    public function test_prefix_and_day_have_independent_counters_and_exact_prefix_matching(): void
    {
        $this->order('INX-261120-8888');
        Setting::current()->update(['doc_prefix_inbound_order' => 'IN_']);
        $this->assertSame('IN_-261120-0001', $this->order()->no);
        $this->travel(1)->day();
        $this->assertSame('IN_-261121-0001', $this->order()->no);
        Setting::current()->update(['doc_prefix_inbound_order' => 'NEW']);
        $this->assertSame('NEW-261121-0001', $this->order()->no);
    }

    public function test_explicit_collision_is_skipped_and_rollback_does_not_consume_a_saved_order(): void
    {
        $this->order();
        $this->order('IN-261120-0002');
        $this->assertSame('IN-261120-0003', $this->order()->no);
        DB::beginTransaction();
        $this->assertSame('IN-261120-0004', $this->order()->no);
        DB::rollBack();
        $this->assertSame('IN-261120-0004', $this->order()->no);
        $this->assertDatabaseCount('inbound_orders', 4);
    }

    public function test_migration_seeds_highest_numbers_without_changing_orders(): void
    {
        $this->order('IN-261120-0001');
        $last = $this->order('IN-261120-0042');
        $migration = require database_path('migrations/2026_11_20_152724_create_inbound_number_sequences_table.php');
        $migration->down();
        $migration->up();
        $last->delete();
        $this->assertSame('IN-261120-0043', $this->order()->no);
        $this->assertDatabaseHas('inbound_orders', ['no' => 'IN-261120-0001']);
    }
}

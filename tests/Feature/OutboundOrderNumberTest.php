<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\OutboundOrder;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OutboundOrderNumberTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 20)->startOfDay());
        $this->customer = Customer::create(['kode' => 'NUMBER', 'nama' => 'Uji nomor outbound']);
    }

    private function order(?string $number = null): OutboundOrder
    {
        return OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'status' => 'draft', 'no' => $number]);
    }

    public function test_deleting_an_earlier_or_latest_order_never_reuses_a_number(): void
    {
        $first = $this->order();
        $this->order();
        $latest = $this->order();
        $first->delete();
        $this->assertSame('OUT-261120-0004', $this->order()->no);
        $latest->delete();
        OutboundOrder::where('no', 'OUT-261120-0004')->firstOrFail()->delete();
        $this->assertSame('OUT-261120-0005', $this->order()->no);
    }

    public function test_reservations_are_distinct_before_either_order_is_inserted(): void
    {
        $a = OutboundOrder::nextOrderNumber();
        $b = OutboundOrder::nextOrderNumber();
        $this->assertNotSame($a, $b);
        $this->assertSame($b, $this->order($b)->no);
        $this->assertSame($a, $this->order($a)->no);
        $this->assertSame('OUT-261120-0003', $this->order()->no);
    }

    public function test_existing_numeric_suffixes_bootstrap_a_series_and_support_five_digits(): void
    {
        $this->order('OUT-261120-0002');
        $this->order('OUT-261120-9999');
        $this->order('OUT-261120-demo');
        $this->assertSame('OUT-261120-10000', $this->order()->no);
    }

    public function test_prefix_and_day_have_independent_counters_and_exact_prefix_matching(): void
    {
        $this->order('OUTX-261120-8888');
        Setting::current()->update(['doc_prefix_outbound_order' => 'OUT_']);
        $this->assertSame('OUT_-261120-0001', $this->order()->no);
        $this->travel(1)->day();
        $this->assertSame('OUT_-261121-0001', $this->order()->no);
        Setting::current()->update(['doc_prefix_outbound_order' => 'NEW']);
        $this->assertSame('NEW-261121-0001', $this->order()->no);
    }

    public function test_explicit_collision_is_skipped_and_rollback_does_not_consume_a_saved_order(): void
    {
        $this->order();
        $this->order('OUT-261120-0002');
        $this->assertSame('OUT-261120-0003', $this->order()->no);
        DB::beginTransaction();
        $this->assertSame('OUT-261120-0004', $this->order()->no);
        DB::rollBack();
        $this->assertSame('OUT-261120-0004', $this->order()->no);
        $this->assertDatabaseCount('outbound_orders', 4);
    }

    public function test_migration_seeds_highest_numbers_without_changing_orders(): void
    {
        $this->order('OUT-261120-0001');
        $last = $this->order('OUT-261120-0042');
        $migration = require database_path('migrations/2026_11_20_162133_create_outbound_number_sequences_table.php');
        $migration->down();
        $migration->up();
        $last->delete();
        $this->assertSame('OUT-261120-0043', $this->order()->no);
        $this->assertDatabaseHas('outbound_orders', ['no' => 'OUT-261120-0001']);
    }
}

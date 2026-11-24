<?php

namespace Tests\Feature;

use App\Filament\Pages\PickList;
use App\Models\OutboundOrder;
use App\Models\Product;
use App\Services\FifoService;
use Livewire\Livewire;
use Tests\Feature\Support\StockAuditTestCase;

class StockShortageDiagnosticsTest extends StockAuditTestCase
{
    private function assertShortageNotice(OutboundOrder $order, array $contains, array $not = []): void
    {
        Livewire::test(PickList::class, ['outboundOrderId' => $order->id])->call('generate');
        $notification = collect(session()->pull('filament.notifications', []))->last();
        $this->assertNotNull($notification);
        $this->assertSame('Pick List dibuat, tetapi alokasi belum mencukupi', $notification['title']);
        foreach ($contains as $text) {
            $this->assertStringContainsString($text, $notification['body']);
        }
        foreach ($not as $text) {
            $this->assertStringNotContainsString($text, $notification['body']);
        }
    }

    public function test_expired_only_stock_is_not_described_as_fully_reserved(): void
    {
        $this->cage(['jumlah_dus_sisa' => 45, 'expiry_date' => today()->subDay()]);
        $order = $this->order(5);
        $line = app(FifoService::class)->generatePickList($order)['lines'][0];
        $this->assertSame(5, $line['shortage_dus']);
        $this->assertSame(45, $line['diagnostics']['expired_dus']);
        $this->assertSame(0, $line['diagnostics']['reserved_dus']);
        $this->assertShortageNotice($order, ['45 dus bebas reservasi kedaluwarsa'], ['dialokasikan semua']);
        $this->assertSame(0, $order->picks()->count());
    }

    public function test_mixed_reasons_partition_balance_without_counting_reserved_expired_or_held_twice(): void
    {
        $this->reserve($this->cage(['expiry_date' => today()->subDay()]), 3); // expired free 7
        $this->reserve($this->cage(['stock_status' => 'Hold', 'expiry_date' => today()->subDay()]), 2); // held free 8
        $this->cage(['stock_status' => 'Damaged']); // damaged free 10
        $this->reserve($this->cage(), 4); // eligible free 6
        $line = app(FifoService::class)->generatePickList($this->order(40))['lines'][0];
        $d = $line['diagnostics'];
        $this->assertSame(40, $d['physical_dus']);
        $this->assertSame(9, $d['reserved_dus']);
        $this->assertSame(7, $d['expired_dus']);
        $this->assertSame(8, $d['hold_dus']);
        $this->assertSame(10, $d['damaged_dus']);
        $this->assertSame(6, $d['eligible_dus']);
        $this->assertSame($d['physical_dus'], $d['reserved_dus'] + $d['expired_dus'] + $d['hold_dus'] + $d['damaged_dus'] + $d['eligible_dus']);
        $this->assertSame(6, $line['allocated_dus']);
        $this->assertSame(34, $line['shortage_dus']);
    }

    public function test_no_stock_and_full_reservation_have_different_notifications(): void
    {
        $empty = $this->order();
        $this->assertShortageNotice($empty, ['Tidak ada saldo']);
        $this->reserve($this->cage(), 10);
        $reserved = $this->order();
        $this->assertShortageNotice($reserved, ['10 dus sudah direservasi'], ['Tidak ada saldo']);
    }

    public function test_blocked_nearest_expiry_and_deferred_older_stock_are_separate_causes(): void
    {
        $this->cage(['tgl_masuk' => today()->subDays(5)]);
        $dated = $this->cage(['tgl_masuk' => today(), 'expiry_date' => today()->addDay()]);
        $dated->location->update(['status' => 'blocked']);
        $order = $this->order(20);
        $line = app(FifoService::class)->generatePickList($order)['lines'][0];
        $this->assertSame(10, $line['diagnostics']['blocked_dus']);
        $this->assertSame(10, $line['diagnostics']['fifo_deferred_dus']);
        $this->assertSame(0, $line['allocated_dus']);
        $this->assertStringContainsString('kedaluwarsa '.$dated->expiry_date->format('d/m/Y'), $line['fifo_warning']);
        $this->assertShortageNotice($order, ['10 dus memenuhi syarat dasar tetapi terhalang', '10 dus menunggu sampai cage yang diprioritaskan']);
    }

    public function test_expired_cage_on_top_still_blocks_valid_stock_below(): void
    {
        $bottom = $this->cage(['placed_at' => now()->subHour()]);
        $this->cage(['expiry_date' => today()->subDay(), 'location_id' => $bottom->location_id, 'placed_at' => now()]);
        $line = app(FifoService::class)->generatePickList($this->order())['lines'][0];
        $this->assertSame(10, $line['diagnostics']['expired_dus']);
        $this->assertSame(10, $line['diagnostics']['blocked_dus']);
        $this->assertSame(0, $line['allocated_dus']);
    }

    public function test_same_sku_lines_account_for_prior_line_reservations_and_preserve_other_orders(): void
    {
        $cage = $this->cage();
        $other = $this->reserve($cage, 2);
        $order = $this->order(5);
        $this->order(5, order: $order);
        $before = $other->fresh()->getAttributes();
        $lines = app(FifoService::class)->generatePickList($order)['lines'];
        $this->assertSame([5, 3], array_column($lines, 'allocated_dus'));
        $this->assertSame([0, 2], array_column($lines, 'shortage_dus'));
        $this->assertSame(7, $lines[1]['diagnostics']['reserved_dus']);
        $this->assertSame($before, $other->fresh()->getAttributes());
    }

    public function test_multiple_sku_shortages_identify_sku_and_actual_cause(): void
    {
        $product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'DAGING', 'deskripsi' => 'Daging', 'uom' => 'dus', 'berat_per_dus' => 10]);
        $this->cage(['expiry_date' => today()->subDay()]);
        $this->cage(['product_id' => $product->id, 'stock_status' => 'Hold']);
        $order = $this->order();
        $this->order(5, $product, $order);
        $this->assertShortageNotice($order, ['SKU HQ-45', '10 dus bebas reservasi kedaluwarsa', 'SKU DAGING', '10 dus bebas reservasi berstatus Hold']);
    }

    public function test_overreservation_anomaly_is_separate_from_physical_partition(): void
    {
        $this->reserve($this->cage(), 15);
        $order = $this->order();
        $d = app(FifoService::class)->generatePickList($order)['lines'][0]['diagnostics'];
        $this->assertSame(10, $d['physical_dus']);
        $this->assertSame(10, $d['reserved_dus']);
        $this->assertSame(0, $d['unreserved_dus']);
        $this->assertSame(5, $d['excess_reserved_dus']);
        $this->assertShortageNotice($order, ['Anomali: reservasi melebihi saldo sebesar 5 dus']);
    }
}

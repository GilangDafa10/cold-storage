<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanGateOut;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use App\Services\GateOutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class GateMonitorTest extends TestCase
{
    use RefreshDatabase;

    private Pick $ready;

    private Pick $out;

    private Pick $legacy;

    private User $gate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->gate = User::factory()->gateSecurity()->create();
        $this->actingAs($this->gate);
        $customer = Customer::create(['kode' => 'MONITOR', 'nama' => 'PT Pantauan']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'MON', 'deskripsi' => 'Barang pantauan', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Pantauan', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        foreach (['ready', 'out', 'legacy'] as $i => $state) {
            $asset = CageAsset::create(['kode' => 'MON-'.$i, 'barcode' => 'MON-'.$i, 'pallet_type_id' => $pallet->id]);
            $cage = Cage::create(['customer_id' => $customer->id, 'product_id' => $product->id, 'inbound_id' => $inbound->id, 'cage_asset_id' => $asset->id, 'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'lot_no' => 'MON', 'tgl_masuk' => today(), 'status' => CageStatus::STORED]);
            $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(), 'status' => $state === 'out' ? 'selesai' : 'proses', 'dock_finalization' => $state !== 'legacy', 'no_kendaraan' => 'B-MON-'.$i]);
            $line = $order->lines()->create(['product_id' => $product->id, 'qty_diminta' => 1, 'uom' => 'dus']);
            $this->{$state} = Pick::create(['cage_id' => $cage->id, 'outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'dus_rencana' => 1, 'dus_aktual' => $state === 'ready' ? null : 1, 'picked_at' => $state === 'ready' ? null : now()->subHour(), 'gateout_at' => $state === 'out' ? now() : null, 'net_kg_keluar' => $state === 'ready' ? null : 10, 'gateout_by' => $state === 'out' ? $this->gate->id : null]);
        }
    }

    public function test_gate_has_read_only_waiting_and_completed_monitor_with_details(): void
    {
        $page = Livewire::test(ScanGateOut::class)->assertSee('Pantauan Keluar')->assertSee('Menunggu dimuat')->assertDontSee('Konfirmasi Keluar Sekarang')->assertDontSee('Pindai barcode')->assertSee('B-MON-0');
        $page->call('setMonitorStage', 'out')->assertSee('B-MON-1')->assertDontSee('B-MON-0')
            ->call('openMonitorOrder', $this->out->outbound_id)->assertDispatched('open-modal', id: 'gate-monitor-detail')->assertSee('MON-1');
        $this->assertSame(1, $page->instance()->monitorCounts['waiting']);
        $this->assertSame(1, $page->instance()->monitorCounts['legacy']);
    }

    public function test_empty_message_follows_period_status_and_search(): void
    {
        OutboundOrder::query()->update(['tanggal' => today()->subMonths(2)]);
        $page = Livewire::test(ScanGateOut::class);
        foreach (['last3' => '3 hari terakhir', 'last7' => '7 hari terakhir', 'month' => '1 bulan terakhir'] as $period => $label) {
            $page->call('selectMonitorPeriod', $period)->assertSee('Tidak ada pengiriman dalam '.$label);
            $this->assertSame(0, $page->instance()->monitorRows->total());
        }
        $page->call('setMonitorStage', 'waiting')->assertSee('Tidak ada pengiriman yang menunggu dimuat dalam 1 bulan terakhir')
            ->call('setMonitorStage', 'out')->assertSee('Tidak ada pengiriman yang selesai dimuat dalam 1 bulan terakhir')
            ->set('monitorSearch', 'tidak cocok')->assertSee('Pengiriman tidak ditemukan')
            ->assertDontSee('Tidak ada pengiriman yang selesai dimuat dalam 1 bulan terakhir')
            ->call('resetMonitorFilters')->assertSee('Tidak ada pengiriman dalam 3 hari terakhir');
        $this->assertSame(3, Pick::count());
    }

    public function test_gate_cannot_bypass_hidden_controls_using_livewire_actions(): void
    {
        foreach ([['scan', ['MON-2']], ['confirmExit', []], ['selectPending', [$this->legacy->id]], ['confirmActualExit', []], ['acknowledgeReview', [$this->legacy->id]]] as [$method,$args]) {
            Livewire::test(ScanGateOut::class)->call($method, ...$args)->assertForbidden();
        }
        $this->assertNull($this->legacy->fresh()->gateout_at);
    }

    public function test_gate_cannot_execute_exit_service_or_pda_sync(): void
    {
        $this->postJson(url('cold-storage/pda/api/sync'), [])->assertForbidden();
        try {
            app(GateOutService::class)->execute($this->legacy->cage->barcode, $this->gate);
            $this->fail('Gate mutated stock');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertNull($this->legacy->fresh()->gateout_at);
    }

    public function test_search_and_legacy_filter_do_not_modify_transactions(): void
    {
        $before = Pick::orderBy('id')->get()->map->getAttributes()->all();
        Livewire::test(ScanGateOut::class)->set('monitorSearch', 'B-MON-0')->assertSee('B-MON-0')->assertDontSee('B-MON-2')
            ->set('monitorSearch', '')->call('setMonitorStage', 'legacy')->assertSee('B-MON-2')->assertSee('Perlu rekonsiliasi')->assertDontSee('B-MON-0');
        $this->assertSame(3, Pick::count());
        $this->assertSame($before, Pick::orderBy('id')->get()->map->getAttributes()->all());
    }

    public function test_grouping_counts_orders_and_distinct_cages_without_premature_completion(): void
    {
        $extra = $this->ready->replicate();
        $extra->fill(['picked_at' => now(), 'gateout_at' => now()])->save();
        $page = Livewire::test(ScanGateOut::class);
        $this->assertSame(2, $page->instance()->monitorRows->total());
        $summary = $page->instance()->monitorSummary($this->ready->outboundOrder->fresh('picks'));
        $this->assertSame(1, $summary['total']);
        $this->assertSame(0, $summary['loaded']);
        $this->assertFalse($summary['complete']);
        $page->call('openMonitorOrder', $this->ready->outbound_id)->assertSee('MON-0');
        $this->assertCount(2, $page->instance()->monitorOrder->picks);
        $this->ready->update(['picked_at' => now(), 'gateout_at' => now()]);
        $summary = $page->instance()->monitorSummary($this->ready->outboundOrder->fresh('picks'));
        $this->assertSame(1, $summary['loaded']);
        $this->assertFalse($summary['complete'], 'A fulfilled cage does not imply all order demand is complete.');
        $this->ready->outboundOrder->update(['status' => 'selesai']);
        $summary = $page->instance()->monitorSummary($this->ready->outboundOrder->fresh('picks'));
        $this->assertTrue($summary['complete']);
    }

    public function test_date_search_and_summary_filters_are_consistent_and_reset_pagination(): void
    {
        $this->ready->outboundOrder->update(['tujuan' => 'Karawang']);
        $page = Livewire::test(ScanGateOut::class);
        foreach (['b-mon-0', 'mon-0', 'karawang'] as $term) {
            $page->set('monitorSearch', $term);
            $this->assertSame([$this->ready->outbound_id], $page->instance()->monitorRows->pluck('id')->all());
        }
        $this->travel(3)->days();
        $page->call('resetMonitorFilters');
        $this->assertSame(0, $page->instance()->monitorRows->total());
        $page->set('monitorDate', 'last7');
        $this->assertSame(2, $page->instance()->monitorRows->total());
        $page->call('toggleMonitorLegacy')->assertSet('monitorDate', 'all');
        $this->assertSame(1, $page->instance()->monitorRows->total());
        $page->call('selectMonitorSummary', 'out')->assertSet('monitorDate', 'last3')->assertSet('monitorLegacy', false)->assertSet('monitorSearch', '');
        $this->assertSame(0, $page->instance()->monitorRows->total());
    }

    public function test_periods_include_calendar_boundaries_and_use_outbound_dates(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 2)->setTime(0, 15));
        OutboundOrder::whereKey($this->ready->outbound_id)->update(['tanggal' => today()->subDays(2)]);
        OutboundOrder::whereKey($this->out->outbound_id)->update(['tanggal' => today()->subDays(3)]);
        $page = Livewire::test(ScanGateOut::class)->assertSet('monitorDate', 'last3');
        $this->assertSame([$this->ready->outbound_id], $page->instance()->monitorRows->pluck('id')->all());
        $this->assertSame(1, $page->instance()->monitorCounts['all']);
        $this->assertStringContainsString('31 Okt 2026', $page->instance()->monitorPeriodLabel);
        $this->assertStringContainsString('02 Nov 2026', $page->instance()->monitorPeriodLabel);
        OutboundOrder::whereKey($this->ready->outbound_id)->update(['tanggal' => today()->subDays(6)]);
        OutboundOrder::whereKey($this->out->outbound_id)->update(['tanggal' => today()->subDays(7)]);
        $page->set('monitorDate', 'last7');
        $this->assertSame([$this->ready->outbound_id], $page->instance()->monitorRows->pluck('id')->all());
        OutboundOrder::whereKey($this->ready->outbound_id)->update(['tanggal' => today()->subMonthNoOverflow()->addDay()]);
        OutboundOrder::whereKey($this->out->outbound_id)->update(['tanggal' => today()->subMonthNoOverflow()]);
        $page->set('monitorDate', 'month');
        $this->assertSame([$this->ready->outbound_id], $page->instance()->monitorRows->pluck('id')->all());
        $page->set('monitorDate', 'all');
        $this->assertSame(2, $page->instance()->monitorRows->total());
        OutboundOrder::whereKey($this->ready->outbound_id)->update(['tanggal' => today()]);
        OutboundOrder::whereKey($this->out->outbound_id)->update(['tanggal' => today()->addDay()]);
        $page->call('resetMonitorFilters');
        $this->assertSame([$this->ready->outbound_id], $page->instance()->monitorRows->pluck('id')->all());
    }

    public function test_custom_range_is_inclusive_and_applied_only_after_confirmation(): void
    {
        OutboundOrder::whereKey($this->ready->outbound_id)->update(['tanggal' => '2025-01-01']);
        OutboundOrder::whereKey($this->out->outbound_id)->update(['tanggal' => '2025-01-31']);
        $page = Livewire::test(ScanGateOut::class)->call('openMonitorFilters')
            ->set('monitorDateDraft', 'custom')->set('monitorStartDraft', '2025-01-01')->set('monitorEndDraft', '2025-01-31');
        $this->assertSame(0, $page->instance()->monitorRows->total());
        $page->call('setPage', 2, 'monitorPage')->call('applyMonitorFilters')->assertHasNoErrors()
            ->assertSet('monitorDate', 'custom')->assertSet('paginators.monitorPage', 1)
            ->assertDispatched('close-modal', id: 'gate-monitor-filters');
        $this->assertSame(2, $page->instance()->monitorRows->total());
        $this->assertSame(2, $page->instance()->monitorCounts['all']);
        $page->call('openMonitorFilters')->set('monitorStartDraft', '2025-01-31')->call('applyMonitorFilters');
        $this->assertSame([$this->out->outbound_id], $page->instance()->monitorRows->pluck('id')->all());
        $page->call('openMonitorFilters')->set('monitorDateDraft', 'all')->call('openMonitorFilters')->assertSet('monitorDateDraft', 'custom');
        $page->call('resetMonitorFilters')->assertSet('monitorDate', 'last3')->assertSet('monitorStart', '')->assertSet('monitorEnd', '');
    }

    public function test_period_changes_and_reset_preserve_status_and_search(): void
    {
        $page = Livewire::test(ScanGateOut::class)->call('setMonitorStage', 'out')->set('monitorSearch', 'B-MON-1')
            ->call('openMonitorFilters')
            ->set('monitorDateDraft', 'last7')->call('applyMonitorFilters')
            ->assertSet('monitorStage', 'out')->assertSet('monitorSearch', 'B-MON-1')->assertSet('monitorDate', 'last7');
        $this->assertSame([$this->out->outbound_id], $page->instance()->monitorRows->pluck('id')->all());
        $page->call('resetMonitorPeriod')->assertSet('monitorDate', 'last3')
            ->assertSet('monitorStage', 'out')->assertSet('monitorSearch', 'B-MON-1');
        $this->assertSame([$this->out->outbound_id], $page->instance()->monitorRows->pluck('id')->all());
    }

    public function test_invalid_custom_range_keeps_the_current_filter_and_modal_open(): void
    {
        $page = Livewire::test(ScanGateOut::class)->call('openMonitorFilters')->set('monitorDateDraft', 'custom')
            ->set('monitorStartDraft', '2026-10-30')->set('monitorEndDraft', '2026-10-29')
            ->call('applyMonitorFilters')->assertHasErrors(['monitorEndDraft' => 'after_or_equal'])
            ->assertSet('monitorDate', 'last3')->assertNotDispatched('close-modal');
        $this->assertSame(2, $page->instance()->monitorRows->total());
        $page->set('monitorEndDraft', '')->call('applyMonitorFilters')->assertHasErrors(['monitorEndDraft' => 'required']);
        $page->set('monitorStartDraft', 'invalid')->set('monitorEndDraft', '2026-10-30')->call('applyMonitorFilters')->assertHasErrors(['monitorStartDraft' => 'date_format']);
    }

    public function test_desktop_period_dropdown_applies_presets_and_custom_range_without_opening_modal(): void
    {
        $page = Livewire::test(ScanGateOut::class)->call('setMonitorStage', 'out')->set('monitorSearch', 'B-MON-1');
        foreach (['last7', 'month', 'all', 'last3'] as $period) {
            $page->set('monitorDesktopDate', $period)->assertSet('monitorDate', $period)
                ->assertSet('monitorStage', 'out')->assertSet('monitorSearch', 'B-MON-1')->assertNotDispatched('open-modal');
        }
        $page->set('monitorDesktopDate', 'custom')->assertSet('monitorDate', 'last3')->assertNotDispatched('open-modal')
            ->set('monitorStartDraft', '2025-01-01')->set('monitorEndDraft', '2025-01-01')->call('applyMonitorFilters')
            ->assertHasNoErrors()->assertSet('monitorDate', 'custom')->assertSet('monitorDesktopDate', 'custom')
            ->assertSet('monitorStage', 'out')->assertNotDispatched('open-modal');
        $this->assertSame(0, $page->instance()->monitorRows->total());
        $page->call('resetMonitorFilters')->assertSet('monitorDesktopDate', 'last3')->assertSet('monitorDate', 'last3');
    }

    public function test_quick_period_switch_handles_month_end_and_preserves_status_and_search(): void
    {
        $this->travelTo(now()->setDate(2026, 3, 31)->setTime(10, 0));
        OutboundOrder::whereKey($this->ready->outbound_id)->update(['tanggal' => '2026-03-01']);
        OutboundOrder::whereKey($this->out->outbound_id)->update(['tanggal' => '2026-02-28']);
        $page = Livewire::test(ScanGateOut::class)->call('setPage', 2, 'monitorPage')
            ->call('selectMonitorPeriod', 'month')->assertSet('monitorDate', 'month')
            ->assertSet('monitorDesktopDate', 'month')->assertSet('paginators.monitorPage', 1);
        $this->assertSame([$this->ready->outbound_id], $page->instance()->monitorRows->pluck('id')->all());
        $this->assertSame(1, $page->instance()->monitorCounts['all']);
        $page->call('setMonitorStage', 'waiting')->set('monitorSearch', 'B-MON-0')
            ->call('selectMonitorPeriod', 'last7')->assertSet('monitorStage', 'waiting')->assertSet('monitorSearch', 'B-MON-0');
        $this->assertSame(0, $page->instance()->monitorRows->total());
        $page->call('selectMonitorPeriod', 'last3')->assertSet('monitorDate', 'last3');
        $this->assertSame(0, $page->instance()->monitorRows->total());
    }

    public function test_refresh_updates_live_counts_and_selected_detail(): void
    {
        $page = Livewire::test(ScanGateOut::class)->call('openMonitorOrder', $this->ready->outbound_id);
        $this->assertSame(1, $page->instance()->monitorCounts['waiting']);
        $this->ready->update(['picked_at' => now(), 'gateout_at' => now(), 'dus_aktual' => 1]);
        $this->ready->outboundOrder->update(['status' => 'selesai']);
        $page->call('refreshMonitor');
        $this->assertSame(0, $page->instance()->monitorCounts['waiting']);
        $this->assertSame(2, $page->instance()->monitorCounts['out']);
        $this->assertTrue($page->instance()->monitorSummary($page->instance()->monitorOrder)['complete']);
    }
}

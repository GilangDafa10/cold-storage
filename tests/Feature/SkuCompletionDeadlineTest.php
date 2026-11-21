<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundWork;
use App\Filament\Widgets\HomeOperationalWidget;
use App\Models\Cage;
use App\Models\Location;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Support\StockAuditTestCase;

class SkuCompletionDeadlineTest extends StockAuditTestCase
{
    private Product $temporary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-11-16 12:00:00', 'Asia/Jakarta'));
        $this->temporary = Product::create(['customer_id' => $this->customer->id,
            'kode' => 'BELUM DIKETAHUI', 'deskripsi' => 'BELUM DIKETAHUI', 'uom' => 'kg', 'is_temporary' => true]);
    }

    private function receivedCage(array $attributes = []): Cage
    {
        $receivedAt = $attributes['created_at'] ?? now();
        unset($attributes['created_at']);
        $cage = $this->cage($attributes);
        $cage->forceFill(['created_at' => $receivedAt])->save();

        return $cage->fresh();
    }

    public function test_deadline_uses_recorded_time_with_an_exact_24_hour_boundary(): void
    {
        $cage = $this->receivedCage(['product_id' => $this->temporary->id, 'tgl_masuk' => today()->subMonth(),
            'created_at' => now()->subHours(24)->addSecond()]);
        $this->assertFalse($cage->skuCompletionOverdue());
        $this->assertSame(1439, $cage->skuCompletionAgeMinutes());
        $this->travel(1)->seconds();
        $this->assertTrue($cage->skuCompletionOverdue());
        $this->assertSame(1440, $cage->skuCompletionAgeMinutes());
        $cage->created_at = now()->addMinute();
        $this->assertSame(0, $cage->skuCompletionAgeMinutes());
        $this->assertFalse($cage->skuCompletionOverdue());
        $cage->created_at = null;
        $this->assertNull($cage->skuCompletionAgeMinutes());
        $this->assertFalse($cage->skuCompletionOverdue());
    }

    public function test_both_lists_show_only_unfinished_active_skus_and_prioritize_oldest_receipts(): void
    {
        $recent = $this->receivedCage(['product_id' => $this->temporary->id, 'status' => 'PENDING', 'created_at' => now()->subHours(2)]);
        $old = $this->receivedCage(['product_id' => $this->temporary->id, 'status' => 'PARTIAL', 'created_at' => now()->subHours(25)]);
        $stored = $this->receivedCage(['product_id' => $this->temporary->id, 'created_at' => now()->subHours(24)]);
        $this->receivedCage(['product_id' => $this->temporary->id, 'status' => 'OUT', 'created_at' => now()->subDays(3)]);
        $this->receivedCage(['product_id' => $this->temporary->id, 'status' => 'PICKED', 'created_at' => now()->subDays(3)]);
        $this->receivedCage(['created_at' => now()->subDays(3)]);
        $expected = [$old->id, $stored->id, $recent->id];
        $page = Livewire::test(InboundWork::class)->call('openSkuReminder');
        $this->assertSame($expected, $page->instance()->incompleteSkuCages->modelKeys());
        $page->assertSee('SKU belum lengkap')->assertSee('25 jam sejak diterima')->assertSee('Lewat 24 jam')->assertSee('Sisa 22 jam');
        $home = Livewire::test(HomeOperationalWidget::class);
        $summary = $home->instance()->incompleteSkuSummary;
        $this->assertSame(3, $summary['total']);
        $this->assertSame(2, $summary['overdue']);
        $this->assertSame($expected, $summary['cages']->modelKeys());
        $home->assertSee('Lewat 24 jam')->assertDontSee('25 jam')->assertDontSee('Diterima 15/11/2026 11:00 WIB');
    }

    public function test_home_overdue_total_includes_records_beyond_the_five_visible_rows(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->receivedCage(['product_id' => $this->temporary->id, 'created_at' => now()->subHours(25 + $i)]);
        }
        $home = Livewire::test(HomeOperationalWidget::class)
            ->assertSee('Menampilkan 5 dari 7')
            ->assertSee('7 kasus perlu perhatian');
        $summary = $home->instance()->incompleteSkuSummary;
        $this->assertSame(7, $summary['total']);
        $this->assertSame(7, $summary['overdue']);
        $this->assertCount(5, $summary['cages']);
        $this->assertSame(31 * 60, $summary['cages']->first()->skuCompletionAgeMinutes());
        $this->assertSame(5, substr_count($home->html(), 'class="wms-home-attention-row"'));
        foreach ($summary['cages'] as $cage) {
            $home->assertSeeHtml('href="'.InboundWork::getUrl(['cage' => $cage->id]).'"');
        }
    }

    public function test_polling_updates_deadline_and_preserves_inbound_form_and_stock(): void
    {
        $cage = $this->receivedCage(['product_id' => $this->temporary->id, 'status' => 'PENDING',
            'created_at' => now()->subHours(24)->addSecond()]);
        $before = $this->stockSnapshot();
        $page = Livewire::test(InboundWork::class)->fillForm(['customer_id' => $this->customer->id,
            'product_id' => $this->product->id, 'truck_plate' => 'B 1234 XYZ', 'gross_kg' => 125])->call('openSkuReminder')
            ->assertDontSee('Lewat 24 jam');
        $home = Livewire::test(HomeOperationalWidget::class)->assertDontSee('Lewat 24 jam');
        $this->travel(2)->seconds();
        $page->call('refreshIncompleteSkus')->assertSee('Lewat 24 jam')
            ->assertSet('data.truck_plate', 'B 1234 XYZ')->assertSet('data.gross_kg', 125);
        $home->call('$refresh')->assertSee('Lewat 24 jam');
        $this->assertSame($before, $this->stockSnapshot());
        $this->assertSame('Normal', $cage->fresh()->stock_status);
        $cage->update(['product_id' => $this->product->id]);
        $page->call('refreshIncompleteSkus')->assertDontSee('Lewat 24 jam');
        $home->call('$refresh')->assertDontSee('Lewat 24 jam')->assertSee('Tidak ada kasus yang perlu ditindaklanjuti')->assertDontSeeHtml('class="wms-home-attention-row"');
    }

    public function test_header_badge_counts_cages_and_updates_after_each_completion(): void
    {
        $page = Livewire::test(InboundWork::class)->assertDontSeeHtml('wms-sku-reminder-trigger');
        $cages = collect([48, 30, 4])->map(fn ($hours) => $this->receivedCage([
            'product_id' => $this->temporary->id, 'created_at' => now()->subHours($hours),
        ]));
        $page->call('openSkuReminder')->assertSee('3 cage dengan SKU belum lengkap')->assertSee('Sisa 20 jam');
        $document = new \DOMDocument;
        $document->loadHTML($page->html(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//header//button[contains(@class,"wms-sku-reminder-trigger")]')->length);
        $this->assertSame(3, $xpath->query('//article[contains(@class,"wms-sku-reminder-row")]')->length);
        $this->assertSame(0, $xpath->query('//inbound-work//*[@aria-label="SKU perlu dilengkapi"]')->length);
        foreach ($cages as $index => $cage) {
            $page->callAction('completeSku', data: ['product_id' => $this->product->id], arguments: ['cage' => $cage->id])
                ->assertHasNoActionErrors()
                ->assertDontSeeHtml('wire:key="inbound-sku-cage-'.$cage->id.'"');
            $remaining = 2 - $index;
            $this->assertCount($remaining, $page->instance()->incompleteSkuCages);
            if ($remaining) {
                $page->assertSee($remaining.' cage dengan SKU belum lengkap');
            } else {
                $page->assertDontSeeHtml('wms-sku-reminder-trigger')->assertDontSeeHtml('wms-sku-reminder-panel');
            }
        }
    }

    public function test_reminder_loads_only_counts_when_closed_and_pages_oldest_five_when_open(): void
    {
        $cages = collect(range(1, 11))->map(fn ($index) => $this->receivedCage([
            'product_id' => $this->temporary->id, 'created_at' => now()->subHours($index),
        ]));
        $page = Livewire::test(InboundWork::class)->assertSee('11 cage dengan SKU belum lengkap');
        $this->assertCount(0, $page->instance()->incompleteSkuCages);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $page->call('refreshIncompleteSkus')->assertDontSeeHtml('class="wms-sku-reminder-row"');
        $queries = collect(DB::getQueryLog())->pluck('query')
            ->filter(fn ($sql) => str_contains($sql, '"cages"') && str_contains($sql, '"is_temporary"'));
        DB::disableQueryLog();
        $this->assertNotEmpty($queries);
        foreach ($queries as $sql) {
            $this->assertStringContainsString('count(*)', $sql);
        }
        $page->call('openSkuReminder')->assertSee('1–5 dari 11')->assertSet('skuReminderPage', 1);
        $expected = $cages->reverse()->values();
        $this->assertSame($expected->take(5)->pluck('id')->all(), $page->instance()->incompleteSkuCages->modelKeys());
        $page->call('changeSkuReminderPage', 1)->assertSee('6–10 dari 11');
        $this->assertSame($expected->slice(5, 5)->pluck('id')->all(), $page->instance()->incompleteSkuCages->modelKeys());
        $page->call('changeSkuReminderPage', 1)->assertSee('11–11 dari 11');
        $last = $expected->last();
        $page->callAction('completeSku', data: ['product_id' => $this->product->id], arguments: ['cage' => $last->id])
            ->assertHasNoActionErrors()->assertSee('6–10 dari 10')->assertSet('skuReminderPage', 2);
        $this->assertCount(5, $page->instance()->incompleteSkuCages);
        $page->call('changeSkuReminderPage', 1)->assertSet('skuReminderPage', 2)
            ->call('changeSkuReminderPage', -1)->assertSee('1–5 dari 10')
            ->call('changeSkuReminderPage', -1)->assertSet('skuReminderPage', 1);
        $page->set('skuReminderOpen', false)->call('refreshIncompleteSkus');
        $this->assertCount(0, $page->instance()->incompleteSkuCages);
        $page->call('openSkuReminder')->assertSee('1–5 dari 10');
        // Another operator resolves all cases while this dropdown is open.
        Cage::where('product_id', $this->temporary->id)->update(['product_id' => $this->product->id]);
        $page->call('refreshIncompleteSkus')->assertDontSeeHtml('wms-sku-reminder-trigger');
        $this->assertSame(0, $page->instance()->incompleteSkuCount);
        $this->assertFalse($page->get('skuReminderOpen'));
        $this->assertSame(1, $page->get('skuReminderPage'));
    }

    public function test_completion_refreshes_current_correction_form_and_preview_without_reloading(): void
    {
        $cage = $this->receivedCage(['product_id' => $this->temporary->id]);
        $page = Livewire::withQueryParams(['cage' => $cage->id])->test(InboundWork::class)
            ->assertSet('data.product_id', $this->temporary->id);
        $page->callAction('completeSku', data: ['product_id' => $this->product->id], arguments: ['cage' => $cage->id])
            ->assertHasNoActionErrors()->assertSet('data.product_id', $this->product->id)
            ->assertSet('data.planned_location_id', $cage->location_id);
        $this->assertSame($this->product->id, $cage->fresh()->product_id);
        $this->assertStringContainsString($this->product->kode, $page->instance()->labelPreview['product']);
        $this->assertSame($cage->location->kode, $page->instance()->labelPreview['location']);
        $this->assertCount(0, $page->instance()->incompleteSkuCages);
    }

    public function test_completion_refreshes_a_changed_pending_destination_in_the_correction_preview(): void
    {
        $destination = Location::create(['kode' => '5-01-01', 'chamber' => '5',
            'baris' => '01', 'kolom' => 1, 'kapasitas' => 10, 'status' => 'normal']);
        $cage = $this->receivedCage(['product_id' => $this->temporary->id, 'status' => 'PENDING',
            'location_id' => null, 'planned_location_id' => $destination->id, 'planned_location_code' => $destination->kode]);
        $otherDestination = Location::create(['kode' => '5-02-01', 'chamber' => '5',
            'baris' => '02', 'kolom' => 1, 'kapasitas' => 10, 'status' => 'normal']);
        $page = Livewire::withQueryParams(['cage' => $cage->id])->test(InboundWork::class);
        $destination->update(['status' => 'blocked']);
        $page->callAction('completeSku', data: ['product_id' => $this->product->id], arguments: ['cage' => $cage->id])
            ->assertHasNoActionErrors()->assertSet('data.planned_location_id', $otherDestination->id);
        $this->assertSame($otherDestination->kode, $page->instance()->labelPreview['location']);
        $this->assertSame($otherDestination->id, $cage->fresh()->planned_location_id);
        $this->assertNull($cage->fresh()->location_id);
    }

    public function test_completing_another_cage_preserves_the_new_receipt_draft(): void
    {
        $cage = $this->receivedCage(['product_id' => $this->temporary->id]);
        $page = Livewire::test(InboundWork::class)->fillForm(['customer_id' => $this->customer->id,
            'product_id' => $this->temporary->id, 'truck_plate' => 'B 1234 TEST', 'gross_kg' => 300]);
        $before = $page->get('data');
        $page->callAction('completeSku', data: ['product_id' => $this->product->id], arguments: ['cage' => $cage->id])
            ->assertHasNoActionErrors();
        $this->assertSame($before, $page->get('data'));
        $this->assertSame($this->product->id, $cage->fresh()->product_id);
    }

    public function test_scan_roles_cannot_open_the_sku_attention_widget(): void
    {
        foreach ([User::factory()->forkliftDriver()->create(), User::factory()->gateSecurity()->create()] as $user) {
            $this->actingAs($user);
            Livewire::test(HomeOperationalWidget::class)->assertForbidden();
        }
    }

    public function test_custom_deadline_is_consistent_in_model_dashboard_and_inbound(): void
    {
        \App\Models\Setting::current()->update(['sku_completion_hours' => 12]);
        $cage = $this->receivedCage(['product_id' => $this->temporary->id, 'created_at' => now()->subHours(12)->addSecond()]);
        $this->assertFalse($cage->skuCompletionOverdue());
        $this->travel(1)->seconds();
        $this->assertTrue($cage->skuCompletionOverdue());
        Livewire::test(InboundWork::class)->call('openSkuReminder')->assertSee('Lewat 12 jam')->assertSee('Lengkapi dalam 12 jam')->assertDontSee('Lewat 24 jam');
        $home = Livewire::test(HomeOperationalWidget::class)->assertSee('Lewat 12 jam');
        $this->assertSame(1, $home->instance()->incompleteSkuSummary['overdue']);
    }

}

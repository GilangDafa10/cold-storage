<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundWork;
use App\Filament\Widgets\AttentionWidget;
use App\Models\Cage;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Carbon;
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
        $page = Livewire::test(InboundWork::class);
        $this->assertSame($expected, $page->instance()->incompleteSkuCages->modelKeys());
        $page->assertSee('2 cage lewat 24 jam.')->assertSee('Umur penerimaan: 25 jam')->assertSee('Lewat 24 jam');
        $home = Livewire::test(AttentionWidget::class);
        $summary = $home->instance()->incompleteSkuSummary;
        $this->assertSame(3, $summary['total']);
        $this->assertSame(2, $summary['overdue']);
        $this->assertSame($expected, $summary['cages']->modelKeys());
        $home->assertSee('2 cage lewat 24 jam.')->assertSee('diterima 15/11/2026 11:00 WIB');
    }

    public function test_home_overdue_total_includes_records_beyond_the_five_visible_rows(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->receivedCage(['product_id' => $this->temporary->id, 'created_at' => now()->subHours(25 + $i)]);
        }
        $summary = Livewire::test(AttentionWidget::class)->instance()->incompleteSkuSummary;
        $this->assertSame(7, $summary['total']);
        $this->assertSame(7, $summary['overdue']);
        $this->assertCount(5, $summary['cages']);
        $this->assertSame(31 * 60, $summary['cages']->first()->skuCompletionAgeMinutes());
    }

    public function test_polling_updates_deadline_and_preserves_inbound_form_and_stock(): void
    {
        $cage = $this->receivedCage(['product_id' => $this->temporary->id, 'status' => 'PENDING',
            'created_at' => now()->subHours(24)->addSecond()]);
        $before = $this->stockSnapshot();
        $page = Livewire::test(InboundWork::class)->fillForm(['customer_id' => $this->customer->id,
            'product_id' => $this->product->id, 'truck_plate' => 'B 1234 XYZ', 'gross_kg' => 125])
            ->assertDontSee('Lewat 24 jam');
        $home = Livewire::test(AttentionWidget::class)->assertDontSee('Lewat 24 jam');
        $this->travel(2)->seconds();
        $page->call('refreshIncompleteSkus')->assertSee('Lewat 24 jam')
            ->assertSet('data.truck_plate', 'B 1234 XYZ')->assertSet('data.gross_kg', 125);
        $home->call('refreshSnapshot')->assertSee('Lewat 24 jam');
        $this->assertSame($before, $this->stockSnapshot());
        $this->assertSame('Normal', $cage->fresh()->stock_status);
        $cage->update(['product_id' => $this->product->id]);
        $page->call('refreshIncompleteSkus')->assertDontSee('Lewat 24 jam');
        $home->call('refreshSnapshot')->assertDontSee('Lewat 24 jam');
    }

    public function test_scan_roles_cannot_open_the_sku_attention_widget(): void
    {
        foreach ([User::factory()->forkliftDriver()->create(), User::factory()->gateSecurity()->create()] as $user) {
            $this->actingAs($user);
            Livewire::test(AttentionWidget::class)->assertForbidden();
        }
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\LogAktivitas;
use App\Filament\Widgets\ActivityTimelineWidget;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ActivityTimelineWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_shows_eight_latest_database_activities_with_real_reference_and_actor(): void
    {
        $this->travelTo('2026-10-20 14:00:00');
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $customer = Customer::create(['kode' => 'TEST', 'nama' => 'PT Uji']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $logs = collect();
        foreach (range(1, 10) as $index) {
            $logs->push(ActivityLog::create([
                'user_id' => $user->id, 'aksi' => 'inbound.buat_order', 'tabel' => 'inbound_orders',
                'record_id' => $order->id, 'waktu' => now()->subMinutes(10 - $index),
            ]));
        }
        Livewire::test(ActivityTimelineWidget::class)
            ->assertViewHas('activities', function ($activities) use ($logs, $order, $user) {
                $this->assertCount(8, $activities);
                $this->assertSame($logs->reverse()->take(8)->pluck('id')->values()->all(), $activities->pluck('id')->all());
                $this->assertSame($order->no, $activities->first()['subject']);
                $this->assertSame($user->name, $activities->first()['user']);

                return true;
            })
            ->assertSee('Buat Inbound Order')->assertSee($order->no)
            ->assertSee(LogAktivitas::getUrl(), false);
        $this->assertDatabaseCount('activity_logs', 10);
    }

    public function test_missing_and_unknown_sources_have_a_safe_fallback_and_refresh_reads_new_logs(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        ActivityLog::create(['user_id' => $user->id, 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => 9999, 'waktu' => now()]);
        ActivityLog::create(['user_id' => $user->id, 'aksi' => 'demo.showcase.v1', 'tabel' => 'users', 'record_id' => $user->id, 'waktu' => now()]);
        $widget = Livewire::test(ActivityTimelineWidget::class)->assertSee('Catatan #9999')->assertDontSee('demo.showcase.v1');
        ActivityLog::create(['user_id' => $user->id, 'aksi' => 'future.action', 'tabel' => 'missing_source_table', 'record_id' => 99, 'waktu' => now()]);
        $widget->call('$refresh')->assertSee('future.action')->assertSee('Catatan #99')
            ->assertViewHas('activities', fn ($activities) => $activities->first()['subject'] === 'Catatan #99');
        $this->assertDatabaseCount('activity_logs', 3);
    }

    public function test_empty_state_and_role_access_match_the_activity_log_page(): void
    {
        foreach ([User::factory()->admin()->create(), User::factory()->supervisor()->create()] as $user) {
            $this->actingAs($user);
            $this->assertTrue(ActivityTimelineWidget::canView());
            Livewire::test(ActivityTimelineWidget::class)->assertSee('Belum ada aktivitas tercatat.');
        }
        foreach ([User::factory()->forkliftDriver()->create(), User::factory()->gateSecurity()->create()] as $user) {
            $this->actingAs($user);
            $this->assertFalse(ActivityTimelineWidget::canView());
        }
    }
}

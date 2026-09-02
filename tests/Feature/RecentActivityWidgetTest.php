<?php

namespace Tests\Feature;

use App\Filament\Widgets\RecentActivityWidget;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RecentActivityWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_shows_latest_activity_first(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        ActivityLog::create(['user_id' => $user->id, 'aksi' => 'inbound.buat_cage', 'tabel' => 'cages', 'record_id' => 1, 'waktu' => now()->subHours(2)]);
        $latest = ActivityLog::create(['user_id' => $user->id, 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => 2, 'waktu' => now()]);

        Livewire::test(RecentActivityWidget::class)
            ->assertOk()
            ->assertSee('putaway.scan')
            ->assertSeeInOrder(['putaway.scan', 'inbound.buat_cage']);
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->gateSecurity()->create());

        $this->assertFalse(RecentActivityWidget::canView());
    }
}

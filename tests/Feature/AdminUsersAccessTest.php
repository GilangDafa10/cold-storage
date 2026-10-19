<?php

namespace Tests\Feature;

use App\Filament\Pages\LogAktivitas;
use App\Filament\Pages\Pengaturan;
use App\Filament\Resources\RateCardResource;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class AdminUsersAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_settings_contains_users_and_read_only_activity_log(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->get(UserResource::getUrl())->assertOk()->assertSee('Navigasi Pengaturan')->assertSee('Log Aktivitas')->assertDontSee('Tambah User');
        $this->get(LogAktivitas::getUrl())->assertOk();
        $this->get(Pengaturan::getUrl())->assertForbidden();
        $this->get(RateCardResource::getUrl())->assertForbidden();
        $this->get(UserResource::getUrl('create'))->assertForbidden();
        $this->get(UserResource::getUrl('edit', ['record' => $admin]))->assertForbidden();
    }

    public function test_admin_cannot_delete_self_other_admin_or_supervisor_even_by_direct_action(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $targets = [$admin, User::factory()->admin()->create(), User::factory()->supervisor()->create()];
        foreach ($targets as $target) {
            $this->assertFalse(Gate::allows('delete', $target));
            Livewire::test(ListUsers::class)->assertTableActionVisible('delete', $target)->assertTableActionDisabled('delete', $target)->callTableAction('delete', $target);
            $this->assertModelExists($target);
        }
        $this->assertFalse(Gate::allows('deleteAny', User::class));
    }

    public function test_admin_cannot_delete_operator_accounts_even_by_direct_action(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        foreach (['forklift_driver', 'gate_security'] as $role) {
            $target = User::factory()->create(['role' => $role]);
            $this->assertFalse(Gate::allows('delete', $target));
            Livewire::test(ListUsers::class)->assertTableActionDisabled('delete', $target)->callTableAction('delete', $target);
            $this->assertModelExists($target);
        }
    }

    public function test_supervisor_operator_deletion_keeps_activity_log_records(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $target = User::factory()->forkliftDriver()->create();
        $log = ActivityLog::create(['user_id' => $target->id, 'aksi' => 'outbound.pick', 'tabel' => 'picks', 'record_id' => 1, 'waktu' => now()]);
        Livewire::test(ListUsers::class)->callTableAction('delete', $target);
        $this->assertModelMissing($target);
        $this->assertModelExists($log);
        $this->assertNull($log->fresh()->user_id);
    }

    public function test_admin_cannot_change_protected_roles_or_reset_passwords(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        foreach ([User::factory()->supervisor()->create(), User::factory()->admin()->create(), User::factory()->forkliftDriver()->create()] as $target) {
            $this->assertFalse(Gate::allows('update', $target));
            Livewire::test(ListUsers::class)->assertTableActionHidden('edit', $target);
        }
    }
}

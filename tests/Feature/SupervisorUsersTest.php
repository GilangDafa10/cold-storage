<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Pengaturan;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SupervisorUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_tabs_use_normal_navigation_for_users(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        foreach ([UserResource::getUrl(), Pengaturan::getUrl()] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            preg_match('/<nav class="kent-module-navigation".*?<\/nav>/s', $html, $matches);
            $this->assertNotEmpty($matches);
            $this->assertStringContainsString(UserResource::getUrl(), $matches[0]);
            $this->assertStringNotContainsString('wire:navigate', $matches[0]);
        }
    }

    public function test_supervisor_cannot_delete_self_from_drawer_or_edit_page(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $other = User::factory()->admin()->create();
        $this->actingAs($supervisor);

        Livewire::test(ListUsers::class)
            ->assertTableActionDisabled('delete', $supervisor)
            ->assertTableActionEnabled('delete', $other)
            ->callTableAction('delete', $supervisor);
        $this->assertModelExists($supervisor);

        Livewire::test(EditUser::class, ['record' => $supervisor->id])
            ->assertActionVisible('delete')->assertActionDisabled('delete')->callAction('delete');
        $this->assertModelExists($supervisor);
    }

    public function test_supervisor_users_is_in_settings_and_displays_account_details(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $this->actingAs($supervisor);
        $user = User::factory()->create(['is_active' => false]);
        $this->assertSame('Pengaturan', UserResource::getNavigationGroup());
        $this->get(UserResource::getUrl())->assertOk()->assertSee('Navigasi Pengaturan')->assertDontSee('Jenis master data')
            ->assertSee('Users')->assertSee('Status')->assertSee('Last Activity')->assertSee('Joined At');
        Livewire::test(ListUsers::class)->assertCanSeeTableRecords([$user])->assertSee('Nonaktif')->assertSee('Belum tercatat')
            ->filterTable('is_active', '1')->assertCanNotSeeTableRecords([$user]);
    }

    public function test_supervisor_can_create_inactive_account_and_it_cannot_login(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        Livewire::test(CreateUser::class)->fillForm(['name' => 'QA Nonaktif', 'username' => 'qa-nonaktif', 'role' => 'forklift_driver', 'is_active' => false, 'password' => 'test-password', 'pda_pin' => '428615'])
            ->call('create')->assertHasNoFormErrors();
        $user = User::where('username', 'qa-nonaktif')->firstOrFail();
        $this->assertFalse($user->is_active);
        auth()->guard('web')->logout();
        Livewire::test(Login::class)->fillForm(['username' => 'qa-nonaktif', 'password' => 'test-password'])->call('authenticate')->assertHasErrors(['data.username']);
        $this->assertGuest();
    }

    public function test_reactivated_account_can_login_again(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $user = User::factory()->create(['is_active' => false]);
        $this->actingAs($supervisor);
        Livewire::test(EditUser::class, ['record' => $user->id])->fillForm(['is_active' => true])->call('save')->assertHasNoFormErrors();
        auth()->guard('web')->logout();
        Livewire::test(Login::class)->fillForm(['username' => $user->username, 'password' => 'password'])->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_inactive_existing_session_cannot_open_panel_or_pda_api(): void
    {
        $user = User::factory()->create(['is_active' => false, 'role' => 'forklift_driver']);
        $this->actingAs($user);
        $this->get('/cold-storage/admin/scan-pick')->assertForbidden();
        $this->actingAs($user);
        $this->getJson('/cold-storage/pda/api?device_id=539043f8-019f-4b97-84c4-0bdb87d4b451')->assertUnauthorized()->assertJsonPath('status', 'error');
    }

    public function test_activity_timestamp_tracks_authenticated_navigation_without_modifying_profile(): void
    {
        $this->travelTo(now()->startOfSecond());
        $user = User::factory()->supervisor()->create();
        $updated = $user->updated_at->toDateTimeString();
        $this->actingAs($user);
        $this->get(UserResource::getUrl())->assertOk();
        $first = $user->fresh()->last_activity_at;
        $this->assertNotNull($first);
        $this->travel(20)->seconds();
        $this->get(UserResource::getUrl())->assertOk();
        $this->assertTrue($first->equalTo($user->fresh()->last_activity_at));
        $this->travel(50)->seconds();
        $this->get(UserResource::getUrl())->assertOk();
        $this->assertTrue($user->fresh()->last_activity_at->gt($first));
        $this->assertSame($updated, $user->fresh()->updated_at->toDateTimeString());
    }

    public function test_supervisor_cannot_disable_own_account_and_admin_cannot_view_users(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        Livewire::test(EditUser::class, ['record' => $user->id])->fillForm(['is_active' => false])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($user->fresh()->is_active);
        $this->actingAs(User::factory()->admin()->create());
        $this->get(UserResource::getUrl())->assertForbidden();
    }
}

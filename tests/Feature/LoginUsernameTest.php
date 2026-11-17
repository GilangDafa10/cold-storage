<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Revisi P2-4: login dengan username + password (bukan email).
 */
class LoginUsernameTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_with_username_succeeds(): void
    {
        $user = User::factory()->create(['username' => 'budi']);

        Livewire::test(Login::class)
            ->fillForm(['username' => 'budi', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_is_not_case_sensitive_and_trims_spaces(): void
    {
        $user = User::factory()->create(['username' => 'budi']);

        Livewire::test(Login::class)
            ->fillForm(['username' => '  BuDi ', 'password' => 'password'])
            ->call('authenticate');

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_username_is_rejected_with_error_on_username_field(): void
    {
        User::factory()->create(['username' => 'budi']);

        Livewire::test(Login::class)
            ->fillForm(['username' => 'salah', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasErrors(['data.username'])
            ->assertNotified('Login gagal');

        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create(['username' => 'budi']);

        Livewire::test(Login::class)
            ->fillForm(['username' => 'budi', 'password' => 'bukan-password'])
            ->call('authenticate')
            ->assertHasErrors(['data.username'])
            ->assertNotified('Login gagal');

        $this->assertGuest();
    }

    public function test_numeric_password_remains_valid_when_the_account_has_a_different_pin(): void
    {
        $user = User::factory()->gateSecurity()->create(['password' => '123456', 'pda_pin' => '654321']);
        Livewire::test(Login::class)->fillForm(['username' => $user->username, 'password' => '123456'])
            ->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_missing_credentials_show_a_toast_and_do_not_authenticate(): void
    {
        Livewire::test(Login::class)->fillForm(['username' => '', 'password' => ''])
            ->call('authenticate')->assertHasFormErrors(['username' => 'required', 'password' => 'required'])
            ->assertNotified('Login gagal');

        $this->assertGuest();
    }

    public function test_email_can_no_longer_be_used_to_log_in(): void
    {
        $user = User::factory()->create(['username' => 'budi', 'email' => 'budi@example.com']);

        Livewire::test(Login::class)
            ->fillForm(['username' => 'budi@example.com', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasErrors(['data.username']);

        $this->assertGuest();
    }

    public function test_username_is_stored_lowercase(): void
    {
        $user = User::factory()->create(['username' => ' Andi.Kurnia ']);

        $this->assertSame('andi.kurnia', $user->fresh()->username);
    }

    public function test_user_form_requires_unique_case_insensitive_username_without_spaces(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        User::factory()->create(['username' => 'dedi']);

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'X', 'username' => 'DEDI', 'role' => UserRole::ADMIN->value, 'password' => 'rahasia123'])
            ->call('create')
            ->assertHasFormErrors(['username']);

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'X', 'username' => 'ada spasi', 'role' => UserRole::ADMIN->value, 'password' => 'rahasia123'])
            ->call('create')
            ->assertHasFormErrors(['username']);
    }

    public function test_user_can_be_created_without_email_and_edit_keeps_own_username(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Tanpa Email', 'username' => 'Tanpa.Email', 'role' => UserRole::GATE_SECURITY->value, 'password' => 'rahasia123', 'pda_pin' => '123456'])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('username', 'tanpa.email')->firstOrFail();
        $this->assertNull($user->email);

        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->fillForm(['name' => 'Nama Baru'])
            ->call('save')
            ->assertHasNoFormErrors();
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UserResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_create_user_via_resource_form_hashes_password(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Driver Satu',
                'username' => 'driver1',
                'email' => 'driver1@getcore.id',
                'role' => UserRole::FORKLIFT_DRIVER->value,
                'password' => 'rahasia123',
                'pda_pin' => '428615',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'driver1@getcore.id')->first();
        $this->assertNotNull($user);
        $this->assertSame(UserRole::FORKLIFT_DRIVER, $user->role);
        $this->assertTrue(Hash::check('rahasia123', $user->password));
        $this->assertTrue(Hash::check('428615', $user->pda_pin));
    }

    public function test_forklift_creation_requires_a_personal_pin(): void
    {
        Livewire::test(CreateUser::class)->fillForm([
            'name' => 'Driver Baru', 'username' => 'driverbaru',
            'role' => UserRole::FORKLIFT_DRIVER->value, 'password' => 'password-uji',
        ])->call('create')->assertHasFormErrors(['pda_pin' => 'required']);
        $this->assertDatabaseMissing('users', ['username' => 'driverbaru']);
    }

    public function test_editing_user_without_password_keeps_old_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('original')]);

        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->fillForm(['name' => 'Nama Baru', 'password' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();
        $this->assertSame('Nama Baru', $user->name);
        $this->assertTrue(Hash::check('original', $user->password));
    }

    public function test_editing_user_with_new_password_changes_it(): void
    {
        $user = User::factory()->create(['password' => Hash::make('original')]);

        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->fillForm(['password' => 'baru12345'])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();
        $this->assertTrue(Hash::check('baru12345', $user->password));
    }
}

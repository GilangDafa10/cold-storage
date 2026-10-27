<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MasterCreationPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_supervisor_and_designated_active_admin_can_create_master(): void
    {
        foreach (UserRole::cases() as $role) {
            foreach ([false, true] as $permission) {
                $user = User::factory()->create(['role' => $role, 'can_create_operational_master' => $permission]);
                $this->actingAs($user);
                $expected = $role === UserRole::SUPERVISOR || ($role === UserRole::ADMIN && $permission);
                $this->assertSame($expected, $user->can('create', Customer::class));
                $this->assertSame($expected, $user->can('create', Product::class));
                foreach ([CustomerResource::class, ProductResource::class] as $resource) {
                    $response = $this->get($resource::getUrl('create'));
                    $expected ? $response->assertOk() : $response->assertForbidden();
                }
                $user->update(['is_active' => false]);
                $this->assertFalse($user->fresh()->canCreateOperationalMaster());
            }
        }
    }

    public function test_supervisor_can_grant_and_revoke_permission_without_expanding_admin_role(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $admin = User::factory()->admin()->create();
        $this->actingAs($supervisor);
        Livewire::test(EditUser::class, ['record' => $admin->id])
            ->fillForm(['can_create_operational_master' => true])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($admin->fresh()->canCreateOperationalMaster());
        $this->assertFalse($admin->fresh()->role->canManageUsersAndRates());
        $this->assertFalse($admin->fresh()->role->canIssueInvoice());
        $this->actingAs($admin->fresh());
        $this->get('/cold-storage/admin/users/'.$admin->id.'/edit')->assertForbidden();
        $this->actingAs($supervisor);
        Livewire::test(EditUser::class, ['record' => $admin->id])
            ->fillForm(['can_create_operational_master' => false])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($admin->fresh()->canCreateOperationalMaster());
    }

    public function test_customer_punctuation_and_case_duplicates_are_rejected_and_history_stays(): void
    {
        $customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Sumber Boga']);
        try {
            Customer::create(['kode' => 'C2', 'nama' => ' pt.  SUMBER BOGA ']);
            $this->fail('Duplicate customer was accepted');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('nama', $error->errors());
        }
        $this->assertSame('PT Sumber Boga', $customer->fresh()->nama);
        $this->assertSame(1, Customer::count());
    }

    public function test_sku_uniqueness_is_case_insensitive_and_scoped_to_customer(): void
    {
        $a = Customer::create(['kode' => 'A', 'nama' => 'PT A']);
        $b = Customer::create(['kode' => 'B', 'nama' => 'PT B']);
        Product::create(['customer_id' => $a->id, 'kode' => 'SKU-01', 'deskripsi' => 'Ikan', 'uom' => 'kg']);
        Product::create(['customer_id' => $b->id, 'kode' => 'sku-01', 'deskripsi' => 'Ikan', 'uom' => 'kg']);
        $this->assertSame(2, Product::count());
        $this->expectException(ValidationException::class);
        Product::create(['customer_id' => $a->id, 'kode' => ' sku-01 ', 'deskripsi' => 'Ikan', 'uom' => 'kg']);
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundHub;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\CageResource;
use App\Filament\Resources\CageResource\Pages\ListCages;
use App\Filament\Resources\InboundOrderResource;
use App\Filament\Resources\InboundOrderResource\Pages\ListInboundOrders;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Tests\TestCase;

class InboundNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_gets_one_inbound_sidebar_item_that_opens_orders(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $group = collect(filament()->getNavigation())->first(fn ($group) => $group->getLabel() === 'Inbound');
        $items = Collection::make($group->getItems());

        $this->assertCount(1, $items);
        $this->assertSame('Inbound', $items->first()->getLabel());
        $this->assertSame(InboundOrderResource::getUrl('index'), $items->first()->getUrl());
    }

    public function test_forklift_driver_gets_one_inbound_sidebar_item_that_opens_putaway(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());

        $group = collect(filament()->getNavigation())->first(fn ($group) => $group->getLabel() === 'Inbound');
        $items = Collection::make($group->getItems());

        $this->assertCount(1, $items);
        $this->assertSame('Inbound', $items->first()->getLabel());
        $this->assertSame(ScanPutaway::getUrl(), $items->first()->getUrl());
    }

    public function test_admin_sees_three_inbound_tabs_on_each_list_surface(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach ([ListInboundOrders::class, ScanPutaway::class, ListCages::class] as $page) {
            Livewire::test($page)
                ->assertSee('Inbound Order & Penimbangan')
                ->assertSee('Konfirmasi Peletakan')
                ->assertSee('Daftar Cage');
        }
    }

    public function test_forklift_driver_only_sees_the_putaway_tab(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());

        Livewire::test(ScanPutaway::class)
            ->assertDontSee('Inbound Order & Penimbangan')
            ->assertSee('Konfirmasi Peletakan')
            ->assertDontSee('Daftar Cage');
    }

    public function test_old_pages_stay_hidden_from_sidebar_but_keep_their_routes(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $this->assertFalse(InboundOrderResource::shouldRegisterNavigation());
        $this->assertFalse(ScanPutaway::shouldRegisterNavigation());
        $this->assertFalse(CageResource::shouldRegisterNavigation());

        $this->get(InboundOrderResource::getUrl('index'))->assertOk();
        $this->get(ScanPutaway::getUrl())->assertOk();
        $this->get(CageResource::getUrl('index'))->assertOk();
    }

    public function test_hub_redirects_each_role_to_its_allowed_landing_page(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get(InboundHub::getUrl())->assertRedirect(InboundOrderResource::getUrl('index'));

        auth()->logout();
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->get(InboundHub::getUrl())->assertRedirect(ScanPutaway::getUrl());
    }
}

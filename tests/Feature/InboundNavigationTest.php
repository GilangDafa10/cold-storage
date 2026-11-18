<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundData;
use App\Filament\Pages\InboundHub;
use App\Filament\Pages\InboundWork;
use App\Filament\Pages\MoveCage;
use App\Filament\Pages\RoomMap;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\CageResource;
use App\Filament\Resources\InboundOrderResource;
use App\Filament\Resources\InboundOrderResource\Pages\ListInboundOrders;
use App\Models\User;
use App\UserRole;
use DOMDocument;
use DOMNodeList;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InboundNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_gets_one_inbound_sidebar_item_that_opens_work(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $group = collect(filament()->getNavigation())->first(fn ($group) => $group->getLabel() === 'Inbound');
        $items = Collection::make($group->getItems());

        $this->assertCount(1, $items);
        $this->assertSame('Inbound', $items->first()->getLabel());
        $this->assertSame(InboundWork::getUrl(), $items->first()->getUrl());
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

    public function test_admin_sees_work_and_data_tabs_inside_inbound(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach ([ListInboundOrders::class, InboundWork::class] as $page) {
            Livewire::test($page)
                ->assertSee('Proses')->assertSee('Daftar Transaksi')
                ->assertDontSee('Konfirmasi Peletakan')
                ->assertDontSee('Daftar Cage')
                ->assertDontSee('data-testid="warehouse-tabs"', false);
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

    public function test_orders_remain_grouped_while_cage_is_listed_under_warehouse(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $this->assertFalse(InboundOrderResource::shouldRegisterNavigation());
        $this->assertFalse(ScanPutaway::shouldRegisterNavigation());
        $this->assertFalse(CageResource::shouldRegisterNavigation());
        $this->assertTrue(RoomMap::shouldRegisterNavigation());

        $this->get(InboundOrderResource::getUrl('index'))->assertOk();
        $this->get(ScanPutaway::getUrl())->assertOk();
        $this->get(CageResource::getUrl('index'))->assertOk();
    }

    public function test_hub_redirects_each_role_to_its_allowed_landing_page(): void
    {
        $this->withSession(['pda_device_id' => (string) Str::uuid()]);
        $this->actingAs(User::factory()->admin()->create());
        $this->get(InboundHub::getUrl())->assertRedirect(InboundWork::getUrl());

        auth()->logout();
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->get(InboundHub::getUrl())->assertRedirect(ScanPutaway::getUrl());
    }

    #[DataProvider('backOfficeTabProvider')]
    public function test_rendered_inbound_tabs_have_valid_states_on_each_page(UserRole $role, string $active): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $urls = [
            'work' => InboundWork::getUrl(),
            'orders' => InboundData::getUrl(),
        ];

        $response = $this->get($urls[$active])->assertOk();

        $this->assertInboundTabStates($response->getContent(), array_values($urls), $urls[$active]);
    }

    public static function backOfficeTabProvider(): array
    {
        $cases = [];
        foreach ([UserRole::ADMIN, UserRole::SUPERVISOR] as $role) {
            foreach (['orders', 'work'] as $active) {
                $cases[$role->value.' '.$active] = [$role, $active];
            }
        }

        return $cases;
    }

    public function test_driver_has_one_active_putaway_tab_and_cannot_open_back_office_routes(): void
    {
        $this->withSession(['pda_device_id' => (string) Str::uuid()]);
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $url = ScanPutaway::getUrl();

        $response = $this->get($url)->assertOk();
        $this->assertInboundTabStates($response->getContent(), [$url], $url);
        $this->get(InboundOrderResource::getUrl('index'))->assertForbidden();
        $this->get(InboundWork::getUrl())->assertForbidden();
        $this->get(CageResource::getUrl('index'))->assertForbidden();
    }

    public function test_gate_security_cannot_open_inbound_routes(): void
    {
        $this->actingAs(User::factory()->gateSecurity()->create());

        foreach ([InboundWork::getUrl(), InboundHub::getUrl(), InboundOrderResource::getUrl('index'), ScanPutaway::getUrl(), CageResource::getUrl('index'), RoomMap::getUrl(), MoveCage::getUrl()] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    #[DataProvider('moduleAccessProvider')]
    public function test_independent_modules_follow_existing_access_rules(UserRole $role, bool $cage, bool $warehouse): void
    {
        $this->withSession(['pda_device_id' => (string) Str::uuid()]);
        $this->actingAs(User::factory()->create(['role' => $role]));
        $groups = collect(filament()->getNavigation())->keyBy(fn ($group) => $group->getLabel());
        $this->assertFalse($groups->has('Cage'));
        $this->assertSame($warehouse, $groups->has('Warehouse'));
        if ($cage) {
            $this->get(CageResource::getUrl('index'))->assertOk()->assertDontSee('data-testid="inbound-tabs"', false);
        }
        if ($warehouse) {
            $urls = $cage ? [RoomMap::getUrl(), MoveCage::getUrl(), CageResource::getUrl('index')] : [RoomMap::getUrl(), MoveCage::getUrl()];
            foreach ($urls as $url) {
                $response = $this->get($url)->assertOk()->assertDontSee('data-testid="inbound-tabs"', false);
                $this->assertInboundTabStates($response->getContent(), $urls, $url, 'warehouse-tabs');
                $this->assertStringContainsString('Warehouse', $response->getContent());
            }
        }
    }

    public static function moduleAccessProvider(): array
    {
        return [
            'Admin' => [UserRole::ADMIN, true, true],
            'Supervisor' => [UserRole::SUPERVISOR, true, true],
            'Forklift' => [UserRole::FORKLIFT_DRIVER, false, true],
            'Gate' => [UserRole::GATE_SECURITY, false, false],
        ];
    }

    private function assertInboundTabStates(string $html, array $expectedUrls, string $activeUrl, string $testId = 'inbound-tabs'): void
    {
        $tabs = $this->inboundTabs($html, $testId);
        $this->assertCount(count($expectedUrls), $tabs);
        $actualUrls = [];
        $selectedCount = 0;
        $currentCount = 0;

        foreach ($tabs as $tab) {
            $url = $tab->getAttribute('href');
            $actualUrls[] = $url;
            $isActive = $url === $activeUrl;
            $this->assertSame($isActive ? 'true' : 'false', $tab->getAttribute('aria-selected'), $url);
            $this->assertSame($isActive, $tab->hasAttribute('aria-current'), $url);
            if ($isActive) {
                $this->assertSame('page', $tab->getAttribute('aria-current'));
            }
            $this->assertSame($isActive, in_array('fi-active', explode(' ', $tab->getAttribute('class')), true));
            $this->assertTrue($tab->hasAttribute('wire:navigate'));
            $selectedCount += $tab->getAttribute('aria-selected') === 'true' ? 1 : 0;
            $currentCount += $tab->hasAttribute('aria-current') ? 1 : 0;
        }

        $this->assertSame($expectedUrls, $actualUrls);
        $this->assertSame(1, $selectedCount);
        $this->assertSame(1, $currentCount);
    }

    private function inboundTabs(string $html, string $testId = 'inbound-tabs'): DOMNodeList
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $xpath = new DOMXPath($dom);
        $nav = $xpath->query('//nav[@data-testid="'.$testId.'"]');
        $this->assertCount(1, $nav);

        return $xpath->query('.//a[@role="tab"]', $nav->item(0));
    }
}

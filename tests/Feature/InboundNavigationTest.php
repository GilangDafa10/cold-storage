<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundHub;
use App\Filament\Pages\MoveCage;
use App\Filament\Pages\RoomMap;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\CageResource;
use App\Filament\Resources\CageResource\Pages\ListCages;
use App\Filament\Resources\InboundOrderResource;
use App\Filament\Resources\InboundOrderResource\Pages\ListInboundOrders;
use App\Models\User;
use App\UserRole;
use DOMDocument;
use DOMNodeList;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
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

    #[DataProvider('backOfficeTabProvider')]
    public function test_rendered_inbound_tabs_have_valid_states_on_each_page(UserRole $role, string $active): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $urls = [
            'orders' => InboundOrderResource::getUrl('index'),
            'putaway' => ScanPutaway::getUrl(),
            'cages' => CageResource::getUrl('index'),
            'map' => RoomMap::getUrl(),
            'move' => MoveCage::getUrl(),
        ];

        $response = $this->get($urls[$active])->assertOk();

        $this->assertInboundTabStates($response->getContent(), array_values($urls), $urls[$active]);
    }

    public static function backOfficeTabProvider(): array
    {
        $cases = [];
        foreach ([UserRole::ADMIN, UserRole::SUPERVISOR] as $role) {
            foreach (['orders', 'putaway', 'cages', 'map', 'move'] as $active) {
                $cases[$role->value.' '.$active] = [$role, $active];
            }
        }

        return $cases;
    }

    public function test_driver_has_one_active_putaway_tab_and_cannot_open_back_office_routes(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $url = ScanPutaway::getUrl();

        $response = $this->get($url)->assertOk();
        $this->assertInboundTabStates($response->getContent(), [$url, RoomMap::getUrl(), MoveCage::getUrl()], $url);
        $this->get(InboundOrderResource::getUrl('index'))->assertForbidden();
        $this->get(CageResource::getUrl('index'))->assertForbidden();
    }

    public function test_gate_security_cannot_open_inbound_routes(): void
    {
        $this->actingAs(User::factory()->gateSecurity()->create());

        foreach ([InboundHub::getUrl(), InboundOrderResource::getUrl('index'), ScanPutaway::getUrl(), CageResource::getUrl('index')] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    private function assertInboundTabStates(string $html, array $expectedUrls, string $activeUrl): void
    {
        $tabs = $this->inboundTabs($html);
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

    private function inboundTabs(string $html): DOMNodeList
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
        $nav = $xpath->query('//nav[@data-testid="inbound-tabs"]');
        $this->assertCount(1, $nav);

        return $xpath->query('.//a[@role="tab"]', $nav->item(0));
    }
}

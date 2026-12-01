<?php

namespace Tests\Feature;

use App\Filament\Pages;
use App\Filament\Resources;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkspacePresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_operational_tabs_and_report_render_a_description_below_the_page_title(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        foreach ([
            Pages\OutboundWork::class,
            Pages\OutboundCepat::class,
            Pages\OutboundData::class,
            Pages\InboundWork::class,
            Pages\InboundData::class,
            Pages\WarehouseStock::class,
            Pages\LaporanOutbound::class,
        ] as $page) {
            $html = $this->get($page::getUrl())->assertOk()->getContent();
            $document = new \DOMDocument;
            $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $description = (new \DOMXPath($document))->query('//header//h1/following-sibling::*[1][self::p and normalize-space()]');

            $this->assertCount(1, $description, $page);
        }
    }

    public function test_resource_lists_and_grouped_create_forms_render_in_the_workspace(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        foreach ([
            Resources\CustomerResource::class,
            Resources\ProductResource::class,
            Resources\PalletTypeResource::class,
            Resources\LocationResource::class,
            Resources\CageAssetResource::class,
            Resources\PricingTypeResource::class,
            Resources\RateCardResource::class,
            Resources\UserResource::class,
        ] as $resource) {
            foreach (['index', 'create'] as $page) {
                $this->get($resource::getUrl($page))->assertOk()
                    ->assertSee('wms-workspace-screen', false);
            }
        }

        $this->get(Resources\OutboundOrderResource::getUrl('index'))->assertOk();
        $this->get(Resources\OutboundOrderResource::getUrl('create'))->assertRedirect(Pages\OutboundWork::getUrl());
        $this->get(Pages\OutboundWork::getUrl())->assertOk()->assertSee('wms-workspace-screen', false);
        $this->get(Resources\InvoiceResource::getUrl())->assertOk()
            ->assertSee('wms-workspace-screen', false);
    }

    public function test_reports_and_settings_share_the_workspace_without_changing_home(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        foreach ([
            Pages\LaporanStockByLocation::class,
            Pages\LaporanInbound::class,
            Pages\LaporanOutbound::class,
            Pages\LaporanAgingStock::class,
            Pages\LaporanOkupansi::class,
            Pages\LaporanMovementLog::class,
            Pages\LaporanPiutang::class,
            Pages\LaporanJatuhTempoPeriode::class,
            Pages\Pengaturan::class,
            Pages\LogAktivitas::class,
        ] as $page) {
            $this->get($page::getUrl())->assertOk()
                ->assertSee('wms-workspace-screen', false);
        }

        $this->get(Pages\PickList::getUrl())->assertRedirect(Pages\OutboundWork::getUrl());
        $this->get(Pages\Dashboard::getUrl())->assertOk()
            ->assertDontSee('wms-workspace-screen', false);
    }

    public function test_scanner_workspaces_keep_role_specific_content_and_the_shared_scan_input(): void
    {
        $this->withSession(['pda_device_id' => (string) Str::uuid()]);
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->get(Pages\ScanPick::getUrl())->assertOk()
            ->assertSee('wms-scan-workspace', false)
            ->assertSee('id="barcode-scan-input"', false)
            ->assertDontSee('Generate Pick List');

        $this->get(Pages\ScanGateOut::getUrl())->assertForbidden();

        $this->actingAs(User::factory()->gateSecurity()->create());
        $this->get(Pages\ScanGateOut::getUrl())->assertOk()
            ->assertSee('Pantauan Keluar')
            ->assertDontSee('id="barcode-scan-input"', false);
        $this->get(Pages\ScanPick::getUrl())->assertForbidden();
    }

    public function test_login_keeps_the_authentication_form_and_mobile_brand_identity(): void
    {
        $this->get('/cold-storage/login')->assertOk()
            ->assertSee('wms-login-form__brand', false)
            ->assertSee('login-warehouse-20261026.webp', false)
            ->assertDontSee('Login berdasarkan role')
            ->assertSee('await $wire.authenticate(await window.readPdaLoginDevice())', false)
            ->assertSee('data.username', false)
            ->assertDontSee('wms-workspace-screen', false);
    }
}

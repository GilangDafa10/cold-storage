<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ScanPutaway;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class FrontendAssetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_loads_one_versioned_stylesheet_instead_of_public_source_files(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $html = $this->get(Dashboard::getUrl())->assertOk()->getContent();

        $this->assertOnePanelStylesheet($html);
        $this->assertStringNotContainsString('css/wms/admin-shell.css', $html);
        $this->assertStringNotContainsString('css/wms/inbound.css', $html);
        $this->assertStringNotContainsString('.fi-ta-actions-cell {', $html);
        $this->assertStringContainsString('.wms-putaway', $this->compiledPanelCss());
    }

    public function test_driver_and_login_keep_the_same_asset_pipeline(): void
    {
        $this->withSession(['pda_device_id' => (string) Str::uuid()]);
        $this->assertOnePanelStylesheet($this->get('/cold-storage/login')->assertOk()->getContent());

        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->assertOnePanelStylesheet($this->get(ScanPutaway::getUrl())->assertOk()->getContent());
    }

    public function test_runtime_asset_origin_is_preserved_for_stylesheet_and_sidebar_logo(): void
    {
        URL::useAssetOrigin('https://example.test/cold-storage');
        $this->actingAs(User::factory()->supervisor()->create());

        $this->get(Dashboard::getUrl())->assertOk()
            ->assertSee('https://example.test/cold-storage/build/assets/admin-', false)
            ->assertSee('--wms-brand-logo: url("https://example.test/cold-storage/images/logo-pt-kent.png")', false);
    }

    private function assertOnePanelStylesheet(string $html): void
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $links = (new DOMXPath($document))->query('//link[@rel="stylesheet" and contains(@href, "/build/assets/admin-")]');
        $this->assertCount(1, $links);
        $this->assertStringContainsString('.css', $links->item(0)->getAttribute('href'));
    }
}

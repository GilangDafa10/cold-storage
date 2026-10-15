<?php

namespace Tests\Feature;

use App\Filament\Pages\ScanGateOut;
use App\Filament\Pages\ScanPick;
use App\Filament\Pages\ScanPutaway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationalTerminologyTest extends TestCase
{
    use RefreshDatabase;

    public function test_operational_pages_use_confirmation_names_without_changing_routes(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $this->assertSame('scan-putaway', ScanPutaway::getSlug());
        $this->assertSame('scan-pick', ScanPick::getSlug());
        $this->assertSame('scan-gate-out', ScanGateOut::getSlug());

        $this->get(ScanPutaway::getUrl())
            ->assertSuccessful()
            ->assertSee('Konfirmasi Peletakan')
            ->assertSee('Menunggu Peletakan');

        $this->get(ScanPick::getUrl())
            ->assertSuccessful()
            ->assertSee('Konfirmasi Pengambilan')
            ->assertSee('Menunggu Pengambilan');

        $this->get(ScanGateOut::getUrl())
            ->assertSuccessful()
            ->assertSee('Konfirmasi Keluar Gudang')
            ->assertSee('Menunggu Konfirmasi Keluar Gudang');
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Resources\CageAssetResource\Pages\ListCageAssets;
use App\Models\CageAsset;
use App\Models\PalletType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Revisi P0 Item 1 (2026-09-22): identitas cage jadi ASET PERMANEN,
 * didaftarkan lewat Master Data "Cage Asset" -- ini resource barunya
 * (CRUD + action header "Generate Massal", kebutuhan eksplisit user
 * untuk instalasi awal / tambah armada cage sekaligus banyak).
 */
class CageAssetResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_label_download_has_pdf_attachment_headers_and_inline_preview_still_works(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $pallet = PalletType::create(['nama' => 'Pallet Uji', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'PDF-0001', 'barcode' => 'PDF-0001', 'pallet_type_id' => $pallet->id]);

        $download = $this->get(route('cage-assets.label', ['cageAsset' => $asset->id, 'download' => 1]))->assertOk();
        $download->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment;', $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('label-PDF-0001.pdf', $download->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $download->getContent());

        $inline = $this->get(route('cage-assets.label', $asset))->assertOk();
        $inline->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('inline;', $inline->headers->get('Content-Disposition'));
        $previewUrl = route('cage-assets.label', ['cageAsset' => $asset, 'preview' => 1]);
        $this->get($previewUrl)->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8')
            ->assertSee('PDF-0001')->assertSee('preview-width');
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->get($previewUrl)->assertForbidden();
    }

    public function test_generate_massal_creates_sequential_kode_per_pallet_type(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $pt = PalletType::create(['nama' => 'Test Pallet', 'letter_prefix' => 'C', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);

        Livewire::test(ListCageAssets::class)
            ->callAction('generateMassal', data: ['pallet_type_id' => $pt->id, 'jumlah' => 3]);

        $this->assertSame(3, CageAsset::where('pallet_type_id', $pt->id)->count());
        $this->assertSame(
            ['C00001', 'C00002', 'C00003'],
            CageAsset::where('pallet_type_id', $pt->id)->orderBy('kode')->pluck('kode')->all(),
        );
    }

    /**
     * Sequence per HURUF (per jenis palet), bukan global -- generate massal
     * untuk jenis palet kedua tidak boleh melanjutkan nomor jenis palet
     * pertama.
     */
    public function test_generate_massal_sequence_resets_per_pallet_type(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $ptA = PalletType::create(['nama' => 'Palet A', 'letter_prefix' => 'A', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);
        $ptB = PalletType::create(['nama' => 'Palet B', 'letter_prefix' => 'B', 'asset_code_prefix' => 'P', 'tare_kg' => 15]);

        Livewire::test(ListCageAssets::class)
            ->callAction('generateMassal', data: ['pallet_type_id' => $ptA->id, 'jumlah' => 2]);
        Livewire::test(ListCageAssets::class)
            ->callAction('generateMassal', data: ['pallet_type_id' => $ptB->id, 'jumlah' => 2]);

        $this->assertSame(['C00001', 'C00002'], CageAsset::where('pallet_type_id', $ptA->id)->orderBy('kode')->pluck('kode')->all());
        $this->assertSame(['P00001', 'P00002'], CageAsset::where('pallet_type_id', $ptB->id)->orderBy('kode')->pluck('kode')->all());
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Imports\CageAssetImporter;
use App\Models\CageAsset;
use App\Models\PalletType;
use App\Models\User;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Revisi P0 Item 1 §10 (2026-09-23): migrasi nomor cage fisik lama (Excel,
 * 001-019) ke Cage Asset baru. Coverage lewat API publik
 * Importer::__invoke() -- pola sama persis LocationImporterTest, lihat
 * komentar di sana untuk alasan tabel imports/exports harus di-publish
 * manual.
 */
class CageAssetImporterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    protected function makeImporter(): CageAssetImporter
    {
        $import = Import::create([
            'file_name' => 'test.csv',
            'file_path' => 'test.csv',
            'importer' => CageAssetImporter::class,
            'total_rows' => 1,
            'user_id' => auth()->id(),
        ]);

        $columnMap = ['nomor_lama' => 'nomor_lama', 'jenis_palet' => 'jenis_palet'];

        return new CageAssetImporter($import, $columnMap, []);
    }

    public function test_new_nomor_lama_creates_cage_asset_with_generated_kode(): void
    {
        $pallet = PalletType::create(['nama' => 'Palet Kayu Standar', 'letter_prefix' => 'A', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);

        $importer = $this->makeImporter();
        $importer(['nomor_lama' => '001', 'jenis_palet' => 'Palet Kayu Standar']);

        $this->assertSame(1, CageAsset::count());
        $asset = CageAsset::firstOrFail();
        $this->assertSame('001', $asset->nomor_lama);
        $this->assertSame($pallet->id, $asset->pallet_type_id);
        $this->assertSame('C00001', $asset->kode, 'kode HARUS digenerate sistem, bukan dari CSV');
        $this->assertSame('C00001', $asset->barcode);
    }

    public function test_multiple_rows_get_sequential_kode(): void
    {
        PalletType::create(['nama' => 'Palet Kayu Standar', 'letter_prefix' => 'A', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);

        $importer = $this->makeImporter();
        $importer(['nomor_lama' => '001', 'jenis_palet' => 'Palet Kayu Standar']);
        $importer(['nomor_lama' => '002', 'jenis_palet' => 'Palet Kayu Standar']);
        $importer(['nomor_lama' => '003', 'jenis_palet' => 'Palet Kayu Standar']);

        $this->assertSame(
            ['C00001', 'C00002', 'C00003'],
            CageAsset::orderBy('kode')->pluck('kode')->all(),
        );
    }

    public function test_reimporting_same_nomor_lama_does_not_duplicate_or_regenerate_kode(): void
    {
        $pallet = PalletType::create(['nama' => 'Palet Kayu Standar', 'letter_prefix' => 'A', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);
        $otherPallet = PalletType::create(['nama' => 'Palet Plastik', 'letter_prefix' => 'B', 'asset_code_prefix' => 'P', 'tare_kg' => 15]);

        $importer = $this->makeImporter();
        $importer(['nomor_lama' => '001', 'jenis_palet' => 'Palet Kayu Standar']);

        $original = CageAsset::firstOrFail();

        // Upload ulang CSV yang sama (baris nomor_lama sama) -- bahkan
        // dengan jenis palet yang beda di CSV kedua, TIDAK boleh mengubah
        // pallet_type_id/kode aset yang sudah ada (lihat komentar
        // CageAssetImporter::beforeSave()).
        $importer2 = $this->makeImporter();
        $importer2(['nomor_lama' => '001', 'jenis_palet' => 'Palet Plastik']);

        $this->assertSame(1, CageAsset::count(), 'tidak boleh duplikat untuk nomor_lama yang sama');

        $original->refresh();
        $this->assertSame('C00001', $original->kode, 'kode tidak boleh berubah/digenerate ulang');
        $this->assertSame($pallet->id, $original->pallet_type_id, 'jenis palet aset yang sudah ada tidak boleh ikut berubah dari CSV');
        $this->assertNotSame($otherPallet->id, $original->pallet_type_id);
    }

    public function test_unknown_jenis_palet_fails_validation(): void
    {
        PalletType::create(['nama' => 'Palet Kayu Standar', 'letter_prefix' => 'A', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);

        $importer = $this->makeImporter();

        $this->expectException(ValidationException::class);

        $importer(['nomor_lama' => '099', 'jenis_palet' => 'Jenis Palet Yang Tidak Ada']);
    }

    public function test_pallet_type_without_letter_prefix_fails_clearly_instead_of_generating_bad_kode(): void
    {
        PalletType::create(['nama' => 'Palet Belum Dikode', 'tare_kg' => 20]);

        $importer = $this->makeImporter();

        try {
            $importer(['nomor_lama' => '005', 'jenis_palet' => 'Palet Belum Dikode']);
            $this->fail('Harusnya melempar InvalidArgumentException karena letter_prefix belum diisi.');
        } catch (ValidationException $e) {
            // expected
        }

        $this->assertSame(0, CageAsset::count(), 'tidak boleh ada baris cage_asset setengah jadi (tanpa kode) yang tersimpan');
    }
}

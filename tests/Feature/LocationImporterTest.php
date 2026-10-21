<?php

namespace Tests\Feature;

use App\Filament\Imports\LocationImporter;
use App\Models\Location;
use App\Models\User;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Coverage of LocationImporter lewat API publik Importer::__invoke() (yang
 * dipanggil job queue Filament sungguhan) — bukan nyimulasi seluruh alur
 * upload CSV di Livewire (mesin Filament sendiri, sudah diuji upstream).
 *
 * Catatan penting: fitur import/export Filament butuh tabel `imports`,
 * `exports`, `failed_import_rows` yang TIDAK auto-migrate (Spatie
 * package-tools defaultnya `runsMigrations = false`) -- harus di-publish
 * manual (`vendor:publish --tag=filament-actions-migrations`). Ini baru
 * ditemukan & diperbaiki di chunk Laporan, artinya LocationImporter dari
 * Fase 0 sebenarnya diam-diam gagal total sejak awal dibuat sampai
 * sekarang. Lihat PROGRESS.md.
 */
class LocationImporterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    protected function makeImporter(): LocationImporter
    {
        $import = Import::create([
            'file_name' => 'test.csv',
            'file_path' => 'test.csv',
            'importer' => LocationImporter::class,
            'total_rows' => 1,
            'user_id' => auth()->id(),
        ]);

        $columnMap = ['kode' => 'kode', 'chamber' => 'chamber', 'baris' => 'baris', 'kolom' => 'kolom', 'kapasitas' => 'kapasitas', 'status' => 'status'];

        return new LocationImporter($import, $columnMap, []);
    }

    public function test_imports_and_failed_import_rows_tables_exist(): void
    {
        // Regression guard -- kalau migrasi ini kehapus/kelupaan lagi,
        // gagal di sini jauh lebih jelas daripada error "no such table"
        // yang tersembunyi di dalam job queue import/export.
        $this->assertTrue(Schema::hasTable('imports'));
        $this->assertTrue(Schema::hasTable('exports'));
        $this->assertTrue(Schema::hasTable('failed_import_rows'));
    }

    public function test_upsert_by_kode_does_not_duplicate_existing_location(): void
    {
        $existing = Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'kapasitas' => 1, 'status' => 'normal']);

        $importer = $this->makeImporter();
        $importer([
            'kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01',
            'kapasitas' => '2', 'status' => 'normal',
        ]);

        $this->assertEquals(1, Location::count(), 'Tidak boleh bikin duplikat, harus update yang existing');

        $existing->refresh();
        $this->assertEquals('A', $existing->chamber, 'Field lain harus ter-update dari CSV');
        $this->assertEquals(2, $existing->kapasitas);
    }

    public function test_new_kode_creates_new_location(): void
    {
        $importer = $this->makeImporter();
        $importer([
            'kode' => '4-01-03', 'chamber' => '4', 'baris' => '01', 'kolom' => 3,
            'kapasitas' => '1', 'status' => 'normal',
        ]);

        $this->assertEquals(1, Location::count());
        $this->assertDatabaseHas('locations', ['kode' => '4-01-03', 'chamber' => '4']);
    }

    public function test_kode_is_composed_from_kamar_and_level_when_blank(): void
    {
        $this->makeImporter()(['chamber' => '4', 'baris' => '01', 'kolom' => 2, 'kapasitas' => '1']);

        $this->assertDatabaseHas('locations', ['kode' => '4-01-02', 'chamber' => '4', 'baris' => '01', 'kolom' => 2]);
    }

    public function test_new_kode_in_old_format_is_rejected_but_existing_old_kode_can_still_be_updated(): void
    {
        Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'kapasitas' => 1, 'status' => 'normal']);
        $this->makeImporter()(['kode' => 'A-01-1', 'chamber' => 'A', 'kapasitas' => '2']);
        $this->assertEquals(2, Location::where('kode', 'A-01-1')->value('kapasitas'));

        $this->expectException(ValidationException::class);
        $this->makeImporter()(['kode' => 'C-09-1', 'chamber' => 'C', 'kapasitas' => '1']);
    }

    public function test_blank_kapasitas_creates_unlimited_location_and_does_not_overwrite_existing(): void
    {
        $this->makeImporter()(['chamber' => '4', 'baris' => '01', 'kolom' => 1, 'kapasitas' => '']);
        $this->assertNull(Location::where('kode', '4-01-01')->value('kapasitas'));

        Location::create(['kode' => '4-01-02', 'chamber' => '4', 'baris' => '01', 'kolom' => 2, 'kapasitas' => 3, 'status' => 'normal']);
        $this->makeImporter()(['chamber' => '4', 'baris' => '01', 'kolom' => 2, 'kapasitas' => '']);
        $this->assertSame(3, (int) Location::where('kode', '4-01-02')->value('kapasitas'));
    }

    public function test_new_locations_reject_demo_room_prefix_missing_coordinates_and_mismatched_codes(): void
    {
        foreach ([
            ['chamber' => 'DMO1', 'baris' => '01', 'kolom' => 1],
            ['chamber' => '01', 'baris' => '01', 'kolom' => 1],
            ['chamber' => '1', 'kolom' => 1],
            ['chamber' => '1', 'baris' => '01'],
            ['kode' => '2-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1],
        ] as $data) {
            try {
                $this->makeImporter()($data);
                $this->fail('Invalid location must not be imported');
            } catch (ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
            }
        }
        $this->assertSame(0, Location::count());
    }
}

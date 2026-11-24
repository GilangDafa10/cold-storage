<?php

namespace Tests\Feature;

use App\Models\PricingType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Bagian A / A1: rename pricing type ke istilah spek 9.2.
 */
class PricingTypeRenameMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_09_24_060000_rename_pricing_types_to_spec_terms.php');
    }

    public function test_catalog_has_spec_names_units_and_kg_daily_minimum(): void
    {
        $this->assertSame(
            ['Storage - Pallet' => 'Pallet', 'Storage - KG Daily' => 'KG', 'Storage - KG Monthly' => 'KG'],
            PricingType::whereIn('billing_basis', PricingType::STORAGE_BASES)->orderBy('id')->pluck('unit', 'nama')->all(),
        );
        $this->assertSame(10, (int) PricingType::where('nama', 'Storage - KG Daily')->value('minimum_hari'));
        $this->assertNull(PricingType::where('nama', 'Storage - Pallet')->value('minimum_hari'));
        // Billing C6: 4 tipe Transaction bawaan ikut terseed.
        $this->assertSame(
            ['Inbound - Pallet' => 'inbound', 'Outbound - Pallet' => 'outbound', 'Plug In - Hour' => 'plug_in', 'Overtime - Hour' => 'overtime', 'BM-KG' => 'handling'],
            PricingType::where('billing_basis', 'transaction')->orderBy('id')->pluck('trigger', 'nama')->all(),
        );
    }

    public function test_rename_from_old_names_keeps_ids_is_idempotent_and_spares_custom_types(): void
    {
        $ids = PricingType::orderBy('id')->pluck('id', 'nama')->all();

        // kembalikan ke keadaan production sebelum A1 + 1 tipe buatan admin
        $migration = $this->migration();
        $migration->down();
        DB::table('pricing_types')->where('nama', 'Per Kg / Hari')->update(['minimum_hari' => null]);
        $custom = PricingType::create(['nama' => 'Tipe Admin', 'unit' => 'box/hari', 'billing_basis' => 'period_based', 'qty_basis' => 'flat']);

        $migration->up();
        $migration->up(); // dijalankan dua kali tanpa error

        $this->assertSame($ids['Storage - Pallet'], PricingType::where('nama', 'Storage - Pallet')->value('id'));
        $this->assertSame($ids['Storage - KG Daily'], PricingType::where('nama', 'Storage - KG Daily')->value('id'));
        $this->assertSame(10, (int) PricingType::where('nama', 'Storage - KG Daily')->value('minimum_hari'));
        $this->assertSame(0, PricingType::where('nama', 'like', 'Per %')->count());
        $this->assertSame(['Tipe Admin', 'box/hari'], [$custom->fresh()->nama, $custom->fresh()->unit]);
    }

    public function test_existing_minimum_hari_is_not_overwritten(): void
    {
        DB::table('pricing_types')->where('nama', 'Storage - KG Daily')->update(['nama' => 'Per Kg / Hari', 'minimum_hari' => 7]);

        $this->migration()->up();

        $this->assertSame(7, (int) PricingType::where('nama', 'Storage - KG Daily')->value('minimum_hari'));
    }
}

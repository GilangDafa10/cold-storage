<?php

namespace Tests\Feature;

use App\Filament\Imports\CageAssetImporter;
use App\Filament\Pages\Pengaturan;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Support\StockAuditTestCase;

class ClientRevisionMasterTest extends StockAuditTestCase
{
    private function importAsset(array $row): void
    {
        $import = Import::create(['file_name' => 'client.csv', 'file_path' => 'client.csv',
            'importer' => CageAssetImporter::class, 'total_rows' => 1, 'user_id' => auth()->id()]);
        (new CageAssetImporter($import, array_combine(array_keys($row), array_keys($row)), []))($row);
    }

    public function test_client_asset_import_preserves_identity_and_individual_tare_and_owner(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $this->pallet->update(['kode' => 'CG-STD']);
        $row = ['kode' => 'C00999', 'jenis_palet' => 'CG-STD', 'individual_tare_kg' => 125.5,
            'owner' => $this->customer->kode, 'notes' => 'Hasil timbang client', 'kondisi' => 'Baik'];
        $this->importAsset($row);
        $asset = CageAsset::where('kode', 'C00999')->sole();
        $this->assertSame('C00999', $asset->barcode);
        $this->assertSame('125.50', $asset->individual_tare_kg);
        $this->assertSame($this->customer->id, $asset->owner_customer_id);
        $this->assertSame('Hasil timbang client', $asset->notes);
        $this->importAsset($row);
        $this->assertSame(1, CageAsset::where('kode', 'C00999')->count());
        $this->importAsset(['kode' => 'P00100', 'jenis_palet' => 'CG-STD', 'owner' => 'Kent', 'individual_tare_kg' => 0]);
        $this->assertNull(CageAsset::where('kode', 'P00100')->sole()->owner_customer_id);
        $this->assertSame('0.00', CageAsset::where('kode', 'P00100')->sole()->individual_tare_kg);
    }

    public function test_import_cannot_change_active_asset_tare_or_owner_or_type(): void
    {
        $cage = $this->cage();
        $this->actingAs(User::factory()->supervisor()->create());
        $this->pallet->update(['kode' => 'CG-STD']);
        foreach ([['individual_tare_kg' => 50], ['owner' => $this->customer->kode]] as $change) {
            try {
                $this->importAsset(['kode' => $cage->cage_id, 'jenis_palet' => 'CG-STD'] + $change);
                $this->fail('Active asset cannot be changed by an import.');
            } catch (ValidationException) {
                $this->assertNull($cage->cageAsset->fresh()->individual_tare_kg);
                $this->assertNull($cage->cageAsset->fresh()->owner_customer_id);
            }
        }
        PalletType::create(['nama' => 'Other', 'kode' => 'OTHER', 'tare_kg' => 20]);
        try {
            $this->importAsset(['kode' => $cage->cage_id, 'jenis_palet' => 'OTHER']);
            $this->fail('Existing asset type must not change.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('jenis_palet', $e->errors());
        }
        $this->assertSame($this->pallet->id, $cage->cageAsset->fresh()->pallet_type_id);
        $this->assertSame('100.00', $cage->fresh()->net_kg);
    }

    public function test_admin_import_cannot_set_individual_tare_and_failed_row_is_atomic(): void
    {
        $this->pallet->update(['kode' => 'CG-STD']);
        try {
            $this->importAsset(['kode' => 'C00999', 'jenis_palet' => 'CG-STD', 'individual_tare_kg' => 12]);
            $this->fail('Only a supervisor may import individual tare.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('individual_tare_kg', $e->errors());
        }
        $this->assertSame(0, CageAsset::count());
        $this->importAsset(['kode' => 'C00999', 'jenis_palet' => 'CG-STD']);
        $this->assertSame(1, CageAsset::count());
        $this->actingAs(User::factory()->supervisor()->create());
        try {
            $this->importAsset(['kode' => 'P00999', 'jenis_palet' => 'CG-STD', 'owner' => 'Unknown customer']);
            $this->fail('Unknown owner cannot silently become Kent.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('owner', $e->errors());
        }
        $this->assertSame(1, CageAsset::count());
    }

    public function test_master_fields_persist_and_invalid_values_are_rejected(): void
    {
        $this->pallet->update(['kode' => 'CG-STD', 'dimensions_cm' => '120 x 100 x 180', 'physical_quantity' => 20, 'notes' => 'Cage besar']);
        $this->product->update(['shelf_life_days' => 365]);
        $this->customer->update(['billing_email' => 'billing@example.test', 'payment_terms_days' => 30, 'withholds_pph23' => true]);
        $this->assertSame(20, $this->pallet->fresh()->physical_quantity);
        $this->assertSame(365, $this->product->fresh()->shelf_life_days);
        $this->assertSame(30, $this->customer->fresh()->payment_terms_days);
        foreach ([[$this->pallet, ['physical_quantity' => -1]], [$this->product, ['shelf_life_days' => 0]],
            [$this->customer, ['payment_terms_days' => -1]], [$this->customer->fresh(), ['billing_email' => 'invalid']]] as [$record, $values]) {
            try {
                $record->update($values);
                $this->fail('Invalid master value accepted.');
            } catch (ValidationException) {
                $record->refresh();
            }
        }
        $this->assertSame(30, $this->customer->fresh()->payment_terms_days);
    }

    public function test_settings_form_saves_operational_limits_and_terms(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->supervisor()->create());
        Livewire::test(Pengaturan::class)->fillForm(['partial_weight_tolerance_percent' => 5,
            'sku_completion_hours' => 12, 'default_payment_terms_days' => 14, 'pph23_rate' => 2, 'coretax_code' => '04'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(12, Setting::skuCompletionHours());
        $this->assertSame(5.0, Setting::partialWeightTolerancePercent());
        $this->assertSame(14, Setting::current()->default_payment_terms_days);
        $this->assertSame('04', Setting::current()->coretax_code);
    }

    public function test_client_fields_can_be_saved_through_master_forms(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->supervisor()->create());
        Livewire::test(\App\Filament\Resources\CustomerResource\Pages\CreateCustomer::class)
            ->fillForm(['master_search' => 'Client', 'kode' => 'CLIENT', 'nama' => 'Client Revisi',
                'billing_email' => 'client@example.test', 'payment_terms_days' => 30, 'withholds_pph23' => true])
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('customers', ['kode' => 'CLIENT', 'billing_email' => 'client@example.test', 'payment_terms_days' => 30, 'withholds_pph23' => true]);
        Livewire::test(\App\Filament\Resources\PalletTypeResource\Pages\CreatePalletType::class)
            ->fillForm(['kode' => 'PL-PLS', 'nama' => 'Palet Revisi', 'asset_code_prefix' => 'P', 'tare_kg' => 20,
                'dimensions_cm' => '120 x 100 x 15', 'physical_quantity' => 100, 'notes' => 'Opname client'])
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('pallet_types', ['kode' => 'PL-PLS', 'physical_quantity' => 100, 'notes' => 'Opname client']);
        Livewire::test(\App\Filament\Resources\ProductResource\Pages\CreateProduct::class)
            ->fillForm(['customer_id' => $this->customer->id, 'master_search' => 'SKU', 'kode' => 'NEW-SKU',
                'deskripsi' => 'SKU Revisi', 'uom' => 'dus', 'shelf_life_days' => 365])
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('products', ['kode' => 'NEW-SKU', 'shelf_life_days' => 365]);
        Livewire::test(\App\Filament\Resources\PricingTypeResource\Pages\CreatePricingType::class)
            ->fillForm(['kode' => 'ST-CUSTOM', 'nama' => 'Storage Revisi', 'unit' => 'Pallet',
                'billing_basis' => 'period_based', 'qty_basis' => 'flat'])
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('pricing_types', ['kode' => 'ST-CUSTOM', 'nama' => 'Storage Revisi']);
    }

}

<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\PickList;
use App\Filament\Pages\ScanGateOut;
use App\Filament\Pages\ScanPick;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\RateCardResource;
use App\Filament\Resources\UserResource;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Enforcement akses per role (prd.md §4 / system-flow.md §8) — matriks:
 * Supervisor semua + hapus data, Admin semua kecuali Master User/Tarif,
 * Forklift Driver HANYA Scan Putaway+Pick, Gate/Security HANYA Scan
 * Gate-Out. Dites lewat HTTP request sungguhan ke route masing-masing
 * (bukan cuma manggil canAccess() langsung), supaya kebuktian middleware
 * pipeline-nya benar-benar jalan, bukan cuma logic-nya benar di kertas.
 */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_is_blocked_from_users_and_master_tarif(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(RateCardResource::getUrl('index'))->assertForbidden();
        $this->actingAs($admin)->get(UserResource::getUrl('index'))->assertForbidden();
    }

    public function test_supervisor_can_access_master_tarif_and_master_user(): void
    {
        $supervisor = User::factory()->supervisor()->create();

        $this->actingAs($supervisor)->get(RateCardResource::getUrl('index'))->assertSuccessful();
        $this->actingAs($supervisor)->get(UserResource::getUrl('index'))->assertSuccessful();
    }

    public function test_admin_can_access_regular_master_data(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(CustomerResource::getUrl('index'))->assertSuccessful();
    }

    public function test_forklift_driver_is_blocked_from_back_office_screens(): void
    {
        $driver = User::factory()->forkliftDriver()->create();

        $this->actingAs($driver)->get(CustomerResource::getUrl('index'))->assertForbidden();
        $this->actingAs($driver)->get(PickList::getUrl())->assertForbidden();
    }

    public function test_forklift_driver_can_access_scan_putaway_and_scan_pick_only(): void
    {
        $this->withSession(['pda_device_id' => (string) Str::uuid()]);
        $driver = User::factory()->forkliftDriver()->create();

        $this->actingAs($driver)->get(ScanPutaway::getUrl())->assertSuccessful();
        $this->actingAs($driver)->get(ScanPick::getUrl())->assertSuccessful();
        $this->actingAs($driver)->get(ScanGateOut::getUrl())->assertForbidden();
    }

    public function test_gate_security_can_access_scan_gate_out_only(): void
    {
        $security = User::factory()->gateSecurity()->create();

        $this->actingAs($security)->get(ScanGateOut::getUrl())->assertSuccessful();
        $this->actingAs($security)->get(ScanPutaway::getUrl())->assertForbidden();
        $this->actingAs($security)->get(ScanPick::getUrl())->assertForbidden();
        $this->actingAs($security)->get(CustomerResource::getUrl('index'))->assertForbidden();
    }

    public function test_only_supervisor_can_delete_records(): void
    {
        $admin = User::factory()->admin()->create();
        $supervisor = User::factory()->supervisor()->create();
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        $this->assertFalse($admin->can('delete', $customer));
        $this->assertTrue($supervisor->can('delete', $customer));
    }

    public function test_cage_label_print_blocked_for_forklift_driver(): void
    {
        $driver = User::factory()->forkliftDriver()->create();
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $cageAsset = CageAsset::create(['kode' => 'CG-TEST-1', 'barcode' => 'CG-TEST-1', 'pallet_type_id' => $palletType->id]);
        $cage = Cage::create([
            'cage_asset_id' => $cageAsset->id, 'inbound_id' => $inbound->id,
            'product_id' => $product->id, 'customer_id' => $customer->id, 'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20, 'pallet_type_id' => $palletType->id, 'gross_kg' => 420,
            'tare_kg' => 20, 'net_kg' => 400, 'lot_no' => 'LOT1', 'status' => CageStatus::STORED->value,
            'tgl_masuk' => now(),
        ]);

        $this->actingAs($driver)->get(route('cage-assets.label', $cageAsset))->assertForbidden();
    }
}

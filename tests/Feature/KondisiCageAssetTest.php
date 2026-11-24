<?php

namespace Tests\Feature;

use App\CageAssetKondisi;
use App\CageStatus;
use App\Filament\Imports\CageAssetImporter;
use App\Filament\Pages\Penimbangan;
use App\Filament\Resources\CageAssetResource\Pages\EditCageAsset;
use App\Filament\Resources\CageAssetResource\Pages\ListCageAssets;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use App\Services\CageAssetIdGenerator;
use App\Services\CageLookupService;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Bagian A / A3 (spek 4.3b, K2): kondisi Cage Asset Baik/Rusak/Perbaikan.
 */
class KondisiCageAssetTest extends TestCase
{
    use RefreshDatabase;

    private InboundOrder $order;

    private Product $product;

    private PalletType $pallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'x', 'uom' => 'dus']);
        $this->order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $this->pallet = PalletType::create(['nama' => 'Palet', 'letter_prefix' => 'A', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);
    }

    private function asset(CageAssetKondisi $kondisi = CageAssetKondisi::BAIK): CageAsset
    {
        $asset = app(CageAssetIdGenerator::class)->generateBatch($this->pallet, 1)->first();
        $asset->update(['kondisi' => $kondisi]);

        return $asset->fresh();
    }

    private function timbang(CageAsset $asset)
    {
        return Livewire::test(Penimbangan::class)
            ->fillForm([
                'inbound_id' => $this->order->id, 'product_id' => $this->product->id, 'jumlah_dus' => 5,
                'cage_asset_kode' => $asset->kode, 'gross_kg' => 100, 'tare_kg' => 20, 'lot_no' => 'L1', 'stock_status' => 'Normal',
            ])
            ->call('create');
    }

    public function test_existing_and_new_assets_default_to_baik(): void
    {
        $this->assertSame(CageAssetKondisi::BAIK, $this->asset()->kondisi);
        $this->assertSame(CageAssetKondisi::BAIK, CageAsset::create(['kode' => 'Z-1', 'barcode' => 'Z-1', 'pallet_type_id' => $this->pallet->id])->fresh()->kondisi);
    }

    public function test_can_be_filled_messages(): void
    {
        $svc = app(CageLookupService::class);

        $this->assertNull($svc->canBeFilled($this->asset()));
        $this->assertStringContainsString('Rusak', $svc->canBeFilled($this->asset(CageAssetKondisi::RUSAK)));
        $this->assertStringContainsString('Perbaikan', $svc->canBeFilled($this->asset(CageAssetKondisi::PERBAIKAN)));
    }

    public function test_baik_asset_can_still_be_weighed(): void
    {
        $asset = $this->asset();

        $this->timbang($asset)->assertHasNoFormErrors();

        $this->assertSame(1, Cage::where('cage_asset_id', $asset->id)->count());
    }

    public function test_rusak_and_perbaikan_assets_are_rejected_in_penimbangan_form(): void
    {
        foreach ([CageAssetKondisi::RUSAK, CageAssetKondisi::PERBAIKAN] as $kondisi) {
            $asset = $this->asset($kondisi);

            $this->timbang($asset)->assertHasFormErrors(['cage_asset_kode']);

            $this->assertSame(0, Cage::where('cage_asset_id', $asset->id)->count());
        }
    }

    public function test_condition_changing_between_validation_and_save_is_rejected_inside_transaction(): void
    {
        $asset = $this->asset();

        // Simulasi perubahan kondisi yang sudah ter-commit sebelum lock: saat
        // aset dibaca DI DALAM transaksi simpan (level > 1 di test), kondisinya
        // sudah Rusak; validasi form (di luar transaksi) melihat Baik.
        CageAsset::retrieved(function (CageAsset $a) use ($asset) {
            if ($a->id === $asset->id && DB::transactionLevel() >= 2) {
                $a->kondisi = CageAssetKondisi::RUSAK;
            }
        });

        try {
            $this->timbang($asset);
        } finally {
            CageAsset::flushEventListeners(); // jangan bocor ke test lain
        }

        $this->assertSame(0, Cage::where('cage_asset_id', $asset->id)->count(), 'tidak boleh terbuat');
    }

    public function test_occupied_asset_is_still_rejected(): void
    {
        $asset = $this->asset();
        $this->timbang($asset);

        $this->timbang($asset)->assertHasFormErrors(['cage_asset_kode']);
        $this->assertSame(1, Cage::where('cage_asset_id', $asset->id)->count());
    }

    public function test_condition_can_change_while_asset_holds_active_cage_without_affecting_it(): void
    {
        $asset = $this->asset();
        $this->timbang($asset);
        $cage = Cage::where('cage_asset_id', $asset->id)->firstOrFail();

        Livewire::test(EditCageAsset::class, ['record' => $asset->getKey()])
            ->fillForm(['kondisi' => CageAssetKondisi::RUSAK->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(CageAssetKondisi::RUSAK, $asset->fresh()->kondisi);
        $this->assertSame(CageStatus::PENDING, $cage->fresh()->status);
        $this->assertSame(5, $cage->fresh()->jumlah_dus_sisa);
    }

    public function test_list_shows_kondisi_and_filters_by_it(): void
    {
        $baik = $this->asset();
        $rusak = $this->asset(CageAssetKondisi::RUSAK);

        Livewire::test(ListCageAssets::class)
            ->assertCanSeeTableRecords([$baik, $rusak])
            ->assertTableColumnFormattedStateSet('kondisi', 'Rusak', $rusak)
            ->filterTable('kondisi', 'rusak')
            ->assertCanSeeTableRecords([$rusak])
            ->assertCanNotSeeTableRecords([$baik]);
    }

    public function test_list_availability_matches_scanning_for_empty_occupied_and_released_assets(): void
    {
        $empty = $this->asset();
        $occupied = $this->asset();
        $released = $this->asset();
        $this->timbang($occupied)->assertHasNoFormErrors();
        $this->timbang($released)->assertHasNoFormErrors();
        Cage::where('cage_asset_id', $released->id)->update(['status' => CageStatus::OUT->value]);

        Livewire::test(ListCageAssets::class)
            ->assertTableColumnStateSet('status_terisi', 'Tersedia', $empty->id)
            ->assertTableColumnStateSet('status_terisi', 'Terisi', $occupied->id)
            ->assertTableColumnStateSet('status_terisi', 'Tersedia', $released->id);
        $lookup = app(CageLookupService::class);
        $this->assertTrue($lookup->isAvailable($empty));
        $this->assertFalse($lookup->isAvailable($occupied));
        $this->assertTrue($lookup->isAvailable($released));
    }

    private function importer(): CageAssetImporter
    {
        $import = Import::create(['file_name' => 't.csv', 'file_path' => 't.csv', 'importer' => CageAssetImporter::class, 'total_rows' => 1, 'user_id' => auth()->id()]);

        return new CageAssetImporter($import, ['nomor_lama' => 'nomor_lama', 'jenis_palet' => 'jenis_palet', 'kondisi' => 'kondisi'], []);
    }

    public function test_importer_accepts_kondisi_defaults_baik_and_updates_existing_only_when_filled(): void
    {
        ($this->importer())(['nomor_lama' => '001', 'jenis_palet' => 'Palet', 'kondisi' => 'Rusak']);
        ($this->importer())(['nomor_lama' => '002', 'jenis_palet' => 'Palet', 'kondisi' => '']);

        $this->assertSame(CageAssetKondisi::RUSAK, CageAsset::where('nomor_lama', '001')->first()->kondisi);
        $this->assertSame(CageAssetKondisi::BAIK, CageAsset::where('nomor_lama', '002')->first()->kondisi);

        ($this->importer())(['nomor_lama' => '001', 'jenis_palet' => 'Palet', 'kondisi' => '']);
        $this->assertSame(CageAssetKondisi::RUSAK, CageAsset::where('nomor_lama', '001')->first()->kondisi, 'sel kosong tidak menimpa');

        ($this->importer())(['nomor_lama' => '001', 'jenis_palet' => 'Palet', 'kondisi' => 'perbaikan']);
        $this->assertSame(CageAssetKondisi::PERBAIKAN, CageAsset::where('nomor_lama', '001')->first()->kondisi);
    }

    public function test_importer_rejects_unknown_kondisi(): void
    {
        $this->expectException(ValidationException::class);

        ($this->importer())(['nomor_lama' => '009', 'jenis_palet' => 'Palet', 'kondisi' => 'hancur']);
    }
}

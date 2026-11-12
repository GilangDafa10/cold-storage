<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\Penimbangan;
use App\Filament\Resources\CageResource\Pages\ViewCage;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use App\Services\CageAssetIdGenerator;
use App\Services\PartialPickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Bagian B / B1 (spek 5.2, K3): tare boleh diubah manual di Penimbangan,
 * ALASAN WAJIB (min 5 karakter) bila berbeda dari tare jenis palet.
 */
class TareManualTest extends TestCase
{
    use RefreshDatabase;

    private InboundOrder $order;

    private Product $product;

    private CageAsset $asset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'x', 'uom' => 'dus']);
        $this->order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $pallet = PalletType::create(['nama' => 'Palet', 'letter_prefix' => 'A', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);
        $this->asset = app(CageAssetIdGenerator::class)->generateBatch($pallet, 1)->first();
    }

    private function timbang(array $extra = [], ?CageAsset $asset = null)
    {
        return Livewire::test(Penimbangan::class)
            ->fillForm(array_merge([
                'inbound_id' => $this->order->id, 'product_id' => $this->product->id, 'jumlah_dus' => 10,
                'cage_asset_kode' => ($asset ?? $this->asset)->kode, 'gross_kg' => 220, 'lot_no' => 'L1', 'stock_status' => 'Normal',
            ], $extra))
            ->call('create');
    }

    public function test_default_tare_prefills_and_needs_no_reason_and_old_behaviour_is_intact(): void
    {
        $t = Livewire::test(Penimbangan::class)->fillForm(['cage_asset_kode' => $this->asset->kode]);
        $t->assertFormSet(['tare_kg' => 20.0])->assertFormFieldIsHidden('tare_alasan');

        $this->timbang()->assertHasNoFormErrors();

        $cage = Cage::firstOrFail();
        $this->assertSame('20.00', (string) $cage->tare_kg);
        $this->assertSame('200.00', (string) $cage->net_kg);
        $this->assertNull($cage->tare_alasan);
    }

    public function test_tare_equal_to_pallet_tare_at_two_decimals_needs_no_reason_and_reason_is_null(): void
    {
        $this->timbang(['tare_kg' => '20.00', 'tare_alasan' => 'tidak dipakai'])->assertHasNoFormErrors();

        $this->assertNull(Cage::firstOrFail()->tare_alasan);
    }

    public function test_different_tare_without_reason_is_rejected(): void
    {
        $this->timbang(['tare_kg' => 25])->assertHasFormErrors(['tare_alasan']);

        $this->assertSame(0, Cage::count());
    }

    public function test_reason_shorter_than_5_characters_is_rejected_but_5_is_accepted(): void
    {
        $this->timbang(['tare_kg' => 26, 'tare_alasan' => 'abcd'])->assertHasFormErrors(['tare_alasan']);
        $this->assertSame(0, Cage::count());

        $this->timbang(['tare_kg' => 26, 'tare_alasan' => 'abcde'])->assertHasNoFormErrors();
        $this->assertSame(1, Cage::count());
    }

    private function freshAsset(): CageAsset
    {
        return app(CageAssetIdGenerator::class)->generateBatch($this->asset->palletType, 1)->first();
    }

    public function test_reason_and_manual_tare_are_saved_and_shown_in_cage_detail(): void
    {
        $this->timbang(['tare_kg' => 22.5, 'tare_alasan' => 'Palet basah, ditimbang ulang'])->assertHasNoFormErrors();

        $cage = Cage::firstOrFail();
        $this->assertSame('22.50', (string) $cage->tare_kg);
        $this->assertSame('197.50', (string) $cage->net_kg);
        $this->assertSame('Palet basah, ditimbang ulang', $cage->tare_alasan);

        Livewire::test(ViewCage::class, ['record' => $cage->getRouteKey()])
            ->assertSee('Alasan ubah tare')
            ->assertSee('Palet basah, ditimbang ulang');
    }

    public function test_detail_hides_reason_when_tare_is_default(): void
    {
        $this->timbang()->assertHasNoFormErrors();

        Livewire::test(ViewCage::class, ['record' => Cage::firstOrFail()->getRouteKey()])
            ->assertDontSee('Alasan ubah tare');
    }

    public function test_tare_not_smaller_than_gross_is_rejected_and_nothing_saved(): void
    {
        $this->timbang(['tare_kg' => 220, 'tare_alasan' => 'alasan cukup panjang'])->assertHasFormErrors(['tare_kg']);
        $this->timbang(['tare_kg' => 300, 'tare_alasan' => 'alasan cukup panjang'], $this->freshAsset())->assertHasFormErrors();
        $this->assertSame(0, Cage::count());
    }

    public function test_negative_tare_is_rejected(): void
    {
        $this->timbang(['tare_kg' => -5, 'tare_alasan' => 'alasan cukup panjang'])->assertHasFormErrors(['tare_kg']);
        $this->assertSame(0, Cage::count());
    }

    public function test_gross_not_larger_than_default_tare_is_now_rejected(): void
    {
        // celah lama: gross <= tare lolos dengan net 0 (max(0, ...)).
        $this->timbang(['gross_kg' => 20])->assertHasFormErrors(['gross_kg']);
        $this->timbang(['gross_kg' => 10], $this->freshAsset())->assertHasFormErrors(['gross_kg']);
        $this->assertSame(0, Cage::count());
    }

    public function test_rescanning_a_different_cage_resets_tare_to_that_cage_default(): void
    {
        $other = PalletType::create(['nama' => 'Palet Berat', 'letter_prefix' => 'B', 'asset_code_prefix' => 'P', 'tare_kg' => 35]);
        $asset2 = app(CageAssetIdGenerator::class)->generateBatch($other, 1)->first();

        Livewire::test(Penimbangan::class)
            ->fillForm(['cage_asset_kode' => $this->asset->kode])
            ->fillForm(['tare_kg' => 30, 'tare_alasan' => 'alasan cukup panjang'])
            ->fillForm(['cage_asset_kode' => $asset2->kode])
            ->assertFormSet(['tare_kg' => 35.0, 'tare_alasan' => null]);
    }

    public function test_partial_pick_uses_the_manual_tare(): void
    {
        $this->timbang(['tare_kg' => 30, 'tare_alasan' => 'palet besi tambahan'])->assertHasNoFormErrors();
        $cage = Cage::firstOrFail();
        $loc = Location::create(['kode' => '4K-L1', 'chamber' => '4K', 'level' => '1']);
        $cage->update(['status' => CageStatus::STORED, 'location_id' => $loc->id]);

        $order = OutboundOrder::create(['customer_id' => $cage->customer_id, 'tanggal' => now()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 4, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 4]);

        // gross 220, tare manual 30 => net 190. Timbang ulang sisa: gross 130
        // => net sisa 130 - 30 = 100 (BUKAN 110 dengan tare palet 20).
        (new PartialPickService)->execute($pick, 4, 130.0, auth()->user());

        $cage->refresh();
        $this->assertSame('100.00', (string) $cage->net_kg);
        $this->assertSame('30.00', (string) $cage->tare_kg);
    }
}

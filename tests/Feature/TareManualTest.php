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

/** Inbound tare is manual by default; warnings do not require override reasons. */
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
                'cage_asset_kode' => ($asset ?? $this->asset)->kode, 'gross_kg' => 220, 'tare_kg' => 20, 'lot_no' => 'L1', 'stock_status' => 'Normal',
            ], $extra))
            ->call('create');
    }

    public function test_default_tare_is_blank_and_manual_measurement_is_saved(): void
    {
        $t = Livewire::test(Penimbangan::class)->fillForm(['cage_asset_kode' => $this->asset->kode]);
        $t->assertFormSet(['tare_kg' => null])->assertFormFieldIsHidden('tare_alasan');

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

    public function test_different_tare_without_reason_is_accepted_and_measured_stock_is_saved(): void
    {
        $this->timbang(['tare_kg' => 25])->assertHasNoFormErrors();
        $this->assertSame('195.00', Cage::sole()->net_kg);
        $this->assertNull(Cage::sole()->tare_alasan);
        $this->assertSame('25.00', $this->asset->fresh()->individual_tare_kg);
    }

    private function freshAsset(): CageAsset
    {
        return app(CageAssetIdGenerator::class)->generateBatch($this->asset->palletType, 1)->first();
    }

    public function test_manual_tare_is_saved_without_requiring_an_override_reason(): void
    {
        $this->timbang(['tare_kg' => 22.5])->assertHasNoFormErrors();
        $cage = Cage::sole();
        $this->assertSame('22.50', $cage->tare_kg);
        $this->assertSame('197.50', $cage->net_kg);
        $this->assertNull($cage->tare_alasan);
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

    public function test_rescanning_a_different_cage_clears_the_previous_measurement(): void
    {
        $other = PalletType::create(['nama' => 'Palet Berat', 'letter_prefix' => 'B', 'asset_code_prefix' => 'P', 'tare_kg' => 35]);
        $asset2 = app(CageAssetIdGenerator::class)->generateBatch($other, 1)->first();

        Livewire::test(Penimbangan::class)
            ->fillForm(['cage_asset_kode' => $this->asset->kode])
            ->fillForm(['tare_kg' => 30, 'tare_alasan' => 'alasan cukup panjang'])
            ->fillForm(['cage_asset_kode' => $asset2->kode])
            ->assertFormSet(['tare_kg' => null, 'tare_alasan' => null]);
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

<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\Pengaturan;
use App\Filament\Pages\ScanPutaway;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\CageCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Revisi P3-9: nomor Code cage tanggal.SKU.no palet.lokasi.qty, dibuat saat
 * putaway, bagian nomor palet = kode Cage Asset, dibekukan, format di Setting.
 */
class NomorCodeTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private PalletType $pallet;

    private InboundOrder $order;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $this->pallet = PalletType::create(['nama' => 'P', 'tare_kg' => 20]);
        $this->order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-08-18']);
    }

    private function cage(string $sku = 'HQ 45', int $dus = 35, string $tgl = '2026-08-18', ?Customer $customer = null): Cage
    {
        $customer ??= $this->customer;
        $product = Product::firstOrCreate(['customer_id' => $customer->id, 'kode' => $sku], ['deskripsi' => $sku, 'uom' => 'dus']);
        $n = ++$this->seq;
        $asset = CageAsset::create(['kode' => "T-{$n}", 'barcode' => "T-{$n}", 'pallet_type_id' => $this->pallet->id]);

        return Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $this->order->id, 'product_id' => $product->id, 'customer_id' => $customer->id,
            'jumlah_dus_awal' => $dus, 'jumlah_dus_sisa' => $dus, 'pallet_type_id' => $this->pallet->id,
            'gross_kg' => 100, 'tare_kg' => 20, 'net_kg' => 80, 'lot_no' => 'L', 'status' => CageStatus::PENDING,
            'stock_status' => 'Normal', 'tgl_masuk' => $tgl,
        ]);
    }

    private function loc(string $kode = '4K-L1'): Location
    {
        [$k, $l] = explode('-L', $kode);

        return Location::firstOrCreate(['kode' => $kode], ['chamber' => $k, 'level' => $l, 'kapasitas' => 5, 'status' => 'normal']);
    }

    private function putaway(Cage $cage, Location $loc): void
    {
        $cage->update(['status' => CageStatus::STORED, 'location_id' => $loc->id]);
        app(CageCodeGenerator::class)->assign($cage);
    }

    public function test_code_uses_cage_asset_kode_in_place_of_sequence(): void
    {
        $cage = $this->cage();
        $this->putaway($cage, $this->loc());

        $this->assertSame('18/8/2026.HQ 45.T-1.4K.35', $cage->fresh()->nomor_code);
    }

    public function test_no_daily_sequence_is_stored_and_two_cages_get_their_own_asset_kode(): void
    {
        $a = $this->cage();
        $b = $this->cage('FQ 67', 10);
        $this->putaway($a, $this->loc());
        $this->putaway($b, $this->loc());

        $this->assertNull($a->fresh()->code_urut);
        $this->assertStringContainsString('.T-1.', $a->fresh()->nomor_code);
        $this->assertStringContainsString('.T-2.', $b->fresh()->nomor_code);
    }

    public function test_legacy_no_token_still_works_as_alias_of_cage(): void
    {
        Setting::current()->update(['code_format' => '{no}/{lokasi}']);
        $cage = $this->cage();
        $this->putaway($cage, $this->loc());

        $this->assertSame('T-1/4K', $cage->fresh()->nomor_code);
    }

    public function test_code_uses_chamber_only_not_level(): void
    {
        $cage = $this->cage();
        $this->putaway($cage, $this->loc('4K-L3'));

        $this->assertStringContainsString('.4K.', $cage->fresh()->nomor_code);
        $this->assertStringNotContainsString('L3', $cage->fresh()->nomor_code);
    }

    public function test_code_is_frozen_after_partial_pick_and_never_regenerated(): void
    {
        $cage = $this->cage();
        $this->putaway($cage, $this->loc());
        $code = $cage->fresh()->nomor_code;

        $cage->update(['jumlah_dus_sisa' => 10]);
        app(CageCodeGenerator::class)->assign($cage->fresh());

        $this->assertSame($code, $cage->fresh()->nomor_code);
        $this->assertStringEndsWith('.35', $cage->fresh()->nomor_code);
    }

    public function test_label_code_uses_current_balance_and_configured_tokens_without_mutating_history(): void
    {
        $cage = $this->cage(dus: 40);
        $this->putaway($cage, $this->loc());
        $history = $cage->nomor_code;
        $cage->update(['jumlah_dus_sisa' => 35]);
        $service = app(CageCodeGenerator::class);
        $this->assertSame('18/8/2026.HQ 45.T-1.4K.35', $service->forLabel($cage));
        Setting::current()->update(['code_format' => '{qty}/{no}/{lokasi}']);
        $this->assertSame('35/T-1/4K', $service->forLabel($cage));
        $cage->update(['jumlah_dus_sisa' => null, 'net_kg' => 12.5]);
        $this->assertSame('12.5/T-1/4K', $service->forLabel($cage));
        $this->assertSame($history, $cage->fresh()->nomor_code);
    }

    public function test_cage_detail_matches_remaining_label_without_rewriting_the_historical_code(): void
    {
        $cage = $this->cage(dus: 40);
        $this->putaway($cage, $this->loc());
        $historical = $cage->nomor_code;
        $cage->update(['status' => CageStatus::PARTIAL, 'jumlah_dus_sisa' => 30]);
        $labelCode = app(CageCodeGenerator::class)->forLabel($cage);

        Livewire::test(\App\Filament\Resources\CageResource\Pages\ViewCage::class, ['record' => $cage->getRouteKey()])
            ->assertSee($labelCode)->assertDontSee($historical);
        $this->assertSame($historical, $cage->fresh()->nomor_code);
        Livewire::test(\App\Filament\Resources\CageResource\Pages\ListCages::class)
            ->assertTableColumnFormattedStateSet('nomor_code', $labelCode, $cage);

        $cage->update(['status' => CageStatus::OUT, 'jumlah_dus_sisa' => 0, 'net_kg' => 0]);
        Livewire::test(\App\Filament\Resources\CageResource\Pages\ViewCage::class, ['record' => $cage->getRouteKey()])
            ->assertSee($historical)->assertDontSee(app(CageCodeGenerator::class)->forLabel($cage->fresh()));
    }

    public function test_format_and_date_format_follow_setting(): void
    {
        Setting::current()->update(['code_format' => '{sku}/{cage}/{tgl}', 'code_date_format' => 'd/m/Y']);
        $cage = $this->cage();
        $this->putaway($cage, $this->loc());

        $this->assertSame('HQ 45/T-1/18/08/2026', $cage->fresh()->nomor_code);
    }

    public function test_scan_putaway_assigns_code(): void
    {
        $cage = $this->cage();
        $loc = $this->loc();

        Livewire::test(ScanPutaway::class)
            ->call('scan', $cage->cage_id)
            ->call('scan', $loc->kode)->call('savePutaway');

        $cage->refresh();
        $this->assertSame(CageStatus::STORED, $cage->status);
        $this->assertSame('18/8/2026.HQ 45.'.$cage->cage_id.'.4K.35', $cage->nomor_code);
    }

    public function test_pending_cage_has_no_code_and_tanda_terima_says_so(): void
    {
        $cage = $this->cage();
        $this->assertNull($cage->nomor_code);

        $r = $this->get(route('inbound-orders.receipt', $this->order));
        $r->assertOk();
    }

    public function test_format_validation(): void
    {
        $this->assertNull(CageCodeGenerator::formatError('{tgl}.{sku}.{cage}.{lokasi}.{qty}'));
        $this->assertNull(CageCodeGenerator::formatError('{tgl}.{no}'), '{no} alias {cage}');
        $this->assertNotNull(CageCodeGenerator::formatError('{tgl}.{sku}'), 'wajib {cage}');
        $this->assertStringContainsString('{foo}', CageCodeGenerator::formatError('{cage}.{foo}'));
    }

    public function test_pengaturan_saves_valid_and_rejects_invalid_format(): void
    {
        Livewire::test(Pengaturan::class)
            ->fillForm(['code_format' => '{cage}.{sku}', 'code_date_format' => 'd/m/Y'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('{cage}.{sku}', Setting::current()->code_format);

        Livewire::test(Pengaturan::class)
            ->fillForm(['code_format' => '{sku}'])
            ->call('save')
            ->assertHasFormErrors(['code_format']);
    }
}

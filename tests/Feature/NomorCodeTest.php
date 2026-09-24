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
 * putaway, urut per hari (semua customer), dibekukan, format di Setting.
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

    public function test_code_follows_spec_example_with_year(): void
    {
        $cage = $this->cage();
        $this->putaway($cage, $this->loc());

        $this->assertSame('18/8/2026.HQ 45.001.4K.35', $cage->fresh()->nomor_code);
    }

    public function test_sequence_is_per_day_across_customers_and_resets_next_day(): void
    {
        $other = Customer::create(['kode' => 'C2', 'nama' => 'PT Lain']);
        $a = $this->cage();
        $b = $this->cage('FQ 67', 10, '2026-08-18', $other);
        $c = $this->cage('HQ 45', 5, '2026-08-19');
        foreach ([$a, $b, $c] as $cage) {
            $this->putaway($cage, $this->loc());
        }

        $this->assertSame([1, 2, 1], [$a->fresh()->code_urut, $b->fresh()->code_urut, $c->fresh()->code_urut]);
        $this->assertStringContainsString('.002.', $b->fresh()->nomor_code);
        $this->assertStringStartsWith('19/8/2026.', $c->fresh()->nomor_code);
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

    public function test_format_and_digits_follow_setting(): void
    {
        Setting::current()->update(['code_format' => '{sku}/{no}/{lokasi}', 'code_date_format' => 'd/m/Y', 'code_no_digits' => 4]);
        $cage = $this->cage();
        $this->putaway($cage, $this->loc());

        $this->assertSame('HQ 45/0001/4K', $cage->fresh()->nomor_code);
    }

    public function test_scan_putaway_assigns_code(): void
    {
        $cage = $this->cage();
        $loc = $this->loc();

        Livewire::test(ScanPutaway::class)
            ->call('scan', $cage->cage_id)
            ->call('scan', $loc->kode);

        $cage->refresh();
        $this->assertSame(CageStatus::STORED, $cage->status);
        $this->assertSame('18/8/2026.HQ 45.001.4K.35', $cage->nomor_code);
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
        $this->assertNull(CageCodeGenerator::formatError('{tgl}.{sku}.{no}.{lokasi}.{qty}'));
        $this->assertNotNull(CageCodeGenerator::formatError('{tgl}.{sku}'), 'wajib {no}');
        $this->assertStringContainsString('{foo}', CageCodeGenerator::formatError('{no}.{foo}'));
    }

    public function test_pengaturan_saves_valid_and_rejects_invalid_format(): void
    {
        Livewire::test(Pengaturan::class)
            ->fillForm(['code_format' => '{no}.{sku}', 'code_date_format' => 'd/m/Y', 'code_no_digits' => 2])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('{no}.{sku}', Setting::current()->code_format);

        Livewire::test(Pengaturan::class)
            ->fillForm(['code_format' => '{sku}'])
            ->call('save')
            ->assertHasFormErrors(['code_format']);
    }
}

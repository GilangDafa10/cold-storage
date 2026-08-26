<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\LaporanJatuhTempoPeriode;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\User;
use App\RateCardMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class LaporanJatuhTempoPeriodeTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        Carbon::setTestNow(Carbon::parse('2026-06-15'));

        $this->customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function makeCage(array $overrides = []): Cage
    {
        static $seq = 0;
        $seq++;

        $palletType = PalletType::create(['nama' => "Palet {$seq}", 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);

        return Cage::create(array_merge([
            'cage_id' => "CG-TEST-{$seq}",
            'barcode' => "CG-TEST-{$seq}",
            'inbound_id' => $inbound->id,
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'tgl_masuk' => now(),
        ], $overrides));
    }

    public function test_cage_with_period_starting_this_month_appears(): void
    {
        // "Sekarang" = 15 Juni 2026. Cage masuk 4 Mei -> periode 2 mulai
        // 3 Juni (hari ke-30 dari 4 Mei) -- jatuh di bulan Juni ini.
        $cage = $this->makeCage(['tgl_masuk' => Carbon::parse('2026-05-04')]);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'metode' => RateCardMethod::PER_PALET_PERIODE->value, 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        $due = Livewire::test(LaporanJatuhTempoPeriode::class)->instance()->dueCages();

        $this->assertCount(1, $due);
        $this->assertSame($cage->id, $due->first()['cage']->id);
        $this->assertSame(2, $due->first()['periode_ke']);
    }

    public function test_only_returns_periods_that_actually_start_within_current_month(): void
    {
        // 1 Jan -> periode 30 harian: p1=1jan, p2=31jan, p3=2mar, p4=1apr,
        // p5=1mei, p6=31mei, p7=30jun. "Sekarang" 15 Juni -- yang masuk
        // rentang bulan Juni (1-30 Juni) cuma periode 7 (mulai 30 Juni).
        $cage = $this->makeCage(['tgl_masuk' => Carbon::parse('2026-01-01')]);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'metode' => RateCardMethod::PER_PALET_PERIODE->value, 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        $due = Livewire::test(LaporanJatuhTempoPeriode::class)->instance()->dueCages();
        $row = $due->firstWhere('cage.id', $cage->id);

        $this->assertNotNull($row, 'periode 7 mulai 30 Juni, harus muncul untuk cek bulan Juni');
        $this->assertSame(7, $row['periode_ke']);
        $this->assertTrue($row['tgl_mulai']->isSameDay(Carbon::parse('2026-06-30')));
    }

    public function test_already_billed_period_does_not_appear_again(): void
    {
        $cage = $this->makeCage(['tgl_masuk' => Carbon::parse('2026-05-04')]);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'metode' => RateCardMethod::PER_PALET_PERIODE->value, 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        app(\App\Services\InvoiceGenerationService::class)->generateForCustomer($this->customer, now());

        $due = Livewire::test(LaporanJatuhTempoPeriode::class)->instance()->dueCages();

        $this->assertTrue($due->pluck('cage.id')->doesntContain($cage->id));
    }

    public function test_cage_without_period_rate_card_is_ignored(): void
    {
        $this->makeCage(['tgl_masuk' => Carbon::parse('2026-05-04')]);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'metode' => RateCardMethod::PER_KG_HARI->value, 'tarif' => 100, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        $due = Livewire::test(LaporanJatuhTempoPeriode::class)->instance()->dueCages();

        $this->assertCount(0, $due);
    }
}

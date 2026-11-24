<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\Penimbangan;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review 2 R5 (2026-09-07): config/app.php dulu hardcode 'timezone' =>
 * 'UTC' literal (tidak baca env sama sekali) -- semua timestamp tampil
 * selisih 7 jam dari WIB, dan yang lebih serius: cages.tgl_masuk/tgl_keluar
 * (kolom DATE, diisi now()->toDateString() di Penimbangan/GateOutService)
 * tercatat MUNDUR SATU HARI untuk cage yang diterima sebelum jam 07.00 WIB
 * (00:00-06:59 WIB = 17:00-23:59 UTC hari sebelumnya) -- menggeser awal
 * periode billing 30 hari sekaligus urutan FIFO. Gudang cold storage lazim
 * bongkar muat pagi buta, jadi ini bukan kasus teoretis.
 *
 * Test ini membuktikan literal: cage yang dibuat jam 06.00 WIB (skenario
 * yang eksplisit diminta direview) tersimpan tgl_masuk HARI YANG SAMA,
 * bukan mundur ke kemarin.
 */
class TimezoneConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_timezone_config_reads_from_env_and_defaults_to_asia_jakarta(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', date_default_timezone_get());
    }

    public function test_cage_created_at_six_am_wib_keeps_same_day_tgl_masuk_not_shifted_back_a_day(): void
    {
        // 06.00 WIB persis skenario verifikasi yang diminta review --
        // dengan bug lama (timezone UTC), now()->toDateString() akan
        // menghasilkan tanggal KEMARIN (karena 06.00 WIB = 23.00 UTC hari
        // sebelumnya).
        Carbon::setTestNow(Carbon::parse('2026-09-10 06:00:00', 'Asia/Jakarta'));

        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $palletType = PalletType::create(['nama' => 'Palet Uji', 'letter_prefix' => 'A', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $cageAsset = CageAsset::create(['kode' => 'A-0001', 'barcode' => 'A-0001', 'pallet_type_id' => $palletType->id]);

        Livewire::test(Penimbangan::class)
            ->fillForm([
                'inbound_id' => $inbound->id,
                'product_id' => $product->id,
                'jumlah_dus' => 10,
                'cage_asset_kode' => $cageAsset->kode,
                'gross_kg' => 220,
                'tare_kg' => 20,
                'lot_no' => 'LOT-TZ',
                'stock_status' => 'Normal',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $cage = Cage::where('customer_id', $customer->id)->firstOrFail();

        $this->assertSame('2026-09-10', $cage->tgl_masuk->toDateString(), 'tgl_masuk tidak boleh mundur ke 2026-09-09 walau server memproses jam 06.00 WIB');
        $this->assertSame(CageStatus::PENDING, $cage->status);

        Carbon::setTestNow();
    }
}

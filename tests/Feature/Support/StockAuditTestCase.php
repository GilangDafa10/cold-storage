<?php

namespace Tests\Feature\Support;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class StockAuditTestCase extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected Product $product;

    protected PalletType $pallet;

    protected InboundOrder $inbound;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-15 09:00:00', 'Asia/Jakarta'));
        $this->actingAs(User::factory()->admin()->create());
        $this->customer = Customer::create(['kode' => 'F01', 'nama' => 'Uji F01 F05', 'fifo_mode' => 'strict']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'HQ-45', 'deskripsi' => 'Produk audit', 'uom' => 'dus', 'berat_per_dus' => 10]);
        $this->pallet = PalletType::create(['nama' => 'Palet Audit', 'tare_kg' => 20]);
        $this->inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'asn_no' => 'AUDIT-ASN']);
    }

    protected function cage(array $attributes = []): Cage
    {
        $code = 'F01-'.(CageAsset::count() + 1);
        $asset = CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $this->pallet->id]);
        $location = Location::create(['kode' => $code, 'chamber' => 'AUDIT']);

        return Cage::create(array_merge([
            'cage_asset_id' => $asset->id, 'inbound_id' => $this->inbound->id, 'customer_id' => $this->customer->id,
            'product_id' => $this->product->id, 'pallet_type_id' => $this->pallet->id, 'location_id' => $location->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'lot_no' => $code, 'status' => 'STORED', 'stock_status' => 'Normal', 'expiry_date' => today()->addMonth(),
            'tgl_masuk' => today()->subDay(), 'placed_at' => now(),
        ], $attributes));
    }

    protected function order(int $dus = 5, ?Product $product = null, ?OutboundOrder $order = null): OutboundOrder
    {
        $order ??= OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'status' => 'proses']);
        OutboundLine::create(['outbound_id' => $order->id, 'product_id' => ($product ?? $this->product)->id, 'qty_diminta' => $dus, 'uom' => 'dus']);

        return $order;
    }

    protected function reserve(Cage $cage, int $dus = 5, array $attributes = []): Pick
    {
        $order = $this->order($dus);

        return Pick::create(array_merge([
            'outbound_id' => $order->id, 'outbound_line_id' => $order->lines()->value('id'),
            'cage_id' => $cage->id, 'dus_rencana' => $dus,
        ], $attributes));
    }

    protected function stockSnapshot(): array
    {
        $snapshot = [];
        foreach (['cages', 'picks', 'stock_movements', 'outbound_orders', 'outbound_lines', 'activity_logs'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $snapshot;
    }
}

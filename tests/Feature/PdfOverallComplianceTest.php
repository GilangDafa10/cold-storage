<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanInbound;
use App\Filament\Resources\CustomerResource\Pages\CreateCustomer;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\ProductResource\Pages\ListProducts;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use App\Services\MasterDataIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PdfOverallComplianceTest extends TestCase
{
    use RefreshDatabase;

    public static function cartonCounts(): array
    {
        return ['weight only' => [[null, null], '-'], 'mixed' => [[null, 7], '7'], 'counted' => [[3, 7], '10'], 'explicit zero' => [[0], '0'], 'empty order' => [[], '-']];
    }

    #[DataProvider('cartonCounts')]
    public function test_receipt_and_report_preserve_absent_cartons(array $counts, string $total): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'DOC', 'nama' => 'Document Customer']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'DOC', 'deskripsi' => 'Document Product', 'uom' => 'kg']);
        $pallet = PalletType::create(['nama' => 'Document Pallet', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        foreach ($counts as $count) {
            Cage::create(['inbound_id' => $order->id, 'customer_id' => $customer->id, 'product_id' => $product->id,
                'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => $count, 'jumlah_dus_sisa' => $count,
                'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'lot_no' => 'DOC', 'tgl_masuk' => today(),
                'status' => 'PENDING', 'stock_status' => 'Normal']);
        }
        $html = $this->get(route('inbound-orders.receipt', ['inboundOrder' => $order, 'preview' => 1]))->assertOk()->getContent();
        $xpath = $this->html($html);
        $this->assertSame($total, trim($xpath->query('//tfoot/tr/td[2]')->item(0)->textContent));
        foreach ($counts as $index => $count) {
            $this->assertSame((string) ($count ?? '-'), trim($xpath->query('//tbody/tr/td[6]')->item($index)->textContent));
        }
        $row = LaporanInbound::reportQuery()->findOrFail($order->id);
        $report = view('pdf.laporan-inbound', ['rows' => collect([$row])])->render();
        $this->assertSame($total, trim($this->html($report)->query('//tbody/tr/td[9]')->item(0)->textContent));
        $this->assertSame($total === '-' ? null : (int) $total, $row->total_dus === null ? null : (int) $row->total_dus);
        $this->assertSame($counts, $order->cages()->orderBy('id')->pluck('jumlah_dus_awal')->all());
        $this->get(route('inbound-orders.receipt', $order))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    private function html(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new \DOMXPath($dom);
    }

    public function test_customer_search_is_required_in_popup_and_direct_create_page(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $data = ['kode' => 'NEW', 'nama' => 'PT Baru'];
        Livewire::test(ListCustomers::class)->callAction('create', data: $data)->assertHasActionErrors(['master_search' => 'required']);
        Livewire::test(CreateCustomer::class)->fillForm($data)->call('create')->assertHasFormErrors(['master_search' => 'required']);
        $this->assertDatabaseCount('customers', 0);
        Livewire::test(ListCustomers::class)->callAction('create', data: [...$data, 'master_search' => 'PT Baru'])->assertHasNoActionErrors();
        $this->assertDatabaseCount('customers', 1);
        Livewire::test(ListCustomers::class)->callAction('create', data: ['master_search' => 'PT Baru', 'kode' => 'DUP', 'nama' => ' pt.  baru '])->assertHasActionErrors(['nama']);
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_product_search_is_required_and_scoped_to_owner(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $a = Customer::create(['kode' => 'A', 'nama' => 'PT. Sumber Boga']);
        $b = Customer::create(['kode' => 'B', 'nama' => 'PT Lain']);
        Product::create(['customer_id' => $b->id, 'kode' => 'COLD-OTHER', 'deskripsi' => 'Cold fish', 'uom' => 'kg']);
        $data = ['customer_id' => $a->id, 'kode' => 'COLD-NEW', 'deskripsi' => 'Cold fish', 'uom' => 'kg'];
        Livewire::test(ListProducts::class)->callAction('create', data: $data)->assertHasActionErrors(['master_search' => 'required']);
        Livewire::test(CreateProduct::class)->fillForm($data)->call('create')->assertHasFormErrors(['master_search' => 'required']);
        $this->assertDatabaseCount('products', 1);
        $this->assertStringContainsString('PT. Sumber Boga', MasterDataIdentity::customerMatches('PT Sumber'));
        $this->assertStringNotContainsString('COLD-OTHER', MasterDataIdentity::productMatches($a->id, 'cold'));
        Livewire::test(ListProducts::class)->callAction('create', data: [...$data, 'master_search' => 'cold'])->assertHasNoActionErrors();
        $this->assertDatabaseHas('products', ['customer_id' => $a->id, 'kode' => 'COLD-NEW', 'berat_per_dus' => null]);
        $this->assertStringContainsString('COLD-NEW', MasterDataIdentity::productMatches($a->id, 'cold'));
        $this->assertStringNotContainsString('COLD-OTHER', MasterDataIdentity::productMatches($a->id, 'cold'));
        Livewire::test(ListProducts::class)->callAction('create', data: [...$data, 'master_search' => 'cold', 'kode' => ' cold-new '])->assertHasActionErrors(['kode']);
        $this->assertDatabaseCount('products', 2);
    }
}

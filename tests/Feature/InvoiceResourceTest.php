<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Filament\Resources\InvoiceResource\RelationManagers\LinesRelationManager;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\User;
use App\RateCardMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceResourceTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $this->customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji', 'alamat' => 'Jl. Uji No. 1']);
        $product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);

        Cage::create([
            'cage_id' => 'CG-TEST-1',
            'barcode' => 'CG-TEST-1',
            'inbound_id' => $inbound->id,
            'product_id' => $product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'tgl_masuk' => now()->subDays(35),
        ]);

        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'metode' => RateCardMethod::PER_PALET_PERIODE->value,
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);
    }

    public function test_generate_invoice_action_creates_invoice(): void
    {
        Livewire::test(ListInvoices::class)
            ->callTableAction('generate', data: [
                'customer_id' => $this->customer->id,
                'as_of' => now()->toDateString(),
            ]);

        $this->assertSame(1, Invoice::count());
        $this->assertSame('draft', Invoice::first()->status);
    }

    public function test_print_route_returns_pdf(): void
    {
        Livewire::test(ListInvoices::class)
            ->callTableAction('generate', data: [
                'customer_id' => $this->customer->id,
                'as_of' => now()->toDateString(),
            ]);

        $invoice = Invoice::firstOrFail();

        $response = $this->get(route('invoices.print', $invoice));

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_adding_manual_line_recalculates_total(): void
    {
        Livewire::test(ListInvoices::class)
            ->callTableAction('generate', data: [
                'customer_id' => $this->customer->id,
                'as_of' => now()->toDateString(),
            ]);

        $invoice = Invoice::firstOrFail();
        $originalTotal = (float) $invoice->total;

        Livewire::test(LinesRelationManager::class, [
            'ownerRecord' => $invoice,
            'pageClass' => \App\Filament\Resources\InvoiceResource\Pages\EditInvoice::class,
        ])
            ->callTableAction('create', data: [
                'deskripsi' => 'Biaya handling',
                'qty' => 1,
                'satuan' => 'item',
                'tarif' => 25000,
                'jumlah' => 25000,
            ]);

        $invoice->refresh();
        $this->assertEquals($originalTotal + 25000, $invoice->total);
    }
}

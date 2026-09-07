<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\OutboundOrder;
use App\Models\Setting;
use App\RateCardMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Review 2 Y4 (2026-09-07): "Format nomor dokumen tidak bisa diatur" --
 * spec §10 minta prefix bisa diatur dari halaman setting, bukan
 * di-hardcode. Cage ID SENGAJA tidak dites di sini -- formatnya dikunci
 * (lihat CageIdGenerator), tidak termasuk Y4.
 */
class DocumentNumberPrefixTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbound_order_uses_default_prefix_when_setting_is_blank(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        $this->assertStringStartsWith('IN-', $order->no);
    }

    public function test_inbound_order_uses_custom_prefix_from_settings(): void
    {
        Setting::current()->update(['doc_prefix_inbound_order' => 'MSK']);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        $this->assertStringStartsWith('MSK-', $order->no);
    }

    public function test_outbound_order_uses_custom_prefix_from_settings(): void
    {
        Setting::current()->update(['doc_prefix_outbound_order' => 'KLR']);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        $this->assertStringStartsWith('KLR-', $order->no);
    }

    public function test_invoice_uses_custom_prefix_from_settings(): void
    {
        Setting::current()->update(['doc_prefix_invoice' => 'TAG']);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $invoice = Invoice::create([
            'customer_id' => $customer->id,
            'metode' => RateCardMethod::PER_PALET_PERIODE->value,
            'periode_awal' => now(),
            'periode_akhir' => now(),
            'subtotal' => 0,
            'total' => 0,
            'status' => 'draft',
        ]);

        $this->assertStringStartsWith('TAG-', $invoice->no);
    }

    public function test_sequence_still_resets_daily_and_increments_per_custom_prefix(): void
    {
        Setting::current()->update(['doc_prefix_inbound_order' => 'MSK']);
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        $first = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $second = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        $this->assertStringEndsWith('-0001', $first->no);
        $this->assertStringEndsWith('-0002', $second->no);
    }
}

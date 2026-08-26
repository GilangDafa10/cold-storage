<?php

namespace Tests\Feature;

use App\Filament\Resources\InboundOrderResource\Pages\ListInboundOrders;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Regresi untuk tombol "Cetak Tanda Terima" baru (DRAFT, lihat
 * InboundReceiptController) -- memastikan list page tidak crash gara-gara
 * closure ->url() di action baru itu (pola bug yang sama seperti
 * relationship() crash Penimbangan: closure yang salah bisa lolos review
 * tapi crash begitu benar-benar dirender).
 */
class InboundOrderResourceListTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_page_renders_with_receipt_action(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        Livewire::test(ListInboundOrders::class)->assertSuccessful();
    }
}

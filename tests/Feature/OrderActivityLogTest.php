<?php

namespace Tests\Feature;

use App\Filament\Resources\InboundOrderResource;
use App\Filament\Resources\InboundOrderResource\Pages\CreateInboundOrder;
use App\Filament\Resources\OutboundOrderResource\Pages\CreateOutboundOrder;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundOrder;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review 2 Y5 (2026-09-07): "Log aktivitas tidak mencatat pembuatan
 * order" -- inbound.buat_cage/putaway.scan/outbound.pick/outbound.gate_out
 * sudah tercatat, tapi pembuatan Inbound Order & Outbound Order sendiri
 * (langkah paling awal di masing-masing alur) tidak pernah tercatat.
 */
class OrderActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_inbound_order_writes_activity_log(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        $component = Livewire::test(CreateInboundOrder::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'tanggal' => now()->toDateString(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $order = InboundOrder::firstOrFail();
        $component->assertRedirect(InboundOrderResource::getUrl('edit', ['record' => $order]));
        $log = ActivityLog::where('aksi', 'inbound.buat_order')->where('tabel', 'inbound_orders')->where('record_id', $order->id)->first();

        $this->assertNotNull($log, 'pembuatan Inbound Order harus tercatat di activity_logs');
        $this->assertSame($user->id, $log->user_id);
    }

    public function test_creating_outbound_order_writes_activity_log(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);

        Livewire::test(CreateOutboundOrder::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'tanggal' => now()->toDateString(),
                'lines' => [
                    ['product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus'],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $order = OutboundOrder::firstOrFail();
        $log = ActivityLog::where('aksi', 'outbound.buat_order')->where('tabel', 'outbound_orders')->where('record_id', $order->id)->first();

        $this->assertNotNull($log, 'pembuatan Outbound Order harus tercatat di activity_logs');
        $this->assertSame($user->id, $log->user_id);
    }
}

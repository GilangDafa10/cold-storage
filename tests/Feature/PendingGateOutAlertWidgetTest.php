<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\AttentionWidget;
use App\Filament\Widgets\HomeOperationalWidget;
use App\Filament\Widgets\PendingGateOutAlertWidget;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PendingGateOutAlertWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-20 14:00:00');
        $this->actingAs(User::factory()->supervisor()->create());
    }

    protected function picks(): array
    {
        $customer = Customer::create(['kode' => 'QA', 'nama' => 'Pelanggan Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU', 'deskripsi' => 'Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Uji', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'A-0099', 'barcode' => 'A-0099', 'pallet_type_id' => $pallet->id]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()->subDay()]);
        $cage = Cage::create(['cage_asset_id' => $asset->id, 'customer_id' => $customer->id, 'product_id' => $product->id, 'inbound_id' => $inbound->id, 'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => 20, 'jumlah_dus_sisa' => 0, 'gross_kg' => 0, 'tare_kg' => 20, 'net_kg' => 0, 'lot_no' => 'QA', 'status' => CageStatus::PICKED, 'stock_status' => 'Normal', 'tgl_masuk' => today()->subDay()]);
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 20, 'uom' => 'dus']);

        return ['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 1, 'dus_aktual' => 1, 'net_kg_keluar' => 10];
    }

    public function test_header_counts_all_overdue_picks_but_lists_only_the_oldest_five(): void
    {
        $attributes = $this->picks();
        $records = collect();
        foreach (range(3, 9) as $hours) {
            $records->push(Pick::create([...$attributes, 'picked_at' => now()->subHours($hours)]));
        }
        Pick::create([...$attributes, 'picked_at' => now()->subMinutes(15)]);
        Pick::create([...$attributes, 'picked_at' => null]);
        Pick::create([...$attributes, 'picked_at' => now()->subHours(4), 'gateout_at' => now()->subHours(3)]);

        $widget = Livewire::test(PendingGateOutAlertWidget::class);
        $data = $widget->instance()->render()->getData();
        $this->assertSame(7, $data['total']);
        $this->assertSame($records->reverse()->take(5)->pluck('id')->values()->all(), $data['pending']->pluck('id')->all());
        $widget->assertSee('Pengambilan belum dikonfirmasi keluar gudang (7)')->assertSee('5 dari 7 pengambilan ditampilkan');
        $this->assertStringContainsString('aria-expanded="false"', $widget->html());

        $this->get(Dashboard::getUrl())->assertOk()->assertSeeInOrder(['kent-gateout-reminder', 'wms-dashboard-summary'], false);
        $summary = Livewire::test(HomeOperationalWidget::class)->assertDontSee('Pengambilan belum dikonfirmasi')
            ->assertSee('Tidak ada kasus yang perlu ditindaklanjuti');
        $this->assertSame(0, $summary->instance()->attentionSummary['total']);
        Livewire::test(AttentionWidget::class)->assertDontSee('Pengambilan belum dikonfirmasi keluar gudang');
    }

    public function test_empty_and_resolved_queues_do_not_show_the_reminder(): void
    {
        Livewire::test(PendingGateOutAlertWidget::class)->assertDontSee('kent-gateout-reminder', false);
        $pick = Pick::create([...$this->picks(), 'picked_at' => now()->subHours(3)]);
        $widget = Livewire::test(PendingGateOutAlertWidget::class)->assertSee('Pengambilan belum dikonfirmasi keluar gudang (1)');
        $pick->update(['gateout_at' => now()]);
        $widget->call('$refresh')->assertDontSee('kent-gateout-reminder', false);
    }

    public function test_reminder_is_only_visible_to_back_office_roles(): void
    {
        foreach ([User::factory()->admin()->create(), User::factory()->supervisor()->create()] as $user) {
            $this->actingAs($user);
            $this->assertTrue(PendingGateOutAlertWidget::canView());
        }
        foreach ([User::factory()->forkliftDriver()->create(), User::factory()->gateSecurity()->create()] as $user) {
            $this->actingAs($user);
            $this->assertFalse(PendingGateOutAlertWidget::canView());
        }
    }
}

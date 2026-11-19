<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Resources\OutboundOrderResource\Pages\EditOutboundOrder;
use App\Filament\Resources\OutboundOrderResource\Pages\ListOutboundOrders;
use App\Livewire\RecordDrawer;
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
use App\Services\OutboundOrderEditService;
use App\Services\PartialPickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OutboundEditGuardTest extends TestCase
{
    use RefreshDatabase;

    private OutboundOrder $order;

    private Cage $cage;

    private Pick $pick;

    private Product $otherProduct;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        $customer = Customer::create(['kode' => 'F09', 'nama' => 'Uji Edit']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Uji', 'uom' => 'dus']);
        $this->otherProduct = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU2', 'deskripsi' => 'Lain', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Uji', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'F09-CAGE', 'barcode' => 'F09-CAGE', 'pallet_type_id' => $pallet->id]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $location = Location::create(['kode' => 'F09-LOC', 'chamber' => 'F09']);
        $this->cage = Cage::create([
            'customer_id' => $customer->id, 'product_id' => $product->id, 'inbound_id' => $inbound->id,
            'cage_asset_id' => $asset->id, 'pallet_type_id' => $pallet->id, 'location_id' => $location->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'gross_kg' => 120, 'tare_kg' => 20,
            'net_kg' => 100, 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => today()->subDay(), 'lot_no' => 'F09',
        ]);
        $this->order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(), 'status' => 'proses']);
        foreach ([5, 2] as $qty) {
            $line = $this->order->lines()->create(['product_id' => $product->id, 'qty_diminta' => $qty, 'uom' => 'dus', 'fifo_warning' => 'Lama']);
            $pick = $this->order->picks()->create(['outbound_line_id' => $line->id, 'cage_id' => $this->cage->id, 'dus_rencana' => $qty]);
            $this->pick ??= $pick;
        }
    }

    public function test_drawer_rejects_stale_structure_without_repeater_deleting_picks(): void
    {
        $page = Livewire::test(ListOutboundOrders::class)->mountTableAction('edit', $this->order);
        $this->confirm();
        $before = $this->snapshot();
        $page->set('mountedTableActionsData.0.lines.record-'.$this->pick->outbound_line_id.'.qty_diminta', 6)
            ->call('callMountedTableAction')->assertHasTableActionErrors(['lines']);
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_drawer_saves_metadata_on_confirmed_order_without_changing_history(): void
    {
        $this->confirm();
        $lines = $this->order->lines()->get()->toArray();
        $picks = $this->order->picks()->get()->toArray();
        Livewire::test(ListOutboundOrders::class)->callTableAction('edit', $this->order, data: ['tujuan' => 'Alamat drawer', 'no_kendaraan' => 'B 4321 QA'])
            ->assertHasNoTableActionErrors()->assertNoRedirect();
        $this->assertSame('Alamat drawer', $this->order->fresh()->tujuan);
        $this->assertEquals($lines, $this->order->lines()->get()->toArray());
        $this->assertEquals($picks, $this->order->picks()->get()->toArray());
    }

    public function test_drawer_updates_pending_lines_through_the_guarded_service(): void
    {
        $line = $this->order->lines()->first();
        Livewire::test(ListOutboundOrders::class)->mountTableAction('edit', $this->order)
            ->set('mountedTableActionsData.0.lines.record-'.$line->id.'.qty_diminta', 4)
            ->call('callMountedTableAction')->assertHasNoTableActionErrors()->assertNoRedirect();
        $this->assertEquals(4, $line->fresh()->qty_diminta);
        $this->assertSame(0, $this->order->picks()->count());
        $this->assertEquals(10, $this->cage->fresh()->jumlah_dus_sisa);
    }

    public function test_floor_drawer_shows_cage_without_rates_or_back_office_links(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());
        Livewire::test(RecordDrawer::class)->call('open', 'cage', $this->cage->id)
            ->assertSee('F09-CAGE')->assertDontSee('Jenis Tarif')->assertDontSee('Baris tagihan')->assertNoRedirect();
    }

    private function confirm(): void
    {
        app(PartialPickService::class)->execute($this->pick, 5, 70, auth()->user());
    }

    private function payload(): array
    {
        return [...$this->order->fresh()->only(['customer_id', 'tanggal', 'tujuan', 'no_kendaraan', 'status', 'plugin_jam', 'overtime_jam']),
            'lines' => $this->order->lines()->orderBy('id')->get()->mapWithKeys(fn ($line) => ['record-'.$line->id => $line->only(['id', 'product_id', 'qty_diminta', 'uom'])])->all()];
    }

    private function snapshot(): array
    {
        return collect(['outbound_orders', 'outbound_lines', 'picks', 'cages', 'stock_movements', 'activity_logs'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toArray()])->all();
    }

    public static function structuralChanges(): array
    {
        return array_map(fn ($case) => [$case], ['customer', 'product', 'quantity', 'unit', 'add', 'remove', 'other-line']);
    }

    #[DataProvider('structuralChanges')]
    public function test_confirmed_order_rejects_all_structure_changes_atomically(string $change): void
    {
        $this->confirm();
        $payload = $this->payload();
        $keys = array_keys($payload['lines']);
        match ($change) {
            'customer' => $payload['customer_id'] = Customer::create(['kode' => 'OTHER', 'nama' => 'Lain'])->id,
            'product' => $payload['lines'][$keys[0]]['product_id'] = $this->otherProduct->id,
            'quantity' => $payload['lines'][$keys[0]]['qty_diminta'] = 6,
            'unit' => $payload['lines'][$keys[0]]['uom'] = 'kg',
            'add' => $payload['lines']['new'] = ['product_id' => $this->otherProduct->id, 'qty_diminta' => 1, 'uom' => 'dus'],
            'remove' => array_pop($payload['lines']),
            'other-line' => $payload['lines'][$keys[1]]['qty_diminta'] = 3,
        };
        $before = $this->snapshot();
        try {
            app(OutboundOrderEditService::class)->save($this->order, $payload);
            $this->fail('Perubahan struktur harus ditolak');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_livewire_stale_form_cannot_change_quantity_after_driver_confirms(): void
    {
        $page = Livewire::test(EditOutboundOrder::class, ['record' => $this->order->id]);
        $this->confirm();
        $before = $this->snapshot();
        $page->call('$refresh')->assertFormFieldIsDisabled('customer_id')->assertFormFieldIsDisabled('lines');
        $page->set('data.lines.record-'.$this->pick->outbound_line_id.'.qty_diminta', 6)
            ->call('save')->assertHasFormErrors(['lines']);
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_locked_livewire_metadata_save_keeps_all_lines_and_history(): void
    {
        $this->confirm();
        $lines = $this->order->lines()->get()->toArray();
        $picks = $this->order->picks()->get()->toArray();
        Livewire::test(EditOutboundOrder::class, ['record' => $this->order->id])
            ->assertFormFieldIsDisabled('customer_id')->assertFormFieldIsDisabled('lines')
            ->set('data.tujuan', 'Tujuan baru')->set('data.no_kendaraan', 'B 1234 TEST')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Tujuan baru', $this->order->fresh()->tujuan);
        $this->assertSame('B 1234 TEST', $this->order->fresh()->no_kendaraan);
        $this->assertEquals($lines, $this->order->lines()->get()->toArray());
        $this->assertEquals($picks, $this->order->picks()->get()->toArray());
    }

    public function test_unchanged_numeric_values_and_omitted_disabled_lines_are_safe(): void
    {
        $this->confirm();
        $payload = $this->payload();
        foreach ($payload['lines'] as &$line) {
            $line['qty_diminta'] = (int) $line['qty_diminta'];
        }
        unset($line);
        app(OutboundOrderEditService::class)->save($this->order, $payload);
        app(OutboundOrderEditService::class)->save($this->order, ['tujuan' => 'Tanpa struktur']);
        $this->assertSame(2, $this->order->lines()->count());
        $this->assertSame(2, $this->order->picks()->count());
    }

    public function test_locked_product_keeps_readable_selected_option(): void
    {
        $this->confirm();
        $page = Livewire::test(EditOutboundOrder::class, ['record' => $this->order->id]);
        $fields = $page->instance()->form->getFlatFields(withHidden: true, withAbsolutePathKeys: true);
        $field = $fields['data.lines.record-'.$this->pick->outbound_line_id.'.product_id'];
        $this->assertArrayHasKey($this->cage->product_id, $field->getOptions());
        $page->assertSee('SKU1 — Uji');
    }

    public function test_bulk_delete_rejects_confirmed_order_with_clear_notification(): void
    {
        $this->confirm();
        $this->actingAs(User::factory()->supervisor()->create());
        $before = $this->snapshot();
        Livewire::test(ListOutboundOrders::class)
            ->callTableBulkAction('delete', [$this->order])
            ->assertNotified('Order tidak bisa dihapus');
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_supervisor_and_manual_status_change_cannot_reopen_structure(): void
    {
        $this->confirm();
        $this->actingAs(User::factory()->supervisor()->create());
        $this->order->update(['status' => 'draft']);
        Livewire::test(EditOutboundOrder::class, ['record' => $this->order->id])
            ->assertFormFieldIsDisabled('customer_id')->assertFormFieldIsDisabled('lines');
        $payload = $this->payload();
        $payload['lines']['record-'.$this->pick->outbound_line_id]['qty_diminta'] = 6;
        $this->expectException(ValidationException::class);
        app(OutboundOrderEditService::class)->save($this->order, $payload);
    }

    public function test_edit_before_pick_releases_only_own_pending_and_old_scan_is_rejected(): void
    {
        $other = OutboundOrder::create(['customer_id' => $this->order->customer_id, 'tanggal' => today(), 'status' => 'proses']);
        $line = $other->lines()->create(['product_id' => $this->cage->product_id, 'qty_diminta' => 1, 'uom' => 'dus']);
        $reservation = $other->picks()->create(['outbound_line_id' => $line->id, 'cage_id' => $this->cage->id, 'dus_rencana' => 1]);
        $payload = $this->payload();
        $payload['lines']['record-'.$this->pick->outbound_line_id]['qty_diminta'] = 4;
        $cageBefore = $this->cage->fresh()->getAttributes();
        $result = app(OutboundOrderEditService::class)->save($this->order, $payload);
        $this->assertTrue($result['regenerate']);
        $this->assertSame(0, $this->order->picks()->count());
        $this->assertNotNull($reservation->fresh());
        $this->assertSame(0, $this->order->lines()->whereNotNull('fifo_warning')->count());
        $this->assertSame($cageBefore, $this->cage->fresh()->getAttributes());
        $this->expectExceptionMessage('stock-context-changed');
        app(PartialPickService::class)->execute($this->pick, 5, 70, auth()->user());
    }

    public function test_metadata_only_edit_preserves_pending(): void
    {
        $before = $this->order->picks()->get()->toArray();
        $result = app(OutboundOrderEditService::class)->save($this->order, ['tujuan' => 'Baru']);
        $this->assertFalse($result['regenerate']);
        $this->assertEquals($before, $this->order->picks()->get()->toArray());
    }

    public function test_foreign_line_and_cross_customer_product_are_rejected(): void
    {
        $payload = $this->payload();
        $foreign = OutboundOrder::create(['customer_id' => $this->order->customer_id, 'tanggal' => today()]);
        $line = $foreign->lines()->create(['product_id' => $this->cage->product_id, 'qty_diminta' => 1, 'uom' => 'dus']);
        $payload['lines']['record-'.$line->id] = $line->only(['id', 'product_id', 'qty_diminta', 'uom']);
        $before = $this->snapshot();
        try {
            app(OutboundOrderEditService::class)->save($this->order, $payload);
            $this->fail('Baris asing harus ditolak');
        } catch (ValidationException) {
            $this->assertEquals($before, $this->snapshot());
        }
        $payload = $this->payload();
        $payload['customer_id'] = Customer::create(['kode' => 'NEW', 'nama' => 'Customer baru'])->id;
        $this->expectException(ValidationException::class);
        app(OutboundOrderEditService::class)->save($this->order, $payload);
    }

    public function test_customer_change_with_valid_lines_clears_old_pending(): void
    {
        $customer = Customer::create(['kode' => 'NEW', 'nama' => 'Customer baru']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'NEW', 'deskripsi' => 'Baru', 'uom' => 'dus']);
        $payload = $this->payload();
        $payload['customer_id'] = $customer->id;
        foreach ($payload['lines'] as &$line) {
            $line['product_id'] = $product->id;
        }
        unset($line);
        app(OutboundOrderEditService::class)->save($this->order, $payload);
        $this->assertSame($customer->id, $this->order->fresh()->customer_id);
        $this->assertSame(0, $this->order->picks()->count());
    }

    public function test_failure_after_header_update_rolls_back_all_changes(): void
    {
        $payload = $this->payload();
        $payload['tujuan'] = 'Tidak boleh tersimpan';
        $payload['lines']['record-'.$this->pick->outbound_line_id]['qty_diminta'] = 4;
        $before = $this->snapshot();
        OutboundLine::updating(function () {
            throw new \RuntimeException('f09-injected-failure');
        });
        try {
            app(OutboundOrderEditService::class)->save($this->order, $payload);
            $this->fail('Kegagalan harus membatalkan transaksi');
        } catch (\RuntimeException $e) {
            $this->assertSame('f09-injected-failure', $e->getMessage());
        } finally {
            OutboundLine::flushEventListeners();
            OutboundLine::clearBootedModels();
        }
        $this->assertEquals($before, $this->snapshot());
    }

    public static function protectedModelWrites(): array
    {
        return array_map(fn ($case) => [$case], ['customer', 'line-update', 'line-delete', 'line-create', 'order-delete']);
    }

    #[DataProvider('protectedModelWrites')]
    public function test_model_writes_cannot_bypass_confirmed_guard(string $change): void
    {
        $this->confirm();
        $before = $this->snapshot();
        try {
            match ($change) {
                'customer' => $this->order->update(['customer_id' => Customer::create(['kode' => 'OTHER', 'nama' => 'Lain'])->id]),
                'line-update' => $this->order->lines()->first()->update(['qty_diminta' => 6]),
                'line-delete' => $this->order->lines()->latest('id')->first()->delete(),
                'line-create' => $this->order->lines()->create(['product_id' => $this->otherProduct->id, 'qty_diminta' => 1, 'uom' => 'dus']),
                'order-delete' => $this->order->delete(),
            };
            $this->fail('Penulisan model harus ditolak');
        } catch (ValidationException) {
            $this->assertEquals($before, $this->snapshot());
        }

    }
}

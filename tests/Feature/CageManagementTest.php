<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Livewire\RecordDrawer;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CageManagementService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CageManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_drawer_edit_updates_only_metadata_and_audits_the_change(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $cage = $this->makeCage();
        $before = $cage->only(['cage_asset_id', 'customer_id', 'product_id', 'net_kg', 'jumlah_dus_sisa', 'tgl_masuk', 'status', 'location_id']);
        $page = Livewire::withQueryParams(['cage' => $cage->id])->test(InboundWork::class)
            ->callAction('correctCage', data: ['lot_no' => 'LOT-CORRECTED', 'expiry_date' => '2027-01-10', 'stock_status' => 'Hold', 'reason' => 'Koreksi setelah pemeriksaan'])
            ->assertHasNoActionErrors();
        $cage->refresh();
        $this->assertSame('LOT-CORRECTED', $cage->lot_no);
        $this->assertSame('Hold', $cage->stock_status);
        $this->assertEquals($before, $cage->only(array_keys($before)));
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'cage.update', 'record_id' => $cage->id, 'user_id' => $user->id]);
    }

    public function test_shared_drawer_edit_and_delete_close_cleanly_without_deleting_the_asset(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $cage = $this->makeCage(['status' => CageStatus::PENDING, 'location_id' => null]);
        $assetId = $cage->cage_asset_id;
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => $cage->jumlah_dus_awal,
            'net_kg' => $cage->net_kg, 'tanggal' => today(), 'ref_type' => InboundOrder::class, 'ref_id' => $cage->inbound_id]);
        Livewire::test(RecordDrawer::class)->call('open', 'cage', $cage->id)->assertActionExists(['details', 'cageWork']);
        $page = Livewire::withQueryParams(['cage' => $cage->id])->test(InboundWork::class)
            ->callAction('correctCage', data: ['lot_no' => 'LOT-SHARED', 'expiry_date' => null, 'stock_status' => 'Normal', 'reason' => 'Koreksi melalui halaman kerja'])
            ->assertHasNoActionErrors();
        $this->assertSame('LOT-SHARED', $cage->fresh()->lot_no);
        $page->callAction('deletePendingCage', data: ['reason' => 'Hapus penerimaan duplikat'])
            ->assertSet('correctionCageId', null)->assertSet('mountedActions', []);
        $this->assertDatabaseMissing('cages', ['id' => $cage->id]);
        $this->assertDatabaseHas('cage_assets', ['id' => $assetId]);
        $this->assertDatabaseMissing('stock_movements', ['cage_id' => $cage->id]);
        $this->assertSame('draft', $cage->inboundOrder->fresh()->status);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'cage.delete', 'record_id' => $cage->id]);
    }

    public function test_table_delete_removes_only_an_unused_pending_cycle(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $cage = $this->makeCage(['status' => CageStatus::PENDING]);
        Livewire::withQueryParams(['cage' => $cage->id])->test(InboundWork::class)
            ->callAction('deletePendingCage', data: ['reason' => 'Hapus penerimaan duplikat'])->assertSet('mountedActions', []);
        $this->assertDatabaseMissing('cages', ['id' => $cage->id]);
        $this->assertDatabaseHas('cage_assets', ['id' => $cage->cage_asset_id]);
    }

    public function test_edit_ignores_stock_identity_and_date_tampering_and_rejects_stale_forms(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $cage = $this->makeCage();
        $service = app(CageManagementService::class);
        $data = [...$cage->only(CageManagementService::FIELDS), 'revision' => $service->revision($cage)];
        $before = $cage->getAttributes();
        $service->save($cage, [...$data, 'lot_no' => 'SAFE', 'net_kg' => 99999, 'jumlah_dus_sisa' => 0,
            'status' => 'OUT', 'tgl_masuk' => '2000-01-01', 'cage_asset_id' => 9999, 'pricing_type_id' => 9999], $user);
        $this->assertSame($before['net_kg'], $cage->fresh()->getRawOriginal('net_kg'));
        $this->assertSame(10, $cage->fresh()->jumlah_dus_sisa);
        $this->assertSame(CageStatus::STORED, $cage->fresh()->status);
        $this->assertSame($before['tgl_masuk'], $cage->fresh()->getRawOriginal('tgl_masuk'));
        $this->assertSame($before['cage_asset_id'], $cage->fresh()->cage_asset_id);
        $this->expectException(ValidationException::class);
        $service->save($cage, [...$data, 'lot_no' => 'STALE'], $user);
    }

    public function test_reserved_stock_cannot_change_eligibility_and_keeps_the_pick(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $cage = $this->makeCage();
        $pick = $this->reserve($cage);
        $service = app(CageManagementService::class);
        try {
            $service->save($cage, [...$cage->only(CageManagementService::FIELDS), 'revision' => $service->revision($cage), 'stock_status' => 'Damaged'], $user);
            $this->fail('Reserved stock eligibility was changed.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('stock_status', $error->errors());
        }
        $this->assertSame('Normal', $cage->fresh()->stock_status);
        $this->assertDatabaseHas('picks', ['id' => $pick->id, 'cage_id' => $cage->id]);
        $this->assertDatabaseMissing('activity_logs', ['aksi' => 'cage.update']);
    }

    public function test_submitting_delete_after_a_putaway_does_not_remove_stock(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $cage = $this->makeCage(['status' => CageStatus::PENDING]);
        $page = Livewire::withQueryParams(['cage' => $cage->id])->test(InboundWork::class)->mountAction('deletePendingCage')->setActionData(['reason' => 'Penerimaan duplikat terdeteksi']);
        $cage->update(['status' => CageStatus::STORED]);
        $page->callMountedAction();
        $this->assertDatabaseHas('cages', ['id' => $cage->id, 'status' => 'STORED']);
        $this->assertDatabaseMissing('activity_logs', ['aksi' => 'cage.delete']);
    }

    public function test_billing_and_pick_references_prevent_deletion_even_for_pending_cages(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $service = app(CageManagementService::class);
        foreach (['pick', 'billing'] as $link) {
            $cage = $this->makeCage(['status' => CageStatus::PENDING]);
            if ($link === 'pick') {
                $this->reserve($cage);
            } else {
                $invoice = Invoice::create(['customer_id' => $cage->customer_id, 'periode_awal' => today()->startOfMonth(), 'periode_akhir' => today()->endOfMonth(), 'metode' => 'bulanan', 'status' => 'draft']);
                InvoiceLine::create(['invoice_id' => $invoice->id, 'cage_id' => $cage->id, 'deskripsi' => 'Uji', 'qty' => 1, 'satuan' => 'cage', 'tarif' => 1, 'jumlah' => 1]);
            }
            try {
                $service->delete($cage, $user);
                $this->fail('Linked cage was deleted.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('cage', $error->errors());
            }
            $this->assertDatabaseHas('cages', ['id' => $cage->id]);
        }
    }

    public function test_role_and_closed_cycle_guards_are_enforced_in_the_service(): void
    {
        $cage = $this->makeCage();
        $service = app(CageManagementService::class);
        foreach (['admin', 'forkliftDriver', 'gateSecurity'] as $role) {
            $user = User::factory()->{$role}()->create();
            $this->actingAs($user);
            try {
                $service->delete($cage, $user);
                $this->fail('Unauthorized delete.');
            } catch (AuthorizationException $error) {
                $this->assertDatabaseHas('cages', ['id' => $cage->id]);
            }
        }
        foreach (['forkliftDriver', 'gateSecurity'] as $role) {
            $user = User::factory()->{$role}()->create();
            try {
                $service->save($cage, [], $user);
                $this->fail('Unauthorized update.');
            } catch (AuthorizationException $error) {
                $this->assertSame('LOT1', $cage->fresh()->lot_no);
            }
        }
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        foreach ([CageStatus::PICKED, CageStatus::OUT] as $status) {
            $cage->update(['status' => $status]);
            $this->assertNotNull($service->editBlockReason($cage));
            try {
                $service->save($cage, [...$cage->only(CageManagementService::FIELDS), 'revision' => $service->revision($cage), 'lot_no' => 'BLOCKED'], $user);
                $this->fail('Closed cycle changed.');
            } catch (ValidationException $error) {
                $this->assertSame('LOT1', $cage->fresh()->lot_no);
            }
        }
    }

    private function reserve(Cage $cage): Pick
    {
        $order = OutboundOrder::create(['customer_id' => $cage->customer_id, 'tanggal' => today()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 1, 'uom' => 'dus']);

        return Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 1]);
    }

    protected function makeCage(array $overrides = []): Cage
    {
        $customer = $overrides['customer'] ?? Customer::firstOrCreate(['nama' => 'PT Uji'], ['kode' => 'C'.rand(1000, 9999)]);
        $product = $overrides['product'] ?? Product::firstOrCreate(['customer_id' => $customer->id, 'kode' => 'SKU1'], ['deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(1000, 9999), 'tare_kg' => 20]);
        $order = $overrides['inboundOrder'] ?? InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        unset($overrides['customer'], $overrides['product'], $overrides['inboundOrder']);

        $cageAsset = CageAsset::create(['kode' => 'CG-'.rand(100000, 999999), 'barcode' => 'CG-'.rand(100000, 999999), 'pallet_type_id' => $pallet->id]);

        $defaults = [
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 220,
            'tare_kg' => 20,
            'net_kg' => 200,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->toDateString(),
        ];

        return Cage::create(array_merge($defaults, $overrides));
    }
}

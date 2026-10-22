<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanGateOut;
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
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Billing\BillingBlocked;
use App\Services\GateOutService;
use App\Services\InvoiceGenerationService;
use App\Services\PendingGateOutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PendingGateOutBillingTest extends TestCase
{
    use RefreshDatabase;

    private function pick(): Pick
    {
        $customer = Customer::create(['kode' => 'QA', 'nama' => 'Pelanggan Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU', 'deskripsi' => 'Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Uji', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'A-0003', 'barcode' => 'A-0003', 'pallet_type_id' => $pallet->id]);
        $in = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-09-11']);
        $cage = Cage::create(['cage_asset_id' => $asset->id, 'customer_id' => $customer->id, 'product_id' => $product->id, 'inbound_id' => $in->id, 'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => 18, 'jumlah_dus_sisa' => 0, 'gross_kg' => 0, 'tare_kg' => 20, 'net_kg' => 0, 'lot_no' => 'QA', 'status' => CageStatus::PICKED, 'stock_status' => 'Normal', 'tgl_masuk' => '2026-09-11']);
        $out = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-09-26', 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $out->id, 'product_id' => $product->id, 'qty_diminta' => 18, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $out->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 18, 'dus_aktual' => 18, 'net_kg_keluar' => 180, 'picked_at' => '2026-09-26 14:47:30']);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 18, 'net_kg' => 180, 'tanggal' => '2026-09-11']);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 18, 'net_kg' => 180, 'tanggal' => '2026-09-26', 'ref_type' => 'pick', 'ref_id' => $pick->id]);

        return $pick;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    }

    public function test_overdue_and_billing_guard_are_customer_and_period_scoped(): void
    {
        $pick = $this->pick();
        $service = app(PendingGateOutService::class);
        $other = Customer::create(['kode' => 'OTHER', 'nama' => 'Lain']);
        $this->assertSame(1, $service->overdue()->count());
        $service->assertBillable($other, Carbon::parse('2026-09-01'));
        $service->assertBillable($pick->cage->customer, Carbon::parse('2026-08-01'));
        $this->expectException(BillingBlocked::class);
        $service->assertBillable($pick->cage->customer, Carbon::parse('2026-09-01'));
    }

    public function test_generate_and_preview_block_even_without_rate_card_or_with_strict_false(): void
    {
        $pick = $this->pick();
        $service = app(InvoiceGenerationService::class);
        $preview = $service->previewForCustomer($pick->cage->customer, Carbon::parse('2026-09-01'));
        $this->assertStringContainsString('belum dikonfirmasi', $preview['blocked']);
        $this->expectException(BillingBlocked::class);
        $service->generateForCustomer($pick->cage->customer, Carbon::parse('2026-09-01'), strict: false);
    }

    public function test_supervisor_records_actual_exit_and_audit_without_touching_movement_date(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $pick = $this->pick();
        $saved = app(GateOutService::class)->execute('A-0003', $user, Carbon::parse('2026-09-26 16:00:00'), 'Surat jalan menunjukkan truk keluar pukul 16.00', $pick->id);
        $this->assertSame('2026-09-26 16:00:00', $saved->gateout_at->format('Y-m-d H:i:s'));
        $this->assertSame(now()->format('Y-m-d H:i:s'), $saved->gateout_recorded_at->format('Y-m-d H:i:s'));
        $this->assertSame($user->id, $saved->gateout_by);
        $this->assertSame('2026-09-26', $saved->cage->tgl_keluar->toDateString());
        $this->assertSame(CageStatus::OUT, $saved->cage->status);
        $this->assertSame(2, StockMovement::count());
        app(PendingGateOutService::class)->assertBillable($saved->cage->customer, Carbon::parse('2026-09-01'));
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'outbound.gate_out_late', 'record_id' => $pick->id, 'user_id' => $user->id]);
    }

    public function test_future_or_pre_pick_time_is_rejected_without_partial_writes(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $pick = $this->pick();
        foreach (['2026-09-25 16:00:00', '2026-10-20 12:00:00'] as $date) {
            try {
                app(GateOutService::class)->execute('A-0003', $user, Carbon::parse($date), 'Verifikasi surat jalan asli', $pick->id);
                $this->fail('Invalid actual time must be rejected');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('actualExitAt', $e->errors());
            }
        }
        $this->assertNull($pick->fresh()->gateout_at);
        $this->assertSame(CageStatus::PICKED, $pick->cage->fresh()->status);
    }

    public function test_admin_records_actual_exit_with_reason_actor_and_separate_recording_time(): void
    {
        $this->actingAs($admin = User::factory()->admin()->create());
        $pick = $this->pick();
        $reason = 'Verifikasi jam keberangkatan pada surat jalan asli';
        Livewire::test(ScanGateOut::class)
            ->assertSee('Catat Waktu Keluar')
            ->call('selectPending', $pick->id)
            ->set('actualExitAt', '2026-09-26T16:00')
            ->set('exitReason', $reason)
            ->call('confirmActualExit')->assertHasNoErrors()
            ->assertSet('selectedPickId', null);
        $saved = $pick->fresh();
        $this->assertSame('2026-09-26 16:00:00', $saved->gateout_at->format('Y-m-d H:i:s'));
        $this->assertSame(now()->format('Y-m-d H:i:s'), $saved->gateout_recorded_at->format('Y-m-d H:i:s'));
        $this->assertSame($admin->id, $saved->gateout_by);
        $this->assertSame($reason, $saved->gateout_reason);
        $this->assertSame('2026-09-26', $saved->cage->tgl_keluar->toDateString());
        $this->assertSame(2, StockMovement::count());
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'outbound.gate_out_late', 'record_id' => $pick->id, 'user_id' => $admin->id]);
    }

    public function test_admin_cannot_save_missing_reason_or_invalid_actual_exit_time(): void
    {
        $this->actingAs($admin = User::factory()->admin()->create());
        $pick = $this->pick();
        Livewire::test(ScanGateOut::class)->call('selectPending', $pick->id)
            ->set('actualExitAt', '2026-09-26T16:00')->set('exitReason', '')
            ->call('confirmActualExit')->assertHasErrors(['exitReason']);
        foreach (['2026-09-25T16:00:00', '2026-10-20T12:00:00'] as $at) {
            Livewire::test(ScanGateOut::class)->call('selectPending', $pick->id)
                ->assertSee('Validasi menggunakan jam server.')
                ->set('actualExitAt', $at)->set('exitReason', 'Verifikasi surat jalan asli')
                ->call('confirmActualExit')->assertHasErrors(['actualExitAt'])
                ->assertSet('selectedPickId', $pick->id);
        }
        foreach ([['2026-09-26 16:00:00', '   ', 'exitReason'], ['2026-09-25 16:00:00', 'Verifikasi surat jalan asli', 'actualExitAt'], ['2026-10-20 12:00:00', 'Verifikasi surat jalan asli', 'actualExitAt']] as [$at, $reason, $field]) {
            try {
                app(GateOutService::class)->execute('A-0003', $admin, Carbon::parse($at), $reason, $pick->id);
                $this->fail('Invalid actual exit must not be saved');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        }
        $this->assertNull($pick->fresh()->gateout_at);
        $this->assertNull($pick->fresh()->gateout_recorded_at);
        $this->assertSame(CageStatus::PICKED, $pick->cage->fresh()->status);
    }

    public function test_gate_and_forklift_cannot_backdate_through_the_service_or_forged_gate_form(): void
    {
        $pick = $this->pick();
        foreach (['gate_security', 'forklift_driver'] as $role) {
            $this->actingAs($user = User::factory()->create(['role' => $role]));
            try {
                app(GateOutService::class)->execute('A-0003', $user, Carbon::parse('2026-09-26 16:00:00'), 'Verifikasi surat jalan asli', $pick->id);
                $this->fail('Role cannot supply an actual exit timestamp');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->actingAs(User::factory()->gateSecurity()->create());
        Livewire::test(ScanGateOut::class)->assertDontSee('Catat Waktu Keluar')
            ->set('selectedPickId', $pick->id)->set('actualExitAt', '2026-09-26T16:00')
            ->set('exitReason', 'Verifikasi surat jalan asli')
            ->call('confirmActualExit')->assertForbidden();
        $this->assertNull($pick->fresh()->gateout_at);
        $this->assertNull($pick->fresh()->gateout_by);
    }

    public function test_warning_allows_current_departure_but_gate_cannot_backdate(): void
    {
        $pick = $this->pick();
        $gate = User::factory()->gateSecurity()->create();
        $this->actingAs($gate);
        Livewire::test(ScanGateOut::class)->call('scan', 'A-0003')->call('confirmExit')->assertSet('status', 'success');
        $this->assertSame(now()->format('Y-m-d H:i:s'), $pick->fresh()->gateout_at->format('Y-m-d H:i:s'));
        Livewire::test(ScanGateOut::class)->call('selectPending', $pick->id)->assertForbidden();
    }

    public function test_confirm_actual_exit_from_livewire_and_resending_is_idempotent(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $pick = $this->pick();
        Livewire::test(ScanGateOut::class)->call('selectPending', $pick->id)->set('actualExitAt', '2026-09-26T16:00')->set('exitReason', 'Verifikasi surat jalan asli')->call('confirmActualExit')->assertHasNoErrors();
        $this->assertNotNull($pick->fresh()->gateout_recorded_at);
        $this->expectExceptionMessage('already-out');
        app(GateOutService::class)->execute('A-0003', $user, Carbon::parse('2026-09-26 16:00:00'), 'Verifikasi surat jalan asli', $pick->id);
    }

    public function test_warning_threshold_can_be_changed_and_is_not_a_billing_grace_period(): void
    {
        $pick = $this->pick();
        $pick->update(['picked_at' => now()->subMinutes(30)]);
        Setting::current()->update(['gateout_warning_minutes' => 60]);
        $this->assertSame(0, app(PendingGateOutService::class)->overdue()->count());
        $this->expectException(BillingBlocked::class);
        app(PendingGateOutService::class)->assertBillable($pick->cage->customer, now()->startOfMonth());
    }

    public function test_legacy_out_without_gate_confirmation_can_be_completed(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $pick = $this->pick();
        $pick->cage->update(['status' => CageStatus::OUT, 'tgl_keluar' => '2026-09-26']);
        $saved = app(GateOutService::class)->execute('A-0003', $user, Carbon::parse('2026-09-26 16:00:00'), 'Verifikasi data pengambilan lama', $pick->id);
        $this->assertNotNull($saved->gateout_at);
    }

    public function test_actual_september_exit_stops_storage_charges_before_october(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $pick = $this->pick();
        $type = PricingType::where('nama', 'Storage - KG Daily')->firstOrFail();
        $pick->cage->update(['pricing_type_id' => $type->id]);
        RateCard::create(['customer_id' => $pick->cage->customer_id, 'pricing_type_id' => $type->id, 'tarif' => 1, 'minimum' => 0]);
        app(GateOutService::class)->execute('A-0003', $user, Carbon::parse('2026-09-26 16:00:00'), 'Waktu asli sesuai surat jalan', $pick->id);
        $service = app(InvoiceGenerationService::class);
        $invoice = $service->generateForCustomer($pick->cage->customer, Carbon::parse('2026-09-01'))->sole();
        $this->assertSame(2880.0, (float) $invoice->subtotal);
        $this->assertSame('2026-09-26', $invoice->lines->first()->periode_akhir->toDateString());
        $this->assertSame(16, (int) $invoice->lines->first()->hari);
        $this->assertSame([], app(InvoiceGenerationService::class)->previewForCustomer($pick->cage->customer, Carbon::parse('2026-10-01'))['lines']);
    }

    public function test_recording_past_exit_does_not_silently_change_existing_invoice(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $pick = $this->pick();
        $invoice = Invoice::create(['customer_id' => $pick->cage->customer_id, 'metode' => 'QA', 'periode_awal' => '2026-09-01', 'periode_akhir' => '2026-09-30', 'status' => 'terbit', 'subtotal' => 100, 'total' => 100, 'ppn' => 0]);
        InvoiceLine::create(['invoice_id' => $invoice->id, 'cage_id' => $pick->cage_id, 'jenis_baris' => 'sewa_harian', 'periode_awal' => '2026-09-11', 'periode_akhir' => '2026-09-30', 'deskripsi' => 'Sewa tercatat', 'qty' => 1, 'satuan' => 'kg', 'tarif' => 100, 'jumlah' => 100]);
        $saved = app(GateOutService::class)->execute('A-0003', $user, Carbon::parse('2026-09-26 16:00:00'), 'Waktu asli sesuai surat jalan', $pick->id);
        $this->assertNotNull($saved->gateout_at);
        $this->assertTrue($saved->gateout_invoice_review);
        $this->assertSame(100.0, (float) $invoice->fresh()->total);
        try {
            app(PendingGateOutService::class)->assertBillable($pick->cage->customer, Carbon::parse('2026-10-01'));
            $this->fail('Unreviewed invoice must block generation');
        } catch (BillingBlocked $e) {
            $this->assertSame(PendingGateOutService::REVIEW_BLOCKED, $e->getCode());
        }
        app(PendingGateOutService::class)->acknowledgeReview($saved, $user, 'Invoice sudah ditinjau dan referensi koreksi dicatat');
        $this->assertSame($user->id, $saved->fresh()->gateout_invoice_reviewed_by);
        app(PendingGateOutService::class)->assertBillable($pick->cage->customer, Carbon::parse('2026-10-01'));
    }
}

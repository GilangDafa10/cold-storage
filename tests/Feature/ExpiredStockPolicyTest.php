<?php

namespace Tests\Feature;

use App\Exceptions\ExpiredStockException;
use App\FifoMode;
use App\Filament\Pages\ScanGateOut;
use App\Filament\Pages\ScanPick;
use App\Models\User;
use App\Services\FifoService;
use App\Services\GateOutService;
use App\Services\PartialPickService;
use App\Services\PickOverrideService;
use App\Services\StockEligibilityService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Support\StockAuditTestCase;

class ExpiredStockPolicyTest extends StockAuditTestCase
{
    public static function rolesAndQuantities(): array
    {
        return [['admin', 10], ['admin', 5], ['supervisor', 10], ['supervisor', 5], ['forkliftDriver', 10], ['forkliftDriver', 5]];
    }

    #[DataProvider('rolesAndQuantities')]
    public function test_expired_confirmation_cannot_change_any_stock_or_history_even_with_legacy_reason(string $role, int $dus): void
    {
        $this->actingAs(User::factory()->{$role}()->create());
        $cage = $this->cage(['expiry_date' => today()->subDay()]);
        $pick = $this->reserve($cage, $dus, ['alasan_override' => 'Persetujuan QC lama']);
        $before = $this->stockSnapshot();
        try {
            app(PartialPickService::class)->execute($pick, $dus, $dus === 5 ? 70 : null, auth()->user());
            $this->fail('Expired harus ditolak tanpa pengecualian.');
        } catch (ExpiredStockException $error) {
            $this->assertSame('stock-expired', $error->getMessage());
            $this->assertStringContainsString($cage->cage_id, $error->userMessage);
            $this->assertStringContainsString('14/10/2026', $error->userMessage);
        }
        $this->assertSame($before, $this->stockSnapshot());
    }

    public static function backOfficeRoles(): array
    {
        return [['admin'], ['supervisor']];
    }

    #[DataProvider('backOfficeRoles')]
    public function test_direct_expired_override_is_rejected_and_not_a_candidate(string $role): void
    {
        $this->actingAs(User::factory()->{$role}()->create());
        $pick = $this->reserve($this->cage());
        $candidate = $this->cage(['expiry_date' => today()->subDay()]);
        $service = app(PickOverrideService::class);
        $this->assertFalse($service->candidates($pick)->whereKey($candidate->id)->exists());
        $before = $this->stockSnapshot();
        try {
            $service->replace($pick, $candidate->id, 'Supervisor/QC mengizinkan');
            $this->fail('Alasan tidak boleh menjadi bypass.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('kedaluwarsa', $error->errors()['cage_id'][0]);
        }
        $this->assertSame($before, $this->stockSnapshot());
    }

    public static function modes(): array
    {
        return array_map(fn (FifoMode $mode) => [$mode->value], FifoMode::cases());
    }

    #[DataProvider('modes')]
    public function test_every_mode_excludes_expired_but_keeps_today_and_unrecorded_dates(string $mode): void
    {
        $this->customer->update(['fifo_mode' => $mode]);
        $expired = $this->cage(['expiry_date' => today()->subDay()]);
        $today = $this->cage(['expiry_date' => today()]);
        $unknown = $this->cage(['expiry_date' => null]);
        $ids = app(FifoService::class)->availableCagesFifoOrder($this->customer->id, $this->product->id)->pluck('id')->all();
        $this->assertNotContains($expired->id, $ids);
        $this->assertContains($today->id, $ids);
        $this->assertContains($unknown->id, $ids);
    }

    public function test_local_midnight_boundary_is_based_on_application_date_not_rolling_hours(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $cage = $this->cage(['expiry_date' => '2026-10-15']);
        $this->travelTo(Carbon::parse('2026-10-15 23:59:59', 'Asia/Jakarta'));
        $this->assertFalse(app(StockEligibilityService::class)->isExpired($cage));
        $this->travelTo(Carbon::parse('2026-10-16 00:00:00', 'Asia/Jakarta'));
        $this->assertTrue(app(StockEligibilityService::class)->isExpired($cage));
    }

    public function test_today_and_null_expiry_can_still_be_overridden_picked_and_gated_out(): void
    {
        foreach ([today(), null] as $expiry) {
            $original = $this->cage(['expiry_date' => $expiry]);
            $candidate = $this->cage(['expiry_date' => $expiry]);
            $pick = $this->reserve($original, 10);
            app(PickOverrideService::class)->replace($pick, $candidate->id, 'Cage lebih mudah diakses');
            app(PartialPickService::class)->execute($pick, 10, null, auth()->user());
            app(GateOutService::class)->execute($candidate->cage_id, auth()->user());
            $this->assertNotNull($pick->fresh()->gateout_at);
        }
    }

    public static function gateQuantities(): array
    {
        return [[10], [5]];
    }

    #[DataProvider('gateQuantities')]
    public function test_expiry_after_pick_blocks_gate_out_and_keeps_existing_movement(int $dus): void
    {
        $cage = $this->cage();
        $pick = $this->reserve($cage, $dus);
        app(PartialPickService::class)->execute($pick, $dus, $dus === 5 ? 70 : null, auth()->user());
        $cage->update(['expiry_date' => today()->subDay()]);
        $before = $this->stockSnapshot();
        Livewire::test(ScanGateOut::class)->assertSee('Kedaluwarsa')
            ->call('scan', $cage->cage_id)->assertSet('status', 'error')->assertSee('14/10/2026');
        $this->assertSame($before, $this->stockSnapshot());
        $this->assertNull($pick->fresh()->gateout_at);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_queues_and_scan_show_expiry_and_disabled_confirmation_with_cancel_recovery(): void
    {
        $cage = $this->cage(['expiry_date' => today()->subDay()]);
        $pick = $this->reserve($cage);
        $before = $this->stockSnapshot();
        $component = Livewire::test(ScanPick::class)->assertSee('14/10/2026')->assertSee('Kedaluwarsa')
            ->call('scan', $cage->cage_id)->assertSet('status', 'error')->assertSet('scannedPickId', $pick->id)
            ->assertSee('Batal dan pindai ulang')->assertSee('Kondisi: Normal');
        $this->assertMatchesRegularExpression('/<button[^>]*disabled[^>]*wire:click="confirmDus"|<button[^>]*wire:click="confirmDus"[^>]*disabled/s', $component->html());
        $component->call('confirmDus')->call('savePick')->assertSet('status', 'error');
        $component->call('cancelScan')->assertSet('step', 'cage')->assertSet('scannedPickId', null);
        $this->assertSame($before, $this->stockSnapshot());
    }

    public function test_expiry_changed_after_scan_blocks_full_and_partial_submission(): void
    {
        foreach ([10, 5] as $dus) {
            $cage = $this->cage();
            $pick = $this->reserve($cage, $dus);
            $component = Livewire::test(ScanPick::class)->call('scan', $cage->cage_id);
            if ($dus === 5) {
                $component->call('confirmDus')->call('savePick')->assertSet('step', 'reweigh')->set('grossBaru', 70);
            }
            $cage->update(['expiry_date' => today()->subDay()]);
            $before = $this->stockSnapshot();
            $component->call($dus === 10 ? 'confirmDus' : 'confirmReweigh')->call('savePick')->assertSet('status', 'error')->assertSee('kedaluwarsa');
            $this->assertNull($pick->fresh()->picked_at);
            $this->assertSame($before, $this->stockSnapshot());
        }
    }

    public function test_override_rechecks_the_database_after_candidate_modal_was_loaded(): void
    {
        $pick = $this->reserve($this->cage());
        $candidate = $this->cage();
        $this->assertTrue(app(PickOverrideService::class)->candidates($pick)->whereKey($candidate->id)->exists());
        $candidate->update(['expiry_date' => today()->subDay()]);
        $before = $this->stockSnapshot();
        try {
            app(PickOverrideService::class)->replace($pick, $candidate->id, 'Valid saat modal dibuka');
            $this->fail('Tanggal harus diperiksa ulang.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('cage_id', $error->errors());
        }
        $this->assertSame($before, $this->stockSnapshot());
    }
}

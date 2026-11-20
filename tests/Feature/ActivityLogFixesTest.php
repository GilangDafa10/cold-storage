<?php

namespace Tests\Feature;

use App\Filament\Pages\LogAktivitas;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PricingType;
use App\Models\SundryCharge;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\UserAccountService;
use App\Support\ActivityLogDisplay;
use App\UserRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ActivityLogFixesTest extends TestCase
{
    use RefreshDatabase;

    private function viewer(): User
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);

        return $user;
    }

    private function log(string $action = 'putaway.scan', string $table = 'cages', int $id = 99): ActivityLog
    {
        return ActivityLogger::record($action, $table, $id);
    }

    public function test_search_action_options_pagination_and_reset_are_dynamic(): void
    {
        $viewer = $this->viewer();
        foreach (range(1, 26) as $i) {
            $this->log('audit.action_'.$i, 'cages', $i);
        }
        $page = Livewire::test(LogAktivitas::class)->set('tableRecordsPerPage', 5);
        $this->assertCount(5, $page->instance()->getTableRecords());
        $first = $page->instance()->getTableRecords()->pluck('id')->all();
        $page->call('gotoPage', 2);
        $second = $page->instance()->getTableRecords()->pluck('id')->all();
        $this->assertEmpty(array_intersect($first, $second));
        $page->searchTable('audit.action_26')->assertCountTableRecords(1)->assertSet('paginators.page', 1);
        $page->call('resetActivityFilters')->assertCountTableRecords(26);
        $page->searchTable($viewer->name)->assertCountTableRecords(26);
        $page->searchTable('cages')->assertCountTableRecords(26);
        $this->assertArrayHasKey('audit.action_26', $page->instance()->getTable()->getFilter('aksi')->getOptions());
        $this->assertSame('audit.action_26', ActivityLogger::label('audit.action_26'));
        $this->assertDatabaseCount('activity_logs', 26);
    }

    public function test_deleted_actor_remains_visible_under_historical_role_filter(): void
    {
        $operator = User::factory()->admin()->create(['name' => 'Operator Historis']);
        $this->actingAs($operator);
        $log = $this->log();
        $operator->delete();
        $this->viewer();
        $this->assertSame(UserRole::ADMIN, $log->fresh()->actorRole());
        Livewire::test(LogAktivitas::class)->assertCanSeeTableRecords([$log])->filterTable('role', 'admin')->assertCanSeeTableRecords([$log]);
    }

    public function test_editing_account_keeps_historical_name_role_and_search(): void
    {
        $operator = User::factory()->admin()->create(['name' => 'Nama Saat Kejadian']);
        $this->actingAs($operator);
        $log = $this->log();
        $operator->update(['name' => 'Nama Setelah Diganti', 'role' => 'supervisor']);
        $this->viewer();
        $fresh = $log->fresh();
        $this->assertSame('Nama Saat Kejadian', $fresh->metadata['actor']['name']);
        $this->assertSame('admin', $fresh->metadata['actor']['role']);
        $this->assertSame('Nama Saat Kejadian', $fresh->actorLabel());
        $this->assertSame(UserRole::ADMIN, $fresh->actorRole());
        Livewire::test(LogAktivitas::class)->filterTable('role', 'admin')->assertCanSeeTableRecords([$log]);
        Livewire::test(LogAktivitas::class)->searchTable('Nama Saat Kejadian')->assertCanSeeTableRecords([$log]);
        Livewire::test(LogAktivitas::class)->searchTable('Nama Setelah Diganti')->assertCanNotSeeTableRecords([$log]);
    }

    public function test_customer_source_displays_identity(): void
    {
        $this->viewer();
        $customer = Customer::create(['kode' => 'AUD-CUSTOMER', 'nama' => 'Pelanggan Audit']);
        $log = $this->log('customer.speed_reviewed', 'customers', $customer->id);
        $this->assertSame('AUD-CUSTOMER · Pelanggan Audit', ActivityLogDisplay::labels(collect([$log]))[$log->id]);
    }

    public function test_safe_change_details_are_visible_without_exposing_secrets(): void
    {
        $this->viewer();
        $log = ActivityLogger::record('cage_asset.tare', 'cage_assets', 999, ['before_kg' => 12, 'after_kg' => 15, 'reason' => 'ALASAN-AUDIT-UNIK-89151', 'password' => 'SECRET89151', 'before' => ['password' => 'HASH89151'], 'after' => ['password' => 'HASHNEW89151']]);
        $this->assertSame('ALASAN-AUDIT-UNIK-89151', $log->metadata['reason']);
        $page = Livewire::test(LogAktivitas::class)->assertCanSeeTableRecords([$log])->assertTableActionDoesNotExist('detail')->assertTableActionDoesNotExist('recordDetails');
        $this->assertStringContainsString('ALASAN-AUDIT-UNIK-89151', $page->html());
        $this->assertStringContainsString('12 → 15', $page->html());
        foreach (['SECRET89151', 'HASH89151', 'HASHNEW89151'] as $secret) {
            $this->assertStringNotContainsString($secret, $page->html());
        }
        $this->assertNull($page->instance()->getTable()->getRecordAction($log));
    }

    public function test_account_ui_records_create_edit_password_delete_with_target_snapshot(): void
    {
        $this->viewer();
        $count = ActivityLog::count();
        Livewire::test(ListUsers::class)->callAction('create', data: ['name' => 'User Audit Baru', 'username' => 'user.audit', 'email' => 'audit@example.test', 'role' => 'admin', 'password' => 'Audit12345!', 'is_active' => true, 'can_create_operational_master' => false])->assertHasNoActionErrors();
        $user = User::where('username', 'user.audit')->firstOrFail();
        $this->assertSame($count + 1, ActivityLog::count());
        Livewire::test(ListUsers::class)->callTableAction('edit', $user, data: ['name' => 'User Audit Diubah'])->assertHasNoTableActionErrors();
        $this->assertSame('User Audit Diubah', $user->fresh()->name);
        $this->assertSame($count + 2, ActivityLog::count());
        Livewire::test(ListUsers::class)->callTableAction('changePassword', $user, data: ['password' => 'Audit67890!', 'password_confirmation' => 'Audit67890!'])->assertHasNoTableActionErrors();
        $this->assertSame($count + 3, ActivityLog::count());
        Livewire::test(ListUsers::class)->callTableAction('delete', $user)->assertHasNoTableActionErrors();
        $this->assertNull($user->fresh());
        $this->assertSame($count + 4, ActivityLog::count());
        $logs = ActivityLog::where('tabel', 'users')->where('record_id', $user->id)->get();
        $this->assertSame(['user.buat', 'user.update', 'user.update', 'user.delete'], $logs->pluck('aksi')->all());
        foreach ($logs as $log) {
            $this->assertArrayHasKey('label', $log->metadata['subject']);
            $this->assertStringNotContainsString('Audit12345!', json_encode($log->metadata));
            $this->assertStringNotContainsString('Audit67890!', json_encode($log->metadata));
        }
        $this->assertTrue($logs[2]->metadata['password_changed']);
        $this->assertSame('User Audit Diubah (@user.audit)', ActivityLogDisplay::labels($logs)[$logs->last()->id]);
    }

    public function test_time_label_follows_configured_timezone(): void
    {
        config(['app.timezone' => 'Asia/Makassar']);
        $this->viewer();
        $log = $this->log();
        $page = Livewire::test(LogAktivitas::class);
        $column = clone $page->instance()->getTable()->getColumn('waktu');
        $column->record($log);
        $this->assertStringEndsWith(' WITA', $column->getDescriptionBelow());
        $this->assertSame('Asia/Makassar', $column->getTimezone());
    }

    public function test_hidden_user_filter_and_search_limits_are_confirmed(): void
    {
        $this->viewer();
        $customer = Customer::create(['kode' => 'AUD-1', 'nama' => 'Pelanggan Audit']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $log = $this->log('inbound.buat_order', 'inbound_orders', $order->id);
        $page = Livewire::test(LogAktivitas::class)->assertCanSeeTableRecords([$log]);
        $this->assertArrayHasKey('user_id', $page->instance()->getTable()->getFilters());
        $this->assertStringNotContainsString('wire:model.live="tableFilters.user_id.value"', $page->html());
        $page->searchTable($order->no)->assertCanNotSeeTableRecords([$log]);
        $putaway = $this->log('putaway.scan', 'cages', 999);
        $page = Livewire::test(LogAktivitas::class);
        $page->searchTable('Konfirmasi Peletakan')->assertCanNotSeeTableRecords([$putaway]);
    }

    public function test_log_fields_are_escaped_and_unknown_tables_do_not_execute_queries(): void
    {
        $this->viewer();
        $xss = '<img src=x onerror=alert(89151)>';
        $log = $this->log($xss, 'unknown_table_89151', 999);
        $page = Livewire::test(LogAktivitas::class)->assertCanSeeTableRecords([$log]);
        $this->assertStringNotContainsString($xss, $page->html());
        $this->assertStringContainsString(e($xss), $page->html());
        $this->assertSame('Catatan #999 · unknown table 89151', ActivityLogDisplay::labels(collect([$log]))[$log->id]);
    }

    public function test_guest_inactive_accounts_and_hydrated_restricted_roles_are_rejected(): void
    {
        $this->get(LogAktivitas::getUrl())->assertRedirect();
        $inactive = User::factory()->supervisor()->create(['is_active' => false]);
        $this->actingAs($inactive)->get(LogAktivitas::getUrl())->assertForbidden();
        $viewer = $this->viewer();
        $page = Livewire::test(LogAktivitas::class);
        $viewer->update(['role' => 'forklift_driver']);
        $this->actingAs($viewer->fresh());
        $page->call('resetActivityFilters')->assertForbidden();
    }

    public function test_calendar_shortcuts_cross_month_end_and_leap_year(): void
    {
        $this->viewer();
        $this->travelTo(Carbon::parse('2024-03-31 12:00:00'));
        Livewire::test(LogAktivitas::class)->call('applyActivityPeriod', '1m')->assertSet('tableFilters.waktu', ['dari' => '2024-03-01', 'sampai' => '2024-03-31']);
        $this->travelTo(Carbon::parse('2024-02-29 12:00:00'));
        Livewire::test(LogAktivitas::class)->call('applyActivityPeriod', '1y')->assertSet('tableFilters.waktu', ['dari' => '2023-03-01', 'sampai' => '2024-02-29']);
        Livewire::test(LogAktivitas::class)->call('applyActivityPeriod', 'invalid')->assertStatus(422);
    }

    public function test_capture_browser_fixture_for_network_failure_audit(): void
    {
        $this->viewer();
        ActivityLogger::record('cage_asset.tare', 'cage_assets', 11, [
            'cage_code' => 'AUD-001', 'before_kg' => 12, 'after_kg' => 15,
            'reason' => 'Tare diperiksa ulang sesuai hasil timbangan',
        ]);
        $response = $this->get(LogAktivitas::getUrl())->assertOk();
        $response->assertSee('Rincian Perubahan')->assertSee('activity-read-feedback', false);
        file_put_contents('/tmp/activity-fixes/full.html', $response->getContent());
        $page = Livewire::test(LogAktivitas::class);
        file_put_contents('/tmp/activity-fixes/normal.html', $page->html());
        $page->filterTable('role', 'admin')->assertCountTableRecords(0);
        file_put_contents('/tmp/activity-fixes/success.json', json_encode([
            'components' => [['snapshot' => json_encode($page->snapshot), 'effects' => $page->effects]],
            'assets' => [],
        ]));
    }

    public function test_account_audit_failure_rolls_back_create_update_and_delete(): void
    {
        $this->viewer();
        $target = User::factory()->admin()->create(['name' => 'Sebelum kegagalan']);
        $before = User::count();
        ActivityLog::creating(fn () => throw new \RuntimeException('Audit unavailable'));
        $service = app(UserAccountService::class);
        foreach (['create', 'update', 'delete'] as $operation) {
            try {
                match ($operation) {
                    'create' => $service->create(['name' => 'Rollback account', 'username' => 'rollback.audit', 'password' => 'Already hashed by form', 'role' => 'admin']),
                    'update' => $service->update($target, ['name' => 'Sesudah kegagalan']),
                    'delete' => $service->delete($target),
                };
                $this->fail('Audit failure must reject '.$operation);
            } catch (\RuntimeException $error) {
                $this->assertSame('Audit unavailable', $error->getMessage());
            }
            $this->assertSame($before, User::count());
            $this->assertSame('Sebelum kegagalan', $target->fresh()->name);
            $this->assertDatabaseCount('activity_logs', 0);
        }
    }

    public function test_legacy_actor_role_and_name_still_use_existing_account(): void
    {
        $viewer = $this->viewer();
        $log = ActivityLog::create(['user_id' => $viewer->id, 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => 55, 'waktu' => now()]);
        Livewire::test(LogAktivitas::class)->filterTable('role', 'supervisor')->searchTable($viewer->name)->assertCanSeeTableRecords([$log]);
    }

    public function test_sundry_source_resolves_order_and_service_description(): void
    {
        $viewer = $this->viewer();
        $customer = Customer::create(['kode' => 'SUND-AUD', 'nama' => 'Pelanggan Sundries Audit']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $type = PricingType::create(['nama' => 'Sundries Audit', 'unit' => 'Item', 'billing_basis' => 'transaction', 'trigger' => 'sundries', 'qty_basis' => 'cage']);
        $charge = SundryCharge::create(['request_token' => (string) Str::uuid(), 'customer_id' => $customer->id, 'inbound_id' => $order->id, 'pricing_type_id' => $type->id, 'description' => 'Layanan tambahan audit', 'unit' => 'Item', 'quantity' => 1, 'rate' => 100, 'amount' => 100, 'occurred_on' => today(), 'created_by' => $viewer->id]);
        $log = $this->log('sundries.add', 'sundry_charges', $charge->id);
        $this->assertSame($order->no.' · Layanan tambahan audit', ActivityLogDisplay::labels(collect([$log]))[$log->id]);
    }

    public function test_service_preserves_supervisor_only_and_self_delete_protection(): void
    {
        $supervisor = $this->viewer();
        $target = User::factory()->admin()->create();
        try {
            app(UserAccountService::class)->delete($supervisor);
            $this->fail('Self delete must fail');
        } catch (AuthorizationException $e) {
            $this->assertTrue($supervisor->fresh()->exists);
        }
        $this->actingAs($target);
        try {
            app(UserAccountService::class)->update($supervisor, ['name' => 'Forbidden']);
            $this->fail('Admin must not manage accounts');
        } catch (AuthorizationException $e) {
            $this->assertSame($supervisor->name, $supervisor->fresh()->name);
        }
        $this->assertDatabaseCount('activity_logs', 0);
    }

    public function test_pin_changes_store_only_a_flag_and_self_edit_keeps_actor_snapshot(): void
    {
        $viewer = $this->viewer();
        $oldName = $viewer->name;
        $service = app(UserAccountService::class);
        $service->update($viewer, ['name' => 'Supervisor setelah diubah']);
        $log = ActivityLog::where('aksi', 'user.update')->sole();
        $this->assertSame($oldName, $log->metadata['actor']['name']);
        $target = User::factory()->forkliftDriver()->create(['pda_pin' => Hash::make('135790')]);
        $hash = Hash::make('246801');
        $service->update($target, ['pda_pin' => $hash]);
        $log = ActivityLog::where('record_id', $target->id)->where('tabel', 'users')->sole();
        $this->assertTrue($log->metadata['pin_changed']);
        $this->assertFalse($log->metadata['password_changed']);
        $this->assertStringNotContainsString($hash, json_encode($log->metadata));
        $this->assertStringNotContainsString('246801', json_encode($log->metadata));
        $this->assertContains('PIN diubah', ActivityLogDisplay::details($log));
    }

    public function test_legacy_changed_field_names_are_visible_without_raw_values(): void
    {
        $log = new ActivityLog(['metadata' => ['changed_fields' => ['password' => 'SECRET-HASH', 'pda_pin' => 'SECRET-PIN', 'unknown_secret' => 'SECRET-OTHER']]]);
        $details = ActivityLogDisplay::details($log);
        $this->assertSame(['Password diubah', 'PIN diubah'], $details);
        $this->assertStringNotContainsString('SECRET', implode(' ', $details));
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\LogAktivitas;
use App\Filament\Resources\InboundOrderResource\Pages\EditInboundOrder;
use App\Filament\Resources\OutboundOrderResource\Pages\EditOutboundOrder;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OrderDateCorrection;
use App\Models\OutboundOrder;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OrderDateCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public static function orderModels(): array
    {
        return [[InboundOrder::class], [OutboundOrder::class]];
    }

    private function order(string $model): InboundOrder|OutboundOrder
    {
        return $model::create(['customer_id' => Customer::create(['kode' => 'DATE', 'nama' => 'Uji tanggal'])->id,
            'tanggal' => '2026-10-21', 'status' => 'draft']);
    }

    #[DataProvider('orderModels')]
    public function test_backdate_rejects_missing_and_short_reason_without_mutation(string $model): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $order = $this->order($model);
        foreach ([null, '   ', 'abcd'] as $reason) {
            try {
                $order->fresh()->update(['tanggal' => '2026-10-14', 'date_correction_reason' => $reason]);
                $this->fail('Missing reason must be rejected');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('data.date_correction_reason', $error->errors());
            }
        }
        $this->assertSame('2026-10-21', $order->fresh()->tanggal->toDateString());
        $this->assertSame(0, OrderDateCorrection::count());
    }

    #[DataProvider('orderModels')]
    public function test_admin_and_supervisor_backdate_records_dates_reason_actor_and_time(string $model): void
    {
        $order = $this->order($model);
        foreach (['admin' => '2026-10-14', 'supervisor' => '2026-10-13'] as $role => $date) {
            $this->actingAs($user = User::factory()->create(['role' => $role]));
            $old = $order->fresh()->tanggal->toDateString();
            $order->fresh()->update(['tanggal' => $date, 'date_correction_reason' => '  Cocokkan dengan surat jalan asli  ']);
            $this->assertDatabaseHas('order_date_corrections', ['order_type' => $model, 'order_id' => $order->id,
                'reason' => 'Cocokkan dengan surat jalan asli', 'user_id' => $user->id]);
            $audit = OrderDateCorrection::where('user_id', $user->id)->firstOrFail();
            $this->assertSame($old, $audit->old_date->toDateString());
            $this->assertSame($date, $audit->new_date->toDateString());
        }
        $this->assertSame(2, OrderDateCorrection::count());
        $this->assertNotNull(OrderDateCorrection::first()->recorded_at);
    }

    #[DataProvider('orderModels')]
    public function test_forklift_gate_and_guest_cannot_bypass_role_guard(string $model): void
    {
        $order = $this->order($model);
        foreach (['forklift_driver', 'gate_security', null] as $role) {
            auth()->forgetGuards();
            if ($role) {
                $this->actingAs(User::factory()->create(['role' => $role]));
            }
            try {
                $order->fresh()->update(['tanggal' => '2026-10-14', 'date_correction_reason' => 'Koreksi tanpa hak akses']);
                $this->fail('Unauthorized role must fail');
            } catch (HttpException $error) {
                $this->assertSame(403, $error->getStatusCode());
            }
        }
        $this->assertSame('2026-10-21', $order->fresh()->tanggal->toDateString());
        $this->assertSame(0, OrderDateCorrection::count());
    }

    public function test_inbound_edit_form_requires_reason_and_clears_it_after_save(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $order = $this->order(InboundOrder::class);
        Livewire::test(EditInboundOrder::class, ['record' => $order->id])
            ->fillForm(['tanggal' => '2026-10-14'])->call('save')
            ->assertHasFormErrors(['date_correction_reason' => 'required'])
            ->fillForm(['date_correction_reason' => 'Tanggal surat jalan terverifikasi'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('2026-10-14', $order->fresh()->tanggal->toDateString());
        $this->assertSame(1, OrderDateCorrection::count());
    }

    public function test_audit_failure_rolls_back_order_change_and_reason_is_not_reusable(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $order = $this->order(InboundOrder::class);
        DB::transaction(function () use ($order) {
            $order->update(['tanggal' => '2026-10-14', 'date_correction_reason' => 'Sesuai dokumen asli yang diperiksa']);
            $this->assertNull($order->date_correction_reason);
        });
        try {
            $order->update(['tanggal' => '2026-10-13']);
            $this->fail('A second correction requires a fresh reason');
        } catch (ValidationException) {
            $this->assertSame('2026-10-14', $order->fresh()->tanggal->toDateString());
        }
        OrderDateCorrection::creating(fn () => throw new \RuntimeException('Audit unavailable'));
        try {
            $order->fresh()->update(['tanggal' => '2026-10-12', 'date_correction_reason' => 'Koreksi kedua sesuai surat jalan']);
            $this->fail('Audit failure must roll back');
        } catch (\RuntimeException $error) {
            $this->assertSame('Audit unavailable', $error->getMessage());
        }
        $this->assertSame('2026-10-14', $order->fresh()->tanggal->toDateString());
        $this->assertSame(1, OrderDateCorrection::count());
    }

    public function test_outbound_edit_form_passes_the_reason_through_the_stock_service(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $order = $this->order(OutboundOrder::class);
        $product = Product::create(['customer_id' => $order->customer_id, 'kode' => 'DATE-SKU', 'deskripsi' => 'Uji tanggal', 'uom' => 'dus']);
        $order->lines()->create(['product_id' => $product->id, 'qty_diminta' => 1, 'uom' => 'dus']);
        Livewire::test(EditOutboundOrder::class, ['record' => $order->id])
            ->fillForm(['tanggal' => '2026-10-14'])->call('save')
            ->assertHasFormErrors(['date_correction_reason' => 'required'])
            ->fillForm(['date_correction_reason' => 'Koreksi sesuai surat jalan pengiriman'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('2026-10-14', $order->fresh()->tanggal->toDateString());
        $this->assertDatabaseHas('order_date_corrections', ['order_type' => OutboundOrder::class, 'order_id' => $order->id]);
    }

    public function test_correction_reason_is_readable_in_activity_table_by_backoffice(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $order = $this->order(InboundOrder::class);
        $order->update(['tanggal' => '2026-10-14', 'date_correction_reason' => 'Surat jalan dikonfirmasi oleh operator gudang']);
        $log = ActivityLog::where('aksi', 'order.date_correction')->firstOrFail();
        Livewire::test(LogAktivitas::class)
            ->assertTableActionDoesNotExist('detail')
            ->assertTableColumnStateSet('date_correction_detail', '21/10/2026 → 14/10/2026 — Surat jalan dikonfirmasi oleh operator gudang ('.auth()->user()->name.')', $log)
            ->assertSee('Surat jalan dikonfirmasi oleh operator gudang')->assertSee('21/10/2026')->assertSee('14/10/2026');
    }

    public function test_unrelated_edits_and_forward_dates_do_not_require_correction_reason(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $order = $this->order(InboundOrder::class);
        $order->update(['supplier' => 'Supplier diperbarui']);
        $order->update(['tanggal' => '2026-10-22']);
        $this->assertSame(0, OrderDateCorrection::count());
        $this->assertSame('2026-10-22', $order->fresh()->tanggal->toDateString());
    }
}

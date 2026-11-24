<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundWork;
use App\Filament\Pages\Pengaturan;
use App\Livewire\Pda\Putaway;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\IncompleteSkuReminderService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\TestCase;

class YellowRevisionCompletionTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-11-10 08:00:00', 'Asia/Jakarta'));
        $this->actingAs(User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'YELLOW', 'nama' => 'PT Uji Penyelesaian']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU-Y', 'deskripsi' => 'Barang Uji', 'uom' => 'dus']);
    }

    private function cage(bool $temporary = false, string $status = 'PENDING'): Cage
    {
        $n = ++$this->sequence;
        $product = $temporary ? Product::firstOrCreate(['customer_id' => $this->customer->id, 'kode' => 'BELUM DIKETAHUI'], ['deskripsi' => 'BELUM DIKETAHUI', 'uom' => 'kg', 'is_temporary' => true]) : $this->product;
        $pallet = PalletType::firstOrCreate(['nama' => 'Palet Uji'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'Y-'.$n, 'barcode' => 'Y-'.$n, 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);

        return Cage::create(['cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'customer_id' => $this->customer->id,
            'product_id' => $product->id, 'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'tgl_masuk' => today(), 'lot_no' => 'LOT-Y', 'status' => $status]);
    }

    public function test_closing_invalid_sku_modal_clears_its_errors_and_retains_intake_values(): void
    {
        $page = Livewire::test(InboundWork::class)->fillForm(['customer_id' => $this->customer->id, 'product_id' => $this->product->id, 'gross_kg' => 125, 'truck_plate' => 'B 1111 XY'])
            ->callFormComponentAction('product_id', 'createOption', data: ['search' => '', 'kode' => '', 'deskripsi' => '', 'uom' => 'dus'])
            ->assertHasFormComponentActionErrors(['search' => 'required', 'kode' => 'required', 'deskripsi' => 'required']);
        $page->call('unmountFormComponentAction')->assertHasNoErrors()
            ->assertSet('data.gross_kg', 125)->assertSet('data.truck_plate', 'B 1111 XY')
            ->callFormComponentAction('product_id', 'createOption', data: ['search' => 'SKU-NEW', 'kode' => 'SKU-NEW', 'deskripsi' => 'Produk Baru', 'uom' => 'dus'])
            ->assertHasNoFormComponentActionErrors();
        $this->assertDatabaseHas('products', ['kode' => 'SKU-NEW']);
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_closing_modal_preserves_unrelated_parent_validation_errors(): void
    {
        $page = Livewire::test(InboundWork::class)->fillForm(['customer_id' => $this->customer->id])
            ->callFormComponentAction('product_id', 'createOption', data: ['search' => '', 'kode' => '', 'deskripsi' => '', 'uom' => 'dus']);
        $instance = $page->instance();
        $instance->addError('data.gross_kg', 'Berat kotor wajib diisi.');
        $instance->unmountFormComponentAction();
        $this->assertSame(['data.gross_kg'], array_keys($instance->getErrorBag()->messages()));
        $instance->unmountFormComponentAction(); // Closing an already closed modal is harmless.
        $this->assertTrue($instance->getErrorBag()->has('data.gross_kg'));
    }

    public function test_daily_reminder_is_role_scoped_and_idempotent_including_already_read_notifications(): void
    {
        $supervisor = auth()->user();
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create(['is_active' => false]);
        User::factory()->forkliftDriver()->create();
        User::factory()->gateSecurity()->create();
        $first = $this->cage(true);
        $this->cage(true, 'PARTIAL');
        $this->cage(true, 'OUT');
        $this->cage();
        $service = app(IncompleteSkuReminderService::class);
        $this->assertSame(['total' => 2, 'sent' => 2], $service->send());
        $supervisor->notifications()->firstOrFail()->markAsRead();
        $this->assertSame(['total' => 2, 'sent' => 0], $service->send());
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(1, $admin->notifications()->count());
        $message = $admin->notifications()->firstOrFail()->data;
        $this->assertSame('filament', $message['format']);
        $this->assertStringContainsString($first->cage_id, $message['body']);
        $this->assertStringContainsString('inbound-work', $message['actions'][0]['url']);
        $this->travelTo(now()->addDay());
        $this->artisan('sku:remind-incomplete')->expectsOutputToContain('2 pengingat baru')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 4);
        $this->product->refresh();
        Cage::query()->whereHas('product', fn ($q) => $q->where('is_temporary', true))->update(['product_id' => $this->product->id]);
        $this->assertSame(['total' => 0, 'sent' => 0], $service->send());
        $this->assertDatabaseCount('notifications', 4);
    }

    public function test_empty_daily_reminder_has_no_notifications_and_schedule_uses_wib(): void
    {
        $this->artisan('sku:remind-incomplete')->expectsOutputToContain('0 cage')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 0);
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command ?? '', 'sku:remind-incomplete'));
        $this->assertNotNull($event);
        $this->assertSame('0 8 * * *', $event->expression);
        $this->assertSame('Asia/Jakarta', $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_transit_warning_follows_setting_and_refreshes_after_save(): void
    {
        Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 10, 'status' => 'normal']);
        $cage = $this->cage();
        $cage->forceFill(['created_at' => now()->subMinutes(45)])->save();
        $this->assertSame(30, Setting::transitWarningMinutes());
        $driver = User::factory()->forkliftDriver()->create();
        $this->actingAs($driver);
        $page = Livewire::test(\App\Filament\Pages\ScanPutaway::class)->assertSee('lebih dari 30 menit');
        Setting::current()->update(['transit_warning_minutes' => 60]);
        $page->call('$refresh')->assertDontSee('lebih dari 30 menit')->assertDontSee('lebih dari 60 menit');
        Setting::current()->update(['transit_warning_minutes' => 40]);
        $page->call('$refresh')->assertSee('lebih dari 40 menit');
    }

    public function test_transit_setting_rejects_out_of_range_values_and_admin_cannot_open_settings(): void
    {
        Livewire::test(Pengaturan::class)->fillForm(['transit_warning_minutes' => 0])->call('save')->assertHasFormErrors(['transit_warning_minutes' => 'min']);
        Livewire::test(Pengaturan::class)->fillForm(['transit_warning_minutes' => 10081])->call('save')->assertHasFormErrors(['transit_warning_minutes' => 'max']);
        Livewire::test(Pengaturan::class)->fillForm(['transit_warning_minutes' => 45])->call('save')->assertHasNoFormErrors();
        $this->assertSame(45, Setting::transitWarningMinutes());
        $this->actingAs(User::factory()->admin()->create());
        $this->assertFalse(Pengaturan::canAccess());
    }

    public function test_indonesian_validation_covers_every_framework_rule_and_api_names(): void
    {
        $english = Arr::dot(require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'));
        $indonesian = Arr::dot(require lang_path('id/validation.php'));
        foreach ($english as $key => $message) {
            if (in_array($key, ['custom', 'attributes']) || str_starts_with($key, 'custom.') || str_starts_with($key, 'attributes.')) {
                continue;
            }
            $this->assertArrayHasKey($key, $indonesian);
            $this->assertNotSame($message, $indonesian[$key]);
        }
        $errors = Validator::make(['gross_kg' => -2, 'device_id' => 'broken', 'quantity' => 'letters'],
            ['gross_kg' => 'numeric|gt:0', 'device_id' => 'uuid', 'quantity' => 'numeric', 'product_id' => 'required'])->errors()->all();
        $text = implode(' ', $errors);
        $this->assertStringContainsString('Berat kotor harus lebih besar dari 0', $text);
        $this->assertStringContainsString('Perangkat PDA', $text);
        $this->assertStringContainsString('Jumlah aktual harus berupa angka', $text);
        $this->assertStringContainsString('SKU wajib diisi', $text);
        $this->assertStringNotContainsString('The ', $text);
    }

    public function test_pda_api_returns_specific_localized_validation_and_keeps_error_envelope(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $response = $this->getJson('/cold-storage/pda/api?device_id=broken')->assertStatus(422)
            ->assertJsonPath('status', 'error')->assertJsonStructure(['message', 'data' => ['errors' => ['device_id']]]);
        $this->assertStringContainsString('Perangkat PDA', $response->json('message'));
        $this->assertStringNotContainsString('The ', $response->json('message'));
    }
}

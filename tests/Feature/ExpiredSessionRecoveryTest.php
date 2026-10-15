<?php

namespace Tests\Feature;

use App\Filament\Resources\OutboundOrderResource\Pages\EditOutboundOrder;
use App\Models\Customer;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExpiredSessionRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_recovery_login_url_is_the_existing_same_origin_route(): void
    {
        $this->assertSame('/cold-storage/login', route('cold-storage.login', absolute: false));
        $this->get(route('cold-storage.login'))->assertOk()
            ->assertSee('id="wms-session-expired"', false)
            ->assertSee('href="/cold-storage/login"', false)
            ->assertSee('Masuk kembali')->assertSee('session-recovery-', false);
        $this->get(route('filament.admin.auth.login'))->assertOk();
    }

    public static function invalidSessions(): array
    {
        return [['idle'], ['other-tab-logout'], ['other-tab-token-change']];
    }

    #[DataProvider('invalidSessions')]
    public function test_real_csrf_rejects_expired_edit_without_business_changes(string $scenario): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $customer = Customer::create(['kode' => 'F10', 'nama' => 'Uji Sesi']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'F10', 'deskripsi' => 'Uji', 'uom' => 'dus']);
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 1, 'uom' => 'dus']);
        $page = Livewire::test(EditOutboundOrder::class, ['record' => $order->id]);
        $snapshot = json_encode(Livewire::snapshot($page->instance()), JSON_THROW_ON_ERROR);
        $oldToken = 'old-session-token';
        $this->withSession(['_token' => $scenario === 'idle' ? 'new-idle-token' : 'new-tab-token']);
        if ($scenario === 'other-tab-logout') {
            auth()->logout();
        }
        $this->enableRealCsrf();
        $before = DB::table('outbound_orders')->where('id', $order->id)->first();
        $this->postJson(Livewire::getUpdateUri(), [
            '_token' => $oldToken,
            'components' => [['snapshot' => $snapshot, 'updates' => ['data.tujuan' => 'Tidak boleh tersimpan'],
                'calls' => [['path' => '', 'method' => 'save', 'params' => []]]]],
        ])->assertStatus(419);
        $this->assertEquals($before, DB::table('outbound_orders')->where('id', $order->id)->first());
        $this->assertDatabaseCount('picks', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        // Token mismatch juga dapat terjadi saat autentikasi masih valid;
        // login normal boleh mengarahkan akun aktif ke dashboard. Verifikasi
        // pemulihan guest terpisah tanpa mematikan proteksi CSRF.
        auth()->logout();
        $this->get(route('cold-storage.login'))->assertOk();
    }

    public function test_real_csrf_accepts_current_token_and_rejects_old_token(): void
    {
        $this->enableRealCsrf();
        Route::post('/f10-test-csrf', fn () => response()->json(['ok' => true]))->middleware('web');
        $this->withSession(['_token' => 'valid-token']);
        $this->postJson('/f10-test-csrf', ['_token' => 'valid-token'])->assertOk();
        $this->postJson('/f10-test-csrf', ['_token' => 'stale-token'])->assertStatus(419);
    }

    public function test_missing_route_is_not_disguised_as_expired_session(): void
    {
        $this->get('/cold-storage/f10-missing-route')->assertNotFound();
    }

    private function enableRealCsrf(): void
    {
        $this->app->bind(VerifyCsrfToken::class, RealCsrfForSessionRecoveryTest::class);
        $this->app->bind(ValidateCsrfToken::class, RealCsrfForSessionRecoveryTest::class);
    }
}

// Test fixture only: production middleware retains normal CSRF protection.
class RealCsrfForSessionRecoveryTest extends VerifyCsrfToken
{
    protected function runningUnitTests()
    {
        return false;
    }
}

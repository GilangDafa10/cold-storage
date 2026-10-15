<?php

namespace Tests\Feature;

use App\CageStatus;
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
use App\Services\FifoService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class StockReservationConcurrencyTest extends TestCase
{
    private string $originalConnection;

    private array $processes = [];

    private array $barriers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = config('database.default');
        $database = getenv('F07_TEST_MYSQL_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Integration konkurensi memerlukan instance MySQL uji khusus; lihat spesifikasi F-07.');
        }
        $this->assertMatchesRegularExpression('/^cold_storage_f07_[a-f0-9]{8,32}$/', $database);
        $port = (int) getenv('F07_TEST_MYSQL_PORT');
        $this->assertGreaterThan(1023, $port);
        $this->assertNotSame(3306, $port, 'Jangan memakai port database operasional.');
        config(['database.connections.f07_test' => [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => $port,
            'database' => $database, 'username' => 'root', 'password' => '',
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true,
        ], 'database.default' => 'f07_test']);
        $this->assertSame($database, DB::selectOne('SELECT DATABASE() AS name')->name);
        $this->assertSame('REPEATABLE-READ', DB::selectOne('SELECT @@transaction_isolation AS isolation_level')->isolation_level);
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('picks', 'fifo_selection_reason'), 'Siapkan schema database uji khusus terlebih dahulu.');
    }

    protected function tearDown(): void
    {
        foreach ($this->barriers as $barrier) {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$barrier]);
        }
        foreach ($this->processes as $process) {
            $process->stop(0);
        }
        if (isset($this->originalConnection)) {
            DB::purge('f07_test');
            config(['database.default' => $this->originalConnection]);
        }
        parent::tearDown();
    }

    private function barrier(): string
    {
        $name = 'f07-signal-'.bin2hex(random_bytes(10));
        $this->assertSame(1, (int) DB::selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$name])->acquired);
        $this->barriers[] = $name;

        return $name;
    }

    private function release(string $name): void
    {
        $this->assertSame(1, (int) DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$name])->released);
    }

    private function fixture(): array
    {
        $key = 'F07-'.bin2hex(random_bytes(5));
        $user = User::factory()->admin()->create();
        $customer = Customer::create(['kode' => $key, 'nama' => $key, 'fifo_mode' => 'strict']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => $key, 'deskripsi' => 'Uji konkurensi', 'uom' => 'dus', 'berat_per_dus' => 10]);
        $pallet = PalletType::create(['nama' => $key, 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $asset = CageAsset::create(['kode' => $key, 'barcode' => $key, 'pallet_type_id' => $pallet->id]);
        $location = Location::create(['kode' => $key, 'chamber' => 'F07']);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $inbound->id, 'customer_id' => $customer->id,
            'product_id' => $product->id, 'pallet_type_id' => $pallet->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'lot_no' => $key, 'status' => CageStatus::STORED, 'stock_status' => 'Normal',
            'tgl_masuk' => today()->subDay(), 'placed_at' => now(), 'location_id' => $location->id,
        ]);
        $orders = [];
        foreach (['A', 'B'] as $letter) {
            $order = OutboundOrder::create(['no' => $key.'-'.$letter, 'customer_id' => $customer->id, 'tanggal' => today(), 'status' => 'proses']);
            OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 8, 'uom' => 'dus']);
            $orders[] = $order;
        }

        return [$user, $cage, ...$orders];
    }

    private function worker(string $mode, int $recordId, int $targetId, User $user, string $barrier = '', string $start = ''): Process
    {
        $process = new Process([PHP_BINARY, '-d', 'opcache.enable_cli=1', base_path('tests/Fixtures/stock-reservation-worker.php'),
            $mode, (string) $recordId, (string) $targetId, (string) $user->id, $barrier, $start], base_path(), [
                'APP_ENV' => 'testing', 'APP_URL' => 'http://localhost', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
                'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => getenv('F07_TEST_MYSQL_PORT'),
                'DB_DATABASE' => getenv('F07_TEST_MYSQL_DATABASE'), 'DB_USERNAME' => 'root', 'DB_PASSWORD' => '', 'DB_URL' => '', 'DB_SOCKET' => '',
                'MYSQL_ATTR_SSL_CA' => false,
            ]);
        $process->setTimeout($start !== '' ? 90 : 55);
        $this->processes[] = $process;

        return $process;
    }

    private function awaitOutput(Process $process, string $marker): bool
    {
        // waitUntil() memanggil callback hanya untuk byte BARU. Marker bisa
        // sudah terbaca oleh updateStatus() sebelum callback terpasang.
        $deadline = microtime(true) + 15;
        do {
            if (str_contains($process->getOutput(), $marker)) {
                return true;
            }
            if (! $process->isRunning()) {
                return false;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);

        return false;
    }

    private function workerResult(Process $process): array
    {
        $this->assertSame(0, $process->wait(), $process->getErrorOutput().$process->getOutput());
        $lines = array_values(array_filter(explode("\n", trim($process->getOutput()))));

        return json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function competingOperations(): array
    {
        return [
            'generate then generate' => ['generate', 'generate'],
            'generate then override' => ['generate', 'override'],
            'override then generate' => ['override', 'generate'],
            'generate then pick' => ['generate', 'pick'],
            'pick then generate' => ['pick', 'generate'],
            'generate same order twice' => ['regenerate', 'generate'],
            'generate then gateout' => ['generate', 'gateout'],
        ];
    }

    #[DataProvider('competingOperations')]
    public function test_competing_operations_wait_on_customer_lock_and_preserve_available_balance(string $firstMode, string $secondMode): void
    {
        [$user, $cage, $orderA, $orderB] = $this->fixture();
        $pick = null;
        if (in_array('pick', [$firstMode, $secondMode], true)) {
            $pick = Pick::create(['outbound_id' => $orderA->id, 'outbound_line_id' => $orderA->lines()->value('id'), 'cage_id' => $cage->id, 'dus_rencana' => 8]);
        }
        if (in_array('override', [$firstMode, $secondMode], true) || $secondMode === 'gateout') {
            $asset = $cage->cageAsset->replicate();
            $asset->fill(['kode' => $cage->cage_id.'-SOURCE', 'barcode' => $cage->barcode.'-SOURCE'])->save();
            $source = $cage->replicate();
            $source->fill(['cage_asset_id' => $asset->id, 'location_id' => null,
                'expiry_date' => $secondMode === 'gateout' ? today()->addDay() : today()->subDay(),
            ])->save();
            $pick = Pick::create(['outbound_id' => $orderB->id, 'outbound_line_id' => $orderB->lines()->value('id'), 'cage_id' => $source->id, 'dus_rencana' => 8]);
            if ($secondMode === 'gateout') {
                $source->update(['status' => CageStatus::PICKED, 'jumlah_dus_sisa' => 0, 'gross_kg' => 0, 'net_kg' => 0]);
                $pick->update(['picked_at' => now(), 'dus_aktual' => 10, 'net_kg_keluar' => 100, 'picked_by' => $user->id]);
            }
        }

        $barrier = $this->barrier();
        $startA = $this->barrier();
        $startB = $this->barrier();
        $firstOrder = $secondMode === 'pick' ? $orderB : $orderA;
        $first = $this->worker($firstMode === 'regenerate' ? 'generate' : $firstMode,
            in_array($firstMode, ['pick', 'override'], true) ? $pick->id : $firstOrder->id,
            $firstMode === 'override' ? $cage->id : 10, $user, $barrier, $startA);
        $first->start();
        $this->assertTrue($this->awaitOutput($first, 'READY:'), $first->getErrorOutput());

        $second = $this->worker($secondMode,
            in_array($secondMode, ['pick', 'override'], true) ? $pick->id : ($secondMode === 'gateout' ? $source->id : ($firstMode === 'regenerate' ? $orderA->id : $orderB->id)),
            $secondMode === 'override' ? $cage->id : 10, $user, start: $startB);
        $second->start();
        $this->assertTrue($this->awaitOutput($second, 'READY:'), $second->getErrorOutput());
        preg_match('/READY:(\d+)/', $second->getOutput(), $match);
        $this->release($startA);
        $this->assertTrue($this->awaitOutput($first, 'LOCKED'), $first->getErrorOutput());
        $this->release($startB);
        $deadline = microtime(true) + 10;
        $waiting = false;
        do {
            $waiting = (int) DB::selectOne('SELECT COUNT(*) AS n FROM performance_schema.data_lock_waits w
                JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID
                JOIN performance_schema.threads t ON t.THREAD_ID = w.REQUESTING_THREAD_ID
                WHERE t.PROCESSLIST_ID = ? AND l.OBJECT_SCHEMA = ? AND l.OBJECT_NAME = ?',
                [(int) $match[1], getenv('F07_TEST_MYSQL_DATABASE'), 'customers'])->n > 0;
            if (! $waiting) {
                usleep(10000);
            }
        } while (! $waiting && microtime(true) < $deadline && $second->isRunning());
        $this->assertTrue($waiting, 'Request kedua harus benar-benar menunggu lock customer, bukan sekadar diuji berurutan. FIRST: '.$first->getErrorOutput().$first->getOutput().' SECOND: '.$second->getErrorOutput().$second->getOutput());

        $this->release($barrier);
        $firstResult = $this->workerResult($first);
        $secondResult = $this->workerResult($second);
        $this->assertSame('ok', $firstResult['status']);
        $this->assertSame(in_array($secondMode, ['override', 'pick'], true) ? 'rejected' : 'ok', $secondResult['status']);
        $balance = $cage->fresh()->jumlah_dus_sisa;
        $reserved = (int) $cage->picks()->whereNull('picked_at')->sum('dus_rencana');
        $this->assertLessThanOrEqual($balance, $reserved);

        if ($firstMode === 'generate' && $secondMode === 'generate') {
            $this->assertSame(8, $firstResult['result']['lines'][0]['allocated_dus']);
            $this->assertSame(2, $secondResult['result']['lines'][0]['allocated_dus']);
            $this->assertSame(6, $secondResult['result']['lines'][0]['shortage_dus']);
        }
        if ($firstMode === 'regenerate') {
            $this->assertSame(1, $orderA->picks()->count());
            $this->assertSame(8, $reserved);
        }
        if ($firstMode === 'pick') {
            $this->assertSame(0, $balance);
            $this->assertSame(0, $secondResult['result']['lines'][0]['allocated_dus']);
        }
        if ($secondMode === 'pick') {
            $this->assertNull($pick->fresh()->picked_at);
        }
        if ($secondMode === 'gateout') {
            $this->assertSame(CageStatus::OUT, $source->fresh()->status);
            $this->assertNotNull($pick->fresh()->gateout_at);
        }
    }

    public static function editPickRaces(): array
    {
        return [['edit', 'pick'], ['pick', 'edit'], ['edit', 'generate'], ['generate', 'edit']];
    }

    #[DataProvider('editPickRaces')]
    public function test_f09_edit_and_stock_operations_share_current_customer_lock(string $firstMode, string $secondMode): void
    {
        [$user, $cage, $order] = $this->fixture();
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $order->lines()->value('id'), 'cage_id' => $cage->id, 'dus_rencana' => 8]);
        $barrier = $this->barrier();
        $startA = $this->barrier();
        $startB = $this->barrier();
        $first = $this->worker($firstMode, $firstMode === 'pick' ? $pick->id : $order->id,
            $firstMode === 'edit' ? 4 : 10, $user, $barrier, $startA);
        $second = $this->worker($secondMode, $secondMode === 'pick' ? $pick->id : $order->id,
            $secondMode === 'edit' ? 4 : 10, $user, start: $startB);
        $first->start();
        $second->start();
        $this->assertTrue($this->awaitOutput($first, 'READY:'), $first->getErrorOutput());
        $this->assertTrue($this->awaitOutput($second, 'READY:'), $second->getErrorOutput());
        preg_match('/READY:(\d+)/', $second->getOutput(), $match);
        $this->release($startA);
        $this->assertTrue($this->awaitOutput($first, 'LOCKED'), $first->getErrorOutput());
        $this->release($startB);
        $deadline = microtime(true) + 10;
        do {
            $waiting = (int) DB::selectOne('SELECT COUNT(*) AS n FROM performance_schema.data_lock_waits w
                JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID
                JOIN performance_schema.threads t ON t.THREAD_ID = w.REQUESTING_THREAD_ID
                WHERE t.PROCESSLIST_ID = ? AND l.OBJECT_SCHEMA = ? AND l.OBJECT_NAME = ?',
                [(int) $match[1], getenv('F07_TEST_MYSQL_DATABASE'), 'customers'])->n > 0;
            if (! $waiting) {
                usleep(10000);
            }
        } while (! $waiting && microtime(true) < $deadline && $second->isRunning());
        $this->assertTrue($waiting, 'Operasi kedua harus benar-benar menunggu customer lock.');
        $this->release($barrier);
        $this->assertSame('ok', $this->workerResult($first)['status']);
        $result = $this->workerResult($second);
        $reject = $firstMode === 'pick' || $secondMode === 'pick';
        $this->assertSame($reject ? 'rejected' : 'ok', $result['status']);
        if ($firstMode === 'pick') {
            $this->assertNotNull($pick->fresh()->picked_at);
            $this->assertEquals(8, $order->lines()->value('qty_diminta'));
            $this->assertSame(0, $cage->fresh()->jumlah_dus_sisa);
        } else {
            $this->assertEquals(4, $order->lines()->value('qty_diminta'));
            $this->assertSame(10, $cage->fresh()->jumlah_dus_sisa);
            $this->assertNull($pick->fresh());
            $this->assertSame($secondMode === 'generate' ? 4 : 0, (int) $order->picks()->whereNull('picked_at')->sum('dus_rencana'));
        }
    }

    public function test_repeatable_read_snapshot_does_not_hide_reservations_committed_by_another_connection(): void
    {
        [$user, $cage, $orderA, $orderB] = $this->fixture();
        DB::beginTransaction();
        try {
            $this->assertSame(0, $cage->picks()->count()); // Tetapkan snapshot sebelum A commit.
            $worker = $this->worker('generate', $orderA->id, 0, $user);
            $worker->start();
            $this->assertSame('ok', $this->workerResult($worker)['status']);
            $this->assertSame(0, $cage->picks()->count(), 'Snapshot repeatable read harus tetap lama agar test relevan.');

            $result = app(FifoService::class)->generatePickList($orderB);

            $this->assertSame(2, $result['lines'][0]['allocated_dus']);
            $this->assertSame(6, $result['lines'][0]['shortage_dus']);
        } finally {
            DB::rollBack();
        }
    }

    public function test_customer_lock_timeout_rolls_back_and_reports_retry_without_losing_existing_picks(): void
    {
        [$user, $cage, $orderA, $orderB] = $this->fixture();
        $pick = Pick::create(['outbound_id' => $orderB->id, 'outbound_line_id' => $orderB->lines()->value('id'), 'cage_id' => $cage->id, 'dus_rencana' => 2]);
        $before = $pick->fresh()->getAttributes();
        $barrier = $this->barrier();
        $worker = $this->worker('generate', $orderA->id, 0, $user, $barrier);
        $worker->start();
        $this->assertTrue($this->awaitOutput($worker, 'LOCKED'));
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $error = null;
        try {
            app(FifoService::class)->generatePickList($orderB);
        } catch (\RuntimeException $exception) {
            $error = $exception->getMessage();
        } finally {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        $this->assertSame('stock-busy', $error);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame($before, $pick->fresh()->getAttributes());
        $this->release($barrier);
        $this->assertSame('ok', $this->workerResult($worker)['status']);
        $this->assertSame(10, (int) $cage->picks()->whereNull('picked_at')->sum('dus_rencana'));
    }

    public static function expiryMutations(): array
    {
        return [['pick'], ['override'], ['gateout'], ['generate']];
    }

    #[DataProvider('expiryMutations')]
    public function test_current_expiry_is_rechecked_after_waiting_for_a_real_mysql_transaction(string $mode): void
    {
        [$user, $cage, $order] = $this->fixture();
        $source = $cage;
        if ($mode === 'override') {
            $asset = CageAsset::create(['kode' => $cage->cage_id.'-S', 'barcode' => $cage->barcode.'-S', 'pallet_type_id' => $cage->pallet_type_id]);
            $source = $cage->replicate();
            $source->fill(['cage_asset_id' => $asset->id, 'stock_status' => 'Normal'])->save();
        }
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $order->lines()->value('id'), 'cage_id' => $source->id, 'dus_rencana' => 8]);
        if ($mode === 'gateout') {
            $cage->update(['status' => CageStatus::PICKED, 'jumlah_dus_sisa' => 0, 'gross_kg' => 0, 'net_kg' => 0]);
            $pick->update(['picked_at' => now(), 'picked_by' => $user->id, 'dus_aktual' => 10, 'net_kg_keluar' => 100]);
        }
        $pickBefore = $pick->fresh()->getAttributes();
        $balanceBefore = $source->fresh()->jumlah_dus_sisa;
        $movementCount = DB::table('stock_movements')->count();
        $release = $this->barrier();
        $startA = $this->barrier();
        $startB = $this->barrier();
        $first = $this->worker('expire', $cage->id, 0, $user, $release, $startA);
        $second = $this->worker($mode, match ($mode) {
            'pick', 'override' => $pick->id,
            'gateout' => $cage->id,
            default => $order->id,
        }, $mode === 'override' ? $cage->id : 10, $user, start: $startB);
        $first->start();
        $second->start();
        $this->assertTrue($this->awaitOutput($first, 'READY:'), $first->getErrorOutput());
        $this->assertTrue($this->awaitOutput($second, 'READY:'), $second->getErrorOutput());
        preg_match('/READY:(\d+)/', $second->getOutput(), $match);
        $this->release($startA);
        $this->assertTrue($this->awaitOutput($first, 'LOCKED'), $first->getErrorOutput());
        $this->release($startB);
        $deadline = microtime(true) + 10;
        do {
            $waiting = (int) DB::selectOne('SELECT COUNT(*) AS n FROM performance_schema.data_lock_waits w
                JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID
                JOIN performance_schema.threads t ON t.THREAD_ID = w.REQUESTING_THREAD_ID
                WHERE t.PROCESSLIST_ID = ? AND l.OBJECT_SCHEMA = ? AND l.OBJECT_NAME = ?',
                [(int) $match[1], getenv('F07_TEST_MYSQL_DATABASE'), 'customers'])->n > 0;
            if (! $waiting) {
                usleep(10000);
            }
        } while (! $waiting && microtime(true) < $deadline && $second->isRunning());
        $this->assertTrue($waiting, 'Mutasi stok harus menunggu transaksi perubahan tanggal.');
        $this->release($release);
        $this->assertSame('ok', $this->workerResult($first)['status']);
        $result = $this->workerResult($second);
        $this->assertSame($mode === 'generate' ? 'ok' : 'rejected', $result['status']);
        $this->assertSame($balanceBefore, $source->fresh()->jumlah_dus_sisa);
        $this->assertSame($movementCount, DB::table('stock_movements')->count());
        if ($mode === 'generate') {
            $this->assertSame(0, $result['result']['lines'][0]['allocated_dus']);
            $this->assertSame(10, $result['result']['lines'][0]['diagnostics']['expired_dus']);
            $this->assertNull($pick->fresh());
        } else {
            $this->assertSame($pickBefore, $pick->fresh()->getAttributes());
            if ($mode === 'override') {
                $this->assertStringContainsString('kedaluwarsa', $result['errors']['cage_id'][0]);
            } else {
                $this->assertSame('stock-expired', $result['message']);
            }
        }
    }

    public function test_a_different_customer_is_not_blocked_by_the_customer_coordination_lock(): void
    {
        [$userA, $cageA, $orderA] = $this->fixture();
        [$userB, $cageB, $orderB] = $this->fixture();
        $barrier = $this->barrier();
        $startA = $this->barrier();
        $startB = $this->barrier();
        $first = $this->worker('generate', $orderA->id, 0, $userA, $barrier, $startA);
        $first->start();
        $this->assertTrue($this->awaitOutput($first, 'READY:'));
        $second = $this->worker('generate', $orderB->id, 0, $userB, start: $startB);
        $second->start();
        $this->assertTrue($this->awaitOutput($second, 'READY:'));
        preg_match('/READY:(\d+)/', $second->getOutput(), $match);
        $this->release($startA);
        $this->assertTrue($this->awaitOutput($first, 'LOCKED'));
        $this->release($startB);
        $blocked = [];
        $deadline = microtime(true) + 5;
        while ($second->isRunning() && microtime(true) < $deadline) {
            $blocked = DB::select('SELECT l.OBJECT_NAME, l.INDEX_NAME, l.LOCK_DATA, s.SQL_TEXT
                FROM performance_schema.data_lock_waits w
                JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID
                JOIN performance_schema.threads t ON t.THREAD_ID = w.REQUESTING_THREAD_ID
                LEFT JOIN performance_schema.events_statements_current s ON s.THREAD_ID = t.THREAD_ID
                WHERE t.PROCESSLIST_ID = ?', [(int) $match[1]]);
            if ($blocked !== []) {
                $this->release($barrier);
                break;
            }
            usleep(10000);
        }

        $this->assertSame('ok', $this->workerResult($second)['status']);
        $this->assertSame([], $blocked, 'Customer A='.$cageA->customer_id.' B='.$cageB->customer_id.'; lock: '.json_encode($blocked));
        $this->assertTrue($first->isRunning(), 'Customer A masih menahan lock ketika customer B selesai.');
        $this->release($barrier);
        $this->assertSame('ok', $this->workerResult($first)['status']);
        $this->assertSame(8, (int) $cageA->picks()->sum('dus_rencana'));
        $this->assertSame(8, (int) $cageB->picks()->sum('dus_rencana'));
    }
}

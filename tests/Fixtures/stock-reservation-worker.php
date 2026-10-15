<?php

use App\Models\Cage;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\User;
use App\Services\FifoService;
use App\Services\GateOutService;
use App\Services\OutboundOrderEditService;
use App\Services\PartialPickService;
use App\Services\PickOverrideService;
use App\Services\StockReservationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Hanya worker integration test pada instance MySQL loopback yang terisolasi.
if (getenv('APP_ENV') !== 'testing'
    || ! preg_match('/^cold_storage_f07_[a-f0-9]{8,32}$/', getenv('DB_DATABASE') ?: '')
    || getenv('DB_HOST') !== '127.0.0.1'
    || (int) getenv('DB_PORT') < 1024
    || (int) getenv('DB_PORT') === 3306) {
    fwrite(STDERR, "Worker F07 memerlukan database uji terisolasi.\n");
    exit(2);
}

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$mode = $argv[1];
$recordId = (int) $argv[2];
$targetId = (int) $argv[3];
$userId = (int) $argv[4];
$release = $argv[5] ?? '';
$start = $argv[6] ?? '';

if ($release !== '') {
    $app->instance(StockReservationService::class, new class($release) extends StockReservationService
    {
        public function __construct(private string $release) {}

        public function run(int $customerId, Closure $operation): mixed
        {
            return parent::run($customerId, function () use ($operation) {
                fwrite(STDOUT, "LOCKED\n");
                fflush(STDOUT);
                $deadline = microtime(true) + 45;
                while (! (int) DB::selectOne('SELECT IS_FREE_LOCK(?) AS available', [$this->release])->available) {
                    if (microtime(true) > $deadline) {
                        throw new RuntimeException('barrier-timeout');
                    }
                    usleep(10000);
                }

                return $operation();
            });
        }
    });
}

$user = User::findOrFail($userId);
auth()->login($user);
$connectionId = DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
fwrite(STDOUT, "READY:{$connectionId}\n");
fflush(STDOUT);

// Siapkan KEDUA worker sebelum transaksi pertama mengambil lock. Bootstrap
// framework/auth bukan bagian operasi stok yang sedang diuji konkurensinya.
if ($start !== '') {
    $deadline = microtime(true) + 60;
    while (! (int) DB::selectOne('SELECT IS_FREE_LOCK(?) AS available', [$start])->available) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('start-barrier-timeout');
        }
        usleep(10000);
    }
}

try {
    $result = match ($mode) {
        'expire' => (function () use ($recordId) {
            $cage = Cage::findOrFail($recordId);

            return app(StockReservationService::class)->run($cage->customer_id, function () use ($cage) {
                $fresh = Cage::query()->lockForUpdate()->findOrFail($cage->id);
                $fresh->update(['expiry_date' => today()->subDay()]);

                return $fresh->toArray();
            });
        })(),
        'edit' => (function () use ($recordId, $targetId) {
            $order = OutboundOrder::findOrFail($recordId);
            $rows = $order->lines()->orderBy('id')->get()->mapWithKeys(fn ($line) => ['record-'.$line->id => $line->only(['id', 'product_id', 'qty_diminta', 'uom'])])->all();
            $rows[array_key_first($rows)]['qty_diminta'] = $targetId;

            return app(OutboundOrderEditService::class)->save($order, ['lines' => $rows]);
        })(),
        'generate' => app(FifoService::class)->generatePickList(OutboundOrder::findOrFail($recordId)),
        'override' => app(PickOverrideService::class)->replace(Pick::findOrFail($recordId), $targetId, 'Uji konkurensi F07')->toArray(),
        'pick' => app(PartialPickService::class)->execute(Pick::findOrFail($recordId), $targetId, $targetId === 10 ? null : 40, $user)->toArray(),
        'gateout' => app(GateOutService::class)->execute(Cage::findOrFail($recordId)->cage_id, $user)->toArray(),
        default => throw new RuntimeException('unknown-operation'),
    };
    fwrite(STDOUT, json_encode(['status' => 'ok', 'result' => $result], JSON_THROW_ON_ERROR)."\n");
} catch (ValidationException $error) {
    fwrite(STDOUT, json_encode(['status' => 'rejected', 'errors' => $error->errors()], JSON_THROW_ON_ERROR)."\n");
} catch (RuntimeException $error) {
    if (! in_array($error->getMessage(), ['stock-reserved', 'stock-expired', 'stock-context-changed'], true)) {
        throw $error;
    }
    fwrite(STDOUT, json_encode(['status' => 'rejected', 'message' => $error->getMessage()], JSON_THROW_ON_ERROR)."\n");
}

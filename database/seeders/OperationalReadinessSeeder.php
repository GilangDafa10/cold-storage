<?php

namespace Database\Seeders;

use App\FifoMode;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CageAssetIdGenerator;
use App\Services\CreateInboundCage;
use App\Services\FifoService;
use App\Services\FloorLocationService;
use App\Services\GateOutService;
use App\Services\InvoiceGenerationService;
use App\Services\LoadingDockService;
use App\Services\OutboundDispatchService;
use App\Services\PartialPickService;
use App\Services\PdaPickService;
use App\Services\SundryChargeService;
use App\Services\TemporarySkuService;
use App\UserRole;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Explicitly requested operational practice data; atomic and safe to rerun. */
class OperationalReadinessSeeder extends Seeder
{
    public const MARKER = 'maintenance.operational_readiness.20261120';

    private Carbon $anchor;

    private User $actor;

    private User $driver;

    private PalletType $pallet;

    private int $sequence = 0;

    public function run(): void
    {
        $previousUser = Auth::guard('web')->user();
        $previousClock = Carbon::getTestNow();
        $this->anchor = now()->copy()->startOfSecond();

        try {
            DB::transaction(function () {
                // Serialize this dataset on production PostgreSQL, including the completion check.
                if (DB::getDriverName() === 'pgsql') {
                    DB::select('SELECT pg_advisory_xact_lock(20261020, 8100)');
                }
                if (ActivityLog::where('aksi', self::MARKER)->exists()) {
                    $this->command?->info('Data operasional sudah ada; tidak ada data yang ditambahkan ulang.');

                    return;
                }
                if (Customer::where('kode', 'like', 'KNT-%')->exists()
                    || Location::where('chamber', 'like', 'KNT%')->exists()) {
                    throw new RuntimeException('Prefix KNT sudah dipakai tanpa marker lengkap. Periksa datanya sebelum seeding.');
                }

                $this->actor = User::where('role', UserRole::SUPERVISOR)->where('is_active', true)->firstOrFail();
                $this->driver = User::where('role', UserRole::FORKLIFT_DRIVER)->where('is_active', true)->first() ?? $this->actor;
                Auth::guard('web')->setUser($this->actor);
                $this->sequence = 0;
                $this->pallet = $this->createPallet();
                $types = $this->createPricingTypes();

                foreach (['Aruna Laut Sejahtera', 'Citra Unggas Sentosa', 'Bahari Lestari Pangan', 'Sari Susu Makmur', 'Dapur Beku Indonesia', 'Prima Daging Nusantara'] as $index => $name) {
                    $customer = Customer::create([
                        'kode' => sprintf('KNT-%02d', $index + 1), 'nama' => 'PT '.$name,
                        'alamat' => ['Jl. Muara Baru Raya No. 18, Jakarta Utara', 'Jl. Industri Raya No. 27, Bekasi', 'Jl. Pelabuhan II No. 16, Jakarta Utara', 'Jl. Jababeka VI No. 12, Cikarang', 'Jl. Rungkut Industri No. 8, Surabaya', 'Jl. Raya Cakung No. 35, Jakarta Timur'][$index],
                        'pic' => ['Rizky Pratama', 'Dewi Lestari', 'Hendra Wijaya', 'Sinta Maharani', 'Agus Setiawan', 'Nadia Putri'][$index], 'fifo_mode' => FifoMode::STRICT,
                    ]);
                    foreach ([$types[$index % 3], ...array_slice($types, 3)] as $type) {
                        $tariff = match ($type->trigger) {
                            'inbound', 'outbound' => 25000 + $index * 5000,
                            'plug_in' => 20000,
                            'overtime' => 50000,
                            default => [150, 250000, 3500][$index % 3],
                        };
                        RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $type->id, 'tarif' => $tariff, 'minimum' => 0]);
                    }
                    $customer->update(['default_pricing_type_id' => $types[$index % 3]->id]);
                    $products = [];
                    foreach ([['Fillet Kakap 5 kg', 'Cumi Ring 5 kg', 'Udang Vaname 5 kg', 'Tuna Loin 5 kg'], ['Ayam Utuh 7,5 kg', 'Dada Ayam 7,5 kg', 'Paha Ayam 7,5 kg', 'Sayap Ayam 7,5 kg'], ['Dori Fillet 10 kg', 'Cumi Tube 10 kg', 'Udang Kupas 10 kg', 'Gurita Beku 10 kg'], ['Butter Unsalted 5 kg', 'Mozzarella 5 kg', 'Cheddar 5 kg', 'Krim Susu 5 kg'], ['Nugget Ayam 7,5 kg', 'Sosis Sapi 7,5 kg', 'Bakso Sapi 7,5 kg', 'Kentang Beku 7,5 kg'], ['Daging Sapi 10 kg', 'Iga Sapi 10 kg', 'Tenderloin 10 kg', 'Striploin 10 kg']][$index] as $sku => $description) {
                        $products[] = Product::create([
                            'customer_id' => $customer->id, 'kode' => 'KNT-SKU-'.($sku + 1),
                            'deskripsi' => $description, 'brand' => 'Nusantara Frozen',
                            'tipe' => 'Frozen', 'berat_per_dus' => 5 + ($index % 3) * 2.5,
                            'uom' => 'dus', 'pallet_denomination' => 40,
                        ]);
                    }
                    $locations = $this->createLocations($index);
                    $this->history($customer, $products[0], $locations[6]);
                    $this->workInProgress($customer, $products, $locations, $index);
                    $this->invoices($customer, $index);
                    $this->at($this->anchor, fn () => $this->additionalOperations($customer, $products, $index));
                }
                foreach (['baik', 'rusak', 'perbaikan'] as $condition) {
                    $asset = $this->createAsset();
                    $asset->update(['kondisi' => $condition]);
                }
                $this->cleanExistingLabels();
                ActivityLogger::record(self::MARKER, 'customers', Customer::where('kode', 'KNT-01')->firstOrFail()->id);
                $this->command?->info('Data operasional lengkap tersimpan: master, stok, scan, histori, tagihan dan kendala PDA.');
            });
        } finally {
            Carbon::setTestNow($previousClock);
            $previousUser ? Auth::guard('web')->setUser($previousUser) : Auth::guard('web')->forgetUser();
        }
    }

    private function createPallet(): PalletType
    {
        $used = PalletType::whereNotNull('letter_prefix')->pluck('letter_prefix')->all();
        $letter = collect(str_split('DEFGHJKLMNPRSTUVWXYZABC'))->first(fn ($letter) => ! in_array($letter, $used, true));
        if (! $letter) {
            throw new RuntimeException('Tidak ada prefix palet kosong untuk memisahkan aset operasional.');
        }

        return PalletType::create(['nama' => 'Palet Plastik Heavy Duty', 'letter_prefix' => $letter, 'asset_code_prefix' => 'P', 'tare_kg' => 20]);
    }

    private function createPricingTypes(): array
    {
        $types = [];
        foreach ([
            ['Storage Day', 'kg/hari', 'per_event_per_day', 'net_kg', null],
            ['Storage Pallet Month', 'palet/bulan', 'period_based', 'flat', null],
            ['Storage KG Month', 'kg/bulan', 'period_based', 'net_kg', null],
            ['Inbound', 'palet', 'transaction', 'flat', 'inbound'],
            ['Outbound', 'palet', 'transaction', 'flat', 'outbound'],
            ['Plug In', 'jam', 'transaction', 'flat', 'plug_in'],
            ['Overtime', 'jam', 'transaction', 'flat', 'overtime'],
        ] as [$name, $unit, $basis, $qtyBasis, $trigger]) {
            $types[] = PricingType::create(['nama' => ''.$name, 'unit' => $unit, 'billing_basis' => $basis, 'qty_basis' => $qtyBasis, 'trigger' => $trigger, 'minimum_hari' => $basis === 'per_event_per_day' ? 10 : null]);
        }

        return $types;
    }

    private function createLocations(int $index): array
    {
        $locations = [];
        $room = (string) ($index % 3 + 1);
        // Leave the first rows available for the fixed room-map operasional layout.
        $row = 10;
        while (Location::where('chamber', $room)->where('baris', sprintf('%02d', $row))->exists()
            || Location::whereIn('kode', array_map(fn (int $column): string => Location::composeKode($room, $row, $column), range(1, 8)))
                ->orWhereIn('legacy_kode', array_map(fn (int $column): string => Location::composeKode($room, $row, $column), range(1, 8)))->exists()) {
            if (++$row > 99) {
                throw new RuntimeException('Tidak ada baris kosong untuk lokasi contoh pada kamar '.$room.'.');
            }
        }
        for ($column = 1; $column <= 8; $column++) {
            $locations[$column] = Location::create([
                'kode' => Location::composeKode($room, $row, $column), 'chamber' => $room,
                'baris' => sprintf('%02d', $row), 'kolom' => $column, 'kapasitas' => 3,
                'status' => $column === 8 ? 'blocked' : 'normal',
            ]);
        }

        return $locations;
    }

    private function at(Carbon $time, Closure $operation): mixed
    {
        $previous = Carbon::getTestNow();
        Carbon::setTestNow($time);
        try {
            return $operation();
        } finally {
            Carbon::setTestNow($previous);
        }
    }

    private function createAsset(): CageAsset
    {
        $asset = app(CageAssetIdGenerator::class)->generateBatch($this->pallet, 1)->first();
        // Asset codes come from the application's physical label generator.

        return $asset;
    }

    private function asUser(User $user, Closure $operation): mixed
    {
        $previous = Auth::guard('web')->user();
        Auth::guard('web')->setUser($user);
        try {
            return $operation();
        } finally {
            $previous ? Auth::guard('web')->setUser($previous) : Auth::guard('web')->forgetUser();
        }
    }

    private function receive(Customer $customer, Product $product, Carbon $time, ?Location $location, int $quantity = 40, array $extra = []): Cage
    {
        return $this->at($time, function () use ($customer, $product, $location, $quantity, $extra) {
            $key = sprintf('%04d', ++$this->sequence);
            $inbound = InboundOrder::create([
                'customer_id' => $customer->id, 'supplier' => 'PT Mitra Rantai Dingin',
                'tanggal' => today(), 'container_no' => null, 'asn_no' => 'ASN-'.now()->format('ymd').'-'.$key, 'customer_delivery_note_no' => 'SJ-'.now()->format('ymd').'-'.$key,
                'estimasi_jumlah' => $quantity, 'status' => 'proses', 'plugin_jam' => 1, 'overtime_jam' => 0.5,
            ]);
            ActivityLogger::record('inbound.buat_order', 'inbound_orders', $inbound->id);
            $net = round($quantity * (float) $product->berat_per_dus, 2);
            $cage = app(CreateInboundCage::class)->handle($inbound, array_merge([
                'cage_asset_kode' => $this->createAsset()->kode,
                'product_id' => $product->id, 'pricing_type_id' => $customer->default_pricing_type_id,
                'jumlah_dus' => $quantity, 'gross_kg' => $net + 20, 'tare_kg' => 20,
                'lot_no' => 'LOT-'.now()->format('ymd').'-'.$key,
                'expiry_date' => $this->anchor->copy()->addMonths(9)->toDateString(), 'stock_status' => 'Normal',
            ], $extra));

            return $location ? app(FloorLocationService::class)->place($cage->id, $location->id, $this->actor) : $cage;
        });
    }

    private function allocate(Cage $cage, Carbon $time, int $quantity): Pick
    {
        return $this->at($time, function () use ($cage, $quantity) {
            $order = $this->createOutbound($cage, 'proses', $quantity);
            app(FifoService::class)->generatePickList($order);

            return $order->picks()->firstOrFail();
        });
    }

    private function createOutbound(Cage $cage, string $status, int $quantity): OutboundOrder
    {
        $this->sequence++;
        $order = OutboundOrder::create([
            'customer_id' => $cage->customer_id,
            'tanggal' => today(), 'tujuan' => 'Distribusi Jakarta', 'no_kendaraan' => 'B '.sprintf('%04d', 9000 + $this->sequence).' UXS',
            'status' => $status, 'plugin_jam' => 1.5, 'overtime_jam' => 0.5,
        ]);
        OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => $quantity, 'uom' => 'dus']);
        ActivityLogger::record('outbound.buat_order', 'outbound_orders', $order->id);

        return $order;
    }

    private function pick(Pick $pick, Carbon $time, int $quantity): Pick
    {
        return $this->at($time, function () use ($pick, $quantity) {
            $cage = $pick->cage;
            $remaining = $cage->jumlah_dus_sisa - $quantity;
            $gross = $remaining ? $remaining * (float) $cage->product->berat_per_dus + 20 : null;

            return $this->asUser($this->driver, fn () => app(PartialPickService::class)->execute($pick, $quantity, $gross, $this->driver));
        });
    }

    private function gate(Pick $pick, Carbon $time): void
    {
        $this->at($time, fn () => app(GateOutService::class)->execute($pick->cage->barcode, $this->actor, pickId: $pick->id));
    }

    private function history(Customer $customer, Product $product, Location $location): void
    {
        for ($month = 5; $month >= 1; $month--) {
            $received = $this->anchor->copy()->startOfMonth()->subMonths($month)->addDays(2)->setTime(8, 0);
            $cage = $this->receive($customer, $product, $received, $location, 25 + $month * 3);
            $exit = $received->copy()->endOfMonth()->subDays(3)->setTime(10, 0);
            $pick = $this->allocate($cage, $exit, $cage->jumlah_dus_sisa);
            $this->pick($pick, $exit, $cage->jumlah_dus_sisa);
            $this->gate($pick->fresh(), $exit->copy()->addMinutes(20));
        }
        foreach ([27, 24, 21, 18, 15, 12, 9, 6, 3, 0] as $age) {
            $time = $this->anchor->copy()->subDays($age)->subHours(2);
            $cage = $this->receive($customer, $product, $time, $location, 25 + $age);
            $pick = $this->allocate($cage, $time->copy()->addMinutes(10), $cage->jumlah_dus_sisa);
            $this->pick($pick, $time->copy()->addMinutes(20), $cage->jumlah_dus_sisa);
            $this->gate($pick->fresh(), $time->copy()->addMinutes(40));
        }
    }

    private function workInProgress(Customer $customer, array $products, array $locations, int $index): void
    {
        $time = $this->anchor->copy()->subDays(3);
        $gateCage = $this->receive($customer, $products[2], $time, $locations[6], 24);
        $pick = $this->allocate($gateCage, $time->copy()->addHour(), 24);
        $this->pick($pick, $this->anchor->copy()->subHours(4), 24);
        if ($index >= 3) {
            $this->gate($pick->fresh(), $this->anchor->copy()->subHours(3));
        }

        $partial = $this->receive($customer, $products[1], $this->anchor->copy()->subDays(6), $locations[5]);
        $pick = $this->allocate($partial, $this->anchor->copy()->subDays(2), 12);
        $this->pick($pick, $this->anchor->copy()->subDays(2)->addMinutes(10), 12);
        $this->gate($pick->fresh(), $this->anchor->copy()->subDays(2)->addMinutes(30));

        $waiting = $this->receive($customer, $products[2], $this->anchor->copy()->subHour(), $locations[6]);
        $pick = $this->allocate($waiting, $this->anchor->copy()->subMinutes(40), 8);
        $pick->outboundOrder->update(['dock_finalization' => true]);
        if ($index < 2) {
            $this->at($this->anchor->copy()->subMinutes(30), function () use ($pick, $index) {
                $service = app(PdaPickService::class);
                $device = (string) Str::uuid();
                $this->asUser($this->driver, function () use ($service, $pick, $device) {
                    $task = $service->claim($pick, $this->driver, $device);
                    $service->report($pick, $this->driver, ['event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $task['claim_token'], 'reason' => 'Jalur cage terhalang, barang belum diambil; perlu pemeriksaan petugas.', 'occurred_at' => now()->toIso8601String()]);
                });
                if ($index === 1) {
                    $service->resolveIssue($pick, $this->actor, 'Jalur sudah diperiksa dan siap untuk pengambilan ulang.');
                }
            });
        }
        $this->receive($customer, $products[0], $this->anchor->copy()->subMinutes(20), null, 32);
        $this->at($this->anchor, function () use ($waiting, $customer) {
            $this->createOutbound($waiting, 'draft', 5);
            InboundOrder::create(['customer_id' => $customer->id, 'supplier' => 'Rencana Penerimaan', 'tanggal' => today(), 'asn_no' => 'KNT-DRAFT-'.$customer->kode, 'estimasi_jumlah' => 60, 'status' => 'draft']);
        });

        foreach ([95, 45, 9] as $age) {
            $top = $this->receive($customer, $products[3], $this->anchor->copy()->subDays($age), $locations[1]);
        }
        $this->at($this->anchor->copy()->subMinutes(15), fn () => app(FloorLocationService::class)->move($top, $locations[2], $this->actor, 'Menyiapkan jalur pengambilan dan merapikan tumpukan.'));
        foreach ([3, 6, -3] as $expiry) {
            $this->receive($customer, $products[3], $this->anchor->copy()->subDays(15), $locations[3], 20, ['expiry_date' => $this->anchor->copy()->addDays($expiry)]);
        }
        foreach (['Hold', 'Damaged'] as $status) {
            $this->receive($customer, $products[3], $this->anchor->copy()->subDays(10), $locations[4], 18, ['stock_status' => $status]);
        }
    }

    private function invoices(Customer $customer, int $index): void
    {
        for ($month = 5; $month >= 1; $month--) {
            $billingMonth = $this->anchor->copy()->startOfMonth()->subMonths($month);
            $created = $month === 1 ? $this->anchor->copy()->subDays($index) : $billingMonth->copy()->addMonth()->addDays(3)->setTime(10, 0);
            $this->at($created, function () use ($customer, $billingMonth, $month, $index) {
                foreach (app(InvoiceGenerationService::class)->generateForCustomer($customer, $billingMonth) as $invoice) {
                    $invoice->update(['jatuh_tempo' => $billingMonth->copy()->endOfMonth()->addDays(14)]);
                    if (($index + $month) % 3 !== 0) {
                        $invoice->update(['status' => 'terbit']);
                    }
                    if (($index + $month) % 3 === 2) {
                        $invoice->update(['status' => 'lunas']);
                    }
                }
            });
        }
    }

    private function additionalOperations(Customer $customer, array $products, int $index): void
    {
        $sundryType = PricingType::firstOrCreate(['nama' => 'Wrapping Palet'], [
            'unit' => 'Item', 'billing_basis' => 'transaction', 'qty_basis' => 'flat', 'trigger' => 'sundries',
        ]);
        $rate = RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $sundryType->id, 'tarif' => 35000, 'minimum' => 0]);
        $block = str_split('RSTUVW')[$index];
        if (Location::where('chamber', '4')->where('block', $block)->exists()) {
            throw new RuntimeException('Kode blok '.$block.' sudah digunakan.');
        }
        $positions = [];
        foreach (range(1, 4) as $column) {
            $positions[] = Location::create(['chamber' => '4', 'location_type' => 'floor',
                'block' => $block, 'lane' => $column, 'depth' => 1,
                'kapasitas' => 3, 'status' => 'normal',
                'assigned_customer_id' => $customer->id]);
        }
        $stock = $this->receive($customer, $products[0], $this->anchor->copy()->subHours(3), $positions[0], 36);
        // Current outbound flow: real allocations and real stock/exit services.
        $order = app(OutboundDispatchService::class)->save(null, [
            'customer_id' => $customer->id, 'tujuan' => ['DC Cakung', 'DC Cibitung', 'DC Pluit', 'DC Cikarang', 'DC Rungkut', 'DC Tangerang'][$index],
            'no_kendaraan' => 'B '.(9201 + $index).' UXS',
            'lines' => [['product_id' => $products[0]->id, 'qty_diminta' => 12, 'uom' => 'dus']],
        ], $this->actor, (string) Str::uuid());
        $pick = $order->picks()->firstOrFail();
        if ($index < 3) {
            app(LoadingDockService::class)->execute($pick, $stock->barcode, 12,
                24 * (float) $products[0]->berat_per_dus + 20, null, $this->actor, now(), []);
        }
        $service = app(SundryChargeService::class);
        foreach ([$order, $stock->inboundOrder] as $source) {
            $service->add($source, ['request_token' => (string) Str::uuid(), 'rate_card_id' => $rate->id,
                'quantity' => 2, 'occurred_on' => today()->toDateString()], $this->actor);
        }
        $cancelled = $service->add($order, ['request_token' => (string) Str::uuid(), 'rate_card_id' => $rate->id,
            'quantity' => 1, 'occurred_on' => today()->toDateString()], $this->actor);
        $service->cancel($order, $cancelled->id, $this->actor);
        $this->receive($customer, $products[1], $this->anchor->copy()->subDays(4), $positions[1], 28);
        // Leave a pending cage with a valid, free destination, ready for actual scanning.
        $pending = $this->receive($customer, $products[1], $this->anchor->copy()->subMinutes(10), null, 20);
        $pending->update(['planned_location_id' => $positions[2]->id, 'planned_location_code' => $positions[2]->kode]);
        // Spare assets remain available for users to create new inbound transactions.
        app(CageAssetIdGenerator::class)->generateBatch($this->pallet, 3);
        if ($index === 0) {
            $this->at($this->anchor->copy()->subDays(2), function () use ($customer, $positions): void {
                $product = app(TemporarySkuService::class)->forCustomer($customer->id, $this->actor);
                $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(),
                    'supplier' => 'PT Mitra Rantai Dingin', 'customer_delivery_note_no' => 'SJ-VERIF-'.today()->format('ymd'), 'status' => 'draft']);
                $cage = app(CreateInboundCage::class)->handle($order, [
                    'product_id' => $product->id, 'pricing_type_id' => $customer->default_pricing_type_id,
                    'cage_asset_kode' => $this->createAsset()->kode, 'gross_kg' => 220, 'tare_kg' => 20,
                    'lot_no' => 'LOT-VERIF-'.today()->format('ymd'), 'stock_status' => 'Hold',
                ]);
                $cage->update(['planned_location_id' => $positions[3]->id, 'planned_location_code' => $positions[3]->kode]);
            });
        }
    }

    private function cleanExistingLabels(): void
    {
        // Only presentation fields change; physical barcodes, ledger keys, amounts,
        // timestamps, audit records and transaction links remain intact.
        $fields = [
            'customers' => ['kode', 'nama', 'alamat', 'pic'],
            'products' => ['kode', 'deskripsi', 'brand'],
            'inbound_orders' => ['no', 'supplier', 'container_no', 'asn_no', 'customer_delivery_note_no'],
            'outbound_orders' => ['no', 'tujuan', 'no_kendaraan'],
            'cages' => ['lot_no', 'nomor_code'],
            'cage_assets' => ['nomor_lama'],
            'pallet_types' => ['nama'], 'pricing_types' => ['nama'],
            'invoices' => ['no'], 'invoice_lines' => ['deskripsi'],
            'pick_issues' => ['reason', 'resolution'], 'cage_location_movements' => ['reason'],
        ];
        foreach ($fields as $table => $columns) {
            foreach (DB::table($table)->orderBy('id')->get() as $row) {
                $changes = [];
                foreach ($columns as $column) {
                    $original = $row->$column ?? null;
                    if (! is_string($original)) {
                        continue;
                    }
                    $value = str_replace(['DEMO-PETA-MAP', 'DEMO-PETA-SKU', 'DEMO-PETA-LOT-', 'DEMO-PETA-', '[DEMO PETA] ', '[DEMO] ', 'DMO-', 'Demo Kent', 'Demo Peta', 'Palet Simulasi', 'Pemasok Simulasi'],
                        ['SPS', 'FLT-001', 'LOT-SPS-', 'SPS-', '', '', 'CS-', 'Kent Frozen', 'Sentra Frozen', 'Palet Standar', 'PT Sumber Pangan Utama'], $original);
                    $value = preg_replace('/\b(?:demo|dummy|simulasi|showcase)\b/i', 'Operasional', $value);
                    if ($value !== $original) {
                        $changes[$column] = $value;
                    }
                }
                if ($changes !== []) {
                    if ($table === 'products') {
                        Product::findOrFail($row->id)->update($changes);
                    } elseif ($table === 'customers') {
                        Customer::findOrFail($row->id)->update($changes);
                    } else {
                        DB::table($table)->where('id', $row->id)->update($changes);
                    }
                }
            }
        }
    }
}

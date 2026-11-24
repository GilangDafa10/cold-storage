<?php

namespace Database\Seeders;

use App\CageStatus;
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
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CageAssetIdGenerator;
use App\Services\FifoService;
use App\Services\FloorLocationService;
use App\Services\GateOutService;
use App\Services\InvoiceGenerationService;
use App\Services\PartialPickService;
use App\Services\PdaPickService;
use App\UserRole;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Additive, atomic demo dataset. Never reset tables or reuse existing business records. */
class ShowcaseSeeder extends Seeder
{
    public const MARKER = 'demo.showcase.v1';

    private Carbon $anchor;

    private User $actor;

    private User $driver;

    private PalletType $pallet;

    private int $sequence = 0;

    public function run(): void
    {
        $previousUser = Auth::guard('web')->user();
        $previousClock = Carbon::getTestNow();
        $this->anchor = now()->copy();

        try {
            DB::transaction(function () {
                // Serialize this dataset on production PostgreSQL, including the completion check.
                if (DB::getDriverName() === 'pgsql') {
                    DB::select('SELECT pg_advisory_xact_lock(20261020, 8100)');
                }
                if (ActivityLog::where('aksi', self::MARKER)->exists()) {
                    $this->command?->info('Dataset DMO sudah ada; tidak ada data yang ditambahkan ulang.');

                    return;
                }
                if (Customer::where('kode', 'like', 'DMO-%')->exists()
                    || Location::where('chamber', 'like', 'DMO%')->exists()) {
                    throw new RuntimeException('Prefix DMO sudah dipakai tanpa marker lengkap. Periksa datanya sebelum seeding.');
                }

                $this->actor = User::where('role', UserRole::SUPERVISOR)->where('is_active', true)->firstOrFail();
                $this->driver = User::where('role', UserRole::FORKLIFT_DRIVER)->where('is_active', true)->first() ?? $this->actor;
                Auth::guard('web')->setUser($this->actor);
                $this->sequence = 0;
                $this->pallet = $this->createPallet();
                $types = $this->createPricingTypes();

                foreach (['Samudra Pangan', 'Prima Unggas', 'Nusantara Seafood', 'Segar Dairy', 'Beku Mandiri', 'Rasa Nusantara'] as $index => $name) {
                    $customer = Customer::create([
                        'kode' => sprintf('DMO-%02d', $index + 1), 'nama' => '[DEMO] PT '.$name,
                        'alamat' => 'Alamat simulasi gudang Jakarta — bukan alamat pelanggan nyata',
                        'pic' => 'PIC Demo '.($index + 1), 'fifo_mode' => FifoMode::STRICT,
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
                    foreach (['Fillet Beku', 'Olahan Beku', 'Seafood Beku', 'Stok Cadangan Beku'] as $sku => $description) {
                        $products[] = Product::create([
                            'customer_id' => $customer->id, 'kode' => 'DMO-SKU-'.($sku + 1),
                            'deskripsi' => '[DEMO] '.$name.' — '.$description, 'brand' => 'Demo Kent',
                            'tipe' => 'Frozen', 'berat_per_dus' => 5 + ($index % 3) * 2.5,
                            'uom' => 'dus', 'pallet_denomination' => 40,
                        ]);
                    }
                    $locations = $this->createLocations($index);
                    $this->history($customer, $products[0], $locations[6]);
                    $this->workInProgress($customer, $products, $locations, $index);
                    $this->invoices($customer, $index);
                }
                foreach (['baik', 'rusak', 'perbaikan'] as $condition) {
                    $asset = $this->createAsset();
                    $asset->update(['kondisi' => $condition]);
                }
                ActivityLogger::record(self::MARKER, 'customers', Customer::where('kode', 'DMO-01')->firstOrFail()->id);
                $this->command?->info('Dataset DMO lengkap tersimpan: master, stok, scan, histori, tagihan dan kendala PDA.');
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
            throw new RuntimeException('Tidak ada prefix palet kosong untuk memisahkan aset demo.');
        }

        return PalletType::create(['nama' => '[DEMO] Palet Simulasi', 'letter_prefix' => $letter, 'asset_code_prefix' => 'P', 'tare_kg' => 20]);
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
            $types[] = PricingType::create(['nama' => '[DEMO] '.$name, 'unit' => $unit, 'billing_basis' => $basis, 'qty_basis' => $qtyBasis, 'trigger' => $trigger, 'minimum_hari' => $basis === 'per_event_per_day' ? 10 : null]);
        }

        return $types;
    }

    private function createLocations(int $index): array
    {
        $locations = [];
        $room = (string) ($index % 3 + 1);
        // Leave the first rows available for the fixed room-map demo layout.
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
        $asset->update(['nomor_lama' => 'DMO-'.$asset->kode]);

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
                'no' => 'DMO-IN-'.$key, 'customer_id' => $customer->id, 'supplier' => '[DEMO] Pemasok Simulasi',
                'tanggal' => today(), 'container_no' => 'DMO-CNTR-'.$key, 'asn_no' => 'DMO-ASN-'.$key,
                'estimasi_jumlah' => $quantity, 'status' => 'proses', 'plugin_jam' => 1, 'overtime_jam' => 0.5,
            ]);
            ActivityLogger::record('inbound.buat_order', 'inbound_orders', $inbound->id);
            $net = round($quantity * (float) $product->berat_per_dus, 2);
            $cage = Cage::create(array_merge([
                'cage_asset_id' => $this->createAsset()->id, 'inbound_id' => $inbound->id,
                'customer_id' => $customer->id, 'product_id' => $product->id, 'pallet_type_id' => $this->pallet->id,
                'jumlah_dus_awal' => $quantity, 'jumlah_dus_sisa' => $quantity,
                'gross_kg' => $net + 20, 'tare_kg' => 20, 'net_kg' => $net, 'tgl_masuk' => today(),
                'lot_no' => 'DMO-LOT-'.$key, 'expiry_date' => $this->anchor->copy()->addMonths(9),
                'stock_status' => 'Normal', 'status' => CageStatus::PENDING,
            ], $extra));
            StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => $quantity, 'net_kg' => $net, 'tanggal' => today(), 'ref_type' => InboundOrder::class, 'ref_id' => $inbound->id, 'user_id' => $this->actor->id]);
            ActivityLogger::record('inbound.buat_cage', 'cages', $cage->id);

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
        $order = OutboundOrder::create([
            'no' => 'DMO-OUT-'.sprintf('%04d', ++$this->sequence), 'customer_id' => $cage->customer_id,
            'tanggal' => today(), 'tujuan' => '[DEMO] Distribusi Jakarta', 'no_kendaraan' => 'DEMO-'.sprintf('%04d', $this->sequence),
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
        if ($index < 2) {
            $this->at($this->anchor->copy()->subMinutes(30), function () use ($pick, $index) {
                $service = app(PdaPickService::class);
                $device = (string) Str::uuid();
                $this->asUser($this->driver, function () use ($service, $pick, $device) {
                    $task = $service->claim($pick, $this->driver, $device);
                    $service->report($pick, $this->driver, ['event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $task['claim_token'], 'reason' => '[DEMO] Jalur cage terhalang, barang belum diambil; perlu pemeriksaan petugas.', 'occurred_at' => now()->toIso8601String()]);
                });
                if ($index === 1) {
                    $service->resolveIssue($pick, $this->actor, '[DEMO] Jalur sudah diperiksa dan siap untuk pengambilan ulang.');
                }
            });
        }
        $this->receive($customer, $products[0], $this->anchor->copy()->subMinutes(20), null, 32);
        $this->at($this->anchor, function () use ($waiting, $customer) {
            $this->createOutbound($waiting, 'draft', 5);
            InboundOrder::create(['no' => 'DMO-IN-DRAFT-'.$customer->kode, 'customer_id' => $customer->id, 'supplier' => '[DEMO] Rencana Penerimaan', 'tanggal' => today(), 'container_no' => 'DMO-DRAFT-'.$customer->kode, 'asn_no' => 'DMO-DRAFT-'.$customer->kode, 'estimasi_jumlah' => 60, 'status' => 'draft']);
        });

        foreach ([95, 45, 9] as $age) {
            $top = $this->receive($customer, $products[3], $this->anchor->copy()->subDays($age), $locations[1]);
        }
        $this->at($this->anchor->copy()->subMinutes(15), fn () => app(FloorLocationService::class)->move($top, $locations[2], $this->actor, '[DEMO] Menyiapkan jalur pengambilan dan merapikan tumpukan.'));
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
                    $invoice->update(['no' => 'DMO-INV-'.$customer->kode.'-'.$billingMonth->format('Ym'), 'jatuh_tempo' => $billingMonth->copy()->endOfMonth()->addDays(14)]);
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
}

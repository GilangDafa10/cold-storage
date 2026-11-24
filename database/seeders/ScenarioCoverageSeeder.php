<?php

namespace Database\Seeders;

use App\FifoMode;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\Setting;
use App\Models\User;
use App\Rules\ContainerNumber;
use App\Services\ActivityLogger;
use App\Services\AdminDockService;
use App\Services\CageAssetIdGenerator;
use App\Services\CreateInboundCage;
use App\Services\CustomerOutboundSpeedService;
use App\Services\FloorLocationService;
use App\Services\GateOutService;
use App\Services\InboundIntakeService;
use App\Services\InvoiceGenerationService;
use App\Services\OutboundDispatchService;
use App\Services\PartialPickService;
use App\Services\PdaPickService;
use App\Services\PdaPutawayService;
use App\Services\SundryChargeService;
use App\Services\TemporarySkuService;
use App\UserRole;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Data for explicit business scenarios, with durable references and reproducible starting states. */
class ScenarioCoverageSeeder extends Seeder
{
    public const MARKER = 'maintenance.scenario_coverage.20261120';

    public array $credentials = [];

    public array $cases = [];

    private User $actor;

    private User $room;

    private User $dock;

    private User $peer;

    private PalletType $pallet;

    private PricingType $storage;

    private Carbon $anchor;

    private int $sequence = 0;

    private int $locationSequence = 0;

    private string $chamber;

    private array $customers = [];

    private array $events = [];

    private bool $useExistingWarehouse = false;

    private array $selectedLocations = [];

    public function forExistingWarehouse(): self
    {
        $this->useExistingWarehouse = true;

        return $this;
    }

    public function run(): void
    {
        $previousUser = Auth::user();
        $previousClock = Carbon::getTestNow();
        $this->anchor = now()->startOfSecond();
        try {
            DB::transaction(function (): void {
                if (DB::getDriverName() === 'pgsql') {
                    DB::select('SELECT pg_advisory_xact_lock(20261120, 8200)');
                }
                if ($existing = ActivityLog::where('aksi', self::MARKER)->first()) {
                    $this->cases = $existing->metadata['cases'];
                    $this->command?->info('Data skenario sudah tersedia; keadaan pengujian tidak direset.');

                    return;
                }
                if ($this->useExistingWarehouse && Customer::exists()) {
                    throw new RuntimeException('Data pelanggan sudah ada. Pengisian ini membutuhkan database operasional yang kosong.');
                }
                $this->actor = User::where('role', UserRole::SUPERVISOR)->where('is_active', true)->firstOrFail();
                Auth::setUser($this->actor);
                Carbon::setTestNow($this->anchor);
                $this->room = $this->operator('arif.kamar', 'Arif Prasetyo', 'room');
                $this->dock = $this->operator('dimas.dock', 'Dimas Saputra', 'dock');
                $this->peer = $this->operator('yusuf.kamar', 'Yusuf Hidayat', 'room');
                $limited = $this->operator('intan.operasional', 'Intan Permatasari', null, UserRole::ADMIN);
                $inactive = $this->operator('rizal.cadangan', 'Rizal Maulana', 'room', active: false);
                $this->note('AK-01', 'Users', 'Admin tanpa izin membuat master', $limited, 'Login akun ini; buka tambah master dan Users.', 'Akses ditolak sesuai role; transaksi operasional tetap tersedia.');
                $this->note('AK-02', 'Login', 'Akun nonaktif', $inactive, 'Coba login dengan kredensial akun ini.', 'Login ditolak tanpa membuat sesi aktif.', trigger: true);
                $this->note('AK-03', 'Forklift', 'Pemisahan Kamar dan Dock', $this->room, 'Login arif.kamar dan dimas.dock di browser terpisah; buka tugas zona lawan.', 'Masing-masing hanya dapat mengambil tugas sesuai zona.', [$this->dock, $this->peer]);

                $this->pallet = $this->useExistingWarehouse
                    ? PalletType::where('nama', 'Palet Plastik Distribusi')->where('asset_code_prefix', 'P')->firstOrFail()
                    : PalletType::create(['nama' => 'Palet Plastik Distribusi', 'asset_code_prefix' => 'P', 'tare_kg' => 20]);
                $this->storage = $this->useExistingWarehouse
                    ? PricingType::where('kode', 'ST-KGD')->whereNull('archived_at')->firstOrFail()
                    : PricingType::create(['nama' => 'Sewa Penyimpanan Harian', 'unit' => 'KG', 'billing_basis' => 'per_event_per_day', 'qty_basis' => 'net_kg', 'minimum_hari' => 10]);
                $this->chamber = $this->useExistingWarehouse ? '5' : (string) (Location::query()->get()->max(fn ($l) => (int) $l->chamber) + 1);
                foreach (FifoMode::cases() as $i => $mode) {
                    $code = $this->useExistingWarehouse ? ['LGS', 'PPL', 'SPM', 'BBS', 'APM', 'SHN'][$i] : 'NLG-'.sprintf('%02d', $i + 1);
                    if (Customer::where('kode', $code)->exists()) {
                        throw new RuntimeException('Kode pelanggan '.$code.' sudah dipakai.');
                    }
                    $customer = Customer::create(['kode' => $code, 'nama' => ['PT Lautan Gizi Sentosa', 'PT Pangan Prima Lestari', 'PT Sentosa Protein Mandiri', 'PT Berkah Boga Sejahtera', 'PT Andalan Pangan Makmur', 'PT Segara Hasil Nusantara'][$i],
                        'alamat' => 'Jl. Kawasan Industri No. '.(21 + $i).', Bekasi', 'pic' => ['Rina Wulandari', 'Fajar Nugroho', 'Lukman Hakim', 'Ratna Sari', 'Bayu Pratama', 'Siska Amelia'][$i],
                        'fifo_mode' => $mode, 'outbound_speed' => ['fast', 'medium', 'slow'][$i % 3]]);
                    RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $this->storage->id, 'tarif' => 125, 'minimum' => 0]);
                    $customer->update(['default_pricing_type_id' => $this->storage->id]);
                    $this->customers[] = $customer;
                    $product = $this->product($customer, 'Fillet Ikan Grade A', 'FLT');
                    $older = $this->receive($product, days: 25, extra: ['expiry_date' => today()->addDays(90)]);
                    $newer = $this->receive($product, days: 2, extra: ['expiry_date' => today()->addDays(14)]);
                    $order = $this->dispatch($product, 8);
                    $this->note('FIFO-'.($i + 1), 'Outbound', $mode->label(), $order, 'Buka order, periksa urutan rekomendasi dan coba Ganti Cage dengan alasan.', 'Urutan mengikuti mode pelanggan; perubahan di luar grup oleh Admin ditolak.', [$older, $newer]);
                }
                $this->inboundCases();
                $this->warehouseCases();
                $this->outboundCases();
                $this->billingCases();
                if ($this->useExistingWarehouse) {
                    $this->receivingAndBillingHistory();
                    $this->partialAndStackCases();
                }
                $this->existingCases();
                ActivityLogger::record(self::MARKER, 'customers', $this->customers[0]->id, [
                    'cases' => $this->cases, 'events' => $this->events,
                    'customer_ids' => array_map(fn ($c) => $c->id, $this->customers),
                    'operator_ids' => [$this->room->id, $this->dock->id, $this->peer->id, $limited->id, $inactive->id],
                    'chamber' => $this->chamber,
                ]);
                $this->command?->info(count($this->cases).' skenario tersimpan beserta referensi transaksi.');
            });
        } finally {
            Carbon::setTestNow($previousClock);
            $previousUser ? Auth::setUser($previousUser) : Auth::guard()->forgetUser();
        }
    }

    private function operator(string $username, string $name, ?string $zone, UserRole $role = UserRole::FORKLIFT_DRIVER, bool $active = true): User
    {
        if ($this->useExistingWarehouse) {
            return User::where('username', $username)->where('role', $role->value)
                ->where('forklift_zone', $zone)->where('is_active', $active)->firstOrFail();
        }
        if (User::where('username', $username)->exists()) {
            throw new RuntimeException('Username '.$username.' sudah dipakai.');
        }
        $password = Str::password(20);
        $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $user = User::create(['username' => $username, 'name' => $name, 'email' => $username.'@coldstorage.invalid',
            'password' => $password, 'pda_pin' => $pin, 'role' => $role, 'forklift_zone' => $zone,
            'is_active' => $active, 'can_create_operational_master' => false]);
        // The deployment wrapper writes this to a private file, never logs or source control.
        $this->credentials[] = compact('username', 'name', 'password', 'pin', 'zone', 'active');

        return $user;
    }

    private function product(Customer $customer, string $name, string $code, bool $weight = false, array $extra = []): Product
    {
        return Product::create($extra + ['customer_id' => $customer->id, 'kode' => $code.'-'.sprintf('%03d', ++$this->sequence),
            'deskripsi' => $name, 'brand' => 'Nusantara Pangan', 'uom' => $weight ? 'kg' : 'dus',
            'berat_per_dus' => $weight ? null : 10, 'pallet_denomination' => 40]);
    }

    private function location(array $extra = []): Location
    {
        if ($this->useExistingWarehouse) {
            $query = Location::where('location_type', 'floor')->whereNotNull('kolom')
                ->whereNull('assigned_customer_id')->whereNotIn('id', $this->selectedLocations);
            if (! isset($extra['chamber'])) {
                $query->whereIn('chamber', ['1', '2', '4', '5']);
            }
            $location = $query->where($extra + ['status' => 'normal'])->naturalOrder()->firstOrFail();
            $this->selectedLocations[] = $location->id;

            return $location;
        }
        $n = ++$this->locationSequence;

        return Location::create($extra + ['chamber' => $this->chamber, 'block' => str_split('ABCDEFGHJKLMNPQRSTUVWXY')[intdiv($n - 1, 40)], 'lane' => (($n - 1) % 40) + 1, 'depth' => 1,
            'kapasitas' => 3, 'status' => 'normal']);
    }

    private function at(Carbon $time, Closure $work): mixed
    {
        $previous = Carbon::getTestNow();
        Carbon::setTestNow($time);
        try {
            return $work();
        } finally {
            Carbon::setTestNow($previous);
        }
    }

    private function asUser(User $user, Closure $work): mixed
    {
        $previous = Auth::user();
        Auth::setUser($user);
        try {
            return $work();
        } finally {
            Auth::setUser($previous);
        }
    }

    private function receive(Product $product, bool $placed = true, ?Location $location = null, int $days = 0, ?int $cartons = 40, float $kg = 400, array $extra = [], ?CageAsset $asset = null, ?InboundOrder $order = null): Cage
    {
        $time = $this->anchor->copy()->subDays($days)->subMinutes(30);

        return $this->at($time, function () use ($product, $placed, $location, $cartons, $kg, $extra, $asset, $order) {
            $order ??= InboundOrder::create(['customer_id' => $product->customer_id, 'tanggal' => today(), 'supplier' => 'PT Mitra Pangan Logistik',
                'truck_plate' => 'B '.(8100 + ++$this->sequence).' UXS', 'customer_delivery_note_no' => 'SJ-'.today()->format('ymd').'-'.$this->sequence,
                'status' => 'draft']);
            $asset ??= app(CageAssetIdGenerator::class)->generateBatch($this->pallet, 1)->first();
            $cage = app(CreateInboundCage::class)->handle($order, $extra + ['product_id' => $product->id,
                'pricing_type_id' => $product->customer->default_pricing_type_id, 'cage_asset_kode' => $asset->kode,
                'gross_kg' => $kg + (float) $asset->palletType->tare_kg, 'tare_kg' => $asset->palletType->tare_kg, 'jumlah_dus' => $cartons, 'lot_no' => 'LOT-'.today()->format('ymd').'-'.$this->sequence,
                'expiry_date' => today()->addMonths(6)->toDateString(), 'stock_status' => 'Normal']);
            if ($placed) {
                return app(FloorLocationService::class)->place($cage->id, ($location ?? $this->location())->id, $this->actor);
            }
            $location ??= $this->location();
            $cage->update(['planned_location_id' => $location->id, 'planned_location_code' => $location->kode]);

            return $cage->fresh();
        });
    }

    private function dispatch(Product $product, float $qty, string $uom = 'dus', array $extraLines = []): OutboundOrder
    {
        return app(OutboundDispatchService::class)->save(null, ['customer_id' => $product->customer_id,
            'tujuan' => 'Pusat Distribusi Cibitung', 'no_kendaraan' => 'B '.(8200 + ++$this->sequence).' UXS',
            'lines' => [['product_id' => $product->id, 'qty_diminta' => $qty, 'uom' => $uom], ...$extraLines]], $this->actor, (string) Str::uuid());
    }

    private function scan(Pick $pick, User $user): Pick
    {
        return $this->asUser($user, function () use ($pick, $user) {
            $service = app(PdaPickService::class);
            $device = (string) Str::uuid();
            $task = $service->claim($pick->fresh(), $user, $device);
            $event = ['event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $task['claim_token'],
                'operation' => $task['finalization'], 'barcode' => $task['scan_code'], 'quantity' => $task['planned'],
                'unit' => $task['unit'], 'gross_remaining' => null, 'occurred_at' => now()->toISOString()];
            $service->synchronize($pick->fresh(), $user, $event);
            $this->events[] = ['model' => Pick::class, 'id' => $pick->id, 'user_id' => $user->id, 'payload' => $event];

            return $pick->fresh();
        });
    }

    private function note(string $key, string $menu, string $case, Model $record, string $steps, string $expected, array $related = [], bool $trigger = false): void
    {
        $ref = fn (Model $m) => ['model' => $m::class, 'id' => $m->id, 'label' => $m instanceof Cage ? $m->receipt_number.' / '.$m->cage_id : ($m->no ?? $m->kode ?? $m->username ?? '#'.$m->id)];
        $this->cases[$key] = ['key' => $key, 'menu' => $menu, 'case' => $case, 'record' => $ref($record),
            'related' => array_map($ref, $related), 'mode' => $trigger ? 'Perlu dipicu saat uji' : 'Data tersedia', 'steps' => $steps, 'expected' => $expected];
    }

    private function inboundCases(): void
    {
        $customer = $this->customers[0];
        $product = $this->product($customer, 'Daging Sapi Iris 10 kg', 'DGI');
        $pending = $this->receive($product, placed: false);
        $this->note('IN-01', 'Inbound', 'Cage pending: koreksi dan hapus', $pending, 'Buka Inbound Kerja, pilih cage; koreksi lot/expiry atau hapus dengan alasan.', 'Perubahan tercatat; hanya siklus PENDING yang belum diproses boleh dihapus.');
        $this->note('IN-02', 'Inbound', 'Validasi input dan barcode', $pending->inboundOrder, 'Mulai cage baru: scan aset yang sudah terisi, isi berat <= tare, dus pecahan, SKU pelanggan lain atau tanggal expiry lampau.', 'Input tidak sah ditolak; expiry lampau masuk Hold, tidak menambah stok Normal.', [$pending], true);
        $weighted = $this->receive($product, placed: false, extra: ['gross_kg' => 495, 'tare_kg' => 25,
            'tare_alasan' => 'Palet basah ditimbang ulang sebelum penerimaan', 'weight_variance_reason' => 'Kemasan pemasok lebih berat sesuai berita timbang']);
        $this->note('IN-03', 'Inbound', 'Tare individual dan selisih berat', $weighted, 'Buka detail timbang dan log koreksi tare.', 'Berat bersih 470 kg, tare 25 kg dan alasan tercatat.');
        foreach (['kent', 'customer'] as $owner) {
            $location = $this->location();
            $data = ['customer_id' => $customer->id, 'product_id' => $product->id, 'pricing_type_id' => $this->storage->id,
                'untagged_pallet' => true, 'untagged_pallet_type_id' => $this->pallet->id, 'untagged_owner' => $owner,
                'planned_location_id' => $location->id, 'gross_kg' => 220, 'tare_kg' => 20, 'jumlah_dus' => 20,
                'truck_plate' => 'B 8721 UXS', 'lot_no' => 'LOT-'.now()->format('ymd').'-'.$owner,
                'stock_status' => 'Normal', 'storage_plans' => [['product_id' => $product->id, 'expected_cages' => 3, 'storage_type' => 'floor']]];
            $token = (string) Str::uuid();
            $cage = app(InboundIntakeService::class)->store(null, $data, $this->actor, $token);
            $this->events[] = ['kind' => 'intake', 'user_id' => $this->actor->id, 'token' => $token, 'payload' => $data, 'cage_id' => $cage->id];
            $this->note('IN-04-'.$owner, 'Inbound', 'Palet tanpa tag milik '.$owner, $cage, 'Buka label dan tanda terima; coba penerimaan ulang dengan token sama dalam pengujian.', 'Nomor aset dibuat satu kali, dua label, retry tidak membuat stok kedua.');
        }
        $temporary = app(TemporarySkuService::class)->forCustomer($customer->id, $this->actor);
        $unknown = $this->receive($temporary, placed: false, days: 2, cartons: null, kg: 185);
        $this->note('IN-05', 'Inbound', 'SKU belum lengkap melewati 24 jam', $unknown, 'Klik peringatan SKU; lengkapi ke Daging Sapi Iris.', 'SKU dan tujuan diperiksa kembali; tidak dapat diambil sebelum lengkap.', [$product]);
        $pending->inboundOrder->update(['tanggal' => today()->subDay(), 'date_correction_reason' => 'Tanggal sesuai surat jalan pemasok yang diterima terlambat']);
        $this->note('IN-06', 'Log Aktivitas', 'Koreksi tanggal inbound', $pending->inboundOrder, 'Buka Log Aktivitas dan koreksi kembali tanpa alasan.', 'Riwayat tanggal lama/baru tersedia; koreksi berikutnya wajib alasan baru.');
        $this->note('PDA-01', 'Forklift', 'Peletakan offline dan perangkat kedua', $pending, 'Login arif.kamar online; ambil tugas ini, putuskan jaringan, scan dan sambungkan kembali. Coba akun sama dari browser kedua sebelum tugas selesai.', 'Satu peletakan; antrean tetap ada saat offline; perangkat kedua ditolak selama masih terikat.', [$this->room, $this->peer], true);
        $eventCage = $this->receive($product, placed: false);
        $device = (string) Str::uuid();
        $this->asUser($this->room, function () use ($eventCage, $device) {
            $svc = app(PdaPutawayService::class);
            $task = $svc->claim($eventCage, $this->room, $device);
            $event = ['event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $task['claim_token'],
                'location_id' => $task['location_id'], 'location_code' => $task['location'], 'barcode' => $eventCage->receipt_number, 'occurred_at' => now()->toISOString()];
            $svc->synchronize($eventCage, $this->room, $event);
            $this->events[] = ['model' => Cage::class, 'id' => $eventCage->id, 'user_id' => $this->room->id, 'payload' => $event];
        });
        $this->note('PDA-02', 'Forklift', 'Bukti sinkronisasi peletakan dan retry', $eventCage, 'Lihat histori peletakan; kirim ulang event tersimpan melalui pengujian integrasi.', 'Receipt sama, tidak menambah stok atau riwayat peletakan kedua.', trigger: true);
        $spares = app(CageAssetIdGenerator::class)->generateBatch($this->pallet, 5);
        $spares[1]->update(['kondisi' => 'rusak']);
        $spares[2]->update(['kondisi' => 'perbaikan']);
        $spares[3]->update(['owner_customer_id' => $customer->id]);
        $spares[4]->update(['individual_tare_kg' => 23]);
        $this->note('MD-01', 'Cage Asset', 'Aset kosong, rusak, perbaikan, kepemilikan dan tare', $spares[0], 'Coba scan tiap aset pada inbound; untuk aset milik pelanggan pilih pelanggan lain.', 'Hanya aset baik, kosong dan sesuai pemilik dapat diisi; tare individual dipakai.', $spares->slice(1)->all());
    }

    private function warehouseCases(): void
    {
        $product = $this->product($this->customers[1], 'Ikan Kembung Beku 10 kg', 'KMB');
        $stack = $this->location(['kapasitas' => 3]);
        $bottom = $this->receive($product, location: $stack, days: 20);
        $middle = $this->receive($product, location: $stack, days: 12);
        $top = $this->receive($product, location: $stack, days: 1);
        $empty = $this->location();
        $blocked = $this->location(['status' => 'blocked']);
        $this->note('WH-01', 'Warehouse', 'Tumpukan penuh dan pemindahan atas', $top, 'Pindahkan cage teratas ke lokasi kosong; coba cage terbawah lebih dahulu.', 'Cage atas dapat pindah dengan alasan; cage tertutup tumpukan ditolak.', [$bottom, $middle, $stack, $empty]);
        $this->note('WH-02', 'Warehouse', 'Lokasi penuh, kosong dan diblokir', $blocked, 'Coba tujuan diblokir atau tumpukan penuh pada peletakan.', 'Tujuan tidak tersedia ditolak.', [$stack, $empty], true);
        if (! $this->useExistingWarehouse) {
            $front = Location::create(['chamber' => $this->chamber, 'block' => 'Z', 'lane' => 1, 'depth' => 1, 'kapasitas' => 3, 'status' => 'normal']);
            $rear = Location::create(['chamber' => $this->chamber, 'block' => 'Z', 'lane' => 1, 'depth' => 2, 'kapasitas' => 3, 'status' => 'normal']);
            $back = $this->receive($product, location: $rear, days: 2);
            $ahead = $this->receive($product, location: $front, days: 1);
            $this->note('WH-03', 'Warehouse', 'Petak belakang terhalang petak depan', $back, 'Coba ambil/pindah cage belakang; kosongkan depan dan ulangi.', 'Petak belakang baru dapat diakses setelah petak depan kosong.', [$ahead, $front, $rear]);
        }
        $moving = $this->receive($product);
        $destination = $this->location();
        app(FloorLocationService::class)->move($moving, $destination, $this->actor, 'Penyeimbangan jalur pengambilan sore');
        $this->note('WH-04', 'Warehouse', 'Histori perpindahan', $moving, 'Buka detail cage dan riwayat lokasi.', 'Lokasi asal/tujuan, pelaku dan alasan perpindahan tersedia.');
        $reservedProduct = $this->product($this->customers[1], 'Tongkol Beku 10 kg', 'TGL');
        $reserved = $this->receive($reservedProduct);
        $order = $this->dispatch($reservedProduct, 40);
        $this->note('WH-05', 'Warehouse', 'Stok habis direservasi', $reserved, 'Coba order baru SKU yang sama atau pindahkan cage ini.', 'Stok tersedia nol karena reservasi; tidak boleh teralokasi dua kali.', [$order], true);
        $rules = Setting::current()->room_storage_rules ?? [];
        foreach ([['halal', 'poultry', 'Ayam Potong Halal'], ['non_halal', 'meat', 'Daging Impor Nonhalal'], ['pork', 'pork', 'Daging Babi Beku']] as $i => [$policy, $category, $name]) {
            $room = (string) ((int) $this->chamber + $i + 1);
            if ($this->useExistingWarehouse) {
                $loc = $this->location(['chamber' => $room]);
                $free = $this->location(['chamber' => $room]);
            } else {
                $loc = Location::create(['chamber' => $room, 'block' => 'A', 'lane' => 1, 'depth' => 1, 'kapasitas' => 3, 'status' => 'normal']);
                $free = Location::create(['chamber' => $room, 'block' => 'A', 'lane' => 2, 'depth' => 1, 'kapasitas' => 3, 'status' => 'normal']);
                $rules[] = ['chamber' => $room, 'categories' => [$category], 'halal_policy' => $policy, 'size' => $i === 0 ? 'large' : 'medium'];
                Setting::current()->update(['room_storage_rules' => $rules]);
            }
            $classified = $this->product($this->customers[2], $name, 'ZON', extra: ['storage_category' => $category, 'halal_status' => $policy === 'halal' ? 'halal' : 'non_halal']);
            $cage = $this->receive($classified, location: $loc);
            $this->note('WH-06-'.$policy, 'Warehouse', 'Zonasi '.$policy, $cage, 'Pindah ke kamar dengan kategori/halal berbeda, lalu coba tujuan yang sesuai.', 'Pencampuran zona ditolak; lokasi sesuai dapat digunakan.', [$loc, $free], true);
        }
    }

    private function outboundCases(): void
    {
        $customer = $this->customers[2];
        foreach (['room', 'dock', 'weigh', 'return', 'load', 'done_full', 'done_partial', 'issue'] as $i => $stage) {
            $product = $this->product($customer, ['Iga Sapi 10 kg', 'Tenderloin 10 kg', 'Sirloin 10 kg', 'Daging Giling 10 kg', 'Daging Iris 10 kg', 'Brisket 10 kg', 'Chuck Roll 10 kg', 'Oxtail 10 kg'][$i], 'BIF');
            $cage = $this->receive($product, days: 1);
            $partial = in_array($stage, ['weigh', 'return', 'load', 'done_partial']);
            $order = $this->dispatch($product, $partial ? 8 : 40);
            $pick = $order->picks()->sole();
            if ($stage !== 'room' && $stage !== 'issue') {
                $pick = $this->scan($pick, $this->room);
            }
            if (in_array($stage, ['return', 'load', 'done_partial'])) {
                $pick = app(AdminDockService::class)->weigh($pick, 8, 340, $cage->receipt_number, null, $this->actor);
            }
            if (in_array($stage, ['load', 'done_partial'])) {
                $cage->refresh();
                app(FloorLocationService::class)->place($cage->id, $cage->planned_location_id, $this->actor);
            }
            if (in_array($stage, ['done_full', 'done_partial'])) {
                $pick = $this->scan($pick, $this->dock);
            }
            if ($stage === 'issue') {
                $this->asUser($this->room, function () use ($pick) {
                    $service = app(PdaPickService::class);
                    $device = (string) Str::uuid();
                    $task = $service->claim($pick, $this->room, $device, true);
                    $service->report($pick, $this->room, ['event_id' => (string) Str::uuid(), 'device_id' => $device,
                        'claim_token' => $task['claim_token'], 'reason' => 'Kemasan luar basah; menunggu pemeriksaan sebelum pemuatan.', 'occurred_at' => now()->toISOString()]);
                });
            }
            $labels = ['room' => 'Menunggu Forklift Kamar', 'dock' => 'Full siap muat Forklift Dock', 'weigh' => 'Partial menunggu timbang Admin', 'return' => 'Sisa partial menunggu kembali ke kamar',
                'load' => 'Partial ditimbang, siap scan nomor order', 'done_full' => 'Full selesai dan stok OUT', 'done_partial' => 'Partial selesai, saldo dan identitas tetap', 'issue' => 'Kendala terbuka'];
            $steps = match ($stage) {
                'room' => 'Login arif.kamar, ambil tugas dan scan receipt cage.',
                'dock' => 'Login dimas.dock, ambil tugas dan scan receipt cage.',
                'weigh' => 'Admin: Timbang Sebagian, 8 dus, berat kotor sisa 340 kg.',
                'return' => 'Forklift Kamar: peletakan sisa; kemudian Dock scan nomor order.',
                'load' => 'Forklift Dock: scan nomor order, bukan barcode cage.',
                'issue' => 'Admin: selesaikan kendala dengan catatan atau Ganti Cage.',
                default => 'Buka detail, surat jalan, log stok dan label sisa bila partial.',
            };
            $this->note('OUT-'.$stage, 'Outbound', $labels[$stage], $order, $steps, 'Tahap dan saldo konsisten; tidak ada pengurangan stok ganda.', [$pick, $cage]);
            if ($stage === 'room') {
                $this->note('PDA-03', 'Forklift', 'Claim, offline, sinkronisasi dan konflik operator', $order, 'Arif ambil tugas lalu offline. Yusuf mencoba tugas sama; setelah scan offline, sambungkan lagi dan kirim ulang.', 'Yusuf ditolak selama claim; hasil tersimpan sekali; antrean tidak hilang saat 401/419 atau logout.', [$cage, $this->room, $this->peer], true);
                $this->note('PDA-04', 'Users', 'Ganti perangkat, zona dan status operator', $this->room, 'Saat tugas OUT-room diklaim, coba ganti zona atau lepas PDA; ulangi setelah tugas selesai.', 'Perubahan yang mengganggu tugas terkunci ditolak; pelepasan perangkat perlu keadaan aman.', [$order], true);
            }
            if ($stage === 'done_full') {
                $next = $this->receive($product, placed: false, asset: $cage->cageAsset);
                $this->note('IN-07', 'Inbound', 'Aset dipakai ulang, receipt lama tertutup', $next, 'Scan receipt lama, kemudian plat aset dan receipt baru.', 'Receipt lama ditolak sebagai stok aktif; identitas aset tetap, siklus/receipt baru berbeda.', [$cage]);
            }
        }
        $bulk = $this->product($this->customers[3], 'Tuna Curah Beku', 'TNC', true);
        $bulkCage = $this->receive($bulk, cartons: null, kg: 350.5);
        $kgOrder = $this->dispatch($bulk, 75.25, 'kg');
        $pick = $this->scan($kgOrder->picks()->sole(), $this->room);
        app(AdminDockService::class)->weigh($pick, 75.25, 295.25, $bulkCage->receipt_number, null, $this->actor);
        $this->note('OUT-KG', 'Outbound', 'Partial kg tanpa dus dan return', $kgOrder, 'Periksa 75,25 kg keluar; kembalikan sisa 275,25 kg lalu konfirmasi muat.', 'Dus tetap kosong, saldo kg benar dan tidak dikonversi menjadi dus.', [$bulkCage]);
        $ton = $this->product($this->customers[3], 'Udang Kupas Curah', 'UDC', true);
        $tonCage = $this->receive($ton, cartons: null, kg: 800);
        $tonOrder = $this->dispatch($ton, .25, 'ton');
        $this->note('OUT-TON', 'Outbound', 'Permintaan ton', $tonOrder, 'Buka alokasi dan proses 0,25 ton melalui Kamar, timbang Admin dan Dock.', 'Rencana 250 kg, stok tetap dihitung dalam kg.', [$tonCage]);
        $mix = $this->product($this->customers[3], 'Cumi Beku Campuran', 'CMC');
        $boxed = $this->receive($mix, days: 2, cartons: 20, kg: 200);
        $loose = $this->receive($mix, days: 1, cartons: null, kg: 150);
        $mixedOrder = $this->dispatch($mix, 250, 'kg');
        $this->note('OUT-MIX', 'Outbound', 'Order kg dari stok berdus dan tanpa dus', $mixedOrder, 'Periksa dua alokasi: 20 dus penuh dan 50 kg curah.', 'FIFO bersama; estimasi dus tidak menggantikan berat aktual.', [$boxed, $loose]);
        $this->receive($bulk, cartons: null, kg: 120);
        $multi = $this->dispatch($bulk, 20, 'kg', [['product_id' => $ton->id, 'qty_diminta' => .1, 'uom' => 'ton']]);
        $this->note('OUT-MULTI', 'Outbound', 'Multi-SKU dan multi-satuan', $multi, 'Buka rincian order dan ekspor data; proses tiap baris.', 'Permintaan tidak dijumlahkan ganda saat baris terpecah menjadi beberapa pick.');
        $emptyProduct = $this->product($this->customers[3], 'Lobster Beku Utuh', 'LBS');
        $this->note('OUT-NOSTOCK', 'Outbound', 'SKU tanpa stok', $emptyProduct, 'Buat outbound SKU ini sejumlah 1 kg.', 'Simpan ditolak dengan alasan tidak ada stok; tidak menyisakan order/alokasi.', trigger: true);
        $held = $this->product($this->customers[3], 'Kerapu Beku 10 kg', 'KRP');
        foreach (['Hold', 'Damaged', 'Expired'] as $status) {
            $cage = $this->receive($held, extra: ['stock_status' => $status === 'Expired' ? 'Normal' : $status,
                'expiry_date' => today()->addDays($status === 'Expired' ? -1 : 90)]);
            $this->note('OUT-BLOCK-'.$status, 'Outbound', 'Penolakan stok '.$status, $cage, 'Buat outbound SKU ini atau coba override ke cage ini.', 'Stok tidak layak tidak bisa dipilih; alasan kekurangan stok terbaca.', trigger: true);
        }
        $multi->update(['tanggal' => today()->subDay(), 'date_correction_reason' => 'Tanggal dokumen pelanggan dikoreksi sesuai surat permintaan']);
        $this->note('OUT-DATE', 'Log Aktivitas', 'Koreksi tanggal outbound', $multi, 'Buka histori perubahan tanggal, lalu coba koreksi tanpa alasan.', 'Tanggal kejadian dan waktu pencatatan tercatat terpisah.');
    }

    private function billingCases(): void
    {
        $month = $this->anchor->copy()->startOfMonth()->subMonth();
        $sundryType = PricingType::firstOrCreate(['nama' => 'Repacking Karton', 'archived_at' => null], ['unit' => 'Item', 'billing_basis' => 'transaction', 'trigger' => 'sundries', 'qty_basis' => 'flat']);
        $handling = $this->useExistingWarehouse
            ? PricingType::where('kode', 'BM-KG')->whereNull('archived_at')->firstOrFail()
            : PricingType::create(['nama' => 'Bongkar Muat Terpadu', 'billing_basis' => 'transaction', 'trigger' => 'handling', 'unit' => 'KG', 'qty_basis' => 'net_kg']);
        foreach ([4 => 'first_invoice', 5 => 'on_exit'] as $index => $timing) {
            $customer = $this->customers[$index];
            $customer->update(['handling_billing_timing' => $timing]);
            $rate = RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $sundryType->id, 'tarif' => 12500, 'minimum' => 0]);
            RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $handling->id, 'tarif' => 250, 'minimum' => 0]);
            $product = $this->product($customer, 'Fillet Salmon Premium 10 kg', 'SLM');
            $days = (int) $month->copy()->addDays(4)->startOfDay()->diffInDays($this->anchor->copy()->startOfDay());
            $cage = $this->receive($product, days: $days);
            $this->at($month->copy()->addDays(10)->setTime(10, 0), fn () => app(SundryChargeService::class)->add($cage->inboundOrder,
                ['request_token' => (string) Str::uuid(), 'rate_card_id' => $rate->id, 'quantity' => 4, 'occurred_on' => $month->copy()->addDays(10)->toDateString()], $this->actor));
            $invoice = app(InvoiceGenerationService::class)->generateForCustomer($customer, $month)->firstOrFail();
            $invoice->lines()->create(['manual' => true, 'jenis_baris' => 'manual', 'deskripsi' => 'Penggantian karton rusak saat bongkar',
                'qty' => 2, 'satuan' => 'Item', 'tarif' => 15000, 'jumlah' => 30000, 'tanggal' => $month->copy()->endOfMonth()]);
            $invoice->update(['diskon' => 10000, 'ppn_auto' => true,
                'ppn_rate' => 12, 'dpp_numerator' => 11, 'dpp_denominator' => 12, 'ppn' => 0]);
            $invoice->recalculateTotals();
            $this->note('BILL-'.$timing, 'Invoicing', 'Handling '.$timing.' + Sundries ditagih', $invoice, 'Buka rincian sewa, handling, Sundries dan baris manual; coba batalkan Sundries dari order.', 'Sundries yang sudah ditagih terkunci; handling mengikuti waktu perjanjian.', [$cage, $cage->inboundOrder]);
            $this->note('BILL-TAX-'.$index, 'Invoicing', 'Diskon dan PPN otomatis', $invoice, 'Ubah baris/diskon pada Draft; periksa total, PDF dan ekspor pajak.', 'Subtotal - diskon + PPN konsisten; akses koreksi sesuai role.');
            if ($index === 5) {
                $invoice->update(['status' => 'terbit']);
                app(SundryChargeService::class)->add($cage->inboundOrder, ['request_token' => (string) Str::uuid(), 'rate_card_id' => $rate->id,
                    'quantity' => 3, 'occurred_on' => $month->copy()->addDays(12)->toDateString()], $this->actor);
                $this->note('BILL-LATE', 'Invoicing', 'Biaya terlambat setelah invoice Terbit', $invoice, 'Pratinjau bulan berjalan dan periksa invoice Terbit bulan sebelumnya.', 'Biaya tambahan masuk periode berikutnya; invoice Terbit tidak ditimpa.', [$cage->inboundOrder]);
            } else {
                // Historical exit recorded after billing creates an explicit review without changing the invoice.
                $order = $this->at($month->copy()->addDays(25)->setTime(9, 0), function () use ($cage) {
                    $order = $this->dispatch($cage->product, 40);
                    $order->update(['dock_finalization' => false, 'zoned_workflow' => false]);
                    app(PartialPickService::class)->execute($order->picks()->sole(), 40, null, $this->actor);

                    return $order;
                });
                $pick = $order->picks()->sole();
                app(GateOutService::class)->execute($cage->barcode, $this->actor,
                    $month->copy()->addDays(26)->setTime(14, 0), 'Waktu keluar diperbaiki sesuai surat jalan yang diterima belakangan', $pick->id);
                $this->note('BILL-REVIEW', 'Invoicing', 'Koreksi keluar memerlukan review invoice lama', $order, 'Supervisor buka peninjauan tagihan, periksa invoice lama dan akui hasil pemeriksaan.', 'Invoice lama tidak diubah otomatis; penagihan terkait diblokir sampai review selesai.', [$invoice, $pick]);
            }
        }
        $customer = Customer::create(['kode' => $this->useExistingWarehouse ? 'KLA' : 'NLG-07', 'nama' => 'PT Karya Laut Abadi', 'fifo_mode' => FifoMode::STRICT]);
        $this->customers[] = $customer;
        $product = $this->product($customer, 'Rajungan Kupas 10 kg', 'RJG');
        $cage = $this->receive($product, days: 1);
        $this->note('BILL-NORATE', 'Invoicing', 'Pelanggan tanpa tarif penyimpanan', $customer, 'Buka pratinjau tagihan pelanggan ini; lengkapi tarif untuk melanjutkan.', 'Tidak mengarang tarif; stok muncul sebagai belum dapat ditagih.', [$cage]);
        $zeroType = PricingType::firstOrCreate(['nama' => 'Administrasi Penerimaan', 'archived_at' => null], ['unit' => 'Item', 'billing_basis' => 'transaction', 'trigger' => 'inbound', 'qty_basis' => 'flat']);
        $zero = RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $zeroType->id, 'tarif' => 0, 'minimum' => 0]);
        $this->note('BILL-ZERO', 'Tarif', 'Tarif nol yang sah', $zero, 'Pratinjau transaksi inbound pelanggan ini.', 'Tarif nol berbeda dari tarif yang tidak tersedia.', [$cage]);
        app(CustomerOutboundSpeedService::class)->generate($this->actor);
        $this->note('MD-SPEED', 'Pelanggan', 'Saran kecepatan dan belum cukup histori', $customer, 'Buka saran kecepatan pelanggan; bandingkan pelanggan dengan histori dan tanpa histori.', 'Supervisor dapat menyetujui/menolak saran; tanpa histori tidak ditebak lambat.');
        $unused = $this->product($customer, 'Kepiting Soka Premium', 'KPS');
        $this->note('MD-DELETE', 'Master Data', 'Hapus master bebas dan master terpakai', $unused, 'Supervisor coba hapus SKU ini, lalu coba hapus pelanggan yang sudah punya transaksi.', 'SKU bebas dapat dihapus; master yang direferensikan transaksi ditolak.', [$customer], true);
    }

    private function receivingAndBillingHistory(): void
    {
        $tariffs = PricingType::whereIn('kode', ['ST-PLT', 'ST-KGM', 'IN-PLT', 'OUT-PLT', 'PLUG', 'OT', 'BM-KG'])
            ->whereNull('archived_at')->get()->keyBy('kode');
        $month = $this->anchor->copy()->startOfMonth()->subMonths(2);
        foreach ([['ST-PLT', 245000], ['ST-KGM', 3150], ['ST-KGD', 145]] as $index => [$code, $amount]) {
            $customer = $this->customers[$index];
            $storage = $code === 'ST-KGD' ? $this->storage : $tariffs->get($code);
            RateCard::updateOrCreate(['customer_id' => $customer->id, 'pricing_type_id' => $storage->id, 'product_id' => null], ['tarif' => $amount, 'minimum' => 0]);
            $charges = ['IN-PLT' => 0, 'OUT-PLT' => 0, 'PLUG' => 28000 + $index * 1500, 'OT' => 64000 + $index * 1500, 'BM-KG' => 250 + $index * 25];
            foreach ($charges as $key => $tariff) {
                RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $tariffs[$key]->id, 'tarif' => $tariff, 'minimum' => 0]);
            }
            $customer->update(['default_pricing_type_id' => $storage->id, 'billing_email' => 'keuangan@'.strtolower($customer->kode).'.example',
                'payment_terms_days' => [14, 21, 30][$index], 'withholds_pph23' => $index !== 1,
                'handling_billing_timing' => $index === 1 ? 'on_exit' : 'first_invoice']);
            $product = $this->product($customer, ['Cumi Cincin Beku 10 kg', 'Dori Fillet 10 kg', 'Iga Sapi Beku 10 kg'][$index], ['CMR', 'DRF', 'IGS'][$index]);
            $arrival = $month->copy()->setDay(10 + $index)->setTime(8, 15);
            $days = (int) $arrival->copy()->startOfDay()->diffInDays($this->anchor->copy()->startOfDay());
            $container = 'NRVU'.(472386 + $index);
            $container .= ContainerNumber::checkDigit($container);
            $inbound = $this->at($arrival, fn () => InboundOrder::create([
                'customer_id' => $customer->id, 'tanggal' => today(), 'supplier' => 'PT Samudra Logistik Perkasa',
                'container_no' => $container, 'customer_delivery_note_no' => 'SJ-SLP-'.now()->format('ymd').'-01',
                'truck_plate' => 'B '.(9341 + $index).' KRU', 'status' => 'draft', 'plugin_jam' => 2.5 + $index, 'overtime_jam' => 1.25,
            ]));
            $cage = $this->receive($product, days: $days, cartons: 28 + $index * 8, kg: 280 + $index * 80, extra: ['lot_no' => $container], order: $inbound);
            $exit = $month->copy()->addMonth()->setDay(15 + $index)->setTime(10, 0);
            $this->at($exit, function () use ($product, $cage): void {
                $order = $this->dispatch($product, $cage->jumlah_dus_sisa);
                $order->update(['dock_finalization' => false, 'zoned_workflow' => false, 'plugin_jam' => 1.5, 'overtime_jam' => .75]);
                $pick = $order->picks()->sole();
                app(PartialPickService::class)->execute($pick, $cage->jumlah_dus_sisa, null, $this->actor);
                app(GateOutService::class)->execute($cage->barcode, $this->actor, pickId: $pick->id);
            });
            foreach ([$month, $month->copy()->addMonth()] as $periodIndex => $period) {
                $invoice = app(InvoiceGenerationService::class)->generateForCustomer($customer, $period)->firstOrFail();
                $invoice->update(['status' => $periodIndex === 0 ? 'lunas' : ($index === 0 ? 'draft' : 'terbit')]);
                $this->note('BILL-'.$code.'-'.$periodIndex, 'Invoicing', $storage->nama.' dan biaya transaksi', $invoice,
                    'Buka invoice dan cek sewa, Plug In, lembur, termin, dan total.', 'Rincian mengikuti periode, dasar kontrak, dan transaksi aktual.', [$inbound, $cage]);
            }
        }

        $customer = $this->customers[0];
        $product = $this->product($customer, 'Udang Vaname Kupas 5 kg', 'UVK', extra: ['berat_per_dus' => 5]);
        $draft = InboundOrder::create(['customer_id' => $customer->id, 'supplier' => 'PT Sagara Distribusi Pangan',
            'tanggal' => today(), 'truck_plate' => 'B 9427 KRU', 'customer_delivery_note_no' => 'SJ-SDP-'.today()->format('ymd').'-03',
            'status' => 'draft', 'storage_plans' => [['product_id' => $product->id, 'expected_cages' => 3, 'storage_type' => 'floor']]]);
        $this->note('IN-GROUP', 'Inbound', 'Penerimaan tiga cage dalam satu surat jalan', $draft, 'Lanjutkan dari Draft, isi tiga cage sesuai rencana.', 'Tiga tanda terima terpisah pada satu order.', [$product], true);
        $current = $this->receive($product, days: 2, cartons: 40, kg: 200, extra: ['expiry_date' => today()->addDays(5)]);
        $this->receive($product, placed: false, cartons: 30, kg: 150)->update(['planned_location_id' => null, 'planned_location_code' => null]);
        $out = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(), 'tujuan' => 'DC Cakung', 'no_kendaraan' => 'B 9671 UFR', 'status' => 'draft']);
        $out->lines()->create(['product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $this->note('OUT-DRAFT', 'Outbound', 'Draft dengan stok mendekati kedaluwarsa', $out, 'Buka Draft dan periksa pilihan cage sebelum menyimpan.', 'Rujukan stok dan batas expiry tampil.', [$current]);
        $this->note('IN-TARE-CAGE', 'Cage Asset', 'Cage besi kosong dengan tare individual dan tanpa tare', $draft, 'Pilih salah satu cage besi kosong dan timbang di Inbound.',
            'Tare pertama masuk master. Dengan tare individual, uji selisih >3 kg dan nilai di luar batas jenis.',
            PalletType::whereIn('kode', ['CG-B1', 'CG-B2'])->get()->flatMap(function (PalletType $pallet) {
                $assets = app(CageAssetIdGenerator::class)->generateBatch($pallet, 3);
                $assets[1]->update(['individual_tare_kg' => $pallet->tare_kg]);
                $assets[2]->update(['individual_tare_kg' => (float) $pallet->tare_kg + 2]);

                return $assets;
            })->all(), true);
    }

    private function partialAndStackCases(): void
    {
        $customer = $this->customers[1];
        foreach ([[[6, 3, 1], 'FIFO-STACK'], [[16, 5, 2], 'FIFO-UNSTACK']] as $index => [$ages, $key]) {
            $product = $this->product($customer, ['Fillet Kakap Merah 10 kg', 'Tenggiri Potong 10 kg'][$index], ['KKP', 'TGR'][$index]);
            $stack = $this->location(['chamber' => '5', 'kapasitas' => 3]);
            $empty = $this->location(['chamber' => '5']);
            $cages = array_map(fn (int $age) => $this->receive($product, location: $stack, days: $age, cartons: 24, kg: 240), $ages);
            $order = $this->dispatch($product, 1);
            $this->note($key, 'Outbound', $index === 0 ? 'Ambil 1 dus dari tumpukan dalam kelompok FIFO 7 hari' : 'Ambil dari cage dasar yang lebih tua', $order,
                'Bandingkan cage yang dipilih, urutan penanganan penghalang, dan tujuan pindah di Kamar 5.',
                $index === 0 ? 'Cage teratas yang setara dapat langsung dipilih.' : 'Dua penghalang dipindahkan dari atas ke bawah sebelum cage dasar diambil.', [...$cages, $stack, $empty], true);
        }

        $product = $this->product($customer, 'Ikan Patin Potong 10 kg', 'PTN');
        $legacy = $this->receive($product, days: 3, cartons: 32, kg: 320);
        $order = $this->dispatch($product, 10);
        $order->update(['dock_finalization' => false, 'zoned_workflow' => false]);
        $this->note('OUT-LEGACY-PARTIAL', 'Forklift', 'Ambil sebagian pada transaksi lama', $order,
            'Buka dari akun Forklift Kamar. Bandingkan dengan order OUT-weigh yang memakai alur Kamar–Dock.', 'Keduanya siap dipakai untuk uji pemisahan tahap scan dan timbang sisa.', [$legacy]);

        $product = $this->product($customer, 'Gurita Potong Beku 10 kg', 'GRT');
        $cage = $this->receive($product, days: 1, cartons: 24, kg: 240);
        $waiting = $this->dispatch($product, 24);
        $waiting->update(['dock_finalization' => false, 'zoned_workflow' => false]);
        app(PartialPickService::class)->execute($waiting->picks()->sole(), 24, null, $this->actor);
        $this->note('OUT-LEGACY-GATE', 'Outbound', 'Transaksi lama menunggu koreksi keluar', $waiting,
            'Periksa di Pantauan Keluar dan lakukan Koreksi Keluar dengan alasan.', 'Hanya pengguna berwenang bisa mengonfirmasi keluar, dengan satu pergerakan stok.', [$cage]);

        $product = $this->product($customer, 'Cumi Tube Bersih 10 kg', 'CTB');
        $slot = $this->location(['chamber' => '5', 'kapasitas' => 3]);
        $this->receive($product, location: $slot, days: 4, cartons: 30, kg: 300);
        $this->receive($product, location: $slot, days: 3, cartons: 28, kg: 280);
        $first = $this->receive($product, placed: false, cartons: 26, kg: 260);
        $second = $this->receive($product, placed: false, cartons: 24, kg: 240);
        $this->note('PDA-ONE-SLOT', 'Forklift', 'Dua cage berebut sisa satu posisi tumpukan', $slot,
            'Dari dua PDA, pilih petak yang sama untuk dua cage ini. Putuskan jaringan salah satu perangkat, lalu sambungkan kembali dan coba kirim ulang.',
            'Maksimal satu tambahan diterima, kiriman yang bentrok ditolak dengan alasan, dan tidak ada pergerakan ganda.', [$first, $second, $this->room, $this->peer], true);
    }

    private function existingCases(): void
    {
        $existing = [
            ['BASE-01', 'Inbound', 'Order Draft kosong', InboundOrder::where('status', 'draft')->whereDoesntHave('cages')->first(), 'Lanjutkan penerimaan dari daftar order.'],
            ['BASE-02', 'Outbound', 'Order Draft dan salin order terakhir', OutboundOrder::where('status', 'draft')->first(), 'Buka Draft atau Ulangi Order; periksa stok sebelum simpan.'],
            ['BASE-03', 'Warehouse', 'Stok mendekati expiry', Cage::where('expiry_date', '>=', today())->where('expiry_date', '<=', today()->addDays(7))->where('status', 'STORED')->first(), 'Filter mendekati expiry dan buka cage dari peringatan.'],
            ['BASE-04', 'Invoicing', 'Invoice Lunas dan buka kembali', Invoice::where('status', 'lunas')->first(), 'Supervisor membuka kembali sesuai urutan; Admin tidak berwenang.'],
            ['BASE-05', 'Invoicing', 'Invoice Terbit dan pelunasan', Invoice::where('status', 'terbit')->first(), 'Buka detail dan cetak; periksa aksi pelunasan dan larangan ubah rincian.'],
            ['BASE-06', 'Outbound', 'Legacy belum konfirmasi keluar', Pick::whereNotNull('picked_at')->whereNull('gateout_at')->whereNull('admin_weighed_at')->first(), 'Admin/Supervisor rekonsiliasi waktu aktual dengan alasan; Gate hanya memantau.'],
        ];
        foreach ($existing as [$key, $menu, $name, $model, $steps]) {
            if ($model) {
                $this->note($key, $menu, $name, $model, $steps, 'Status, otorisasi dan riwayat sesuai alur aplikasi.');
            }
        }
        $customer = $this->customers[0];
        $this->note('MD-IMPORT-ASSET', 'Cage Asset', 'Impor valid, baris gagal dan impor ulang', $this->pallet,
            'Impor CSV aset valid, ulangi file sama, lalu impor CSV dengan jenis palet/kondisi tidak sah.',
            'Nomor lama mencegah duplikasi; baris tidak sah ditolak dengan keterangan.', trigger: true);
        $this->note('MD-IMPORT-LOCATION', 'Lokasi', 'Impor koordinat valid dan tidak sah', Location::where('chamber', $this->chamber)->firstOrFail(),
            'Impor CSV lokasi valid, ulangi, lalu gunakan baris blok/kedalaman tidak sah.',
            'Koordinat konsisten; impor ulang tidak menggandakan lokasi; baris tidak sah ditolak.', trigger: true);
        $this->note('UI-01', 'Home / Laporan', 'Filter, periode, pencarian, pagination, drawer dan ekspor', $customer, 'Gunakan pelanggan ini dan periode hari ini/30 hari; ubah filter/kolom, buka baris, unduh CSV/XLSX/PDF yang tersedia.', 'Detail mengikuti baris dan ekspor mengikuti filter; nilai berasal dari transaksi.');
        $this->note('UI-02', 'Semua menu', 'Hasil kosong dan validasi wajib isi', $customer, 'Cari teks yang tidak ada atau periode tanpa transaksi; kirim form wajib isi yang kosong.', 'Pesan kosong/validasi tampil; tidak membuat transaksi tidak sah.', trigger: true);
        $this->note('SYS-01', 'Forklift / Login', '401/419, putus koneksi dan 502/503/504', $this->room, 'Pada lingkungan uji atau browser penguji, simulasikan respons gagal saat ada form/antrean tersimpan.', 'Input dan antrean dipertahankan; tidak ada replay mutasi otomatis. Gangguan server tidak ditanam di database.', trigger: true);
        $this->note('SYS-02', 'Invoicing', 'Retry generate dan bulan belum berakhir', $customer, 'Ulangi generate bulan yang sudah selesai; coba generate bulan berjalan.', 'Ledger tidak ganda; bulan berjalan hanya bisa dipratinjau.', trigger: true);
        $this->note('SYS-03', 'Pengaturan / Users', 'Pembatasan empat role', $this->actor, 'Bandingkan Supervisor, Admin, Forklift dan Gate melalui menu serta URL langsung.', 'Users dan tarif hanya sesuai kewenangan; Gate tidak memutasi stok.', [$this->room, $this->dock], true);
        $this->note('SYS-04', 'Warehouse', 'Rak ditunda', $customer, 'Periksa pilihan tipe penyimpanan pada inbound dan lokasi.', 'Tidak ada penempatan stok baru ke rak; fitur mengikuti konfigurasi saat ini.', trigger: true);
    }
}

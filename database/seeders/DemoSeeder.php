<?php

namespace Database\Seeders;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CageAssetIdGenerator;
use App\Services\FifoService;
use App\Services\GateOutService;
use App\Services\InvoiceGenerationService;
use App\Services\PartialPickService;
use App\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Data dummy untuk demo klien -- BUKAN data produksi asli. Aman dihapus
 * kapan saja lewat `php artisan tinker` (truncate tabel bisnis, sisakan
 * `users`) begitu demo selesai.
 *
 * Skenario sengaja mencakup seluruh siklus hidup cage (PENDING -> STORED ->
 * PARTIAL/PICKED -> OUT) dan ketiga metode tagih, dan sengaja MENYISAKAN dua
 * alur belum tuntas -- satu Cage PENDING (belum putaway) & satu Pick yang
 * sudah digenerate tapi belum discan -- supaya bisa didemo LANGSUNG saat
 * presentasi (Scan Putaway / Scan Pick / Scan Gate-Out / Generate Invoice),
 * bukan cuma data mati yang dilihat dari tabel.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // Dibungkus satu transaksi -- kalau ada langkah gagal di tengah
        // (mis. FIFO/PartialPickService melempar exception), semua rollback
        // bersih, tidak menyisakan data demo setengah jadi di production.
        DB::transaction(function () {
            $this->seedDemoUsers();

            // Ditunda sampai setelah seedDemoUsers(): di DB yang benar-benar
            // kosong (belum ada `cold@getcore.id` Supervisor manual) fallback
            // User::first() butuh user demo di atas sudah ada dulu, kalau
            // tidak $actor tetap null dan seedCages()/seedOutboundFlow() (yang
            // mewajibkan tipe User non-null) melempar TypeError.
            $actor = User::where('role', UserRole::SUPERVISOR->value)->first()
                ?? User::first();

            $customers = $this->seedCustomers();
            $products = $this->seedProducts($customers);
            $palletTypes = $this->seedPalletTypes();
            $locations = $this->seedLocations();
            $this->seedRateCards($customers);

            $cages = $this->seedCages($customers, $products, $palletTypes, $locations, $actor);
            $this->seedOutboundFlow($customers, $products, $cages, $actor);
            $this->seedInvoices($customers);
        });

        $this->command?->info('Demo data selesai dibuat. Lihat ringkasan skenario di komentar DemoSeeder.php.');
    }

    protected function seedDemoUsers(): void
    {
        // cold@getcore.id (Supervisor) sengaja tidak disentuh di sini.
        User::firstOrCreate(
            ['username' => 'admin'],
            ['name' => 'Rian (Admin)', 'email' => 'admin@demo.local', 'password' => 'demo1234', 'role' => UserRole::ADMIN]
        );

        User::firstOrCreate(
            ['username' => 'forklift'],
            ['name' => 'Dedi (Forklift Driver)', 'email' => 'forklift@demo.local', 'password' => 'demo1234', 'role' => UserRole::FORKLIFT_DRIVER]
        );

        User::firstOrCreate(
            ['username' => 'gate'],
            ['name' => 'Joko (Gate Security)', 'email' => 'gate@demo.local', 'password' => 'demo1234', 'role' => UserRole::GATE_SECURITY]
        );
    }

    /** @return array<string, Customer> */
    protected function seedCustomers(): array
    {
        return [
            'srf' => Customer::firstOrCreate(['kode' => 'SRF'], [
                'nama' => 'PT Sumber Rejeki Frozen', 'alamat' => 'Jl. Industri Raya No. 12, Cikarang',
                'npwp' => '01.234.567.8-901.000', 'pic' => 'Budi Santoso', 'telp' => '021-8901234',
            ]),
            'bns' => Customer::firstOrCreate(['kode' => 'BNS'], [
                'nama' => 'PT Beku Nusantara', 'alamat' => 'Jl. Pelabuhan No. 45, Tanjung Priok',
                'npwp' => '02.345.678.9-012.000', 'pic' => 'Siti Aminah', 'telp' => '021-4567890',
            ]),
            'cgs' => Customer::firstOrCreate(['kode' => 'CGS'], [
                'nama' => 'CV Cahaya Segar', 'alamat' => 'Jl. Peternakan No. 8, Bogor',
                'npwp' => '03.456.789.0-123.000', 'pic' => 'Hendra Wijaya', 'telp' => '0251-7654321',
            ]),
            // Billing C9: customer dengan DUA tipe storage tanpa default -- skenario demo
            // "cage tanpa pricing type" (tidak ditagih + peringatan di Pratinjau Tagihan).
            'dgs' => Customer::firstOrCreate(['kode' => 'DGS'], [
                'nama' => 'PT Dua Tarif Sejahtera', 'alamat' => 'Jl. Gudang Dingin No. 3, Bekasi',
                'npwp' => '04.567.890.1-234.000', 'pic' => 'Rina Kusuma', 'telp' => '021-5556677',
            ]),
        ];
    }

    /** @return array<string, Product> */
    protected function seedProducts(array $c): array
    {
        return [
            'ayam' => Product::firstOrCreate(['customer_id' => $c['srf']->id, 'kode' => 'AYM-01'], [
                'deskripsi' => 'Ayam Fillet Beku', 'brand' => 'Segar Prima', 'tipe' => 'Fillet', 'berat_per_dus' => 10, 'uom' => 'dus', 'pallet_denomination' => 40,
            ]),
            'nugget' => Product::firstOrCreate(['customer_id' => $c['srf']->id, 'kode' => 'NGT-01'], [
                'deskripsi' => 'Nugget Ayam Krispi', 'brand' => 'Segar Prima', 'tipe' => 'Olahan', 'berat_per_dus' => 5, 'uom' => 'dus', 'pallet_denomination' => 60,
            ]),
            'udang' => Product::firstOrCreate(['customer_id' => $c['bns']->id, 'kode' => 'UDG-01'], [
                'deskripsi' => 'Udang Vaname Beku', 'brand' => 'Laut Jaya', 'tipe' => 'Whole', 'berat_per_dus' => 10, 'uom' => 'dus', 'pallet_denomination' => 40,
            ]),
            'cumi' => Product::firstOrCreate(['customer_id' => $c['bns']->id, 'kode' => 'CMI-01'], [
                'deskripsi' => 'Cumi Beku', 'brand' => 'Laut Jaya', 'tipe' => 'Whole', 'berat_per_dus' => 8, 'uom' => 'dus', 'pallet_denomination' => 50,
            ]),
            'sosis' => Product::firstOrCreate(['customer_id' => $c['cgs']->id, 'kode' => 'SSP-01'], [
                'deskripsi' => 'Sosis Sapi Premium', 'brand' => 'Cahaya', 'tipe' => 'Olahan', 'berat_per_dus' => 5, 'uom' => 'dus', 'pallet_denomination' => 60,
            ]),
            'keju' => Product::firstOrCreate(['customer_id' => $c['cgs']->id, 'kode' => 'KJU-01'], [
                'deskripsi' => 'Keju Mozarella Blok', 'brand' => 'Cahaya', 'tipe' => 'Dairy', 'berat_per_dus' => 4, 'uom' => 'dus', 'pallet_denomination' => 80,
            ]),
            'dgs' => Product::firstOrCreate(['customer_id' => $c['dgs']->id, 'kode' => 'DGS-01'], [
                'deskripsi' => 'Bakso Sapi Beku', 'brand' => 'Dua Tarif', 'tipe' => 'Olahan', 'berat_per_dus' => 6, 'uom' => 'dus', 'pallet_denomination' => 50,
            ]),
        ];
    }

    /** @return array<string, PalletType> */
    protected function seedPalletTypes(): array
    {
        // Revisi P0 Item 1 (2026-09-22): letter_prefix wajib diisi sebelum
        // CageAssetIdGenerator bisa generate Cage Asset untuk jenis palet
        // ini -- A/B dipilih sengaja (huruf pertama yang valid, exclude
        // I/O/Q).
        return [
            'kayu' => PalletType::firstOrCreate(['nama' => 'Pallet Kayu Standar'], ['letter_prefix' => 'A', 'tare_kg' => 20]),
            'plastik' => PalletType::firstOrCreate(['nama' => 'Pallet Plastik Food Grade'], ['letter_prefix' => 'B', 'tare_kg' => 15]),
        ];
    }

    /** @return array<string, Location> */
    protected function seedLocations(): array
    {
        $locations = [];

        foreach (['A', 'B'] as $chamber) {
            for ($level = 1; $level <= 5; $level++) {
                $kode = Location::composeKode($chamber, $level);
                $locations[$kode] = Location::firstOrCreate(['kode' => $kode], [
                    'chamber' => $chamber, 'level' => (string) $level,
                    'kapasitas' => 1, 'status' => 'normal',
                ]);
            }
        }

        return $locations;
    }

    protected function seedRateCards(array $c): void
    {
        $perKgHari = PricingType::where('nama', 'Storage - KG Daily')->firstOrFail();
        $perPaletPeriode = PricingType::where('nama', 'Storage - Pallet')->firstOrFail();
        $perKgPeriode = PricingType::where('nama', 'Storage - KG Monthly')->firstOrFail();

        RateCard::firstOrCreate(
            ['customer_id' => $c['srf']->id, 'product_id' => null, 'pricing_type_id' => $perKgHari->id],
            ['tarif' => 150, 'minimum' => 0, 'biaya_handling' => 0]
        );

        RateCard::firstOrCreate(
            ['customer_id' => $c['bns']->id, 'product_id' => null, 'pricing_type_id' => $perPaletPeriode->id],
            ['tarif' => 275000, 'minimum' => 0, 'biaya_handling' => 0]
        );

        RateCard::firstOrCreate(
            ['customer_id' => $c['cgs']->id, 'product_id' => null, 'pricing_type_id' => $perKgPeriode->id],
            ['tarif' => 4500, 'minimum' => 100000, 'biaya_handling' => 0]
        );

        // Billing C6: biaya handling In/Out (dulu rate_cards.biaya_handling) sekarang tarif
        // bertipe Transaction -- Inbound - Pallet & Outbound - Pallet per customer.
        $inbound = PricingType::where('nama', 'Inbound - Pallet')->firstOrFail();
        $outbound = PricingType::where('nama', 'Outbound - Pallet')->firstOrFail();

        foreach ([['srf', 25000], ['bns', 50000], ['cgs', 30000]] as [$kode, $tarif]) {
            foreach ([$inbound, $outbound] as $tipe) {
                RateCard::firstOrCreate(
                    ['customer_id' => $c[$kode]->id, 'product_id' => null, 'pricing_type_id' => $tipe->id],
                    ['tarif' => $tarif, 'minimum' => 0, 'biaya_handling' => 0]
                );
            }
        }

        // Billing C9: Plug In & Overtime per jam (SRF & BNS) + DGS dengan dua tipe storage.
        $plugIn = PricingType::where('nama', 'Plug In - Hour')->firstOrFail();
        $overtime = PricingType::where('nama', 'Overtime - Hour')->firstOrFail();

        foreach (['srf', 'bns'] as $kode) {
            RateCard::firstOrCreate(['customer_id' => $c[$kode]->id, 'product_id' => null, 'pricing_type_id' => $plugIn->id], ['tarif' => 20000, 'minimum' => 0, 'biaya_handling' => 0]);
            RateCard::firstOrCreate(['customer_id' => $c[$kode]->id, 'product_id' => null, 'pricing_type_id' => $overtime->id], ['tarif' => 50000, 'minimum' => 0, 'biaya_handling' => 0]);
        }

        RateCard::firstOrCreate(['customer_id' => $c['dgs']->id, 'product_id' => null, 'pricing_type_id' => $perPaletPeriode->id], ['tarif' => 200000, 'minimum' => 0, 'biaya_handling' => 0]);
        RateCard::firstOrCreate(['customer_id' => $c['dgs']->id, 'product_id' => null, 'pricing_type_id' => $perKgPeriode->id], ['tarif' => 3000, 'minimum' => 0, 'biaya_handling' => 0]);

        // Billing C5 (KB3): pricing type default per customer -- cage yang di-seed
        // sesudahnya mewarisinya (Cage::creating).
        $c['srf']->update(['default_pricing_type_id' => $perKgHari->id]);
        $c['bns']->update(['default_pricing_type_id' => $perPaletPeriode->id]);
        $c['cgs']->update(['default_pricing_type_id' => $perKgPeriode->id]);
    }

    /**
     * @return array<string, Cage> kunci cocok dengan narasi di seedOutboundFlow()
     */
    protected function seedCages(array $c, array $p, array $pt, array $loc, ?User $actor): array
    {
        $cages = [];

        $cages['pending'] = $this->makeCage($c['srf'], $p['ayam'], $pt['kayu'], null, [
            'jumlah_dus_awal' => 25, 'status' => CageStatus::PENDING, 'tgl_masuk' => now(),
        ], $actor);

        $cages['ayam_baru'] = $this->makeCage($c['srf'], $p['ayam'], $pt['kayu'], $loc['A-L1'], [
            'jumlah_dus_awal' => 25, 'status' => CageStatus::STORED, 'tgl_masuk' => now()->subDays(6),
        ], $actor);

        $cages['nugget_hold'] = $this->makeCage($c['srf'], $p['nugget'], $pt['plastik'], $loc['A-L2'], [
            'jumlah_dus_awal' => 20, 'status' => CageStatus::STORED, 'tgl_masuk' => now()->subDays(2), 'stock_status' => 'Hold',
        ], $actor);

        $cages['ayam_lama'] = $this->makeCage($c['srf'], $p['ayam'], $pt['kayu'], $loc['A-L3'], [
            'jumlah_dus_awal' => 18, 'status' => CageStatus::STORED, 'tgl_masuk' => now()->subDays(15),
        ], $actor);

        $cages['udang'] = $this->makeCage($c['bns'], $p['udang'], $pt['kayu'], $loc['B-L1'], [
            'jumlah_dus_awal' => 20, 'status' => CageStatus::STORED, 'tgl_masuk' => now()->subDays(33),
        ], $actor);

        $cages['cumi'] = $this->makeCage($c['bns'], $p['cumi'], $pt['plastik'], $loc['B-L2'], [
            'jumlah_dus_awal' => 30, 'status' => CageStatus::STORED, 'tgl_masuk' => now()->subDays(12),
        ], $actor);

        $cages['sosis'] = $this->makeCage($c['cgs'], $p['sosis'], $pt['plastik'], $loc['B-L3'], [
            'jumlah_dus_awal' => 15, 'status' => CageStatus::STORED, 'tgl_masuk' => now()->subDays(40),
        ], $actor);

        $cages['keju'] = $this->makeCage($c['cgs'], $p['keju'], $pt['plastik'], $loc['B-L4'], [
            'jumlah_dus_awal' => 15, 'status' => CageStatus::STORED, 'tgl_masuk' => now()->subDays(50),
        ], $actor);

        // Billing C9: cage DGS tanpa pricing type (customer punya 2 tipe storage, tanpa default) --
        // tidak ditagih dan memunculkan peringatan di Pratinjau Tagihan.
        $cages['tanpa_tipe'] = $this->makeCage($c['dgs'], $p['dgs'], $pt['kayu'], null, [
            'jumlah_dus_awal' => 12, 'status' => CageStatus::STORED, 'tgl_masuk' => now()->subDays(9),
        ], $actor);

        return $cages;
    }

    protected function makeCage(Customer $customer, Product $product, PalletType $palletType, ?Location $location, array $overrides, ?User $actor = null): Cage
    {
        $tglMasuk = Carbon::parse($overrides['tgl_masuk']);

        // Revisi P0 Item 1 (2026-09-22): tiap cage demo butuh Cage Asset
        // permanen sendiri (bukan lagi cage_id string per-inbound) --
        // digenerate langsung di sini, satu aset baru per cage demo.
        $kode = app(CageAssetIdGenerator::class)->generate($palletType);
        $cageAsset = CageAsset::create(['kode' => $kode, 'barcode' => $kode, 'pallet_type_id' => $palletType->id]);

        $datePart = $tglMasuk->format('ymd');

        // Review #1 D-2 (2026-08-31): No. Container/ASN dulu kosong di sini
        // -- fitur "Laporan Inbound"-nya sendiri sudah benar (kolomnya ada,
        // narik dari sini), cuma data demo yang tidak mengisinya, sampai
        // terlihat seperti kolom yang tidak berfungsi.
        $inbound = InboundOrder::create([
            'customer_id' => $customer->id,
            'supplier' => 'Supplier Utama',
            'tanggal' => $tglMasuk,
            'container_no' => 'CNTR-'.$customer->kode.'-'.$datePart,
            'asn_no' => 'ASN-'.$datePart.'-'.$cageAsset->kode,
            'status' => 'proses',
        ]);

        $dusAwal = $overrides['jumlah_dus_awal'];
        $netKg = round($dusAwal * (float) $product->berat_per_dus, 2);
        $grossKg = round($netKg + (float) $palletType->tare_kg, 2);

        $cage = Cage::create(array_merge([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $inbound->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_sisa' => $dusAwal,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => $grossKg,
            'tare_kg' => $palletType->tare_kg,
            'net_kg' => $netKg,
            'lot_no' => 'LOT-'.$tglMasuk->format('ymd'),
            // Review #1 D-2: Expiry Date dulu kosong di sini juga -- default
            // 12 bulan dari tgl_masuk (asumsi umur simpan beku generik,
            // gampang di-override lewat $overrides per cage kalau perlu
            // skenario "mendekati expiry" spesifik nanti).
            'expiry_date' => $tglMasuk->copy()->addMonths(12),
            'stock_status' => 'Normal',
            'location_id' => $location?->id,
        ], $overrides));

        // Review #1 D-3 (2026-08-31): cage demo dulu dibuat langsung lewat
        // Cage::create(), melompati App\Filament\Pages\Penimbangan yang
        // sesungguhnya (kode produksinya SUDAH BENAR, selalu nulis baris
        // ini -- lihat Penimbangan::create()) -- efeknya Movement Log demo
        // cuma punya 1 baris "Masuk" walau ada 8 cage. Kontrak kolom
        // disamakan persis dengan Penimbangan (AGENTS-developer-A.md §5/§7).
        StockMovement::create([
            'cage_id' => $cage->id,
            'tipe' => 'IN',
            'dus' => $cage->jumlah_dus_sisa,
            'net_kg' => $cage->net_kg,
            'tanggal' => $tglMasuk->toDateString(),
            'ref_type' => InboundOrder::class,
            'ref_id' => $inbound->id,
            'user_id' => $actor?->id,
        ]);

        return $cage;
    }

    protected function seedOutboundFlow(array $c, array $p, array $cages, User $actor): void
    {
        $fifo = app(FifoService::class);
        $partialPick = app(PartialPickService::class);
        $gateOut = app(GateOutService::class);

        // Order 1 -- CGS Ayam Fillet: FIFO ambil cage TERLAMA (ayam_lama,
        // 15 hari) duluan, langsung dipick habis -> status PICKED, TIDAK
        // digate-out (sengaja disisakan buat demo live Scan Gate-Out).
        $order1 = OutboundOrder::create([
            'customer_id' => $c['srf']->id, 'tanggal' => now(), 'plugin_jam' => 2.5, // Billing C9: demo Plug In per jam
            'tujuan' => 'Bandung - Retail Chain Segar', 'no_kendaraan' => 'D 4567 EF', 'status' => 'proses',
        ]);
        $line1 = OutboundLine::create(['outbound_id' => $order1->id, 'product_id' => $p['ayam']->id, 'qty_diminta' => 18, 'uom' => 'dus']);
        $fifo->generatePickList($order1);
        $pick1 = $line1->picks()->first();
        $partialPick->execute($pick1, 18, null, $actor);

        // Order 2 -- SRF Ayam Fillet lagi: FIFO sekarang jatuh ke cage
        // ayam_baru (6 hari). Pick SENGAJA TIDAK dieksekusi -- disisakan
        // buat demo live Scan Pick (barcode cage ayam_baru).
        $order2 = OutboundOrder::create([
            'customer_id' => $c['srf']->id, 'tanggal' => now(),
            'tujuan' => 'Surabaya - Modern Trade', 'no_kendaraan' => 'L 8899 GH', 'status' => 'proses',
        ]);
        $line2 = OutboundLine::create(['outbound_id' => $order2->id, 'product_id' => $p['ayam']->id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $fifo->generatePickList($order2);

        // Order 3 -- BNS Cumi Beku: ambil 18 dari 30 dus -> sisa 12 harus
        // ditimbang ulang -> status PARTIAL (lokasi & tgl_masuk tidak berubah).
        $order3 = OutboundOrder::create([
            'customer_id' => $c['bns']->id, 'tanggal' => now(), 'overtime_jam' => 1.5, // Billing C9: demo Overtime per jam
            'tujuan' => 'Jakarta - Pasar Modern Segar', 'no_kendaraan' => 'B 9012 XYZ', 'status' => 'proses',
        ]);
        $line3 = OutboundLine::create(['outbound_id' => $order3->id, 'product_id' => $p['cumi']->id, 'qty_diminta' => 18, 'uom' => 'dus']);
        $fifo->generatePickList($order3);
        $pick3 = $line3->picks()->first();
        $partialPick->execute($pick3, 18, 116, $actor);

        // Order 4 -- CGS Keju Mozarella: ambil semua 15 dus (habis total) ->
        // PICKED -> langsung digate-out juga -> status akhir OUT. Menunjukkan
        // siklus penuh selesai + riwayat untuk Laporan Outbound.
        $order4 = OutboundOrder::create([
            'customer_id' => $c['cgs']->id, 'tanggal' => now(),
            'tujuan' => 'Semarang - Hotel & Restaurant', 'no_kendaraan' => 'H 2345 IJ', 'status' => 'selesai',
        ]);
        $line4 = OutboundLine::create(['outbound_id' => $order4->id, 'product_id' => $p['keju']->id, 'qty_diminta' => 15, 'uom' => 'dus']);
        $fifo->generatePickList($order4);
        $pick4 = $line4->picks()->first();
        $partialPick->execute($pick4, 15, null, $actor);
        $gateOut->execute($cages['keju']->barcode, $actor);
        $cages['keju']->fresh()->update(['tgl_keluar' => now()]);
    }

    protected function seedInvoices(array $c): void
    {
        // BNS & CGS pakai metode berbasis periode -- generate sekarang biar
        // ada contoh invoice jadi. SRF (per_kg_hari) SENGAJA tidak
        // digenerate di sini -- order1 di atas baru saja membuat satu
        // stock_movement OUT yang belum ditagih, jadi bisa didemo LIVE
        // (klik "Generate Invoice" utk SRF di depan klien).
        $bnsInvoices = app(InvoiceGenerationService::class)->generateForCustomer($c['bns'], now(), strict: false);
        $cgsInvoices = app(InvoiceGenerationService::class)->generateForCustomer($c['cgs'], now(), strict: false);

        // Review 3 P10 (2026-09-08): generateForCustomer() SELALU bikin
        // invoice berstatus 'draft' (memang begitu alurnya -- publish/lunas
        // itu aksi admin manual terpisah, bukan bagian dari generate). Kalau
        // data demo dibiarkan draft semua, Laporan Piutang & panel "Perlu
        // Perhatian" di Home SELALU kosong ("Tidak ada data yang ditemukan")
        // -- reviewer eksternal sempat kira fitur itu rusak total, padahal
        // cuma tidak ada data yang cocok definisinya (piutang = sudah
        // Terbit, bukan Draft). Set eksplisit di sini SUPAYA seed apa pun
        // -- termasuk kalau nanti perlu re-seed ulang setelah insiden
        // seperti kehilangan data production (lihat PROGRESS.md) -- selalu
        // punya contoh invoice Terbit & Lunas, bukan cuma pas dipatch manual
        // sekali di database yang hilang lagi kalau di-reseed.
        $bnsInvoices->first()?->update(['status' => 'terbit']);
        $cgsInvoices->first()?->update(['status' => 'lunas']);
    }
}

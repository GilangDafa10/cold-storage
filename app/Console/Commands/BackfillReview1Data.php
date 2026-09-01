<?php

namespace App\Console\Commands;

use App\Models\Cage;
use App\Models\InboundOrder;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Review #1 follow-up (2026-09-01): D-1/D-2/D-3/D-7 sudah diperbaiki di
 * KODE (tes hijau, PR #29-31 merge ke main), tapi perbaikannya cuma
 * berlaku untuk data yang dibuat SETELAH fix-nya ada (Penimbangan/DemoSeeder
 * baru). Data yang SUDAH ADA di Neon production sebelum fix-fix itu tidak
 * pernah di-backfill, jadi aplikasi live masih menunjukkan gejala persis
 * yang dikeluhkan reviewer walau kodenya sudah benar. Command ini menutup
 * gap itu -- HANYA mengisi kolom yang NULL/kosong, tidak pernah menimpa
 * nilai yang sudah ada, dan idempotent (aman dijalankan berkali-kali).
 *
 * Lihat PROGRESS.md untuk konteks lengkap kenapa gap ini ada.
 */
class BackfillReview1Data extends Command
{
    protected $signature = 'app:backfill-review1-data {--dry-run : Tampilkan apa yang AKAN diubah tanpa benar-benar menyimpan}';

    protected $description = 'Backfill D-1/D-2/D-3/D-7 (Review #1) untuk data yang sudah ada sebelum fix-nya dibuat';

    /**
     * SKU -> pallet_denomination, persis nilai yang dipakai DemoSeeder
     * (database/seeders/DemoSeeder.php) supaya konsisten dengan data yang
     * sudah pernah di-generate lewat sana. Produk di luar daftar ini
     * SENGAJA dilewati -- tidak ada dasar yang aman untuk menebak angkanya.
     */
    private const KNOWN_PALLET_DENOMINATION = [
        'AYM-01' => 40,
        'NGT-01' => 60,
        'UDG-01' => 40,
        'CMI-01' => 50,
        'SSP-01' => 60,
        'KJU-01' => 80,
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $this->info($dryRun ? 'DRY RUN -- tidak ada yang disimpan.' : 'LIVE RUN -- perubahan akan disimpan ke DB.');

        DB::transaction(function () use ($dryRun) {
            $this->backfillPalletDenomination($dryRun);
            $this->backfillInboundContainerAsn($dryRun);
            $this->backfillCageExpiry($dryRun);
            $this->backfillMissingInMovements($dryRun);
            $this->resyncInboundOrderStatus($dryRun);

            if ($dryRun) {
                // Rollback transaksi supaya dry-run benar-benar tidak
                // menyentuh apa pun, walau semua query di atas jalan.
                DB::rollBack();
            }
        });

        $this->info('Selesai.');

        return self::SUCCESS;
    }

    private function backfillPalletDenomination(bool $dryRun): void
    {
        $this->line('--- D-1: pallet_denomination ---');
        $products = Product::whereNull('pallet_denomination')
            ->whereIn('kode', array_keys(self::KNOWN_PALLET_DENOMINATION))
            ->get();

        foreach ($products as $product) {
            $value = self::KNOWN_PALLET_DENOMINATION[$product->kode];
            $this->line("Produk {$product->kode}: pallet_denomination -> {$value}");
            if (! $dryRun) {
                $product->update(['pallet_denomination' => $value]);
            }
        }

        $unknown = Product::whereNull('pallet_denomination')
            ->whereNotIn('kode', array_keys(self::KNOWN_PALLET_DENOMINATION))
            ->pluck('kode');
        if ($unknown->isNotEmpty()) {
            $this->warn('Dilewati (SKU tidak dikenal, perlu diisi manual): '.$unknown->implode(', '));
        }
    }

    private function backfillInboundContainerAsn(bool $dryRun): void
    {
        $this->line('--- D-2 (Inbound Order): container_no / asn_no ---');
        $orders = InboundOrder::where(function ($q) {
            $q->whereNull('container_no')->orWhereNull('asn_no');
        })->with('customer')->get();

        foreach ($orders as $order) {
            // Sequence diambil dari nomor order sendiri (IN-YYMMDD-NNNN)
            // supaya tidak perlu hitung ulang urutan harian secara terpisah.
            $datePart = $order->tanggal->format('ymd');
            $sequence = substr($order->no, -4);

            $containerNo = $order->container_no ?? 'CNTR-'.$order->customer->kode.'-'.$datePart;
            $asnNo = $order->asn_no ?? 'ASN-'.$datePart.'-'.$sequence;

            $this->line("Order {$order->no}: container_no -> {$containerNo}, asn_no -> {$asnNo}");
            if (! $dryRun) {
                $order->update(['container_no' => $containerNo, 'asn_no' => $asnNo]);
            }
        }
    }

    private function backfillCageExpiry(bool $dryRun): void
    {
        $this->line('--- D-2 (Cage): expiry_date ---');
        $cages = Cage::whereNull('expiry_date')->get();

        foreach ($cages as $cage) {
            $expiry = $cage->tgl_masuk->copy()->addMonths(12);
            $this->line("Cage {$cage->cage_id}: expiry_date -> {$expiry->toDateString()}");
            if (! $dryRun) {
                $cage->update(['expiry_date' => $expiry]);
            }
        }
    }

    private function backfillMissingInMovements(bool $dryRun): void
    {
        $this->line('--- D-3: stock_movements IN yang hilang ---');
        $cages = Cage::whereDoesntHave('stockMovements', fn ($q) => $q->where('tipe', 'IN'))->get();

        foreach ($cages as $cage) {
            // net_kg/gross_kg di baris cage adalah nilai SAAT INI (berkurang
            // tiap partial/full pick, lihat PartialPickService) -- bukan
            // nilai awal. Direkonstruksi matematis: awal = sisa sekarang +
            // total yang sudah keluar lewat movement OUT yang memang sudah
            // benar tercatat. jumlah_dus_awal sendiri kolom terpisah yang
            // TIDAK berubah oleh pick, jadi aman dipakai apa adanya.
            $totalOutNetKg = (float) $cage->stockMovements()->where('tipe', 'OUT')->sum('net_kg');
            $originalNetKg = round((float) $cage->net_kg + $totalOutNetKg, 2);

            $this->line("Cage {$cage->cage_id}: tambah movement IN (dus={$cage->jumlah_dus_awal}, net_kg={$originalNetKg}, tanggal={$cage->tgl_masuk->toDateString()})");

            if (! $dryRun) {
                StockMovement::create([
                    'cage_id' => $cage->id,
                    'tipe' => 'IN',
                    'dus' => $cage->jumlah_dus_awal,
                    'net_kg' => $originalNetKg,
                    'tanggal' => $cage->tgl_masuk->toDateString(),
                    'ref_type' => InboundOrder::class,
                    'ref_id' => $cage->inbound_id,
                    'user_id' => null,
                ]);
            }
        }
    }

    private function resyncInboundOrderStatus(bool $dryRun): void
    {
        $this->line('--- D-7: resync status Inbound Order dari status cage ---');
        InboundOrder::with('cages')->get()->each(function (InboundOrder $order) use ($dryRun) {
            if ($order->cages->isEmpty()) {
                return;
            }

            $newStatus = $order->cages->contains(fn ($c) => $c->status === \App\CageStatus::PENDING) ? 'proses' : 'selesai';
            if ($order->status !== $newStatus) {
                $this->line("Order {$order->no}: status {$order->status} -> {$newStatus}");
                if (! $dryRun) {
                    $order->syncStatusFromCages();
                }
            }
        });
    }
}

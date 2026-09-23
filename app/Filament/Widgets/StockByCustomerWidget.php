<?php

namespace App\Filament\Widgets;

use App\CageStatus;
use App\Models\Customer;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Dashboard (screen 2, prd.md §5.5): "total berat per customer" — satu
 * baris per Customer yang punya cage aktif (STORED/PARTIAL/PICKED, definisi
 * sama dengan LaporanStockByLocation::reportQuery()), jumlah cage & total
 * berat bersih (kg).
 *
 * Review 3 S8 (2026-09-08): reviewer eksternal timbang cage baru
 * (PENDING -- sudah ditimbang, fisik sudah di gudang, tapi belum
 * discan-putaway ke rak) dan ketemu widget ini TIDAK ikut menghitungnya
 * -- lapor sebagai "cage Menunggu Putaway tidak dihitung", tapi bertanya
 * eksplisit: "apakah widget ini 'stok di rak' atau 'stok di gudang'?"
 * Definisi STORED/PARTIAL/PICKED (di atas) SENGAJA dipertahankan --
 * SAMA PERSIS dengan LaporanStockByLocation (satu-satunya laporan "stok
 * per lokasi" yang ada di app ini), jadi angka di widget Home dan
 * laporan detailnya tetap KONSISTEN kalau user cross-check keduanya.
 * Mengubah definisi widget ini SENDIRIAN (ikut hitung PENDING) akan
 * bikin dua angka "total stok" yang beda tanpa alasan jelas di dua
 * tempat berbeda. Yang diperbaiki: JUDULNYA saja, supaya scope-nya
 * eksplisit ("di Rak") -- bukan ambigu seolah mencakup SEMUA stok fisik
 * termasuk yang masih menunggu putaway.
 */
class StockByCustomerWidget extends TableWidget
{
    // 2026-09-23: lazy-loading Filament DIMATIKAN untuk widget ini --
    // ditemukan bug nyata di production: begitu user scroll Dashboard,
    // browser kirim panggilan resume (__lazyLoad) yang gagal dengan
    // "Public method [__lazyLoad] not found" (Livewire\Exceptions\
    // MethodNotFoundException), bikin notifikasi error 500. Diverifikasi
    // BUKAN bug di kode widget ini sendiri (diuji terisolasi lewat
    // Livewire::test(), __lazyLoad jalan normal) -- indikasi kuat isu
    // timing/race Livewire 3.8.5 + Filament 3.3.54 saat beberapa widget
    // lazy resume hampir bersamaan di satu halaman. Data widget Dashboard
    // di app ini kecil (skala demo, puluhan baris per query), jadi
    // manfaat lazy-loading (defer render sampai ke-scroll) minim
    // dibanding risiko error yang ditimbulkannya -- dimatikan di semua
    // widget Dashboard, bukan coba tambal race condition di kode vendor.
    protected static bool $isLazy = false;

    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected function activeStatuses(): array
    {
        return [CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED];
    }

    /**
     * N+1 ditemukan (2026-09-08, investigasi laporan "500 muncul kilat lalu
     * Home freeze"): 2 kolom di bawah tadinya pakai `->state(fn (Customer
     * $record) => $record->cages()->...)` -- tiap BARIS customer jalanin 2
     * query terpisah sendiri (count + sum), jadi 1 + 2N query total untuk
     * widget ini saja. Bukan penyebab UTAMA freeze-nya (itu server
     * `php artisan serve` yang cuma proses 1 request sekaligus, di luar
     * kendali kode -- lihat PROGRESS.md), tapi tiap query ekstra yang bisa
     * dihindari MEMPERPANJANG waktu request di server yang sudah jadi
     * bottleneck itu, jadi tetap layak dibenahi. Diganti `withCount()`/
     * `withSum()` di query utama -- SQL subquery sekali jalan, jadi cuma 1
     * query total, berapa pun jumlah customer-nya.
     */
    public function table(Table $table): Table
    {
        return $table
            ->heading('Total Berat di Rak per Pelanggan')
            ->description('Cage yang sudah ditaruh di lokasi rak (Tersimpan/Sebagian Diambil/Sudah Dipick). Cage yang sudah ditimbang tapi masih Menunggu Putaway belum termasuk.')
            ->query(
                Customer::query()
                    ->withCount(['cages as jml_cage' => fn ($query) => $query->whereIn('status', $this->activeStatuses())])
                    ->withSum(['cages as total_berat' => fn ($query) => $query->whereIn('status', $this->activeStatuses())], 'net_kg')
                    ->whereHas('cages', fn ($query) => $query->whereIn('status', $this->activeStatuses()))
            )
            ->columns([
                Tables\Columns\TextColumn::make('nama')->label('Pelanggan'),
                Tables\Columns\TextColumn::make('jml_cage')->label('Jml Cage'),
                Tables\Columns\TextColumn::make('total_berat')
                    ->label('Total Berat Bersih (kg)')
                    ->formatStateUsing(fn (?string $state) => number_format((float) $state, 2)),
            ])
            ->paginated(false);
    }
}

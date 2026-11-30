<?php

namespace App\Filament\Widgets;

use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Insight batch (2026-09-02) — "aktivitas terbaru" di Dashboard, dari
 * tabel `activity_logs` yang sudah ada & sudah terisi sejak Fase 0, tapi
 * sebelum ini cuma bisa dilihat lewat halaman Log Aktivitas terpisah
 * (perlu klik masuk dulu) -- Dashboard sekarang kasih cuplikan 5 baris
 * terbaru langsung.
 *
 * Koreksi (2026-09-02, sweep menyeluruh): docblock sebelumnya di sini
 * bilang cakupan cuma "Inbound & Putaway" (mengikuti catatan lama
 * ActivityLogger/LogAktivitas soal write-path Developer B belum
 * terhubung) -- TERNYATA sudah TIDAK BENAR, dicek langsung
 * (`grep ActivityLogger::record` di seluruh app/), `PartialPickService`
 * ('outbound.pick'), `GateOutService` ('outbound.gate_out'), dan
 * `InvoiceGenerationService` ('invoicing.generate') SEMUANYA sudah
 * memanggil ActivityLogger -- entah kapan ditambahkan setelah catatan
 * lama itu ditulis, tanpa catatannya ikut diperbarui. Heading widget ini
 * (yang tadinya eksplisit bilang "(Inbound & Putaway)") diperbaiki jadi
 * tidak menyebut cakupan yang sudah salah.
 */
class RecentActivityWidget extends TableWidget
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

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Aktivitas Terbaru')
            ->query(ActivityLog::visibleTo(auth()->user())->with('user'))
            ->columns([
                Tables\Columns\TextColumn::make('waktu')
                    ->label('Waktu')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.name')
                    ->label('User')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('aksi')
                    ->label('Aksi')
                    // Review 3 S4 (2026-09-08): lihat ActivityLogger::label().
                    ->formatStateUsing(fn (string $state) => ActivityLogger::label($state))
                    ->badge(),
                Tables\Columns\TextColumn::make('tabel')
                    ->label('Tabel'),
            ])
            ->defaultSort('waktu', 'desc')
            ->paginated([5])
            ->defaultPaginationPageOption(5);
    }
}

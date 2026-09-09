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
            ->query(ActivityLog::query()->with('user'))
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

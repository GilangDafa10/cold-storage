<?php

namespace App\Filament\Widgets;

use App\Models\ActivityLog;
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
 * **Keterbatasan yang SUDAH ada sebelum widget ini** (bukan bug baru):
 * `ActivityLogger` baru terhubung ke write-path Developer A (Penimbangan,
 * Scan Putaway) -- Scan Pick/Gate-Out/Invoicing (Developer B) belum
 * ditulis ke sini (lihat docblock ActivityLogger & LogAktivitas). Jadi
 * cuplikan ini akan HANYA berisi aktivitas inbound/putaway untuk
 * sekarang, bukan bug widget ini -- makanya heading-nya eksplisit bilang
 * cakupannya, bukan diam-diam menyembunyikan gap-nya.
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
            ->heading('Aktivitas Terbaru (Inbound & Putaway)')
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
                    ->badge(),
                Tables\Columns\TextColumn::make('tabel')
                    ->label('Tabel'),
            ])
            ->defaultSort('waktu', 'desc')
            ->paginated([5])
            ->defaultPaginationPageOption(5);
    }
}

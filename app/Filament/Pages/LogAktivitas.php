<?php

namespace App\Filament\Pages;

use App\Models\ActivityLog;
use App\Models\OrderDateCorrection;
use App\Models\User;
use App\Services\ActivityLogger;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Log Aktivitas (Review #1 T-9, 2026-08-31) — layar viewer untuk tabel
 * `activity_logs` (prd.md §2/§3.1/§7: "siapa input/scan apa, kapan").
 * Tabel & hook penulisannya sudah ada sejak Fase 0 (App\Services\ActivityLogger),
 * tapi belum pernah ada layar untuk MELIHATNYA sampai sekarang —
 * /admin/activity-logs 404 sebelum ini.
 *
 * Koreksi (2026-09-02, sweep menyeluruh): catatan lama di sini bilang
 * write-path Developer B belum terhubung -- sudah TIDAK BENAR, dicek
 * langsung (lihat docblock App\Services\ActivityLogger yang sudah
 * diperbaiki) -- kedua sisi (A & B) sudah menulis ke sini.
 */
class LogAktivitas extends Page implements HasTable
{
    use InteractsWithTable;

    /**
     * Sensitivitas setara Pengaturan — log aktivitas termasuk siapa
     * hapus/override apa, bukan info operasional harian biasa.
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Log Aktivitas';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'activity-log';

    protected static ?string $title = 'Log Aktivitas';

    protected static string $view = 'filament.pages.log-aktivitas';

    protected array $extraBodyAttributes = ['class' => 'wms-activity-screen'];

    public function getSubheading(): string
    {
        return 'Telusuri siapa yang melakukan aktivitas, kapan terjadi, dan catatan yang terkait.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Riwayat aktivitas')
            ->description('Gunakan filter Aksi untuk mencari aktivitas berdasarkan nama tindakan. Pencarian juga menerima kode aksi asli.')
            ->emptyStateHeading('Tidak ada aktivitas sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter pengguna, aksi, dan tanggal.')
            ->emptyStateIcon('heroicon-o-clock')
            ->searchPlaceholder('Cari pengguna, kode aksi, atau tabel')
            ->filtersFormWidth('2xl')
            ->filtersFormColumns(['default' => 1, 'sm' => 2])
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            ->query(fn () => ActivityLog::query()->with('user'))
            ->columns([
                Tables\Columns\TextColumn::make('waktu')
                    ->label('Waktu')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.name')
                    ->searchable()
                    ->wrap()
                    ->label('Pengguna')
                    ->placeholder('—')
                    ->sortable(),
                Tables\Columns\TextColumn::make('aksi')
                    ->label('Aksi')
                    // Review 3 S4 (2026-09-08): dulu tampil kode mentah
                    // ("inbound.buat_order") -- lihat ActivityLogger::label()
                    // untuk daftar & alasan lengkap. ->searchable() tetap
                    // cari di kolom `aksi` MENTAH di database (tidak
                    // berubah), cuma yang DITAMPILKAN yang diformat.
                    ->formatStateUsing(fn (string $state) => ActivityLogger::label($state))
                    ->badge()
                    ->searchable(),
                Tables\Columns\TextColumn::make('tabel')
                    ->label('Tabel')
                    ->searchable(),
                Tables\Columns\TextColumn::make('record_id')
                    ->label('ID Catatan')
                    ->fontFamily('mono')
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('user_id')
                    ->searchable()
                    ->label('Pengguna')
                    ->options(fn () => User::pluck('name', 'id')),
                Tables\Filters\SelectFilter::make('aksi')
                    ->searchable()
                    // Review 3 S4: dropdown filter ini juga tampil kode
                    // mentah sebagai LABEL-nya (value tetap kode mentah,
                    // itu yang benar buat query -- cuma teks yang dilihat
                    // user yang diformat).
                    ->options(fn () => ActivityLog::query()->distinct()->orderBy('aksi')->pluck('aksi')
                        ->mapWithKeys(fn (string $aksi) => [$aksi => ActivityLogger::label($aksi)])),
                Tables\Filters\Filter::make('waktu')
                    ->form([
                        DatePicker::make('dari')->label('Dari'),
                        DatePicker::make('sampai')->label('Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['dari'] ?? null, fn (Builder $q, $date) => $q->whereDate('waktu', '>=', $date))
                            ->when($data['sampai'] ?? null, fn (Builder $q, $date) => $q->whereDate('waktu', '<=', $date));
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make('detail')
                    ->label('Detail')
                    ->color('gray')
                    ->modalHeading('Rincian aktivitas')
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->infolist(fn (Infolist $infolist) => $infolist->schema([
                        TextEntry::make('waktu')->label('Waktu')->dateTime('d/m/Y H:i:s'),
                        TextEntry::make('user.name')->label('Pengguna')->placeholder('—'),
                        TextEntry::make('aksi')->label('Aktivitas')->formatStateUsing(fn (string $state) => ActivityLogger::label($state)),
                        TextEntry::make('tabel')->label('Tabel sumber')->fontFamily('mono'),
                        TextEntry::make('record_id')->label('ID Catatan'),
                        TextEntry::make('date_correction_detail')
                            ->label('Koreksi tanggal dan alasan')->columnSpanFull()
                            ->visible(fn (ActivityLog $record): bool => $record->aksi === 'order.date_correction' && $record->tabel === 'order_date_corrections')
                            ->state(function (ActivityLog $record): ?string {
                                $correction = OrderDateCorrection::find($record->record_id);

                                return $correction ? $correction->old_date->format('d/m/Y').' → '.$correction->new_date->format('d/m/Y').' — '.$correction->reason.' ('.$correction->actor_name.')' : null;
                            }),
                        TextEntry::make('kode_aksi')->label('Kode Aksi')->state(fn (ActivityLog $record) => $record->aksi)->fontFamily('mono'),
                    ])->columns(2)),
            ])
            ->defaultSort('waktu', 'desc');
    }
}

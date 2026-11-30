<?php

namespace App\Filament\Pages;

use App\Models\ActivityLog;
use App\Models\OrderDateCorrection;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\ActivityLogDisplay;
use App\UserRole;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;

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

    protected static ?string $navigationGroup = 'Log Aktivitas';

    protected static ?string $navigationLabel = 'Log Aktivitas';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'activity-log';

    protected static ?string $title = 'Log Aktivitas';

    protected static string $view = 'filament.pages.log-aktivitas';

    protected array $extraBodyAttributes = ['class' => 'wms-activity-screen kent-activity-screen'];

    public function getSubheading(): string
    {
        return 'Telusuri siapa yang melakukan aktivitas, kapan terjadi, dan catatan yang terkait.';
    }

    #[Computed]
    public function relatedLabels(): array
    {
        $records = $this->getTableRecords();

        return ActivityLogDisplay::labels($records instanceof Paginator ? $records->getCollection() : collect($records));
    }

    public function resetActivityFilters(): void
    {
        $this->resetTableSearch();
        $this->resetTableFiltersForm();
    }

    public function applyActivityPeriod(string $period, ?string $from = null, ?string $until = null): void
    {
        $today = today();
        $dates = match ($period) {
            '7d' => ['dari' => $today->copy()->subDays(6)->toDateString(), 'sampai' => $today->toDateString()],
            '1m' => ['dari' => $today->copy()->subMonthNoOverflow()->addDay()->toDateString(), 'sampai' => $today->toDateString()],
            '90d' => ['dari' => $today->copy()->subDays(89)->toDateString(), 'sampai' => $today->toDateString()],
            '1y' => ['dari' => $today->copy()->subYearNoOverflow()->addDay()->toDateString(), 'sampai' => $today->toDateString()],
            'custom' => Validator::make(['dari' => $from, 'sampai' => $until], [
                'dari' => ['required', 'date_format:Y-m-d'],
                'sampai' => ['required', 'date_format:Y-m-d', 'after_or_equal:dari'],
            ])->validate(),
            default => abort(422),
        };

        $this->tableFilters['waktu'] = $dates;
        $this->updatedTableFilters();
    }

    private function filterActorRole(Builder $query, string $role): Builder
    {
        $roles = array_column(UserRole::cases(), 'value');

        return $query->where(fn (Builder $q) => $q->where('metadata->actor->role', $role)
            ->orWhere(fn (Builder $legacy) => $legacy->where(fn (Builder $missing) => $missing
                ->whereNull('metadata->actor->role')->orWhereNotIn('metadata->actor->role', $roles))
                ->whereHas('user', fn (Builder $user) => $user->where('role', $role))));
    }

    private function searchActor(Builder $query, string $search): Builder
    {
        $like = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        return $query->where(fn (Builder $q) => $q->where('metadata->actor->name', $like, '%'.$search.'%')
            ->orWhere(fn (Builder $legacy) => $legacy->where(fn (Builder $missing) => $missing
                ->whereNull('metadata->actor->name')->orWhere('metadata->actor->name', ''))
                ->whereHas('user', fn (Builder $user) => $user->where('name', $like, '%'.$search.'%'))));
    }

    public function table(Table $table): Table
    {
        return $table
            ->withoutRecordDrawer()
            ->heading(null)->description(null)
            ->header(fn () => view('filament.tables.activity-filters'))
            ->deferFilters(false)
            ->emptyStateHeading('Tidak ada aktivitas sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter pengguna, aksi, dan tanggal.')
            ->emptyStateIcon('heroicon-o-clock')
            ->searchPlaceholder('Cari pengguna, kode aksi, atau tabel')
            ->filtersFormWidth('2xl')
            ->filtersFormColumns(['default' => 1, 'sm' => 2])
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            ->query(fn () => ActivityLog::visibleTo(auth()->user())->with('user'))
            ->columns([
                Tables\Columns\TextColumn::make('waktu')->label('Waktu')->date('d/m/Y')
                    ->timezone(config('app.timezone'))->width('150px')
                    ->description(fn (ActivityLog $record): string => $record->waktu->copy()->timezone(config('app.timezone'))->format('H:i:s T'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.name')->label('Pelaku')->searchable(query: fn (Builder $query, string $search): Builder => $this->searchActor($query, $search))->wrap()->weight('bold')
                    ->state(fn (ActivityLog $record): string => $record->actorLabel())->width('210px'),
                Tables\Columns\TextColumn::make('user.role')->label('Role')->badge()->placeholder('—')->width('160px')
                    ->state(fn (ActivityLog $record): ?UserRole => $record->actorRole())
                    ->extraCellAttributes(['class' => 'kent-activity-role-cell'])
                    ->formatStateUsing(fn (?UserRole $state): ?string => $state?->label())
                    ->color(fn (?UserRole $state): string => match ($state) {
                        UserRole::SUPERVISOR => 'success', UserRole::ADMIN => 'info',
                        UserRole::FORKLIFT_DRIVER => 'warning', default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('aksi')->label('Keterangan Aktivitas')->wrap()
                    ->formatStateUsing(fn (string $state) => ActivityLogger::label($state))->searchable(['aksi', 'tabel'])
                    ->description(fn (ActivityLog $record): ?string => $record->aksi === 'outbound.override_cage' && isset($record->metadata['reason'])
                        ? ($record->metadata['previous_cage_code'] ?? '—').' → '.($record->metadata['replacement_cage_code'] ?? '—').' · '.$record->metadata['reason'] : null),
                Tables\Columns\TextColumn::make('audit_details')->label('Rincian Perubahan')->wrap()->listWithLineBreaks()->placeholder('—')
                    ->state(fn (ActivityLog $record): array => ActivityLogDisplay::details($record)),
                Tables\Columns\TextColumn::make('related_data')->label('Data Terkait')->wrap()
                    ->state(fn (ActivityLog $record): string => $this->relatedLabels[$record->id] ?? 'Catatan #'.$record->record_id),
                Tables\Columns\TextColumn::make('tabel')->label('Tabel Sumber')->fontFamily('mono'),
                Tables\Columns\TextColumn::make('record_id')->label('ID Catatan'),
                Tables\Columns\TextColumn::make('kode_aksi')->label('Kode Aksi')
                    ->state(fn (ActivityLog $record) => $record->aksi)->fontFamily('mono'),
                Tables\Columns\TextColumn::make('date_correction_detail')->label('Koreksi Tanggal dan Alasan')->wrap()->placeholder('—')
                    ->state(function (ActivityLog $record): ?string {
                        if ($record->aksi !== 'order.date_correction' || $record->tabel !== 'order_date_corrections') {
                            return null;
                        }
                        $correction = OrderDateCorrection::find($record->record_id);

                        return $correction ? $correction->old_date->format('d/m/Y').' → '.$correction->new_date->format('d/m/Y').' — '.$correction->reason.' ('.$correction->actor_name.')' : null;
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('role')->label('Role')
                    ->options(collect(UserRole::cases())->mapWithKeys(fn ($role) => [$role->value => $role->label()]))
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $q, string $role): Builder => $this->filterActorRole($q, $role))),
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
                    ->options(fn () => ActivityLog::visibleTo(auth()->user())->distinct()->orderBy('aksi')->pluck('aksi')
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
            ->defaultSort('waktu', 'desc');
    }
}

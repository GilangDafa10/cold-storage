<?php

namespace App\Filament\Concerns;

use App\CageStatus;
use App\DashboardPeriod;
use App\Filament\Pages\LaporanAgingStock;
use App\Filament\Pages\LaporanInbound;
use App\Filament\Pages\LaporanMovementLog;
use App\Filament\Pages\LaporanOkupansi;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\LaporanPiutang;
use App\Filament\Pages\LaporanStockByLocation;
use App\Filament\Pages\RoomMap;
use App\Models\Cage;
use App\Services\ReportAnalyticsService;
use App\Support\LocationCode;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Livewire\Attributes\Validate;

trait InteractsWithReportLayout
{
    protected bool $resetReportColumnPreferences = false;

    /** Reports expose detail as columns and explicit links, never a row drawer. */
    protected function reportTable(Table $table): Table
    {
        // Reset the previous compact report defaults once, including saved sessions.
        // Later user choices to hide a column continue to persist normally.
        $key = $this->getTableColumnToggleFormStateSessionKey();
        if (session()->get($key.'_schema') !== 'visible-details-v2') {
            session()->forget($key);
            session()->put($key.'_schema', 'visible-details-v2');
            $this->resetReportColumnPreferences = true;
        }

        return $table->withoutRecordDrawer()->withColumnPicker()
            ->actionsColumnLabel('Aksi')
            ->actionsAlignment('center')
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button());
    }

    protected function reportColumns(array $columns): array
    {
        $compactOutbound = $this instanceof LaporanOutbound && static::showsFifoNotes();
        foreach ($columns as $column) {
            $name = $column->getName();
            $hiddenByDefault = $compactOutbound && in_array($name, ['outboundLine.product.deskripsi', 'outboundOrder.tujuan'], true);
            // The quick-outbound comparison columns share one picker checkbox.
            $column->toggleable(! in_array($name, ['fifo_note', 'fifo_arrival', 'fifo_expiry'], true), isToggledHiddenByDefault: $hiddenByDefault);
            $width = $this->reportColumnWidth($name);
            $column->width($width)->extraHeaderAttributes(['style' => 'min-width: '.$width.'px'], merge: true);
            if ($column instanceof TextColumn) {
                if ($column->isDate() || $column->isDateTime()) {
                    $column->date('d M Y');
                }
                if (in_array($name, ['status', 'cage.status'], true) && in_array(static::class, [LaporanStockByLocation::class, LaporanAgingStock::class, LaporanOutbound::class], true)) {
                    $column->color(fn (CageStatus $state) => match ($state) {
                        CageStatus::PENDING => 'gray',
                        CageStatus::STORED => 'success',
                        CageStatus::PARTIAL, CageStatus::PICKED => 'warning',
                        CageStatus::OUT => 'danger',
                    });
                }
                if (in_array($name, ['stock_status', 'cage.stock_status'], true)) {
                    $column->color(fn (?string $state) => match ($state) {
                        'Normal' => 'success', 'Hold' => 'warning', 'Damaged' => 'danger', default => 'gray',
                    });
                }
                if ($name === 'outboundOrder.status' && $this instanceof LaporanOutbound) {
                    $column->color(fn (string $state) => match ($state) {
                        'proses' => 'warning', 'selesai' => 'success', default => 'gray',
                    });
                }
                if ($name === 'status' && $this instanceof LaporanPiutang) {
                    $column->color(fn (string $state) => match ($state) {
                        'terbit' => 'warning', 'lunas' => 'success', default => 'gray',
                    });
                }
                $prose = str_starts_with($name, 'cages.')
                    || str_ends_with($name, '.deskripsi')
                    || str_ends_with($name, '.nama')
                    || str_ends_with($name, '.name')
                    || str_contains($name, 'alasan')
                    || in_array($name, ['supplier', 'gateout_reason', 'outboundOrder.tujuan'], true);
                $column->listWithLineBreaks(false)
                    ->extraAttributes([
                        'class' => 'kent-report-cell'.($prose ? ' kent-report-cell-prose' : ''),
                        'style' => '--kent-report-cell-width: '.$width.'px',
                    ] + ($prose ? ['tabindex' => 0] : []), merge: true);
                if ($prose) {
                    $column->extraAttributes(function (TextColumn $column): array {
                        $state = $column->getState();
                        if ($state instanceof Collection) {
                            $state = $state->all();
                        }
                        if (blank($state)) {
                            return [];
                        }
                        $text = is_array($state) ? implode(', ', $state) : (string) $state;

                        return [
                            'x-data' => '{}',
                            'x-tooltip' => '{ content: '.Js::from($text)->toHtml().', allowHTML: false, theme: $store.theme }',
                        ];
                    }, merge: true);
                } else {
                    $column->extraAttributes(function (TextColumn $column): array {
                        $state = $column->getState();

                        return is_string($state) && filled($state) ? ['title' => e($state)] : [];
                    }, merge: true);
                }
            }
            if ($this->resetReportColumnPreferences) {
                data_set($this->toggledTableColumns, $column->getName(), ! $hiddenByDefault);
            }
        }

        if ($this->resetReportColumnPreferences) {
            session()->put($this->getTableColumnToggleFormStateSessionKey(), $this->toggledTableColumns);
        }

        // Keep each description next to its SKU rather than at the far end.
        $byName = collect($columns)->keyBy(fn ($column) => $column->getName());
        $ordered = [];
        $leading = match (static::class) {
            LaporanStockByLocation::class, LaporanAgingStock::class => ['cage_id', 'customer.nama', 'product.kode', 'product.deskripsi'],
            LaporanOutbound::class => ['outboundOrder.no', 'outboundOrder.customer.nama', 'outboundLine.product.kode', 'outboundLine.product.deskripsi', 'cage.cage_id', 'fifo_note', 'fifo_comparison', 'fifo_arrival', 'fifo_expiry'],
            default => [],
        };
        foreach ($leading as $name) {
            if ($byName->has($name)) {
                $ordered[$name] = $byName[$name];
            }
        }
        foreach ($byName as $name => $column) {
            $ordered[$name] = $column;
            if (str_ends_with($name, '.kode')) {
                $description = substr($name, 0, -4).'deskripsi';
                if ($byName->has($description)) {
                    $ordered[$description] = $byName[$description];
                }
            }
        }

        return array_values($ordered);
    }

    /** Alignment requested for compact identifiers, quantities and dates in reports. */
    public function reportColumnAlignment(Column $column): string
    {
        $name = $column->getName();
        $leaf = last(explode('.', $name));
        if ($this instanceof LaporanOkupansi || $leaf === 'no_kendaraan'
            || ! ($column instanceof TextColumn) || $column->isBadge()) {
            return 'center';
        }
        if ($column->isDate() || $column->isDateTime()
            || in_array($leaf, ['cage_id', 'kode', 'id', 'uom', 'lot_no', 'asn_no', 'stack_position', 'tanggal', 'periode_awal', 'periode_akhir', 'fifo_comparison', 'fifo_arrival', 'fifo_expiry'], true)
            || str_ends_with($name, 'inboundOrder.no')
            || preg_match('/\b(dus|kg)\b/i', (string) $column->getLabel())) {
            return 'center';
        }

        return $column->isNumeric() || $column->isMoney()
            || in_array($name, ['total', 'aging_hari', 'umur_hari', 'okupansi_persen'], true) ? 'end' : 'start';
    }

    /** Widths include cell padding; long text keeps its full value in the tooltip. */
    protected function reportColumnWidth(string $name): int
    {
        return match (true) {
            str_ends_with($name, '.deskripsi') => 240,
            str_contains($name, 'alasan'), $name === 'gateout_reason' => 224,
            str_ends_with($name, '.nama'), str_ends_with($name, '.name'), $name === 'supplier', $name === 'outboundOrder.tujuan' => 184,
            $name === 'periode_awal' => 256,
            str_contains($name, 'status'), $name === 'billing_reference' => 176,
            in_array($name, ['picked_at', 'gateout_time', 'created_at', 'updated_at', 'tgl_masuk', 'tgl_keluar', 'cage.tgl_masuk', 'cage.tgl_keluar'], true) => 152,
            str_contains($name, 'tanggal'), str_contains($name, 'expiry'), $name === 'jatuh_tempo' => 176,
            str_ends_with($name, 'location.kode') => 176,
            $name === 'chamber' => 112,
            in_array($name, ['id', 'cage.id', 'baris', 'kolom'], true) => 80,
            in_array($name, ['total', 'subtotal', 'diskon', 'ppn'], true) => 144,
            preg_match('/dus|kg|jumlah|count|kapasitas|kosong|okupansi|aging|umur|jam|stack_position/', $name) === 1 => 160,
            str_ends_with($name, 'cage_id') => 120,
            default => 144,
        };
    }

    protected function reportAction(string $name, string $label, string $icon): Action
    {
        return Action::make($name)->label($label)->tooltip($label)->icon($icon)
            ->iconButton()->color('primary')
            ->extraAttributes(['class' => 'kent-report-action', 'aria-label' => $label]);
    }

    /** Preserve the scalar cage detail formerly reached through the drawer. */
    protected function reportCageColumns(array $columns, string $relationship = ''): array
    {
        $details = [
            TextColumn::make('id')->label('Siklus Isi')->numeric(),
            TextColumn::make('status')->label('Status Cage')->badge()->formatStateUsing(fn (CageStatus $state) => $state->label()),
            TextColumn::make('stock_status')->label('Kondisi Stok')->badge(),
            TextColumn::make('customer.nama')->label('Pelanggan'),
            TextColumn::make('product.kode')->label('SKU'),
            TextColumn::make('product.deskripsi')->label('Deskripsi')->wrap(),
            TextColumn::make('product.uom')->label('Satuan'),
            TextColumn::make('product.pallet_denomination')->label('Isi Palet (dus)')->numeric(),
            TextColumn::make('lot_no')->label('Nomor Lot'),
            TextColumn::make('nomor_code')->label('Code'),
            TextColumn::make('pricingType.nama')->label('Jenis Tarif'),
            TextColumn::make('jumlah_dus_awal')->label('Dus Masuk')->numeric(),
            TextColumn::make('jumlah_dus_sisa')->label('Dus Sisa')->numeric(),
            TextColumn::make('net_kg')->label('Berat Sisa (kg)')->numeric(2),
            TextColumn::make('gross_kg')->label('Gross (kg)')->numeric(2),
            TextColumn::make('tare_kg')->label('Tare (kg)')->numeric(2),
            TextColumn::make('tare_alasan')->label('Alasan Koreksi Tare')->wrap(),
            TextColumn::make('palletType.nama')->label('Jenis Palet'),
            TextColumn::make('inboundOrder.no')->label('No. Inbound'),
            TextColumn::make('inboundOrder.tanggal')->label('Tanggal Dokumen Inbound')->date('d/m/Y'),
            TextColumn::make('inboundOrder.asn_no')->label('No. ASN'),
            TextColumn::make('location.kode')->label('Lokasi Cage Tercatat / Terakhir')->formatStateUsing(fn (?string $state) => LocationCode::html($state)),
            TextColumn::make('tgl_masuk')->label('Tanggal Masuk')->dateTime('d/m/Y H:i'),
            TextColumn::make('stack_position')->label('Level')->numeric(),
            TextColumn::make('tgl_keluar')->label('Tanggal Keluar')->dateTime('d/m/Y H:i'),
            TextColumn::make('expiry_date')->label('Kedaluwarsa')->date('d/m/Y'),
        ];
        $names = array_map(fn ($column) => $column->getName(), $columns);
        foreach ($details as $column) {
            if ($relationship !== '') {
                $name = $column->getName();
                $equivalent = match ($name) {
                    'customer.nama' => 'outboundOrder.customer.nama',
                    'product.kode' => 'outboundLine.product.kode',
                    'product.deskripsi' => 'outboundLine.product.deskripsi',
                    default => null,
                };
                if ($equivalent && in_array($equivalent, $names, true)) {
                    continue;
                }
                $column->name($relationship.'.'.$name);
                $column->label(match ($name) {
                    'product.kode' => 'SKU Cage',
                    'product.deskripsi' => 'Deskripsi Cage',
                    'product.uom' => 'Satuan Produk',
                    'jumlah_dus_awal' => 'Dus Awal Siklus Cage',
                    'jumlah_dus_sisa' => 'Dus Sisa Cage Saat Ini',
                    'net_kg' => 'Berat Sisa Cage Saat Ini (kg)',
                    'tgl_keluar' => 'Tanggal Keluar Siklus Cage',
                    'stack_position' => 'Level Terakhir Cage',
                    default => $column->getLabel(),
                });
            }
            if (! in_array($column->getName(), $names, true)) {
                $columns[] = $column->placeholder('—')->toggleable(isToggledHiddenByDefault: true);
            }
        }

        return $this->reportColumns($columns);
    }

    protected function reportCageActions(): array
    {
        return [
            $this->reportAction('riwayatCage', 'Riwayat cage', 'heroicon-o-clock')
                ->url(fn (Cage $record) => LaporanMovementLog::getUrl(['cage' => $record->id])),
            $this->reportAction('lihatLokasi', 'Lihat lokasi', 'heroicon-o-map-pin')
                ->disabled(fn (Cage $record) => ! $record->location_id)
                ->url(fn (Cage $record) => $record->location_id
                    ? RoomMap::getUrl(['location' => $record->location_id, 'cage' => $record->id]) : null),
        ];
    }

    #[Validate('required|in:all,week,month,quarter,year')]
    public string $reportPeriod = 'month';

    public function getHeader(): ?View
    {
        return view('filament.partials.report-header');
    }

    public function hasReportPeriod(): bool
    {
        // Occupancy is a current physical snapshot, not a history of location creation.
        return ! $this instanceof LaporanOkupansi;
    }

    public function reportPeriodOptions(): array
    {
        return (match (static::class) {
            LaporanStockByLocation::class, LaporanAgingStock::class => ['all' => 'Semua stok aktif'],
            LaporanPiutang::class => ['all' => 'Semua piutang'],
            LaporanMovementLog::class => ['all' => 'Seluruh riwayat'],
            default => [],
        })
            + ['week' => '7 Hari', 'month' => $this instanceof LaporanOutbound ? '30 Hari' : '1 Bulan', 'quarter' => '90 Hari', 'year' => '1 Tahun'];
    }

    public function updatedReportPeriod(): void
    {
        $this->validateOnly('reportPeriod');
        $this->resetPage($this->getTablePaginationPageName());
    }

    public function reportPeriodQuery(Builder $query): Builder
    {
        if (! $this->hasReportPeriod() || $this->reportPeriod === 'all') {
            return $query;
        }
        $column = match (static::class) {
            LaporanStockByLocation::class, LaporanAgingStock::class => 'tgl_masuk',
            LaporanOutbound::class => 'gateout_at',
            default => 'tanggal',
        };
        $start = $this->reportPeriodStart();

        if ($this instanceof LaporanPiutang) {
            // Legacy invoices have no issue date; the existing report uses creation time.
            return $query->whereRaw('COALESCE(invoices.tanggal, invoices.created_at) >= ?', [$start->toDateString()])
                ->whereRaw('COALESCE(invoices.tanggal, invoices.created_at) < ?', [today()->addDay()->toDateString()]);
        }

        return $query->where($query->qualifyColumn($column), '>=', $start->toDateString())
            ->where($query->qualifyColumn($column), '<', today()->addDay()->toDateString());
    }

    public function reportPeriodStart(): Carbon
    {
        if ($this instanceof LaporanOutbound && $this->reportPeriod !== 'quarter') {
            return match ($this->reportPeriod) {
                'week' => DashboardPeriod::WEEK->start(),
                'year' => DashboardPeriod::YEAR->start(),
                default => DashboardPeriod::MONTH->start(),
            };
        }

        return match ($this->reportPeriod) {
            'week' => today()->subDays(6),
            'quarter' => today()->subDays(89),
            'year' => today()->subYear()->addDay(),
            default => today()->subMonthNoOverflow()->addDay(),
        };
    }

    public function reportPeriodNote(): string
    {
        return match (static::class) {
            LaporanStockByLocation::class, LaporanAgingStock::class => $this->reportPeriod === 'all' ? 'Seluruh stok aktif ditampilkan tanpa batas tanggal masuk; saldo menunjukkan posisi saat ini.' : 'Periode mengikuti tanggal masuk cage; saldo menunjukkan posisi saat ini.',
            LaporanInbound::class => 'Periode mengikuti tanggal dokumen inbound.',
            LaporanOutbound::class => 'Periode mengikuti waktu keluar yang sudah dikonfirmasi; pengambilan yang belum dimuat tidak dihitung keluar.',
            LaporanMovementLog::class => 'Periode mengikuti tanggal pergerakan stok.',
            LaporanPiutang::class => $this->reportPeriod === 'all' ? 'Seluruh invoice terbit yang belum lunas ditampilkan tanpa batas tanggal terbit.' : 'Periode mengikuti tanggal invoice yang sudah terbit dan belum lunas.',
            default => 'Okupansi menunjukkan posisi saat ini, mengikuti pencarian dan filter lokasi. Lokasi diblokir tidak dihitung dalam kapasitas aktif.',
        };
    }

    public function getReportAnalytics(): array
    {
        return app(ReportAnalyticsService::class)->forPage($this);
    }

    /** Totals use the complete filtered query, including aggregate aliases, without pagination. */
    public function getReportSummary(): array
    {
        $columns = match (static::class) {
            LaporanStockByLocation::class => [
                'Total Cage' => 'COUNT(*)',
                'Total Dus' => 'COALESCE(SUM(jumlah_dus_sisa), 0)',
                'Berat Sisa (kg)' => 'COALESCE(SUM(net_kg), 0)',
                'Dus Direservasi' => 'COALESCE(SUM(CASE WHEN allocated_dus > 0 THEN allocated_dus ELSE 0 END), 0)',
                'Dus Bebas Reservasi' => 'COALESCE(SUM(CASE WHEN jumlah_dus_sisa > COALESCE(allocated_dus, 0) THEN jumlah_dus_sisa - COALESCE(allocated_dus, 0) ELSE 0 END), 0)',
            ],
            LaporanInbound::class => ['Total Order' => 'COUNT(*)', 'Total Cage' => 'COALESCE(SUM(cages_count), 0)', 'Dus Masuk' => 'COALESCE(SUM(total_dus), 0)', 'Berat Masuk (kg)' => 'COALESCE(SUM(total_berat), 0)'],
            LaporanOutbound::class => ['Total Pengambilan' => 'COUNT(*)', 'Dus Keluar' => 'COALESCE(SUM(dus_aktual), 0)', 'Berat Keluar (kg)' => 'COALESCE(SUM(net_kg_keluar), 0)'],
            LaporanMovementLog::class => ['Total Pergerakan' => 'COUNT(*)', 'Jumlah Dus' => 'COALESCE(SUM(dus), 0)', 'Berat (kg)' => 'COALESCE(SUM(net_kg), 0)'],
            LaporanPiutang::class => ['Total Invoice' => 'COUNT(*)', 'Total Piutang (Rp)' => 'COALESCE(SUM(total), 0)'],
            LaporanAgingStock::class => ['Total Cage' => 'COUNT(*)', 'Total Dus' => 'COALESCE(SUM(jumlah_dus_sisa), 0)', 'Berat Sisa (kg)' => 'COALESCE(SUM(net_kg), 0)'],
            default => [],
        };
        if (! $columns) {
            $summary = $this->getOccupancySummary();

            return ['Lokasi Aktif' => $summary['total'], 'Kosong' => $summary['kosong'], 'Terisi Sebagian' => $summary['sebagian'], 'Penuh' => $summary['penuh'], 'Okupansi (%)' => $summary['persen']];
        }
        $query = clone $this->getFilteredTableQuery();
        $expressions = [];
        foreach (array_values($columns) as $index => $expression) {
            $expressions[] = $expression.' AS metric_'.$index;
        }
        $totals = DB::query()->fromSub($query->toBase(), 'report_rows')->selectRaw(implode(', ', $expressions))->first();
        $values = [];
        foreach (array_keys($columns) as $index => $label) {
            $values[$label] = (float) $totals->{'metric_'.$index};
        }

        return $values;
    }
}

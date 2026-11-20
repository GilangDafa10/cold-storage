<?php

namespace App\Filament\Support;

use App\CageStatus;
use App\Filament\Pages\OutboundWork;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OperationalDataRow;
use App\Models\OutboundOrder;
use App\Support\LocationCode;
use App\Support\OutboundTaskStatus;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OperationalDataTable
{
    public static function dateRangeFilter(string $kind): Tables\Filters\Filter
    {
        $label = $kind === 'outbound' ? 'outbound' : 'penerimaan';

        return Tables\Filters\Filter::make('date')->form([
            DatePicker::make('from')->label('Tanggal awal '.$label)->hiddenLabel()
                ->native(false)->displayFormat('d/m/y')->placeholder('Dari')
                ->suffixIcon('heroicon-o-calendar-days')->closeOnDateSelection()
                ->extraTriggerAttributes(['aria-label' => 'Tanggal awal '.$label]),
            DatePicker::make('until')->label('Tanggal akhir '.$label)->hiddenLabel()
                ->native(false)->displayFormat('d/m/y')->placeholder('Sampai')
                ->suffixIcon('heroicon-o-calendar-days')->closeOnDateSelection()
                ->extraTriggerAttributes(['aria-label' => 'Tanggal akhir '.$label]),
        ])->query(function (Builder $query, array $data): Builder {
            if (self::dateRangeError($data)) {
                return $query->whereRaw('1 = 0');
            }
            foreach (['from' => '>=', 'until' => '<='] as $key => $operator) {
                if ($date = self::filterDate($data[$key] ?? null)) {
                    $query->whereDate('tanggal', $operator, $date);
                }
            }

            return $query;
        });
    }

    private static function filterDate(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $format = strlen($value) === 19 ? 'Y-m-d H:i:s' : 'Y-m-d';
        $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);

        return $date && $date->format($format) === $value ? $date->format('Y-m-d') : null;
    }

    public static function dateRangeError(array $data): ?string
    {
        foreach (['from' => 'awal', 'until' => 'akhir'] as $key => $label) {
            if (filled($data[$key] ?? null) && ! self::filterDate($data[$key])) {
                return 'Tanggal '.$label.' tidak valid.';
            }
        }
        $from = self::filterDate($data['from'] ?? null);
        $until = self::filterDate($data['until'] ?? null);

        return $from && $until && $from > $until ? 'Tanggal akhir harus sama atau setelah tanggal awal.' : null;
    }

    public static function fields(string $kind): array
    {
        $common = ['order_no' => 'No. Order', 'tanggal' => $kind === 'inbound' ? 'Tanggal Penerimaan' : 'Tanggal', 'customer_name' => 'Pelanggan / PT', 'sku' => 'SKU', 'description' => 'Deskripsi', 'cage_code' => 'Cage', 'cage_id' => 'Siklus Isi', 'lot_no' => 'Lot', 'expiry_date' => 'Expiry', 'stock_status' => 'Kondisi', 'location_code' => $kind === 'stock' ? 'Lokasi Aktual' : ($kind === 'outbound' ? 'Lokasi Saat Diambil' : 'Lokasi Aktual / Terakhir')];

        return match ($kind) {
            'inbound' => $common + ['gross_kg' => 'Gross Masuk (kg)', 'tare_kg' => 'Tare (kg)', 'net_kg' => 'Net Masuk (kg)', 'cartons' => 'Dus Masuk', 'planned_location' => 'Lokasi Tujuan Label', 'cage_status' => 'Status Cage', 'order_status' => 'Status Order', 'operator_name' => 'Petugas Input', 'recorded_at' => 'Waktu Input', 'placed_at' => 'Waktu Peletakan', 'supplier' => 'Supplier', 'container_no' => 'Container', 'asn_no' => 'ASN'],
            'outbound' => $common + ['tujuan' => 'Tujuan Pengiriman', 'no_kendaraan' => 'Kendaraan', 'requested_qty' => 'Permintaan SKU', 'planned_cartons' => 'Alokasi (dus)', 'planned_kg' => 'Alokasi / Estimasi (kg)', 'actual_cartons' => 'Aktual Keluar (dus)', 'actual_kg' => 'Aktual Keluar (kg)', 'remaining_kg' => 'Net Sisa Setelah Ambil (kg)', 'remaining_gross_kg' => 'Gross Sisa Setelah Ambil (kg)', 'task_status' => 'Status Tugas', 'order_status' => 'Status Order', 'picked_at' => 'Waktu Muat / Ambil', 'gateout_at' => 'Waktu Keluar', 'recorded_at' => 'Waktu Diterima Server', 'operator_name' => 'Petugas Keluar'],
            'stock' => $common + ['stack_position' => 'Level Tumpukan', 'net_kg' => 'Saldo Berat (kg)', 'cartons' => 'Saldo Dus', 'reserved_qty' => 'Direservasi', 'free_qty' => 'Bebas Reservasi', 'cage_status' => 'Status Cage'],
        };
    }

    public static function configure(Table $table, string $kind): Table
    {
        $defaults = match ($kind) {
            'inbound' => ['order_no', 'tanggal', 'customer_name', 'sku', 'cage_code', 'cage_id', 'gross_kg', 'tare_kg', 'net_kg', 'cartons', 'planned_location', 'location_code', 'cage_status', 'order_status'],
            'outbound' => ['order_no', 'tanggal', 'customer_name', 'sku', 'cage_code', 'cage_id', 'requested_qty', 'planned_cartons', 'planned_kg', 'actual_cartons', 'actual_kg', 'gateout_at', 'task_status', 'order_status'],
            'stock' => ['cage_code', 'cage_id', 'customer_name', 'sku', 'lot_no', 'location_code', 'stack_position', 'net_kg', 'cartons', 'reserved_qty', 'free_qty', 'stock_status', 'cage_status'],
        };
        $columns = [];
        foreach (self::fields($kind) as $name => $label) {
            $column = Tables\Columns\TextColumn::make($name)->label($label)->placeholder('—')
                ->toggleable(isToggledHiddenByDefault: ! in_array($name, $defaults, true));
            if ($name === 'order_no' && in_array($kind, ['inbound', 'outbound'], true)) {
                $column->width('176px')
                    ->extraHeaderAttributes(['class' => 'wms-data-id-heading'])
                    ->extraCellAttributes(['class' => 'wms-data-id-cell']);
            }
            if (in_array($name, ['order_no', 'customer_name', 'sku', 'description', 'cage_code', 'lot_no', 'location_code', 'tujuan', 'no_kendaraan'], true)) {
                $column->searchable();
            }
            if (str_ends_with($name, '_kg')) {
                $column->numeric(2);
            }
            if (in_array($name, ['cartons', 'planned_cartons', 'actual_cartons'], true)) {
                $column->numeric(0);
            }
            if ($name === 'tanggal' || $name === 'expiry_date') {
                $column->date('d/m/Y');
            } elseif (str_ends_with($name, '_at')) {
                $column->dateTime('d/m/Y H:i:s');
            }
            if (in_array($name, ['cage_status', 'order_status', 'stock_status', 'task_status'], true)) {
                $column->badge()->formatStateUsing(fn (?string $state) => CageStatus::tryFrom($state ?? '')?->label() ?? ucfirst($state ?? ''))
                    ->color(fn ($state) => match ($state) {
                        'STORED', 'selesai', 'Sudah keluar', 'Normal' => 'success',
                        'Damaged', 'Kendala' => 'danger',
                        'PENDING', 'PARTIAL', 'PICKED', 'proses', 'Hold', 'Menunggu rekonsiliasi', 'Perlu rekonsiliasi Admin', 'Menunggu Forklift Kamar', 'Menunggu timbang Admin', 'Sudah ditimbang · menunggu muat', 'Siap dimuat di Dock', 'Siap dimuat', 'Disiapkan di PDA' => 'warning',
                        default => 'gray',
                    });
            }
            if (in_array($name, ['location_code', 'planned_location'], true)) {
                $column->formatStateUsing(fn (?string $state) => LocationCode::html($state));
            }
            if ($name === 'cage_id') {
                $column->formatStateUsing(fn ($state) => '#'.$state);
            }
            if ($name === 'requested_qty') {
                $column->formatStateUsing(fn ($state, OperationalDataRow $record) => self::quantity($state, $record->requested_unit));
            }
            if ($kind === 'outbound' && $name === 'no_kendaraan') {
                $column->placeholder('Belum diisi')
                    ->state(fn (OperationalDataRow $record): string => filled($record->no_kendaraan) ? $record->no_kendaraan : 'Belum diisi')
                    ->description(fn (OperationalDataRow $record): ?string => blank($record->no_kendaraan) ? 'Lengkapi sebelum pemuatan.' : null);
            }
            if (in_array($name, ['reserved_qty', 'free_qty'], true)) {
                $column->formatStateUsing(fn ($state, OperationalDataRow $record) => self::quantity($state, $record->quantity_unit));
            }
            if (in_array($name, ['cage_code', 'order_no'], true)) {
                $column->weight('bold')->fontFamily('mono');
            }
            $columns[] = $column;
        }
        $columns[] = Tables\Columns\ViewColumn::make('documents')->label($kind !== 'stock' ? 'Aksi' : 'Dokumen / Lanjut')
            ->width($kind !== 'stock' ? '336px' : null)
            ->disabledClick($kind !== 'stock')
            ->view('filament.tables.operational-data-links', ['kind' => $kind]);
        $filters = [
            Tables\Filters\SelectFilter::make('customer_id')->label('Pelanggan')->options(fn () => Customer::orderBy('nama')->pluck('nama', 'id'))->searchable(),
            Tables\Filters\SelectFilter::make('order_id')->label($kind === 'stock' ? 'Inbound Order' : 'Order')->searchable()
                ->options(fn () => ($kind === 'outbound' ? OutboundOrder::query() : InboundOrder::query())->latest('id')->limit(300)->pluck('no', 'id')),
            Tables\Filters\Filter::make('cage')->form([TextInput::make('value')->label('ID Siklus Isi')->numeric()->minValue(1)])
                ->query(fn (Builder $query, array $data) => ctype_digit((string) ($data['value'] ?? '')) ? $query->where('cage_id', (int) $data['value']) : $query),
            Tables\Filters\Filter::make('period')->form([DatePicker::make('from')->label('Tanggal Dari')->native(), DatePicker::make('until')->label('Tanggal Sampai')->native()])
                ->query(function (Builder $query, array $data) {
                    foreach (['from' => '>=', 'until' => '<='] as $key => $operator) {
                        $value = $data[$key] ?? null;
                        $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
                        if ($date && $date->format('Y-m-d') === $value) {
                            $query->whereDate('tanggal', $operator, $value);
                        }
                    }

                    return $query;
                }),
            Tables\Filters\SelectFilter::make('sort')->label('Urutan')->options(['latest' => 'Terbaru', 'oldest' => 'Terlama', 'cage' => 'Kode Cage', 'sku' => 'SKU'])
                ->query(fn (Builder $query) => $query),
        ];
        if ($kind !== 'stock') {
            $filters[] = Tables\Filters\SelectFilter::make('order_status')->label('Status Order')->options(['draft' => 'Draft', 'proses' => 'Proses', 'selesai' => 'Selesai']);
        }
        if ($kind !== 'outbound') {
            $filters[] = Tables\Filters\SelectFilter::make('cage_status')->label('Status Cage')->options(collect(CageStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()])->all());
        } else {
            $filters[] = Tables\Filters\SelectFilter::make('task_status')->label('Status Tugas')->options(collect(OutboundTaskStatus::labels())->mapWithKeys(fn ($value) => [$value => $value])->all());
        }
        if ($kind === 'stock') {
            $filters[] = Tables\Filters\SelectFilter::make('location_id')->label('Lokasi')->searchable()->options(fn () => Location::naturalOrder()->pluck('kode', 'id'));
            $filters[] = Tables\Filters\SelectFilter::make('room')->label('Kamar')->options(fn () => Location::distinct()->orderBy('chamber')->pluck('chamber', 'chamber'));
            $filters[] = Tables\Filters\SelectFilter::make('attention')->label('Perlu Perhatian')->options(['expired' => 'Expired', 'hold' => 'Hold / Damaged', 'near' => 'Mendekati Expiry'])
                ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                    'expired' => $query->whereDate('expiry_date', '<', today()),
                    'near' => $query->whereBetween('expiry_date', [today()->toDateString(), today()->addDays(7)->toDateString()]),
                    'hold' => $query->whereIn('stock_status', ['Hold', 'Damaged']),
                    default => $query,
                });
        }

        return $table->columns($columns)->filters($filters)->deferFilters(false)->withColumnPicker()
            ->groups($kind === 'stock' ? [] : [Tables\Grouping\Group::make('order_no')->label('Order')->collapsible()])
            ->groupsInDropdownOnDesktop()
            ->searchPlaceholder('Cari order, pelanggan, SKU, cage, atau lot…')
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            ->headerActions([Tables\Actions\Action::make('exportCsv')->label('Ekspor CSV')->icon('heroicon-o-arrow-down-tray')->action(fn ($livewire) => $livewire->exportCsv())])
            ->emptyStateHeading('Tidak ada data sesuai pilihan')->emptyStateDescription('Ubah pencarian atau filter untuk melihat catatan lainnya.')
            ->recordOnlyActions([Tables\Actions\Action::make('details')->action(function (OperationalDataRow $record, $livewire) use ($kind) {
                if ($record->cage_id) {
                    $livewire->dispatch('open-record-drawer', kind: 'cage', id: (int) $record->cage_id);
                } elseif ($kind === 'inbound') {
                    $livewire->dispatch('open-record-drawer', kind: 'inbound', id: (int) $record->order_id);
                } else {
                    $livewire->redirect(OutboundWork::getUrl(['order' => $record->order_id]), navigate: true);
                }
            })])->recordAction('details')->recordUrl(null)
            ->defaultSort(fn (Builder $query, $livewire) => match ($livewire->tableFilters['sort']['value'] ?? 'latest') {
                'oldest' => $query->orderBy('tanggal')->orderBy('order_id')->orderBy('id'),
                'cage' => $query->orderBy('cage_code')->orderBy('id'),
                'sku' => $query->orderBy('sku')->orderBy('id'),
                default => $query->orderByDesc('tanggal')->orderByDesc('order_id')->orderByDesc('id'),
            })
            ->paginationPageOptions([10, 25, 50, 100]);
    }

    public static function quantity($value, ?string $unit): string
    {
        return $value === null ? '—' : number_format((float) $value, $unit === 'dus' ? 0 : 2, '.', ',').' '.$unit;
    }
}

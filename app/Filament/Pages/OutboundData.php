<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasOperationalDataTable;
use App\Models\OutboundOrder;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;

class OutboundData extends Page implements HasTable
{
    use HasOperationalDataTable, InteractsWithTable {
        HasOperationalDataTable::table insteadof InteractsWithTable;
        HasOperationalDataTable::table as protected operationalDataTable;
        InteractsWithTable::getTableColumnToggleFormStateSessionKey as protected baseColumnToggleSessionKey;
    }

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $title = 'Data Outbound';

    protected static string $dataKind = 'outbound';

    protected static string $view = 'filament.pages.outbound-data';

    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen wms-operational-data'];

    protected function getDefaultTableColumnToggleState(): array
    {
        return collect($this->getTable()->getColumns())
            ->filter(fn ($column) => $column->isToggleable())
            ->mapWithKeys(fn ($column) => [$column->getName() => true])->all();
    }

    public function getTableColumnToggleFormStateSessionKey(): string
    {
        // Start with all columns once; keep later user choices in this version.
        return $this->baseColumnToggleSessionKey().'_all_v1';
    }

    #[Computed]
    public function orderStatusCounts(): array
    {
        $counts = OutboundOrder::query()->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')->pluck('aggregate', 'status');

        return ['all' => (int) $counts->sum(), 'draft' => (int) ($counts['draft'] ?? 0),
            'proses' => (int) ($counts['proses'] ?? 0), 'selesai' => (int) ($counts['selesai'] ?? 0)];
    }

    public function selectOrderStatus(string $status): void
    {
        abort_unless(in_array($status, ['all', 'draft', 'proses', 'selesai'], true), 422);

        $this->tableFilters['order_status'] = ['value' => $status === 'all' ? null : $status];
        $this->updatedTableFilters();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label('Ekspor CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => $this->exportCsv()),
        ];
    }

    public function table(Table $table): Table
    {
        $table = $this->operationalDataTable($table);
        $filters = $table->getFilters();
        unset($filters['period']);
        $filters[] = Filter::make('date')
            ->form([
                DatePicker::make('value')->label('Tanggal outbound')->hiddenLabel()
                    ->native(false)->displayFormat('d/m/y')->placeholder('dd/mm/yy')
                    ->suffixIcon('heroicon-o-calendar-days')->closeOnDateSelection()
                    ->extraTriggerAttributes(['aria-label' => 'Tanggal outbound']),
            ])
            ->query(function (Builder $query, array $data): Builder {
                $value = $data['value'] ?? null;
                $format = is_string($value) && strlen($value) === 19 ? 'Y-m-d H:i:s' : 'Y-m-d';
                $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!'.$format, $value) : false;

                return $date && $date->format($format) === $value
                    ? $query->whereDate('tanggal', $date->format('Y-m-d'))
                    : $query;
            });

        return $table->filters($filters)
            ->headerActions([])
            ->inlineFilters()
            ->withColumnPicker(false)
            ->groupingSettingsHidden()
            ->header(fn () => view('filament.tables.inbound-data-filters', ['kind' => 'outbound']));
    }
}

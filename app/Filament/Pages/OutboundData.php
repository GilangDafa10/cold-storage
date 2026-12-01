<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasOperationalDataTable;
use App\Filament\Concerns\InteractsWithOutboundTasks;
use App\Filament\Resources\OutboundOrderResource;
use App\Filament\Support\DrawerEdit;
use App\Filament\Support\OperationalDataTable;
use App\Models\OutboundOrder;
use App\Services\OperationalDataQuery;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\StaticAction;
use Filament\Forms\Components\Group;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class OutboundData extends Page implements HasTable
{
    use HasOperationalDataTable, InteractsWithTable {
        HasOperationalDataTable::table insteadof InteractsWithTable;
        HasOperationalDataTable::table as protected operationalDataTable;
        InteractsWithTable::getTableColumnToggleFormStateSessionKey as protected baseColumnToggleSessionKey;
    }
    use InteractsWithOutboundTasks;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $title = 'Data Outbound';

    protected ?string $subheading = 'Telusuri order pengeluaran dan status pengambilan cage.';

    protected static string $dataKind = 'outbound';

    protected static string $view = 'filament.pages.outbound-data';

    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen wms-operational-data'];

    #[Locked]
    public ?int $orderId = null;

    #[Locked]
    public bool $showOrderTasks = false;

    #[Locked]
    public ?array $lastLabel = null;

    public function editDataOrderAction(): EditAction
    {
        // Filament resolves the action record repeatedly while rendering one
        // request. Keep this lookup local to the action; the next request reloads it.
        $records = [];

        return DrawerEdit::configure(EditAction::make('editDataOrder')
            ->record(function (array $arguments) use (&$records): OutboundOrder {
                $rowId = (string) ($arguments['row'] ?? '');
                if (! isset($records[$rowId])) {
                    $row = OperationalDataQuery::outbound()->where('id', $rowId)->firstOrFail();
                    $records[$rowId] = OutboundOrder::findOrFail($row->order_id);
                }

                return $records[$rowId];
            }), OutboundOrderResource::class)
            ->mutateRecordDataUsing(function (array $data, OutboundOrder $record): array {
                // Reset the order on every open, even when the previous drawer hid its edit form.
                $this->orderId = $record->id;
                $this->showOrderTasks = false;
                $this->lastLabel = null;
                unset($this->currentOrder);

                return $data;
            })
            ->form(function (Form $form): Form {
                $form = OutboundOrderResource::form($form, drawer: true);

                return $form->schema([
                    Group::make($form->getComponents(withHidden: true))
                        ->columnSpanFull()
                        ->visible(fn (): bool => ! $this->showOrderTasks),
                ]);
            })
            ->modalHeading(fn (): string => $this->showOrderTasks ? 'Proses outbound' : 'Ubah outbound order')
            ->modalDescription(fn (OutboundOrder $record): string => $record->no)
            ->modalContent(fn () => $this->showOrderTasks ? view('filament.outbound.order-process', [
                'orderId' => $this->orderId, 'lastLabel' => $this->lastLabel,
            ]) : null)
            ->modalSubmitAction(fn (StaticAction $action) => $this->showOrderTasks ? false : $action
                ->extraAttributes(['wire:key' => 'outbound-edit-submit']))
            ->before(fn () => abort_if($this->showOrderTasks, 403))
            ->registerModalActions([
                $this->handleIssueAction(), $this->weighPartialAction(),
                $this->loadWeighedAction(), $this->confirmLoadingAction(), $this->releasePdaAction(),
            ])
            ->extraModalFooterActions([
                StaticAction::make('processOrder')->button()
                    ->extraAttributes(['wire:key' => 'outbound-edit-process-toggle'])
                    ->label(fn (): string => $this->showOrderTasks ? 'Edit order' : 'Proses tugas')
                    ->icon(fn (): string => $this->showOrderTasks ? 'heroicon-o-pencil-square' : 'heroicon-o-arrow-right')
                    ->action('toggleOutboundTasks'),
            ])
            ->after(fn () => $this->flushCachedTableRecords());
    }

    public function toggleOutboundTasks(): void
    {
        $action = $this->getMountedAction();
        abort_unless($action?->getName() === 'editDataOrder', 404);
        Gate::authorize('update', $action->getRecord());
        $this->showOrderTasks = ! $this->showOrderTasks;
        unset($this->currentOrder);
    }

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
        $filters[] = OperationalDataTable::dateRangeFilter('outbound');

        return $table->filters($filters)
            ->headerActions([])
            ->inlineFilters()
            ->withColumnPicker(false)
            ->groupingSettingsHidden()
            ->header(fn () => view('filament.tables.inbound-data-filters', ['kind' => 'outbound']));
    }
}

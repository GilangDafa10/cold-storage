<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasOperationalDataTable;
use App\Filament\Resources\CageResource;
use App\Filament\Support\OperationalDataTable;
use App\Models\Cage;
use App\Models\InboundOrder;
use App\Models\OperationalDataRow;
use Filament\Actions\Action;
use Filament\Actions\StaticAction;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Attributes\Computed;

class InboundData extends Page implements HasTable
{
    use HasOperationalDataTable, InteractsWithTable {
        HasOperationalDataTable::table insteadof InteractsWithTable;
        HasOperationalDataTable::table as protected operationalDataTable;
        InteractsWithTable::getTableColumnToggleFormStateSessionKey as protected baseColumnToggleSessionKey;
    }

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $title = 'Data Inbound';

    protected ?string $subheading = 'Telusuri penerimaan barang dan status setiap order.';

    protected static string $dataKind = 'inbound';

    protected static string $view = 'filament.pages.inbound-data';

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
        $counts = InboundOrder::query()->selectRaw('status, COUNT(*) AS aggregate')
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

    public function previewLabelAction(): Action
    {
        return Action::make('previewLabel')
            ->record(fn (array $arguments) => Cage::with('cageAsset')->findOrFail($arguments['cage'] ?? 0))
            ->authorize(fn (Cage $record): bool => $record->cage_asset_id !== null && CageResource::canView($record))
            ->modalHeading('Preview label')->modalDescription(fn (Cage $record): string => $record->cage_id)
            ->slideOver()->modalWidth('3xl')->stickyModalHeader()->stickyModalFooter()
            ->extraModalWindowAttributes(fn (Cage $record): array => [
                'class' => 'wms-cage-label-drawer',
                'style' => '--wms-label-paper-width: '.($record->intake_token ? config('print.inbound_label.width_mm') : config('print.label.width_mm')).'mm',
            ])
            ->modalSubmitAction(false)->modalCancelAction(false)
            ->modalContent(fn (Cage $record) => view('filament.inbound.document-preview', [
                'documentSrc' => $this->labelUrl($record, ['preview' => 1]),
                'documentUrl' => $this->labelUrl($record, ['download' => 1]),
                'documentTitle' => 'Label '.$record->cage_id,
                'footerControls' => true,
                'fitToWidth' => true,
            ]))
            ->modalFooterActions(fn (Cage $record): array => [
                StaticAction::make('downloadLabel')->label('Download')->button()->color('warning')
                    ->icon('heroicon-o-arrow-down-tray')->url($this->labelUrl($record, ['download' => 1]))
                    ->extraAttributes(['download' => '', 'spa-mode' => false, 'class' => 'wms-label-download'])
                    ->alpineClickHandler('$event.preventDefault(); Alpine.$data($el.closest(".fi-modal-window").querySelector(".wms-inbound-document-preview")).downloadLabel($el)'),
                StaticAction::make('printLabel')->label('Print')->button()->icon('heroicon-o-printer')
                    ->alpineClickHandler('(() => { const frame = $el.closest(".fi-modal-window").querySelector(".wms-inbound-document-frame"); if (frame) { frame.contentWindow.focus(); frame.contentWindow.print(); } })()'),
            ]);
    }

    private function labelUrl(Cage $cage, array $parameters): string
    {
        return $cage->intake_token
            ? route('inbound-cages.label', ['cage' => $cage->id, ...$parameters])
            : route('cage-assets.label', ['cageAsset' => $cage->cage_asset_id, ...$parameters]);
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
        // Dispatch directly from the cell: avoid a table request and full table
        // re-render just to forward the event to the authorized drawer component.
        foreach ($table->getColumns() as $column) {
            if ($column->getName() === 'documents') {
                continue;
            }
            // These are scalar cells: skip TextColumn's list/copy/icon renderer,
            // while retaining its formatting and the native status badges.
            if ($column instanceof TextColumn && ! $column->isBadge()) {
                $column->view('filament.tables.inbound-scalar-column');
            }
            $column->extraCellAttributes(fn (OperationalDataRow $record): array => [
                'x-on:click.capture.stop.prevent' => "\$dispatch('open-record-drawer', { kind: '".($record->cage_id ? 'cage' : 'inbound')."', id: ".(int) ($record->cage_id ?: $record->order_id).' })',
            ], merge: true);
        }
        $filters = $table->getFilters();
        unset($filters['period']);
        $filters[] = OperationalDataTable::dateRangeFilter('inbound');

        return $table->filters($filters)
            ->headerActions([])
            ->inlineFilters()
            ->withColumnPicker(false)
            ->groupingSettingsHidden()
            ->header(fn () => view('filament.tables.inbound-data-filters'));
    }
}

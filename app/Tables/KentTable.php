<?php

namespace App\Tables;

use App\Filament\Concerns\InteractsWithInvoicingTable;
use App\Filament\Concerns\InteractsWithReportLayout;
use App\Filament\Pages\RincianTagihan;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\Pages\MasterDataListRecords;
use App\Filament\Support\DrawerEdit;
use App\Filament\Support\GuardedDelete;
use App\Filament\Support\RecordDrawerContent;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\PricingType;
use App\Models\Product;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\IconPosition;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

class KentTable extends Table
{
    private bool $drawerConfigured = false;

    private bool $hasCustomRecordActions = false;

    private bool $usesRecordDrawer = true;

    private bool $hasInlineFilters = false;

    private bool $columnPickerEnabled = false;

    private array $styledRowActions = [];

    public function withColumnPicker(bool $enabled = true): static
    {
        $this->columnPickerEnabled = $enabled;

        return $this;
    }

    /** Reuse the filter schema in a single toolbar, without a second hidden form. */
    public function inlineFilters(): static
    {
        $this->hasInlineFilters = true;

        return $this->header(fn () => view('filament.tables.inline-filters'))
            ->searchable(false)
            ->deferFilters(false)
            ->hiddenFilterIndicators();
    }

    public function isFilterable(): bool
    {
        return ! $this->hasInlineFilters && parent::isFilterable();
    }

    public function withoutRecordDrawer(): static
    {
        $this->usesRecordDrawer = false;

        return $this;
    }

    /** Register row-click actions without rendering a separate action column. */
    public function recordOnlyActions(array $actions): static
    {
        $this->hasCustomRecordActions = true;
        foreach ($actions as $action) {
            $action->table($this);
            $this->cacheAction($action);
        }

        return $this;
    }

    private function configureRecordDrawer(): void
    {
        if (! $this->usesRecordDrawer || $this->drawerConfigured || $this->hasCustomRecordActions) {
            return;
        }

        $this->drawerConfigured = true;
        $originalActions = [];
        foreach (parent::getActions() as $action) {
            if ($action instanceof ActionGroup) {
                $originalActions = [...$originalActions, ...$action->getFlatActions()];
            } else {
                $originalActions[$action->getName()] = $action;
            }
        }
        $isMasterDataDrawer = $this->getLivewire() instanceof MasterDataListRecords;
        $isCompactDetailDrawer = $isMasterDataDrawer
            || in_array(InteractsWithReportLayout::class, class_uses_recursive($this->getLivewire()), true);
        $view = collect($originalActions)->first(fn (Action $action) => $action instanceof ViewAction);
        $resource = $this->getLivewire() instanceof ListRecords ? $this->getLivewire()::getResource() : null;

        if ($resource) {
            foreach ($originalActions as $action) {
                if ($action instanceof EditAction) {
                    DrawerEdit::configure($action, $resource);
                }
            }
        }

        if ($view) {
            // Keep existing rich infolists, including Cage and audit details.
            // Reuse the action: its native mount callbacks are bound to this instance.
            $originalActions[$view->getName()] = clone $view;
            $drawer = $view->group(null)->url(null);
        } else {
            $entries = [];
            foreach (parent::getColumns() as $column) {
                if (! $column->isVisible()) {
                    continue;
                }

                $entry = TextEntry::make('detail_'.count($entries))
                    ->label(match ($column->getName()) {
                        'created_at' => 'Dibuat', 'updated_at' => 'Diperbarui', default => $column->getLabel()
                    })
                    ->placeholder(fn (Model $record) => (clone $column)->record($record)->getPlaceholder() ?? '-')
                    ->state(function (Model $record) use ($column) {
                        $column = (clone $column)->record($record);
                        $state = $column->getState();

                        if (blank($state)) {
                            return null;
                        }

                        if ($column instanceof TextColumn) {
                            return $column->limit(null)->words(null)->formatState($state);
                        }

                        return is_bool($state) ? ($state ? 'Ya' : 'Tidak') : $state;
                    });

                if ($column instanceof TextColumn) {
                    $entry->html($column->isHtml());
                    if ($column->isBadge()) {
                        $entry->badge()->color(function (Model $record) use ($column) {
                            $column = (clone $column)->record($record);

                            return $column->getColor($column->getState()) ?? 'gray';
                        });
                    }
                }

                if ($isCompactDetailDrawer && $column->getName() === 'nama') {
                    $entry->columnSpanFull();
                }
                $entries[] = $entry;
            }

            $extras = match ($resource ? $resource::getModel() : null) {
                Customer::class => ['alamat' => 'Alamat'],
                OutboundOrder::class => ['plugin_jam' => 'Plug In (jam)', 'overtime_jam' => 'Overtime (jam)'],
                Invoice::class => ['subtotal' => 'Subtotal', 'diskon' => 'Diskon', 'ppn' => 'PPN'],
                default => [],
            };
            foreach ($extras as $name => $label) {
                if (array_key_exists($name, parent::getColumns())) {
                    continue;
                }
                $entry = TextEntry::make($name)->label($label)->placeholder('—');
                if ($name === 'alamat') {
                    $entry->columnSpanFull();
                }
                if (in_array($name, ['subtotal', 'diskon', 'ppn'])) {
                    $entry->formatStateUsing(fn ($state): string => 'Rp '.number_format((float) $state, 0, ',', '.'));
                }
                $entries[] = $entry;
            }

            $drawer = Action::make('recordDetails')
                ->label('Detail')
                ->authorize(fn (Model $record): bool => $resource ? $resource::canView($record) : true)
                ->modalHeading(fn (Model $record): string => (string) (
                    $record->no ?? $record->cage_id ?? $record->kode ?? $record->nama ?? 'Detail data'
                ))
                ->infolist(fn (Infolist $infolist) => $infolist->columns($isCompactDetailDrawer ? 2 : 1)->schema($entries))
                ->action(fn () => null);
        }

        if ($this->getModel() === Invoice::class) {
            $drawer->infolist(fn (Infolist $infolist, Invoice $record) => RecordDrawerContent::infolist($infolist, $record));
        }

        $drawer
            ->slideOver()
            ->modalWidth('2xl')
            ->stickyModalHeader()
            ->stickyModalFooter()
            ->extraModalWindowAttributes(['class' => 'wms-record-detail-drawer'.($isCompactDetailDrawer ? ' kent-master-detail-drawer' : '').($this->getModel() === Invoice::class ? ' kent-invoice-detail-drawer' : '')], merge: true)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->modalCancelAction(false)
            ->extraModalFooterActions(function (?Model $record) use ($originalActions, $resource): array {
                if (! $record) {
                    return [];
                }

                $footer = [];
                foreach ($originalActions as $original) {
                    $original->record($record);
                    $original->getRootGroup()?->record($record);

                    if (! $original->isVisible() || $original instanceof ViewAction) {
                        continue;
                    }

                    // Native action callbacks are bound to their original instance.
                    $action = $original->group(null)->button();
                    if ($action instanceof EditAction) {
                        if ($resource) {
                            DrawerEdit::configure($action, $resource);
                        } else {
                            $action->url(null)->label('Ubah')->slideOver()->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter();
                        }
                    }
                    if ($action instanceof DeleteAction) {
                        $action->cancelParentActions();
                    }
                    if ($record instanceof Invoice) {
                        $action->color($action instanceof EditAction ? 'primary' : 'warning');
                    }
                    $footer[] = $action;
                }

                if ($record instanceof Invoice) {
                    $footer[] = Action::make('invoiceCharges')->label('Tagihan')->color('info')
                        ->icon('heroicon-o-list-bullet')
                        ->url(RincianTagihan::getUrl(['invoice' => $record->id]));
                    $footer[] = GuardedDelete::action()->name('deleteInvoice')->record($record)
                        ->label('Hapus invoice')->icon('heroicon-o-trash')->hiddenLabel()->button()->color('danger')
                        ->extraAttributes(['class' => 'kent-invoice-delete', 'aria-label' => 'Hapus invoice', 'title' => ''])
                        ->authorize(fn () => InvoiceResource::canDelete($record))
                        ->before(fn () => Gate::authorize('delete', $record))
                        ->modalHeading('Hapus invoice?')->cancelParentActions();
                }

                return $footer;
            });

        $drawer->table($this);
        $this->cacheAction($drawer);
        $this->recordUrl(null)->recordAction($drawer->getName());
    }

    public function getActions(): array
    {
        $this->configureRecordDrawer();

        $actions = ($this->hasCustomRecordActions || ! $this->usesRecordDrawer) ? parent::getActions() : [];
        // Reports and invoicing already define functional icons and their shared mint appearance.
        $traits = class_uses_recursive($this->getLivewire());
        if (in_array(InteractsWithReportLayout::class, $traits, true)
            || in_array(InteractsWithInvoicingTable::class, $traits, true)) {
            return $actions;
        }

        foreach ($actions as $item) {
            foreach ($item instanceof ActionGroup ? $item->getFlatActions() : [$item] as $action) {
                $key = spl_object_id($action);
                if (isset($this->styledRowActions[$key])) {
                    continue;
                }
                $this->styledRowActions[$key] = true;
                [$style, $icon] = match (true) {
                    $action instanceof DeleteAction, str_contains(strtolower($action->getName()), 'delete') => ['delete', 'heroicon-o-trash'],
                    $action instanceof EditAction, preg_match('/edit|ubah|koreksi/i', $action->getName()) === 1 => ['edit', 'heroicon-o-pencil-square'],
                    $action->getName() === 'changePassword' => ['edit', 'heroicon-o-key'],
                    $action->getName() === 'releasePda' => ['confirm', 'heroicon-o-device-phone-mobile'],
                    $action->getName() === 'mapCoordinates' => ['view', 'heroicon-o-map-pin'],
                    $action->getName() === 'rincianTagihan' => ['view', 'heroicon-o-list-bullet'],
                    preg_match('/print|cetak|label/i', $action->getName()) === 1 => ['print', 'heroicon-o-printer'],
                    preg_match('/review|approve|issue|resolve|confirm/i', $action->getName()) === 1 => ['confirm', 'heroicon-o-check-badge'],
                    preg_match('/export|download|unduh/i', $action->getName()) === 1 => ['view', 'heroicon-o-arrow-down-tray'],
                    default => ['view', 'heroicon-o-eye'],
                };
                $action->iconButton()->icon($icon)->tooltip(fn (Action $action) => $action->getLabel())
                    ->extraAttributes(function (Action $action) use ($style): array {
                        // Include the action and row parameters so another row's
                        // request cannot disable or recolor this button.
                        $target = $action->getLivewireTarget() ?: $action->getLivewireClickHandler();

                        return [
                            'class' => 'wms-table-action wms-table-action--'.$style,
                            'wire:target' => new HtmlString(e($target ?: 'tableBrowserAction')),
                            'wire:loading.class' => 'wms-table-action-loading',
                        ];
                    }, merge: true);
            }
        }

        return $actions;
    }

    public function getAction(string|array $name): ?Action
    {
        $this->configureRecordDrawer();

        return parent::getAction($name);
    }

    public function getRecordAction(Model $record): ?string
    {
        if (! $this->usesRecordDrawer) {
            return null;
        }
        $this->configureRecordDrawer();

        return parent::getRecordAction($record);
    }

    public function getRecordUrl(Model $record): ?string
    {
        if (! $this->usesRecordDrawer) {
            return null;
        }
        $this->configureRecordDrawer();

        return parent::getRecordUrl($record);
    }

    public function getColumns(): array
    {
        $columns = parent::getColumns();
        $traits = class_uses_recursive($this->getLivewire());
        $isReport = in_array(InteractsWithReportLayout::class, $traits, true);
        $isInvoicing = in_array(InteractsWithInvoicingTable::class, $traits, true);
        $isMasterData = $this->getLivewire() instanceof MasterDataListRecords;

        foreach ($columns as $column) {
            $column->sortable(false);

            if ($isMasterData) {
                $centered = match ($this->getModel()) {
                    Customer::class => ['latestSpeedReview.suggested_speed'],
                    Product::class => ['kode', 'tipe', 'berat_per_dus', 'uom', 'pallet_denomination'],
                    CageAsset::class => ['kode', 'barcode', 'individual_tare_kg', 'effective_tare', 'nomor_lama'],
                    PalletType::class => ['tare_kg', 'created_at', 'updated_at'],
                    PricingType::class => ['unit', 'billing_basis', 'rate_cards_count', 'trigger', 'minimum_hari'],
                    default => [],
                };
                $column->alignment(match (true) {
                    $this->getModel() === Location::class || in_array($column->getName(), $centered, true) => 'center',
                    $column instanceof TextColumn && ($column->isNumeric() || $column->isMoney()
                        || in_array($column->getName(), ['tarif', 'minimum', 'rate_cards_count', 'occupying_cages_count', 'kolom', 'position_number', 'lane', 'depth', 'rack_column', 'rack_level'], true)) => 'end',
                    ! ($column instanceof TextColumn) || $column->isBadge() => 'center',
                    default => 'start',
                });

                continue;
            }

            if ($isReport) {
                $column->alignment($this->getLivewire()->reportColumnAlignment($column));

                continue;
            }

            if ($isInvoicing) {
                $column->alignment(match (true) {
                    in_array($column->getName(), ['hari', 'satuan', 'kg', 'lokasi'], true) => 'center',
                    $column instanceof TextColumn && ($column->isNumeric() || $column->isMoney()
                        || in_array($column->getName(), ['total', 'aging_hari', 'umur_hari', 'okupansi_persen'], true)
                        || ($isInvoicing && in_array($column->getName(), ['subtotal', 'diskon', 'ppn', 'tarif', 'jumlah', 'hari'], true))) => 'end',
                    ! ($column instanceof TextColumn) || $column->isBadge()
                        || ($isInvoicing && in_array($column->getName(), ['tanggal', 'jatuh_tempo', 'periode_awal', 'periode_akhir', 'basis', 'manual', 'cage', 'satuan', 'uom', 'tipe'], true)) => 'center',
                    default => 'start',
                });

                continue;
            }

            // Share the approved inbound alignment, including nested report customers.
            $isCustomerName = str_ends_with($column->getName(), 'customer.nama')
                || (($this->getModel() === Customer::class) && ($column->getName() === 'nama'));
            $isOutboundDestination = ($this->getModel() === OutboundOrder::class) && ($column->getName() === 'tujuan');
            $column->alignment(($isCustomerName || $isOutboundDestination) ? 'start' : 'center');
        }

        return $columns;
    }

    public function isSelectionEnabled(): bool
    {
        return false;
    }

    public function getBulkActions(): array
    {
        return [];
    }

    public function hasToggleableColumns(): bool
    {
        return $this->columnPickerEnabled && parent::hasToggleableColumns();
    }

    public function getFiltersLayout(): FiltersLayout
    {
        return FiltersLayout::Dropdown;
    }

    public function getFiltersTriggerAction(): Action
    {
        return parent::getFiltersTriggerAction()
            ->label('Filter')
            ->button()
            ->icon('heroicon-m-chevron-down')
            ->iconPosition(IconPosition::After)
            ->color('gray');
    }
}

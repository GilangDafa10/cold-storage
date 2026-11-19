<?php

namespace App\Filament\Concerns;

use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;

/** Compact billing tables, with explicit navigation and complete default columns. */
trait InteractsWithInvoicingTable
{
    protected function invoicingTable(Table $table): Table
    {
        $key = $this->getTableColumnToggleFormStateSessionKey();
        $reset = session()->get($key.'_schema') !== 'invoicing-details-v1';
        if ($reset) {
            session()->forget($key);
            session()->put($key.'_schema', 'invoicing-details-v1');
        }

        foreach ($table->getColumns() as $column) {
            $name = $column->getName();
            $width = match ($name) {
                'no' => 192,
                'deskripsi' => 260, 'customer.nama' => 184, 'layanan', 'metode', 'billing_reference', 'referensi', 'pricingType.nama' => 176,
                'periode_awal', 'periode_akhir', 'billing_month' => 152,
                'tanggal', 'jatuh_tempo', 'hari', 'qty', 'kg', 'satuan', 'uom', 'tipe', 'basis', 'manual' => 112,
                default => 144,
            };
            $column->toggleable(isToggledHiddenByDefault: false)->width($width);
            if ($column instanceof TextColumn) {
                $prose = in_array($name, ['deskripsi', 'customer.nama', 'layanan', 'metode', 'pricingType.nama'], true);
                $column->extraAttributes([
                    'class' => 'kent-invoice-cell'.($prose ? ' kent-invoice-cell-prose' : '').($name === 'no' ? ' kent-invoice-cell-number' : ''),
                    'style' => '--kent-invoice-cell-width: '.$width.'px',
                ] + ($prose ? ['tabindex' => 0] : []), merge: true);
                $column->extraAttributes(function (TextColumn $column) use ($prose): array {
                    $state = $column->getState();
                    if (! is_string($state) || blank($state)) {
                        return [];
                    }

                    return $prose ? [
                        'x-data' => '{}',
                        'x-tooltip' => '{ content: '.Js::from($state)->toHtml().', allowHTML: false, theme: $store.theme }',
                    ] : ['title' => e($state)];
                }, merge: true);
            }
            if ($reset) {
                data_set($this->toggledTableColumns, $name, true);
            }
        }
        if ($reset) {
            session()->put($key, $this->toggledTableColumns);
        }

        foreach ($table->getActions() as $action) {
            $action->iconButton()->tooltip($action->getLabel())
                ->extraAttributes(function (Action $action): array {
                    $target = $action->getLivewireClickHandler();
                    if ($action->getName() === 'delete' && $action->getAlpineClickHandler() && $action->getRecord()) {
                        $target = 'deleteConfirmedCharge('.$action->getRecord()->getKey().')';
                    }

                    return [
                        'class' => 'kent-invoice-table-action',
                        'aria-label' => $action->getLabel(),
                        // An empty native wire:target disables every icon on any request.
                        'wire:target' => new HtmlString(e($target ?: 'invoiceBrowserAction')),
                        'wire:loading.class' => 'wms-table-action-loading',
                    ];
                }, merge: true);
        }

        return $table->withoutRecordDrawer()->recordAction(null)->recordUrl(null)->withColumnPicker()
            ->actionsColumnLabel('Aksi')->actionsAlignment('center')
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button());
    }
}

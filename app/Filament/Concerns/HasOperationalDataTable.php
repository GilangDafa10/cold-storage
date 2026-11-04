<?php

namespace App\Filament\Concerns;

use App\Filament\Pages\InboundWork;
use App\Filament\Pages\OutboundWork;
use App\Filament\Support\OperationalDataTable;
use App\Services\OperationalDataQuery;
use Filament\Actions\Action;
use Filament\Tables\Table;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait HasOperationalDataTable
{
    public static function canAccess(): bool
    {
        return auth()->user()?->is_active && (auth()->user()?->role?->canAccessBackOffice() ?? false);
    }

    public function bootHasOperationalDataTable(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function mount(): void
    {
        foreach (['order' => 'order_id', 'cage' => 'cage'] as $parameter => $filter) {
            if ($id = request()->integer($parameter)) {
                $this->tableFilters[$filter] = ['value' => $id];
            }
        }
    }

    public function table(Table $table): Table
    {
        $kind = static::$dataKind;

        return OperationalDataTable::configure($table->query(fn () => OperationalDataQuery::{$kind}()), $kind);
    }

    protected function getHeaderActions(): array
    {
        return static::$dataKind === 'stock' ? [] : [Action::make('new')->label('Input '.ucfirst(static::$dataKind))->icon('heroicon-o-plus')
            ->url(static::$dataKind === 'inbound' ? InboundWork::getUrl() : OutboundWork::getUrl())];
    }

    public function exportCsv(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        $fields = OperationalDataTable::fields(static::$dataKind);
        $query = clone $this->getFilteredSortedTableQuery();
        // Include unit columns so quantities remain unambiguous in a spreadsheet.
        $fields += static::$dataKind === 'outbound' ? ['requested_unit' => 'Satuan Permintaan']
            : (static::$dataKind === 'stock' ? ['quantity_unit' => 'Satuan Reservasi'] : []);

        return response()->streamDownload(function () use ($fields, $query) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, array_values($fields));
            foreach ($query->lazy(500) as $record) {
                $row = [];
                foreach ($fields as $name => $label) {
                    $value = (string) ($record->$name ?? '');
                    $row[] = preg_match('/^[\s]*[=+@-]/', $value) ? "'".$value : $value;
                }
                fputcsv($output, $row);
            }
            fclose($output);
        }, static::$dataKind.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function transactionDateRangeError(): ?string
    {
        return OperationalDataTable::dateRangeError($this->tableFilters['date'] ?? []);
    }
}

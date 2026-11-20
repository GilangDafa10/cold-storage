<?php

namespace App\Filament\Concerns;

use Filament\Tables\Concerns\InteractsWithTable;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;

/** Keep report pagination valid when another operator changes the result count. */
trait InteractsWithReportTable
{
    use InteractsWithTable;

    protected function paginateTableQuery(Builder $query): Paginator
    {
        $total = $query->toBase()->getCountForPagination();
        $perPage = $this->getTableRecordsPerPage();
        $perPage = $perPage === 'all' ? max(1, $total) : max(1, (int) $perPage);
        $page = min(max(1, $this->getTablePage()), max(1, (int) ceil($total / $perPage)));
        if ($page !== $this->getTablePage()) {
            $this->setPage($page, $this->getTablePaginationPageName());
        }

        return $query->paginate($perPage, ['*'], $this->getTablePaginationPageName(), $page, $total)->onEachSide(0);
    }
}

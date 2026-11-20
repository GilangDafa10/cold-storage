<?php

namespace App\Filament\Concerns;

use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;

trait InteractsWithBoundedPdfExport
{
    public const PDF_ROW_LIMIT = 500;

    protected function getBoundedPdfRows(): ?Collection
    {
        // Clone so Excel exports and the table keep their original query.
        $rows = (clone $this->getFilteredSortedTableQuery())
            ->limit(self::PDF_ROW_LIMIT + 1)
            ->get();

        if ($rows->count() > self::PDF_ROW_LIMIT) {
            Notification::make()
                ->warning()
                ->title('Data terlalu banyak untuk PDF')
                ->body('PDF dibatasi maksimal 500 baris data. Persempit filter, atau gunakan Export Excel untuk seluruh data melalui antrean.')
                ->send();

            return null;
        }

        return $rows;
    }
}

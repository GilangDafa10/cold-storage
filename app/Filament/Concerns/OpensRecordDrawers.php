<?php

namespace App\Filament\Concerns;

use Illuminate\Contracts\View\View;

/** Mount bookmarked drawers before rendering, without an early AJAX/lazy-table race. */
trait OpensRecordDrawers
{
    protected bool $openBookmarkedDrawer = false;

    public function getFooter(): ?View
    {
        return $this->openBookmarkedDrawer
            ? view('filament.partials.bookmarked-drawer', ['modalId' => $this->getId().'-table-action'])
            : parent::getFooter();
    }

    public function rendering(): void
    {
        if (blank($this->defaultTableAction) || count($this->mountedTableActions ?? [])) {
            return;
        }

        $action = $this->defaultTableAction;
        $record = $this->defaultTableActionRecord;
        $arguments = $this->defaultTableActionArguments ?? [];
        $this->defaultTableAction = null;
        $this->defaultTableActionRecord = null;
        $this->defaultTableActionArguments = null;
        $this->mountTableAction($action, $record, $arguments);
        $this->openBookmarkedDrawer = (bool) $this->getMountedTableAction();
    }
}

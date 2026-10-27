<?php

namespace App\Filament\Resources\CageResource\Pages;

use App\CageStatus;
use App\Filament\Concerns\HasStatusTabs;
use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\CageResource;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

class ListCages extends ListRecords
{
    use HasStatusTabs {
        getTabs as protected baseStatusTabs;
    }
    use OpensRecordDrawers;

    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen wms-cage-screen'];

    protected static string $resource = CageResource::class;

    protected static string $view = 'filament.resources.cage-resource.pages.list-cages';

    public function getDefaultActiveTab(): string
    {
        return 'active';
    }

    #[On('cage-record-updated')]
    public function refreshCageRecords(): void
    {
        unset($this->statusSummary);
        $this->flushCachedTableRecords();
    }

    public function getTitle(): string
    {
        return 'Daftar Cage';
    }

    public function getSubheading(): string
    {
        return 'Telusuri isi cage, lokasi tercatat, dan tahap penyimpanannya dari masuk hingga keluar gudang.';
    }

    /** Counts follow search/filters across all pages, independently of the selected status tab. */
    #[Computed]
    public function statusSummary(): array
    {
        $query = $this->filterTableQuery(static::getResource()::getEloquentQuery())
            ->reorder()->toBase()->selectRaw('COUNT(*) as total');
        foreach (CageStatus::cases() as $status) {
            $query->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as '.strtolower($status->value), [$status->value]);
        }

        return array_map(fn ($value) => (int) $value, (array) $query->first());
    }

    public function getTabs(): array
    {
        $tabs = $this->baseStatusTabs();
        $tabs['all']->label('Semua Riwayat');
        $tabs = ['active' => Tab::make('Stok Aktif')
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED])), ...$tabs];
        foreach ($tabs as $status => $tab) {
            $tab->badge(fn () => $status === 'active'
                ? $this->statusSummary['stored'] + $this->statusSummary['partial'] + $this->statusSummary['picked']
                : ($this->statusSummary[$status === 'all' ? 'total' : strtolower($status)] ?? 0));
        }

        return $tabs;
    }

    public function resetCageFilters(): void
    {
        $this->activeTab = 'all';
        $this->tableSearch = '';
        $this->removeTableFilters();
        $this->resetPage();
    }

    protected function statusTabOptions(): array
    {
        return collect(CageStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()])->all();
    }
}

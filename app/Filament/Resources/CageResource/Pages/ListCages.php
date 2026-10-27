<?php

namespace App\Filament\Resources\CageResource\Pages;

use App\CageStatus;
use App\Filament\Concerns\HasStatusTabs;
use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Pages\InboundData;
use App\Filament\Pages\WarehouseStock;
use App\Filament\Resources\CageResource;
use Filament\Resources\Pages\ListRecords;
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

    public function mount(): void
    {
        parent::mount();
        if (! request()->routeIs('filament.*.resources.cages.index')) {
            return;
        }
        $filters = request()->query('tableFilters', []);
        $filters = is_array($filters) ? $filters : [];
        $stock = filled($filters['attention']['value'] ?? null) || filled($filters['location_id']['value'] ?? null);
        foreach (['inbound_id' => 'order_id', 'status' => 'cage_status'] as $old => $new) {
            if (isset($filters[$old])) {
                $filters[$new] = $filters[$old];
                unset($filters[$old]);
            }
        }
        if (CageStatus::tryFrom((string) request()->query('activeTab', ''))) {
            $filters['cage_status'] = ['value' => request()->query('activeTab')];
        }
        $params = ['tableFilters' => $filters, 'tableSearch' => request()->query('tableSearch')];
        if ($record = request()->integer('tableActionRecord')) {
            $params['cage'] = $record;
        }
        $this->redirect($stock ? WarehouseStock::getUrl($params) : InboundData::getUrl($params), navigate: true);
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
        foreach ($tabs as $status => $tab) {
            $tab->badge(fn () => $this->statusSummary[$status === 'all' ? 'total' : strtolower($status)] ?? 0);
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

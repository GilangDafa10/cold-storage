<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\InboundWork;
use App\Filament\Pages\OutboundWork;
use App\Filament\Pages\ScanGateOut;
use App\Filament\Pages\ScanPutaway;
use App\Models\Cage;
use App\Services\HomeSummaryService;
use App\Services\PendingGateOutService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\Computed;

class HomeOperationalWidget extends StatsOverviewWidget
{
    protected static string $view = 'filament.widgets.home-operational-widget';

    protected static bool $isLazy = false;

    protected static ?string $pollingInterval = '60s';

    public int $attentionPage = 1;

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public function computeStats(): array
    {
        abort_unless(static::canView(), 403);

        return app(HomeSummaryService::class)->snapshot();
    }

    #[Computed]
    public function operationalSummary(): array
    {
        return $this->computeStats();
    }

    #[Computed]
    public function attentionSummary(): array
    {
        abort_unless(static::canView(), 403);
        $service = app(PendingGateOutService::class);
        $sku = Cage::awaitingSkuCompletion()->with(['cageAsset', 'customer'])->orderBy('created_at')->orderBy('id');
        $cutoff = now()->subHours(\App\Models\Setting::skuCompletionHours());
        // Unconfirmed departures have their own reminder above the Home summary.
        // Overdue SKUs first, invoice reviews next, then SKUs still within the deadline.
        $sources = [
            'sku_overdue' => (clone $sku)->where('created_at', '<=', $cutoff),
            'review' => $service->outstandingReviews()->with(['cage.cageAsset', 'outboundOrder.customer'])->orderBy('gateout_recorded_at')->orderBy('id'),
            'sku_pending' => (clone $sku)->where(fn ($query) => $query->where('created_at', '>', $cutoff)->orWhereNull('created_at')),
        ];
        $counts = array_map(fn ($query) => (clone $query)->count(), $sources);
        $total = array_sum($counts);
        $lastPage = max(1, (int) ceil($total / 5));
        $page = min(max(1, $this->attentionPage), $lastPage);
        $skip = ($page - 1) * 5;
        $items = collect();

        foreach ($sources as $kind => $query) {
            if ($skip >= $counts[$kind]) {
                $skip -= $counts[$kind];

                continue;
            }
            foreach ($query->skip($skip)->take(5 - $items->count())->get() as $record) {
                if ($kind !== 'review') {
                    $age = $record->skuCompletionAgeMinutes();
                    $ageLabel = $age === null ? 'Waktu penerimaan tidak tersedia.' : ($age < 60 ? $age.' menit' : intdiv($age, 60).' jam').' sejak diterima.';
                    $received = $record->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i');
                    $items->push([
                        'key' => 'sku-'.$record->id, 'kind' => 'sku', 'title' => 'SKU belum lengkap',
                        'reference' => $record->cage_id.' · '.($record->customer?->nama ?? 'Pelanggan tidak tersedia'),
                        'description' => $ageLabel.($received ? ' Diterima '.$received.' WIB.' : '').' Lengkapi sebelum dialokasikan ke outbound.',
                        'status' => $record->skuCompletionOverdue() ? 'Lewat '.\App\Models\Setting::skuCompletionHours().' jam' : 'Dalam '.\App\Models\Setting::skuCompletionHours().' jam',
                        'tone' => $record->skuCompletionOverdue() ? 'danger' : 'warning',
                        'url' => InboundWork::getUrl(['cage' => $record->id]), 'action' => 'Lengkapi SKU',
                    ]);
                } else {
                    $invoices = $record->invoicesForReview()->pluck('no')->implode(', ');
                    $when = $record->gateout_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i');
                    $items->push([
                        'key' => $kind.'-'.$record->id, 'kind' => $kind,
                        'title' => 'Tagihan lama perlu ditinjau',
                        'reference' => implode(' · ', array_filter([$record->cage?->cage_id, $invoices ?: $record->outboundOrder?->no, $record->outboundOrder?->customer?->nama])),
                        'description' => 'Keluar '.($when ?? '—').' WIB. Invoice lama tidak diubah otomatis; tagihan berikutnya menunggu peninjauan Supervisor.',
                        'status' => 'Supervisor', 'tone' => 'warning',
                        'url' => ScanGateOut::getUrl(['review' => $record->id]).'#invoice-review-case-'.$record->id, 'action' => 'Tinjau tagihan',
                    ]);
                }
            }
            $skip = 0;
            if ($items->count() === 5) {
                break;
            }
        }

        return ['total' => $total, 'items' => $items, 'page' => $page, 'last_page' => $lastPage];
    }

    public function showAttentionPage(int $page): void
    {
        $this->attentionPage = min(max(1, $page), $this->attentionSummary['last_page']);
        unset($this->attentionSummary);
    }

    #[Computed]
    public function incompleteSkuSummary(): array
    {
        abort_unless(static::canView(), 403);
        $query = Cage::awaitingSkuCompletion();

        return [
            'total' => (clone $query)->count(),
            'overdue' => (clone $query)->where('created_at', '<=', now()->subHours(\App\Models\Setting::skuCompletionHours()))->count(),
            'cages' => $query->with(['cageAsset', 'customer'])->orderBy('created_at')->orderBy('id')->limit(5)->get(),
        ];
    }

    protected function getStats(): array
    {
        $stats = $this->operationalSummary;
        $attentionTotal = $this->attentionSummary['total'];

        return [
            Stat::make('Menunggu peletakan', $stats['waiting_putaway'])->icon('heroicon-o-archive-box-arrow-down')
                ->description('Cage baru dan sisa yang perlu dikembalikan')->url(ScanPutaway::getUrl())->color('primary'),
            Stat::make('Menunggu pemuatan', $stats['waiting_loading'])->icon('heroicon-o-truck')
                ->description('Tugas outbound yang belum selesai dimuat')->url(OutboundWork::getUrl())->color('warning'),
            Stat::make('Peringatan operasional', $attentionTotal)->icon('heroicon-o-exclamation-triangle')
                ->description('SKU belum lengkap dan peninjauan tagihan')
                ->url('#home-warnings')->color($attentionTotal ? 'danger' : 'success'),
        ];
    }
}

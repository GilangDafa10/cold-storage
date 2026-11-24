<?php

namespace App\Livewire;

use App\Filament\Concerns\HandlesAdminDockActions;
use App\Filament\Pages\OutboundWork;
use App\Services\OperationalDataQuery;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class ScanWeighing extends Component implements HasActions, HasForms
{
    use HandlesAdminDockActions;
    use InteractsWithActions;
    use InteractsWithForms;

    #[Locked]
    public ?array $lastLabel = null;

    public static function canAccess(): bool
    {
        return OutboundWork::canAccess();
    }

    public function boot(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    #[On('scan-weighing-barcode')]
    public function scan(string $value): void
    {
        if ($this->mountedActions) {
            return;
        }
        try {
            $id = OperationalDataQuery::waitingPickForScan($value);
        } catch (ValidationException $error) {
            Notification::make()->warning()->title($error->getMessage())->send();

            return;
        }
        if ($id) {
            $this->openScannedWeigh($id);
        }
    }

    #[On('open-scanned-weigh')]
    public function openScannedWeigh(int $pickId): void
    {
        if (! $this->mountedActions) {
            $this->mountAction('weighWaiting', ['pick' => $pickId]);
        }
    }

    protected function refreshOutboundTasks(): void
    {
        $this->dispatch('outbound-dock-updated');
    }

    public function render(): View
    {
        return view('livewire.scan-weighing');
    }
}

<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\Pages\MasterDataListRecords;
use App\Services\CustomerOutboundSpeedService;
use Filament\Actions;
use Filament\Notifications\Notification;

class ListCustomers extends MasterDataListRecords
{
    use OpensRecordDrawers;

    protected static string $resource = CustomerResource::class;

    protected static string $view = 'filament.resources.master-data.list-records';

    protected array $extraBodyAttributes = ['class' => 'wms-master-screen'];

    public function getSubheading(): string
    {
        return 'Kelola identitas pelanggan, kontak, dan aturan pengambilan bawaan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('calculateSpeeds')->label('Hitung Saran Kecepatan')->color('gray')
                ->visible(fn () => auth()->user()?->role?->canManageUsersAndRates())
                ->requiresConfirmation()->modalHeading('Hitung saran kecepatan keluar?')
                ->modalDescription('Gunakan periode pengamatan sampai akhir bulan lalu. Kelas pelanggan tetap sampai disetujui Supervisor. Saran yang sudah ditinjau tidak ditimpa.')
                ->action(function (): void {
                    $count = app(CustomerOutboundSpeedService::class)->generate(auth()->user());
                    Notification::make()->title($count.' saran diperbarui')->success()->send();
                }),
            Actions\CreateAction::make()->label('+ Pelanggan'),
        ];
    }
}

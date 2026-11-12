<?php

namespace App\Filament\Concerns;

use App\Filament\Pages\InboundWork;
use App\Models\InboundOrder;
use App\Models\OutboundOrder;
use App\Services\SundryChargeService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

trait ManagesOrderSundries
{
    protected function sundryOrder(): InboundOrder|OutboundOrder
    {
        abort_unless(static::canAccess() && $this->orderId, 403);

        return $this instanceof InboundWork
            ? InboundOrder::findOrFail($this->orderId) : OutboundOrder::findOrFail($this->orderId);
    }

    public function addSundryAction(): Action
    {
        return Action::make('addSundry')->label('Tambah Sundries')->color('gray')
            ->visible(fn () => $this->orderId !== null)
            ->modalHeading('Tambah Sundries')->modalWidth('lg')->modalSubmitActionLabel('Tambahkan')
            ->modalDescription('Pilih layanan dari tarif pelanggan. Harga disimpan saat biaya ditambahkan dan masuk invoice bulanan.')
            ->form([
                Forms\Components\Hidden::make('request_token')->default(fn () => (string) Str::uuid())->required(),
                Forms\Components\Select::make('rate_card_id')->label('Item Sundries')->required()->searchable()
                    ->options(fn () => app(SundryChargeService::class)->options($this->sundryOrder()))
                    ->helperText('Belum ada pilihan? Supervisor perlu membuat Jenis Tarif dengan pemicu Sundries dan Tarif pelanggan tanpa produk.'),
                Forms\Components\TextInput::make('quantity')->label('Jumlah sesuai satuan tarif')->numeric()->required()->minValue(0.01)->maxValue(1000000)->default(1),
                Forms\Components\DatePicker::make('occurred_on')->label('Tanggal layanan')->default(fn () => today())->required()
                    ->minDate(fn () => $this->sundryOrder()->tanggal)->maxDate(fn () => today()),
            ])
            ->action(function (array $data): void {
                try {
                    app(SundryChargeService::class)->add($this->sundryOrder(), $data, auth()->user());
                } catch (ValidationException $error) {
                    $prefix = $this->getMountedActionForm()->getStatePath().'.';
                    throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(fn ($messages, $key) => [$prefix.$key => $messages])->all());
                }
                unset($this->currentOrder);
                Notification::make()->title('Sundries ditambahkan')->success()->send();
            });
    }

    public function cancelSundryAction(): Action
    {
        return Action::make('cancelSundry')->label('Batalkan')->color('danger')->requiresConfirmation()
            ->modalHeading('Batalkan Sundries?')->modalDescription('Hanya biaya yang belum masuk invoice dapat dibatalkan.')
            ->action(function (array $arguments, Action $action): void {
                try {
                    app(SundryChargeService::class)->cancel($this->sundryOrder(), (int) ($arguments['charge'] ?? 0), auth()->user());
                } catch (ValidationException $error) {
                    Notification::make()->danger()->title(collect($error->errors())->flatten()->first())->send();
                    $action->halt();
                }
                unset($this->currentOrder);
                Notification::make()->title('Sundries dibatalkan')->success()->send();
            });
    }
}

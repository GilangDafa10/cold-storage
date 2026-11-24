<?php

namespace App\Filament\Concerns;

use App\Livewire\ScanWeighing;
use App\Models\Pick;
use App\Models\Setting;
use App\Services\AdminDockService;
use App\Services\OperationalDataQuery;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

trait HandlesAdminDockActions
{
    #[Locked]
    public ?int $weighedPickId = null;

    #[Computed]
    public function weighedPick(): ?Pick
    {
        return $this->weighedPickId ? Pick::with(['cage', 'outboundOrder'])->whereNotNull('admin_weighed_at')->find($this->weighedPickId) : null;
    }

    private function waitingWeighPick(array $arguments): ?Pick
    {
        return Pick::with('cage.cageAsset')
            ->whereIn('id', OperationalDataQuery::awaitingAdminWeigh()->select('pick_id'))
            ->find((int) ($arguments['pick'] ?? 0));
    }

    public function weighWaitingAction(): Action
    {
        return $this->configureWeighAction(Action::make('weighWaiting')->label('Timbang'), $this->waitingWeighPick(...), cagePrefilled: true)
            ->mountUsing(function (array $arguments, Form $form, Action $action): void {
                $pick = $this->waitingWeighPick($arguments);
                if (! $pick) {
                    Notification::make()->warning()->title('Cage sudah tidak menunggu timbang')->send();
                    $action->cancel();
                }
                $form->fill(['barcode' => $pick->cage->cage_id ?? $pick->cage->receipt_number, 'cartons' => $pick->plannedQuantity()]);
            });
    }

    protected function configureWeighAction(Action $action, \Closure $resolvePick, bool $cagePrefilled = false): Action
    {
        return $action->modalHeading('Timbang sisa cage di bawah')
            ->form(function (array $arguments) use ($resolvePick, $cagePrefilled) {
                $pick = $resolvePick($arguments);
                if (! $pick) {
                    return [Forms\Components\Placeholder::make('status')->content('Cage sudah tidak menunggu timbang.')];
                }

                return [
                    Forms\Components\TextInput::make('barcode')->label('Scan cage')->required()->autofocus(! $cagePrefilled),
                    Forms\Components\TextInput::make('cartons')->label('Jumlah diambil ('.$pick->quantityUnit().')')->numeric()->required()->minValue($pick->isWeightOnly() ? .01 : 1)
                        ->maxValue(min($pick->plannedQuantity(), ($pick->isWeightOnly() ? (float) $pick->cage->net_kg - .01 : $pick->cage->jumlah_dus_sisa - 1)))->default($pick->plannedQuantity())->live(),
                    Forms\Components\TextInput::make('gross_remaining')->label('Berat kotor sisa (kg)')->numeric()->required()->step(.01)->autofocus($cagePrefilled)
                        ->helperText('Rentang: lebih dari '.number_format((float) $pick->cage->tare_kg, 2).' kg dan kurang dari '.number_format((float) $pick->cage->gross_kg, 2).' kg. Sudah termasuk tare.')
                        ->live(),
                    Forms\Components\Placeholder::make('estimate')->label('Pemeriksaan berat')->content(function (Get $get) use ($pick) {
                        $expected = $pick->isWeightOnly() ? (float) $get('cartons') : (float) $pick->cage->net_kg * (float) $get('cartons') / max(1, $pick->cage->jumlah_dus_sisa);
                        $actual = filled($get('gross_remaining')) ? (float) $pick->cage->net_kg - ((float) $get('gross_remaining') - (float) $pick->cage->tare_kg) : null;

                        return 'Perkiraan sisa '.number_format((float) $pick->cage->net_kg - $expected, 2).' kg'.($pick->isWeightOnly() ? '.' : ' (toleransi '.number_format(Setting::partialWeightTolerancePercent(), 2, ',', '.').'% dari berat sisa).').($actual === null ? '' : ' Hasil timbang sisa: '.number_format((float) $pick->cage->net_kg - $actual, 2).' kg.');
                    }),
                    Forms\Components\Textarea::make('reason')->label('Alasan selisih berat')->maxLength(1000)
                        ->helperText(fn () => 'Wajib minimal 5 karakter jika berat sisa menyimpang lebih dari '.number_format(Setting::partialWeightTolerancePercent(), 2, ',', '.').'% dari proporsi dus sisa.'),
                ];
            })->action(function (array $arguments, array $data, Action $action) use ($resolvePick) {
                $pick = $resolvePick($arguments);
                if (! $pick) {
                    Notification::make()->warning()->title('Cage sudah tidak menunggu timbang')->send();

                    return;
                }
                $pick = $this->performAdminDock($action, fn () => app(AdminDockService::class)->weigh($pick, (float) $data['cartons'], (float) $data['gross_remaining'], $data['barcode'], $data['reason'] ?? null, auth()->user()));
                $cage = $pick->cage;
                $this->lastLabel = ['code' => $cage->cage_id, 'receipt_number' => $cage->receipt_number,
                    'url' => route('inbound-cages.label', $cage), 'pdf_url' => route('inbound-cages.label', ['cage' => $cage, 'download' => 1])];
                $this->dispatch('outbound-label-requested', url: route('inbound-cages.label', ['cage' => $cage, 'revision' => $cage->label_revision]), componentId: $this->getId());
                $this->weighedPickId = $pick->id;
                unset($this->weighedPick);
                // Replace only the weighing step so an open order drawer keeps its draft.
                $this->popMountedAction();
                $this->mountAction('loadWeighed');
            });
    }

    public function loadWeighedAction(): Action
    {
        return Action::make('loadWeighed')->modalHeading('Timbang tersimpan')->modalWidth('md')
            ->authorize(fn (): bool => $this->weighedPick !== null)
            ->modalDescription(function (): string {
                $pick = $this->weighedPick;
                $quantity = str_replace('.', ',', (string) $pick->actualQuantity());

                return "Order {$pick->outboundOrder->no} · {$pick->cage->cage_id} · {$quantity} {$pick->quantityUnit()}. Konfirmasi setelah barang naik truk.";
            })
            ->modalSubmitAction(false)->modalCloseButton(false)->modalCancelActionLabel('Nanti')
            ->extraModalFooterActions(fn (Action $action): array => [
                Action::make('reprint')->label('Cetak ulang label sisa')->link()
                    ->visible($this instanceof ScanWeighing)
                    ->url(route('inbound-cages.label', $this->weighedPick->cage), shouldOpenInNewTab: true),
                $action->makeModalSubmitAction('loaded', ['loaded' => true])->color('primary')
                    ->label($this->weighedPick->isWeightOnly() ? 'Barang sudah naik truk' : 'Dus sudah naik truk'),
            ])
            ->action(function (array $arguments, Action $action): void {
                if (($arguments['loaded'] ?? false) !== true) {
                    $action->halt();
                }

                $pick = $this->weighedPick;
                $this->performAdminDock($action, fn () => app(AdminDockService::class)->load($pick, $pick->outboundOrder->no, auth()->user()));

                $this->weighedPickId = null;
                unset($this->weighedPick);
                Notification::make()->success()->title('Pemuatan tercatat')->send();
            });
    }

    private function performAdminDock(Action $action, \Closure $operation): Pick
    {
        abort_unless(static::canAccess(), 403);
        try {
            $result = $operation();
        } catch (ValidationException $error) {
            $form = $this->getMountedActionForm();
            if (! $form) {
                Notification::make()->warning()->title($error->getMessage())->send();
                $action->halt();
            }
            $prefix = $form->getStatePath().'.';
            throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(fn ($messages, $key) => [$prefix.$key => $messages])->all());
        } catch (\RuntimeException $error) {
            Notification::make()->danger()->title(match ($error->getMessage()) {
                'stock-inaccessible' => 'Cage terhalang tumpukan atau petak depan. Pindahkan cage penghalang dahulu.',
                'stock-not-pickable' => 'Kondisi atau status stok berubah. Periksa cage.',
                'already-picked' => 'Pengambilan sudah dicatat. Perbarui daftar.',
                'stock-reserved' => 'Saldo cage masih direservasi tugas lain.',
                default => 'Tugas belum dapat diproses. Perbarui data dan periksa stok serta kunci PDA.',
            })->send();
            $action->halt();
        }
        $this->refreshOutboundTasks();

        return $result;
    }
}

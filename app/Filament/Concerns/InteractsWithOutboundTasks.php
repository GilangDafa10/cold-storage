<?php

namespace App\Filament\Concerns;

use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\Setting;
use App\Services\AdminDockService;
use App\Services\OperationalDataQuery;
use App\Services\PdaPickService;
use App\Services\PickOverrideService;
use App\Services\StockEligibilityService;
use App\UserRole;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

trait InteractsWithOutboundTasks
{
    #[Locked]
    public ?int $weighedPickId = null;

    #[Computed]
    public function weighedPick(): ?Pick
    {
        return $this->weighedPickId ? Pick::with(['cage', 'outboundOrder'])->whereNotNull('admin_weighed_at')->find($this->weighedPickId) : null;
    }

    #[Computed]
    public function currentOrder(): ?OutboundOrder
    {
        $order = $this->orderId ? OutboundOrder::with(['sundryCharges', 'customer', 'lines.product', 'picks.cage.cageAsset', 'picks.cage.location', 'picks.outboundLine.product', 'picks.latestIssue', 'picks.pdaUser:id,name', 'picks.gateoutBy'])->find($this->orderId) : null;
        if ($order) {
            $locations = OperationalDataQuery::outbound()->where('order_id', $order->id)->whereNotNull('pick_id')->pluck('location_code', 'pick_id');
            foreach ($order->picks as $pick) {
                $pick->setRelation('outboundOrder', $order);
                $pick->setAttribute('source_location_display', $locations[$pick->id] ?? null);
            }
        }

        return $order;
    }

    private function actionPick(array $arguments): Pick
    {
        return Pick::with(['outboundOrder', 'outboundLine', 'cage.cageAsset', 'latestIssue'])->where('outbound_id', $this->orderId)->findOrFail($arguments['pick'] ?? 0);
    }

    public function handleIssueAction(): Action
    {
        return Action::make('handleIssue')->label('Tangani tugas')->modalHeading('Penanganan tugas Forklift')->modalWidth('lg')
            ->authorize(fn (array $arguments) => ! $this->actionPick($arguments)->gateout_at)
            ->form(function (array $arguments): array {
                $pick = $this->actionPick($arguments);
                $hasIssue = $pick->issues()->whereNull('resolved_at')->exists();
                $actions = [];
                if ($hasIssue || $pick->room_prepared_at) {
                    $actions['resolve'] = $pick->room_prepared_at ? 'Kendala selesai, lanjut pengiriman' : 'Kendala selesai, lanjut cage yang sama';
                }
                if (! $pick->room_prepared_at && ! app(PickOverrideService::class)->requiresBuriedCage($pick)) {
                    $actions['replace'] = 'Ganti cage dengan alasan';
                }

                return [
                    Forms\Components\Select::make('mode')->label('Tindakan')->options($actions)->default(array_key_first($actions))->live()->required(),
                    Forms\Components\Select::make('cage_id')->label('Cage pengganti')->searchable()
                        ->options(app(PickOverrideService::class)->candidates($pick)->get()->filter(fn ($c) => ! app(StockEligibilityService::class)->pickBlockReason($c))->mapWithKeys(fn ($c) => [$c->id => $c->cage_id.' · '.$c->location?->kode.' · Masuk '.$c->tgl_masuk?->format('d/m/Y')])->all())
                        ->helperText('Kelompok FIFO lebih baru hanya dapat dipilih Supervisor. Alasan perubahan wajib dicatat.')->visible(fn (Get $get) => $get('mode') === 'replace')->required(fn (Get $get) => $get('mode') === 'replace'),
                    Forms\Components\Textarea::make('reason')->label('Catatan penanganan')->required()->minLength(5)->maxLength(1000),
                ];
            })->action(function (array $arguments, array $data) {
                $pick = $this->actionPick($arguments);
                if ($data['mode'] === 'replace') {
                    app(PickOverrideService::class)->replace($pick, (int) $data['cage_id'], $data['reason']);
                } else {
                    app(PdaPickService::class)->resolveIssue($pick, auth()->user(), $data['reason']);
                }
                $this->refreshOutboundTasks();
                Notification::make()->success()->title('Penanganan tugas dicatat')->send();
            });
    }

    public function weighPartialAction(): Action
    {
        return $this->configureWeighAction(Action::make('weighPartial')->label('Timbang sebagian'), $this->actionPick(...));
    }

    protected function configureWeighAction(Action $action, \Closure $resolvePick): Action
    {
        return $action->modalHeading('Timbang sisa cage di bawah')
            ->form(function (array $arguments) use ($resolvePick) {
                $pick = $resolvePick($arguments);
                if (! $pick) {
                    return [Forms\Components\Placeholder::make('status')->content('Cage sudah tidak menunggu timbang.')];
                }

                return [
                    Forms\Components\TextInput::make('barcode')->label('Scan cage')->required()->autofocus(),
                    Forms\Components\TextInput::make('cartons')->label('Jumlah diambil ('.$pick->quantityUnit().')')->numeric()->required()->minValue($pick->isWeightOnly() ? .01 : 1)
                        ->maxValue(min($pick->plannedQuantity(), ($pick->isWeightOnly() ? (float) $pick->cage->net_kg - .01 : $pick->cage->jumlah_dus_sisa - 1)))->default($pick->plannedQuantity())->live(),
                    Forms\Components\TextInput::make('gross_remaining')->label('Berat kotor sisa (kg)')->numeric()->required()->step(.01)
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

    public function confirmLoadingAction(): Action
    {
        return Action::make('confirmLoading')->label('Konfirmasi muat')->modalHeading('Konfirmasi barang sudah dimuat ke truk')
            ->form(function (array $arguments) {
                $pick = $this->actionPick($arguments);

                return [Forms\Components\TextInput::make('identifier')->label($pick->admin_weighed_at ? 'Nomor order' : 'Scan cage')
                    ->default($pick->admin_weighed_at ? $pick->outboundOrder->no : null)
                    ->helperText($pick->admin_weighed_at ? 'Konfirmasi setelah barang pesanan ini dimuat ke truk.' : 'Pindai saat cage utuh dimuat ke truk.')
                    ->required()->autofocus()];
            })->action(function (array $arguments, array $data, Action $action) {
                $this->performAdminDock($action, fn () => app(AdminDockService::class)->load($this->actionPick($arguments), $data['identifier'], auth()->user()));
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

    public function releasePdaAction(): Action
    {
        return Action::make('releasePda')->label('Lepaskan kunci PDA')->modalHeading('Lepaskan kunci tugas')->modalSubmitActionLabel('Lepaskan kunci')->modalDescription('Pastikan hasil operator sudah disinkronkan. Kiriman offline dengan kunci yang dicabut tetap tersimpan di PDA dan perlu diperiksa bersama Supervisor. Hasil yang sudah tercatat serta rekonsiliasi Admin tetap dipertahankan.')->modalWidth('lg')
            ->authorize(fn () => auth()->user()->role === UserRole::SUPERVISOR)
            ->fillForm(fn (array $arguments) => ['expected_claim' => $this->actionPick($arguments)->pda_claim_token ?? ''])
            ->form([Forms\Components\Hidden::make('expected_claim'), Forms\Components\Textarea::make('reason')->label('Alasan')->required()->minLength(5)->maxLength(1000)])
            ->action(function (array $arguments, array $data) {
                try {
                    app(PdaPickService::class)->release($this->actionPick($arguments), auth()->user(), $data['reason'], (string) ($data['expected_claim'] ?? ''));
                } catch (ValidationException $error) {
                    $message = collect($error->errors())->flatten()->first();
                    Notification::make()->danger()->title('Kunci belum dilepas')->body($message)->send();
                    throw ValidationException::withMessages([$this->getMountedActionForm()->getStatePath().'.reason' => $message]);
                }
                $this->refreshOutboundTasks();
                Notification::make()->success()->title('Kunci tugas dilepas')->send();
            });
    }

    protected function refreshOutboundTasks(): void
    {
        unset($this->currentOrder);
        if ($this instanceof HasTable) {
            $this->flushCachedTableRecords();
        }
    }
}

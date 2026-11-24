<?php

namespace App\Filament\Concerns;

use App\Models\OutboundOrder;
use App\Models\Pick;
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
use Livewire\Attributes\On;

trait InteractsWithOutboundTasks
{
    use HandlesAdminDockActions;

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

    #[On('outbound-dock-updated')]
    public function refreshOutboundTasks(): void
    {
        unset($this->currentOrder);
        if ($this instanceof HasTable) {
            $this->flushCachedTableRecords();
        }
    }
}

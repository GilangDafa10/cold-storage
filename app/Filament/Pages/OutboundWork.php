<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\InteractsWithOutboundTasks;
use App\Filament\Concerns\ManagesOrderSundries;
use App\Models\Customer;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\Product;
use App\Services\FifoService;
use App\Services\OperationalDataQuery;
use App\Services\OutboundDispatchService;
use App\Services\SundryChargeService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Alignment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class OutboundWork extends Page implements Forms\Contracts\HasForms
{
    use Forms\Concerns\InteractsWithForms;
    use InteractsWithOutboundTasks;
    use ManagesOrderSundries;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $title = 'Outbound';

    protected static string $view = 'filament.pages.outbound-work';

    protected array $extraBodyAttributes = ['class' => 'wms-outbound-screen wms-inbound-screen wms-outbound-work-screen'];

    public ?array $data = [];

    public array $sundryData = [];

    #[Locked]
    public ?string $sundryRequestToken = null;

    public bool $showSundryForm = false;

    public bool $sundryDetailsOpen = false;

    #[Locked]
    public ?int $orderId = null;

    #[Locked]
    public string $dispatchToken = '';

    #[Locked]
    public ?string $orderRevision = null;

    #[Locked]
    public ?string $saveMessage = null;

    #[Locked]
    public ?array $lastLabel = null;

    private bool $renderSaveResult = false;

    private ?\Closure $stopFeedbackRenderingListener = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->is_active && (auth()->user()?->role?->canAccessBackOffice() ?? false);
    }

    #[Computed]
    public function waitingWeighRows(): Collection
    {
        return OperationalDataQuery::awaitingAdminWeigh()->orderBy('room_prepared_at')->orderBy('pick_id')
            ->get(['pick_id', 'cage_code', 'order_no', 'sku', 'planned_cartons', 'planned_kg']);
    }

    private function waitingWeighPick(array $arguments): ?Pick
    {
        return Pick::with('cage.cageAsset')
            ->whereIn('id', OperationalDataQuery::awaitingAdminWeigh()->select('pick_id'))
            ->find((int) ($arguments['pick'] ?? 0));
    }

    public function weighWaitingAction(): Action
    {
        return $this->configureWeighAction(Action::make('weighWaiting')->label('Timbang'), $this->waitingWeighPick(...))
            ->mountUsing(function (array $arguments, Form $form, Action $action): void {
                $pick = $this->waitingWeighPick($arguments);
                if (! $pick) {
                    Notification::make()->warning()->title('Cage sudah tidak menunggu timbang')->send();
                    $action->cancel();
                }
                $form->fill(['barcode' => $pick->cage->cage_id, 'cartons' => $pick->plannedQuantity()]);
            });
    }

    public function boot(): void
    {
        abort_unless(static::canAccess(), 403);

        // Filament's renderless select-option calls can share a Livewire
        // request with Save. Keep their skipRender flag from hiding its result,
        // regardless of whether the option call comes before or after Save.
        $this->stopFeedbackRenderingListener = \Livewire\on('call', function ($component) {
            if ($component !== $this) {
                return;
            }

            return function () {
                if ($this->renderSaveResult) {
                    \Livewire\store($this)->set('skipRender', false);
                }
            };
        });
    }

    public function dehydrate(): void
    {
        ($this->stopFeedbackRenderingListener)?->__invoke();
    }

    public function rendering(): void
    {
        $this->data['primary_product_id'] = collect($this->data['lines'] ?? [])->first()['product_id'] ?? null;
    }

    public function mount(): void
    {
        $this->dispatchToken = (string) Str::uuid();
        $id = request()->integer('order') ?: null;
        if ($id) {
            $order = OutboundOrder::findOrFail($id);
            Gate::authorize('update', $order);
            $this->loadOrder($order);
        } else {
            $draft = session($this->draftKey(), []);
            $this->orderId = $draft['order_id'] ?? null;
            if ($this->orderId && ! OutboundOrder::whereKey($this->orderId)->exists()) {
                $this->orderId = null;
            }
            if ($this->orderId) {
                $order = OutboundOrder::findOrFail($this->orderId);
                Gate::authorize('update', $order);
                $this->loadOrder($order);
            } else {
                $this->fillDraft($draft['data'] ?? []);
            }
        }
    }

    private function fillDraft(array $data): void
    {
        if (! empty($data['lines'])) {
            $products = Product::whereIn('id', array_column($data['lines'], 'product_id'))->get()->keyBy('id');
            foreach ($data['lines'] as $key => $line) {
                $unit = $products->get($line['product_id'] ?? null)?->outboundUnit();
                if ($unit !== ($line['uom'] ?? null)) {
                    $data['lines'][$key]['qty_diminta'] = null;
                }
                $data['lines'][$key]['uom'] = $unit;
            }
        }
        $this->form->fill($data);
    }

    private function draftKey(): string
    {
        return 'outbound.work.'.auth()->id();
    }

    public function updatedData(): void
    {
        $this->saveMessage = null;
        session()->put($this->draftKey(), ['order_id' => $this->orderId, 'data' => $this->data]);
    }

    private function loadOrder(OutboundOrder $order): void
    {
        $this->orderId = $order->id;
        $this->orderRevision = $order->editRevision();
        $this->form->fill($order->only(['customer_id', 'tujuan', 'no_kendaraan', 'plugin_jam', 'overtime_jam']) + [
            'lines' => $order->lines()->get()->mapWithKeys(fn ($line) => ['record-'.$line->id => $line->only(['id', 'product_id', 'qty_diminta', 'uom'])])->all(),
        ]);
        unset($this->currentOrder);
    }

    public function getSubheading(): ?string
    {
        return 'Isi data pengeluaran, cek preview, lalu simpan outbound.';
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('newOutbound')->label('Outbound baru')->color('primary')
            ->visible(fn () => $this->orderId !== null)->action(fn () => $this->newOrder())];
    }

    public function beginSundry(): void
    {
        $this->sundryOrder();
        $this->dismissSundry();
        $this->sundryData = ['rate_card_id' => null, 'quantity' => 1, 'occurred_on' => today()->toDateString()];
        $this->sundryRequestToken = (string) Str::uuid();
        $this->showSundryForm = true;
        $this->sundryDetailsOpen = true;
    }

    public function dismissSundry(): void
    {
        $this->resetValidation(['sundryData.rate_card_id', 'sundryData.quantity', 'sundryData.occurred_on', 'sundryData.request_token']);
        $this->showSundryForm = false;
        $this->sundryRequestToken = null;
        $this->sundryData = [];
    }

    public function saveSundry(): void
    {
        $order = $this->sundryOrder();
        // An already-completed or dismissed form must not create another charge.
        if (! $this->sundryRequestToken) {
            return;
        }
        try {
            app(SundryChargeService::class)->add($order,
                array_replace($this->sundryData, ['request_token' => $this->sundryRequestToken]), auth()->user());
        } catch (ValidationException $error) {
            throw ValidationException::withMessages(collect($error->errors())
                ->mapWithKeys(fn ($messages, $key) => ['sundryData.'.$key => $messages])->all());
        }
        unset($this->currentOrder);
        $this->dismissSundry();
        $this->sundryDetailsOpen = true;
        Notification::make()->title('Sundries ditambahkan')->success()->send();
    }

    private function isPrimaryLine(Forms\Components\Component $component): bool
    {
        return $component->getContainer()->getStatePath() === 'data.lines.'.array_key_first($this->data['lines'] ?? []);
    }

    private static function requestedQuantity($quantity, ?string $unit): string
    {
        if (! is_numeric($quantity) || (float) $quantity <= 0) {
            return '—';
        }

        return rtrim(rtrim(number_format((float) $quantity, 2, ',', '.'), '0'), ',').' '.match ($unit) {
            'dus' => 'dus', 'kg' => 'kg', 'ton' => 'ton', default => '',
        };
    }

    #[Computed]
    public function dispatchPreview(): array
    {
        $lines = collect($this->data['lines'] ?? []);
        $products = Product::whereIn('id', $lines->pluck('product_id')->filter()->unique())->get()->keyBy('id');
        $items = $lines->map(fn (array $line) => [
            'code' => $products->get($line['product_id'] ?? null)?->kode,
            'name' => $products->get($line['product_id'] ?? null)?->deskripsi,
            'quantity' => self::requestedQuantity($line['qty_diminta'] ?? null, $line['uom'] ?? null),
        ])->filter(fn (array $line) => filled($line['code']))->values();
        $totals = $lines->filter(fn (array $line) => in_array($line['uom'] ?? null, ['dus', 'kg', 'ton'], true))
            ->groupBy('uom')->map(fn ($group, $unit) => self::requestedQuantity($group->sum(fn ($line) => is_numeric($line['qty_diminta'] ?? null) ? (float) $line['qty_diminta'] : 0), $unit))
            ->reject(fn ($quantity) => $quantity === '—');

        return [
            'customer' => Customer::find($this->data['customer_id'] ?? null)?->nama,
            'items' => $items,
            'sku_count' => $products->count(),
            'total' => $totals->isEmpty() ? '—' : $totals->implode(' · '),
        ];
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Section::make('1. Customer & barang')->extraAttributes(['class' => 'wms-dispatch-section wms-dispatch-customer-section'])
                ->columns(['default' => 1, 'sm' => 12])->schema([
                    Forms\Components\Select::make('customer_id')->label('Customer / PT')->required()->searchable()->live()
                        ->columnSpan(['default' => 1, 'sm' => 5])->prefixIcon('heroicon-o-building-office-2', isInline: true)
                        ->options(fn () => Customer::orderBy('nama')->limit(30)->pluck('nama', 'id'))
                        ->getSearchResultsUsing(fn (string $search) => Customer::whereRaw('LOWER(nama) LIKE ?', ['%'.mb_strtolower($search).'%'])->limit(30)->pluck('nama', 'id'))
                        ->getOptionLabelUsing(fn ($value) => Customer::find($value)?->nama)
                        ->disabled(fn () => $this->orderId !== null)->dehydrated(true)
                        ->hintAction(Forms\Components\Actions\Action::make('repeatLastOrder')->label('Ulangi order terakhir')
                            ->visible(fn () => $this->orderId === null)->disabled(fn (Get $get) => blank($get('customer_id')))
                            ->action(fn () => $this->repeatLastOrder()))
                        ->afterStateUpdated(function (Forms\Set $set) {
                            $set('primary_product_id', null);
                            $set('lines', [(string) Str::uuid() => ['product_id' => null, 'qty_diminta' => null, 'uom' => null]]);
                        }),
                    Forms\Components\Select::make('primary_product_id')->label('SKU / Produk')->markAsRequired()->searchable()->live()
                        ->columnSpan(['default' => 1, 'sm' => 7])->prefixIcon('heroicon-o-cube', isInline: true)
                        ->disabled(fn (Get $get) => blank($get('customer_id')) || ($this->currentOrder?->hasConfirmedPicks() ?? false))
                        ->dehydrated(false)
                        ->options(fn (Get $get) => Product::where('customer_id', $get('customer_id'))->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi]))
                        ->getOptionLabelUsing(fn ($value) => ($product = Product::find($value)) ? $product->kode.' — '.$product->deskripsi : null)
                        ->afterStateUpdated(function ($state, Get $get, Forms\Set $set) {
                            $lines = $get('lines') ?: [(string) Str::uuid() => ['qty_diminta' => null]];
                            $key = array_key_first($lines);
                            $lines[$key]['product_id'] = $state;
                            $unit = Product::find($state)?->outboundUnit();
                            if ($unit !== ($lines[$key]['uom'] ?? null)) {
                                $lines[$key]['qty_diminta'] = null;
                            }
                            $lines[$key]['uom'] = $unit;
                            $set('lines', $lines);
                        }),
                ]),
            Forms\Components\Section::make('2. Permintaan pengeluaran')
                ->extraAttributes(['class' => 'wms-dispatch-section wms-dispatch-request-section'])
                ->headerActions([
                    Forms\Components\Actions\Action::make('addRequest')->label('Tambah barang')->button()->color('primary')->size('xs')
                        ->extraAttributes(['class' => 'wms-dispatch-add-item'])
                        ->visible(fn () => ! ($this->currentOrder?->hasConfirmedPicks() ?? false))
                        ->action("mountFormComponentAction('data.lines', 'add')"),
                ])->schema([
                    Forms\Components\Repeater::make('lines')->label('Barang yang akan keluar')->hiddenLabel()->minItems(1)->defaultItems(1)->required()
                        ->extraAttributes(['class' => 'wms-dispatch-lines'])->reorderable(false)->cloneable(false)
                        ->disabled(fn () => $this->currentOrder?->hasConfirmedPicks() ?? false)->dehydrated(true)
                        ->addActionLabel('Tambah barang')->addActionAlignment(Alignment::Start)
                        ->addAction(fn ($action) => $action->extraAttributes(['class' => 'wms-dispatch-native-add']))
                        ->deleteAction(fn ($action) => $action->hidden(fn () => count($this->data['lines'] ?? []) <= 1))
                        ->columns(['default' => 1, 'sm' => 12])->schema([
                            Forms\Components\Hidden::make('id'),
                            Forms\Components\Select::make('product_id')->label('SKU / Produk tambahan')->required()->searchable()->live()->columnSpanFull()
                                ->hidden(fn (Forms\Components\Select $component) => $this->isPrimaryLine($component))->dehydratedWhenHidden()
                                ->options(fn (Get $get) => Product::where('customer_id', $get('../../customer_id'))->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi]))
                                ->afterStateUpdated(function ($state, Get $get, Forms\Set $set) {
                                    $unit = Product::find($state)?->outboundUnit();
                                    if ($unit !== $get('uom')) {
                                        $set('qty_diminta', null);
                                    }
                                    $set('uom', $unit);
                                }),
                            // Keep input state current; Livewire's default debounce only delays the request.
                            Forms\Components\TextInput::make('qty_diminta')->label('Jumlah diminta')->helperText(fn (Get $get) => $this->stockPreview($get('product_id'), $get('../../customer_id'), $get('uom')))->numeric()->minValue(.01)->required()->live()
                                ->extraInputAttributes(fn (Forms\Components\TextInput $component) => ['wire:loading.attr' => 'readonly', 'wire:target' => 'data.primary_product_id,data.customer_id,'.$component->getContainer()->getStatePath().'.product_id'])
                                ->columnSpan(['default' => 1, 'sm' => 5]),
                            Forms\Components\TextInput::make('uom')->label('Satuan')->disabled()->dehydrated()
                                ->suffixIcon('heroicon-o-lock-closed')->placeholder('—')
                                ->columnSpan(['default' => 1, 'sm' => 3]),
                            Forms\Components\Placeholder::make('quantity_preview')->label('Total permintaan')
                                ->columnSpan(['default' => 1, 'sm' => 4])->extraAttributes(['class' => 'wms-dispatch-quantity-preview'])
                                ->content(fn (Get $get) => self::requestedQuantity($get('qty_diminta'), $get('uom'))),
                        ]),
                ]),
            Forms\Components\Section::make('3. Detail pengiriman')->extraAttributes(['class' => 'wms-dispatch-section'])->schema([
                Forms\Components\Grid::make(['default' => 1, 'sm' => 2])->extraAttributes(['class' => 'wms-dispatch-detail-sides'])->schema([
                    Forms\Components\Section::make('Pengiriman')->columnSpan(1)->extraAttributes(['class' => 'wms-dispatch-detail-group'])->schema([
                        Forms\Components\TextInput::make('tujuan')->label('Tujuan pengiriman')->hint('Opsional')->maxLength(255)->live(onBlur: true),
                        Forms\Components\TextInput::make('no_kendaraan')->label('No. kendaraan')->hint('Opsional')->maxLength(255)->live(onBlur: true)
                            ->helperText(fn (Get $get): ?string => blank($get('no_kendaraan')) ? 'Nomor kendaraan belum diisi. Lengkapi sebelum pemuatan.' : null),
                    ]),
                    Forms\Components\Section::make('Layanan tambahan')->columnSpan(1)->extraAttributes(['class' => 'wms-dispatch-detail-group'])->schema([
                        Forms\Components\TextInput::make('plugin_jam')->label('Plug In (jam)')->hint('Opsional')->numeric()->minValue(0)->step(.25)->default(0),
                        Forms\Components\TextInput::make('overtime_jam')->label('Overtime (jam)')->hint('Opsional')->numeric()->minValue(0)->step(.25)->default(0),
                    ]),
                ]),
            ]),
        ]);
    }

    public function save(): void
    {
        $this->renderSaveResult = true;
        $this->saveMessage = null;
        $this->resetValidation();
        try {
            $state = $this->form->getState();
            $state['edit_revision'] = $this->orderRevision;
            $order = app(OutboundDispatchService::class)->save($this->orderId, $state, auth()->user(), $this->dispatchToken);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Outbound belum tersimpan')->body(collect($e->errors())->flatten()->first())->send();
            $lineKeys = array_keys($this->data['lines'] ?? []);
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(function ($messages, $key) use ($lineKeys) {
                $key = preg_replace('/^data\./', '', $key);
                // Filament dehydrates repeater rows as a list but renders fields under their UUIDs.
                $key = preg_replace_callback('/^lines\.(\d+)\./', fn ($match) => 'lines.'.($lineKeys[$match[1]] ?? $match[1]).'.', $key);

                return ['data.'.($key === 'outboundOrderId' ? 'lines' : $key) => $messages];
            })->all());
        } catch (\RuntimeException $e) {
            if (! in_array($e->getMessage(), ['stock-busy', 'stock-context-changed'], true)) {
                throw $e;
            }
            throw ValidationException::withMessages(['data.lines' => 'Stok sedang diproses atau berubah. Coba simpan kembali.']);
        }
        $this->loadOrder($order);
        $this->updatedData();
        $this->saveMessage = 'Outbound '.$order->no.' tersimpan. '.(! $order->dock_finalization
            ? 'Detail transaksi lama diperbarui.'
            : ($order->status === 'selesai' ? 'Pengeluaran selesai.' : $order->picks()->whereNull('picked_at')->count().' tugas tersedia di Forklift → Pengambilan.'));
        Notification::make()->success()->title('Outbound '.$order->no.' tersimpan')->body(! $order->dock_finalization ? 'Detail transaksi lama tersimpan; alur dan riwayat sebelumnya dipertahankan.' : ($order->status === 'selesai' ? 'Pengeluaran selesai. Detail pengiriman tersimpan.' : 'Alokasi otomatis tersedia pada daftar tugas Forklift.'))->send();
        $this->mountAction('savedOrder');
    }

    public function savedOrderAction(): Action
    {
        return Action::make('savedOrder')->modalHeading('Outbound tersimpan')
            ->modalWidth('2xl')->stickyModalHeader()
            ->modalSubmitAction(false)->modalCancelAction(false)
            ->modalContent(fn () => view('filament.outbound.save-summary', ['order' => $this->currentOrder]));
    }

    public function newOrder(): void
    {
        $this->dismissSundry();
        $this->sundryDetailsOpen = false;
        $this->resetMountedActionProperties();
        $this->lastLabel = null;
        $this->renderSaveResult = true;
        $this->orderId = null;
        $this->orderRevision = null;
        $this->dispatchToken = (string) Str::uuid();
        unset($this->currentOrder);
        $this->form->fill([]);
        $this->resetValidation();
        $this->updatedData();
    }

    public function stockPreview($productId, $customerId, $unit): string
    {
        if ($productId && ! $unit) {
            return 'Lengkapi satuan SKU di Master Data Produk.';
        }
        if (! $productId || ! $customerId || ! in_array($unit, ['dus', 'kg', 'ton'], true)
            || ! Product::whereKey($productId)->where('customer_id', $customerId)->where('is_temporary', false)->exists()) {
            return 'Pilih SKU untuk melihat stok tersedia.';
        }
        $zoned = $this->currentOrder?->zoned_workflow ?? OutboundDispatchService::usesZonedWorkflowForNewOrder();
        $quantity = app(FifoService::class)->availableQuantity((int) $customerId, (int) $productId, $unit, $zoned);

        return 'Stok siap dialokasikan: '.($quantity > 0 ? self::requestedQuantity($quantity, $unit) : '0 '.$unit).'.';
    }

    public function repeatLastOrder(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->orderId) {
            return;
        }
        $customerId = (int) ($this->data['customer_id'] ?? 0);
        $last = OutboundOrder::where('customer_id', $customerId)->with('lines.product')->latest('tanggal')->latest('id')->first();
        if (! $last) {
            Notification::make()->warning()->title('Belum ada order sebelumnya untuk customer ini')->send();

            return;
        }
        $lines = $last->lines->filter(fn ($line) => $line->product && ! $line->product->is_temporary && $line->product->customer_id === $customerId);
        if ($lines->isEmpty()) {
            Notification::make()->warning()->title('Order terakhir belum mempunyai SKU lengkap')->send();

            return;
        }
        $this->fillDraft(['customer_id' => $customerId, 'tujuan' => $last->tujuan, 'no_kendaraan' => $last->no_kendaraan,
            'primary_product_id' => $lines->first()->product_id, 'plugin_jam' => 0, 'overtime_jam' => 0,
            'lines' => $lines->mapWithKeys(fn ($line) => [(string) Str::uuid() => $line->only(['product_id', 'qty_diminta', 'uom'])])->all()]);
        $this->dispatchToken = (string) Str::uuid();
        $this->updatedData();
        Notification::make()->success()->title('Order terakhir disalin. Periksa jumlah, kendaraan, dan stok sebelum menyimpan.')->send();
    }
}

<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ManagesOrderSundries;
use App\Models\Customer;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\Product;
use App\Services\AdminDockService;
use App\Services\FifoService;
use App\Services\OutboundDispatchService;
use App\Services\PdaPickService;
use App\Services\PickOverrideService;
use App\Services\StockEligibilityService;
use App\UserRole;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Alignment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class OutboundWork extends Page implements Forms\Contracts\HasForms
{
    use Forms\Concerns\InteractsWithForms;
    use ManagesOrderSundries;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $title = 'Outbound';

    protected static string $view = 'filament.pages.outbound-work';

    protected array $extraBodyAttributes = ['class' => 'wms-outbound-screen wms-inbound-screen wms-outbound-work-screen'];

    public ?array $data = [];

    #[Locked]
    public ?int $orderId = null;

    #[Locked]
    public string $dispatchToken = '';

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
            $this->form->fill($draft['data'] ?? []);
        }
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
        $this->form->fill($order->only(['customer_id', 'tujuan', 'no_kendaraan', 'plugin_jam', 'overtime_jam']) + [
            'lines' => $order->lines()->get()->mapWithKeys(fn ($line) => ['record-'.$line->id => $line->only(['id', 'product_id', 'qty_diminta', 'uom'])])->all(),
        ]);
        unset($this->currentOrder);
    }

    #[Computed]
    public function currentOrder(): ?OutboundOrder
    {
        return $this->orderId ? OutboundOrder::with(['sundryCharges', 'customer', 'lines.product', 'picks.cage.cageAsset', 'picks.cage.location', 'picks.outboundLine.product', 'picks.latestIssue', 'picks.gateoutBy'])->find($this->orderId) : null;
    }

    public function getSubheading(): ?string
    {
        return 'Isi data pengeluaran, cek preview, lalu simpan outbound.';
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
                            $set('lines', [(string) Str::uuid() => ['product_id' => null, 'qty_diminta' => null, 'uom' => 'dus']]);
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
                            $unit = Product::find($state)?->uom;
                            $lines[$key]['uom'] = in_array($unit, ['kg', 'ton'], true) ? $unit : 'dus';
                            $set('lines', $lines);
                        }),
                ]),
            Forms\Components\Section::make('2. Permintaan pengeluaran')->extraAttributes(['class' => 'wms-dispatch-section'])->schema([
                Forms\Components\Repeater::make('lines')->label('Barang yang akan keluar')->hiddenLabel()->minItems(1)->defaultItems(1)->required()
                    ->extraAttributes(['class' => 'wms-dispatch-lines'])->reorderable(false)->cloneable(false)
                    ->disabled(fn () => $this->currentOrder?->hasConfirmedPicks() ?? false)->dehydrated(true)
                    ->addActionLabel('Tambah barang')->addActionAlignment(Alignment::Start)
                    ->addAction(fn ($action) => $action->color('gray')->outlined())
                    ->deleteAction(fn ($action) => $action->hidden(fn () => count($this->data['lines'] ?? []) <= 1))
                    ->columns(['default' => 1, 'sm' => 12])->schema([
                        Forms\Components\Hidden::make('id'),
                        Forms\Components\Select::make('product_id')->label('SKU / Produk tambahan')->required()->searchable()->live()->columnSpanFull()
                            ->hidden(fn (Forms\Components\Select $component) => $this->isPrimaryLine($component))->dehydratedWhenHidden()
                            ->options(fn (Get $get) => Product::where('customer_id', $get('../../customer_id'))->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi]))
                            ->afterStateUpdated(function ($state, Forms\Set $set) {
                                $set('uom', in_array(Product::find($state)?->uom, ['kg', 'ton'], true) ? Product::find($state)->uom : 'dus');
                            }),
                        Forms\Components\TextInput::make('qty_diminta')->label('Jumlah diminta')->helperText(fn (Get $get) => $this->stockPreview($get('product_id'), $get('../../customer_id'), $get('uom')))->numeric()->minValue(.01)->required()->live(debounce: 500)
                            ->extraInputAttributes(fn (Forms\Components\TextInput $component) => ['wire:loading.attr' => 'readonly', 'wire:target' => 'data.primary_product_id,data.customer_id,'.$component->getContainer()->getStatePath().'.product_id'])
                            ->columnSpan(['default' => 1, 'sm' => 5]),
                        Forms\Components\Select::make('uom')->label('Satuan')->options(['dus' => 'Dus', 'kg' => 'Kg', 'ton' => 'Ton'])->default('dus')->required()->live()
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
            $order = app(OutboundDispatchService::class)->save($this->orderId, $state, auth()->user(), $this->dispatchToken);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Outbound belum tersimpan')->body(collect($e->errors())->flatten()->first())->send();
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(function ($messages, $key) {
                $key = preg_replace('/^data\./', '', $key);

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
    }

    public function newOrder(): void
    {
        $this->lastLabel = null;
        $this->renderSaveResult = true;
        $this->orderId = null;
        $this->dispatchToken = (string) Str::uuid();
        unset($this->currentOrder);
        $this->form->fill([]);
        $this->resetValidation();
        $this->updatedData();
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

                return [
                    Forms\Components\Select::make('mode')->label('Tindakan')->options($pick->room_prepared_at ? ['resolve' => 'Kendala selesai, lanjut pengiriman'] : ($hasIssue ? ['resolve' => 'Kendala selesai, lanjut cage yang sama', 'replace' => 'Ganti cage dengan alasan'] : ['replace' => 'Ganti cage dengan alasan']))->default($hasIssue ? 'resolve' : 'replace')->live()->required(),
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
                unset($this->currentOrder);
                Notification::make()->success()->title('Penanganan tugas dicatat')->send();
            });
    }

    public function stockPreview($productId, $customerId, $unit): string
    {
        if (! $productId || ! $customerId || ! in_array($unit, ['dus', 'kg', 'ton'], true)
            || ! Product::whereKey($productId)->where('customer_id', $customerId)->where('is_temporary', false)->exists()) {
            return 'Pilih SKU untuk melihat stok tersedia.';
        }
        $quantity = app(FifoService::class)->availableQuantity((int) $customerId, (int) $productId, $unit);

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
        $this->form->fill(['customer_id' => $customerId, 'tujuan' => $last->tujuan, 'no_kendaraan' => $last->no_kendaraan,
            'primary_product_id' => $lines->first()->product_id, 'plugin_jam' => 0, 'overtime_jam' => 0,
            'lines' => $lines->mapWithKeys(fn ($line) => [(string) Str::uuid() => $line->only(['product_id', 'qty_diminta', 'uom'])])->all()]);
        $this->dispatchToken = (string) Str::uuid();
        $this->updatedData();
        Notification::make()->success()->title('Order terakhir disalin. Periksa jumlah, kendaraan, dan stok sebelum menyimpan.')->send();
    }

    public function weighPartialAction(): Action
    {
        return Action::make('weighPartial')->label('Timbang sebagian')->modalHeading('Timbang sisa cage di bawah')
            ->form(function (array $arguments) {
                $pick = $this->actionPick($arguments);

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

                        return 'Perkiraan keluar '.number_format($expected, 2).' kg (toleransi 10%).'.($actual === null ? '' : ' Hasil timbang: '.number_format($actual, 2).' kg keluar.');
                    }),
                    Forms\Components\Textarea::make('reason')->label('Alasan selisih berat')->maxLength(1000)
                        ->helperText('Wajib minimal 5 karakter jika hasil menyimpang lebih dari 10% proporsi dus.'),
                ];
            })->action(function (array $arguments, array $data, Action $action) {
                $pick = $this->performAdminDock($action, fn () => app(AdminDockService::class)->weigh($this->actionPick($arguments), (float) $data['cartons'], (float) $data['gross_remaining'], $data['barcode'], $data['reason'] ?? null, auth()->user()));
                $cage = $pick->cage;
                $this->lastLabel = ['code' => $cage->cage_id, 'receipt_number' => $cage->receipt_number,
                    'url' => route('inbound-cages.label', $cage), 'pdf_url' => route('inbound-cages.label', ['cage' => $cage, 'download' => 1])];
                $this->dispatch('outbound-label-requested', url: route('inbound-cages.label', ['cage' => $cage, 'revision' => $cage->label_revision]), componentId: $this->getId());
                Notification::make()->success()->title('Timbang tersimpan; sisa cage masuk antrean peletakan kembali')
                    ->body('Label sisa disiapkan untuk dicetak. Barang keluar belum dikonfirmasi muat; gunakan nomor order saat dimuat.')->send();
            });
    }

    public function confirmLoadingAction(): Action
    {
        return Action::make('confirmLoading')->label('Konfirmasi muat')->modalHeading('Konfirmasi barang sudah dimuat ke truk')
            ->form(function (array $arguments) {
                $pick = $this->actionPick($arguments);

                return [Forms\Components\TextInput::make('identifier')->label($pick->admin_weighed_at ? 'Scan / ketik nomor order' : 'Scan cage')
                    ->helperText($pick->admin_weighed_at ? $pick->outboundOrder->no.' · barang keluar tanpa cage.' : 'Pindai saat cage utuh dimuat ke truk.')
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
            $prefix = $this->getMountedActionForm()->getStatePath().'.';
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
        unset($this->currentOrder);

        return $result;
    }

    public function releasePdaAction(): Action
    {
        return Action::make('releasePda')->label('Lepaskan kunci PDA')->modalHeading('Lepaskan kunci tugas')->modalDescription('Pastikan operator tidak memiliki kiriman offline untuk tugas ini.')->modalWidth('lg')
            ->authorize(fn () => auth()->user()->role === UserRole::SUPERVISOR)
            ->form([Forms\Components\Textarea::make('reason')->label('Alasan')->required()->minLength(5)->maxLength(1000)])
            ->action(function (array $arguments, array $data) {
                app(PdaPickService::class)->release($this->actionPick($arguments), auth()->user(), $data['reason']);
                unset($this->currentOrder);
                Notification::make()->success()->title('Kunci tugas dilepas')->send();
            });
    }
}

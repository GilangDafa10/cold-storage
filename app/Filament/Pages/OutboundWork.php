<?php

namespace App\Filament\Pages;

use App\Models\Customer;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\Product;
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
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class OutboundWork extends Page implements Forms\Contracts\HasForms
{
    use Forms\Concerns\InteractsWithForms;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $title = 'Outbound';

    protected static string $view = 'filament.pages.outbound-work';

    protected array $extraBodyAttributes = ['class' => 'wms-outbound-screen wms-inbound-screen'];

    public ?array $data = [];

    #[Locked]
    public ?int $orderId = null;

    #[Locked]
    public string $dispatchToken = '';

    #[Locked]
    public ?string $saveMessage = null;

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
        return $this->orderId ? OutboundOrder::with(['customer', 'lines.product', 'picks.cage.cageAsset', 'picks.cage.location', 'picks.outboundLine.product', 'picks.latestIssue', 'picks.gateoutBy'])->find($this->orderId) : null;
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Permintaan pengeluaran')->schema([
                Forms\Components\Select::make('customer_id')->label('Pelanggan / PT')->required()->searchable()->live()
                    ->options(fn () => Customer::orderBy('nama')->limit(30)->pluck('nama', 'id'))
                    ->getSearchResultsUsing(fn (string $search) => Customer::whereRaw('LOWER(nama) LIKE ?', ['%'.mb_strtolower($search).'%'])->limit(30)->pluck('nama', 'id'))
                    ->getOptionLabelUsing(fn ($value) => Customer::find($value)?->nama)
                    ->disabled(fn () => $this->orderId !== null)->dehydrated(true)
                    ->afterStateUpdated(fn (Forms\Set $set) => $set('lines', [['product_id' => null, 'qty_diminta' => null, 'uom' => 'dus']])),
                Forms\Components\Repeater::make('lines')->label('Barang yang akan keluar')->minItems(1)->defaultItems(1)->required()
                    ->disabled(fn () => $this->currentOrder?->hasConfirmedPicks() ?? false)->dehydrated(true)
                    ->addActionLabel('Tambah barang')->columns(['default' => 1, 'sm' => 4])->schema([
                        Forms\Components\Hidden::make('id'),
                        Forms\Components\Select::make('product_id')->label('SKU / Produk')->required()->searchable()->live()->columnSpan(['default' => 1, 'sm' => 2])
                            ->options(fn (Get $get) => Product::where('customer_id', $get('../../customer_id'))->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi]))
                            ->afterStateUpdated(function ($state, Forms\Set $set) {
                                $set('uom', in_array(Product::find($state)?->uom, ['kg', 'ton'], true) ? Product::find($state)->uom : 'dus');
                            }),
                        Forms\Components\TextInput::make('qty_diminta')->label('Jumlah')->numeric()->minValue(.01)->required(),
                        Forms\Components\Select::make('uom')->label('Satuan')->options(['dus' => 'Dus', 'kg' => 'Kg', 'ton' => 'Ton'])->default('dus')->required(),
                    ]),
            ])->description('Simpan untuk memilih cage dan menyiapkan tugas Forklift secara otomatis.'),
            Forms\Components\Section::make('Detail pengiriman & layanan')->collapsed()->collapsible()->columns(2)->schema([
                Forms\Components\TextInput::make('tujuan')->label('Tujuan')->maxLength(255),
                Forms\Components\TextInput::make('no_kendaraan')->label('No. Kendaraan')->maxLength(255),
                Forms\Components\TextInput::make('plugin_jam')->label('Plug In (jam)')->numeric()->minValue(0)->step(.25)->default(0),
                Forms\Components\TextInput::make('overtime_jam')->label('Overtime (jam)')->numeric()->minValue(0)->step(.25)->default(0),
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
            ->authorize(fn (array $arguments) => ! $this->actionPick($arguments)->picked_at)
            ->form([
                Forms\Components\Select::make('mode')->label('Tindakan')->options(fn () => $this->actionPick($this->getMountedAction()?->getArguments() ?? [])->issues()->whereNull('resolved_at')->exists() ? ['resolve' => 'Kendala selesai, lanjut cage yang sama', 'replace' => 'Ganti cage dengan alasan'] : ['replace' => 'Ganti cage dengan alasan'])->default(fn () => $this->actionPick($this->getMountedAction()?->getArguments() ?? [])->issues()->whereNull('resolved_at')->exists() ? 'resolve' : 'replace')->live()->required(),
                Forms\Components\Select::make('cage_id')->label('Cage pengganti')->searchable()
                    ->options(fn () => app(PickOverrideService::class)->candidates($this->actionPick($this->getMountedAction()?->getArguments() ?? []))->get()->filter(fn ($c) => ! app(StockEligibilityService::class)->pickBlockReason($c))->mapWithKeys(fn ($c) => [$c->id => $c->cage_id.' · '.$c->location?->kode]))
                    ->visible(fn (Get $get) => $get('mode') === 'replace')->required(fn (Get $get) => $get('mode') === 'replace'),
                Forms\Components\Textarea::make('reason')->label('Catatan penanganan')->required()->minLength(5)->maxLength(1000),
            ])->action(function (array $arguments, array $data) {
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

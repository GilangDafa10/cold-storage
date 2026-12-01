<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ManagesOrderSundries;
use App\Filament\Resources\CageResource;
use App\Filament\Support\InboundCageForm;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Rules\ContainerNumber;
use App\Services\BarcodeService;
use App\Services\CageLookupService;
use App\Services\FloorLaneService;
use App\Services\InboundIntakeService;
use App\Services\InboundStoragePlanService;
use App\Services\LocationSuggestionService;
use App\Services\MasterDataIdentity;
use App\Services\OperationalDataQuery;
use App\Services\PdaPutawayService;
use App\Services\SundryChargeService;
use App\Services\TareCalculatorService;
use App\Services\TemporarySkuService;
use App\UserRole;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class InboundWork extends Page implements Forms\Contracts\HasForms
{
    use ManagesOrderSundries;

    #[Locked]
    public ?string $acceptedCageCode = null;

    #[Locked]
    public array $acceptedScanCodes = [];

    #[Locked]
    public ?string $scanError = null;

    use Forms\Concerns\InteractsWithForms {
        unmountFormComponentAction as protected unmountIntakeFormComponentAction;
    }

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $title = 'Inbound';

    protected static string $view = 'filament.pages.inbound-work';

    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen wms-inbound-work-screen'];

    public function getHeader(): ?View
    {
        return view('filament.inbound.header');
    }

    public ?array $data = [];

    public array $sundryData = [];

    #[Locked]
    public ?string $sundryRequestToken = null;

    public bool $showSundryForm = false;

    public bool $sundryDetailsOpen = false;

    public bool $skuReminderOpen = false;

    #[Locked]
    public int $skuReminderPage = 1;

    public ?string $destinationRoom = null;

    public string $destinationFormat = 'new';

    public ?string $destinationRow = null;

    public ?string $destinationGroup = null;

    #[Locked]
    public ?int $suggestedLocationId = null;

    #[Locked]
    public ?int $orderId = null;

    #[Locked]
    public ?int $lastCageId = null;

    #[Locked]
    public ?int $preparedNextAfterId = null;

    #[Locked]
    public bool $preparedSameGoods = true;

    #[Locked]
    public string $intakeToken = '';

    #[Locked]
    public string $customerSearch = '';

    #[Locked]
    public string $productSearch = '';

    // Reused while Filament builds dynamic sections; refreshed on every request.
    private array $intakeCustomers = [];

    private array $intakePricingTypes = [];

    #[Locked]
    public ?int $correctionCageId = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->is_active && (auth()->user()?->role?->canAccessBackOffice() ?? false);
    }

    public function boot(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $orderId = request()->integer('order') ?: null;
        if ($cageId = request()->integer('cage')) {
            $cage = Cage::findOrFail($cageId);
            Gate::authorize('view', $cage);
            abort_if($orderId && $orderId !== $cage->inbound_id, 404);
            $orderId = $cage->inbound_id;
            $this->correctionCageId = $cage->id;
        }
        $draft = session($this->draftKey(), []);
        if ($orderId) {
            $order = InboundOrder::findOrFail($orderId);
            Gate::authorize('update', $order);
            $this->orderId = $order->id;
            $this->form->fill(['customer_id' => $order->customer_id, 'stock_status' => 'Normal', 'supplier' => $order->supplier, 'container_no' => $order->container_no, 'truck_plate' => $order->truck_plate, 'customer_delivery_note_no' => $order->customer_delivery_note_no, 'asn_no' => $order->asn_no, 'handling_billing_timing' => $order->handling_billing_timing, 'plugin_jam' => $order->plugin_jam, 'overtime_jam' => $order->overtime_jam, 'pricing_type_id' => $order->customer?->default_pricing_type_id, 'storage_plans' => $order->storage_plans ?? []]);
        } else {
            $this->orderId = $draft['order_id'] ?? null;
            if ($this->orderId && ! InboundOrder::whereKey($this->orderId)->exists()) {
                $this->orderId = null;
            }
            $this->form->fill($draft['data'] ?? ['stock_status' => 'Normal']);
            if ($order = $this->orderId ? InboundOrder::with('sundryCharges')->find($this->orderId) : null) {
                foreach (['customer_id', 'supplier', 'container_no', 'truck_plate', 'customer_delivery_note_no', 'asn_no', 'handling_billing_timing', 'plugin_jam', 'overtime_jam'] as $field) {
                    $this->data[$field] = $order->$field;
                }
            }
        }
        $this->fillCorrectionData();
        $this->data['untagged_owner'] ??= 'kent';
        if (filled($this->data['cage_asset_kode'] ?? null)) {
            $this->acceptedCageCode = trim($this->data['cage_asset_kode']);
            $asset = app(CageLookupService::class)->findAsset($this->acceptedCageCode);
            $this->acceptedScanCodes = $asset ? array_unique([$asset->kode, $asset->barcode]) : [$this->acceptedCageCode];
        }
        $this->intakeToken = (string) Str::uuid();
        if ($orderId || ! $this->rerouteIncompatibleLane()) {
            $this->syncDestinationSelectors();
        }
    }

    public function getHeading(): string
    {
        return $this->correctionCage ? 'Inbound · '.$this->correctionCage->cage_id : 'Inbound';
    }

    public function getSubheading(): string
    {
        if ($this->correctionCageId) {
            $orderNumber = $this->currentOrder?->no;

            return $orderNumber ? "Koreksi data cage untuk order {$orderNumber}." : 'Koreksi data penerimaan cage.';
        }

        return 'Isi data penerimaan, cek label, lalu simpan dan cetak.';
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

    public function correctionActions(): ActionGroup
    {
        return ActionGroup::make([
            Action::make('backToInboundData')->grouped()->label('Kembali ke Daftar')->icon('heroicon-o-list-bullet')
                ->url(InboundData::getUrl()),
            $this->releasePutawayAction->grouped(),
            $this->deletePendingCageAction->grouped(),
        ])->livewire($this)->label('Tindakan lainnya')->icon('heroicon-m-ellipsis-horizontal')->color('gray')
            ->dropdownPlacement('bottom-end')->extraAttributes(['class' => 'wms-correction-menu-trigger']);
    }

    public function hydrate(): void
    {
        if (filled($this->data['planned_location_id'] ?? null)) {
            $this->syncDestinationSelectors();
        }
    }

    private function draftKey(): string
    {
        return 'inbound.work.'.auth()->id();
    }

    public function unmountFormComponentAction(bool $shouldCancelParentActions = true, bool $shouldCloseModal = true): void
    {
        $path = $this->getMountedFormComponentActionForm()?->getStatePath();
        $this->unmountIntakeFormComponentAction($shouldCancelParentActions, $shouldCloseModal);
        if (filled($path)) {
            // Clear the closed modal, preserving errors on the intake form.
            foreach (array_keys($this->getErrorBag()->messages()) as $key) {
                if (str_starts_with($key, $path.'.')) {
                    $this->resetValidation($key);
                }
            }
        }
    }

    #[Computed]
    public function correctionCage(): ?Cage
    {
        if (! $this->correctionCageId) {
            return null;
        }
        $cage = Cage::withInboundWeight()->with(['cageAsset.palletType', 'product', 'location', 'plannedLocation'])->where('inbound_id', $this->orderId)->find($this->correctionCageId);
        if ($cage) {
            Gate::authorize('view', $cage);
        }

        return $cage;
    }

    public function correctCageAction(): Action
    {
        abort_unless($this->correctionCage, 404);

        return CageResource::editCageAction(Action::make('correctCage')->record(fn () => $this->correctionCage), withReason: true)
            ->button()->extraAttributes([])->slideOver(false)->modalWidth('lg')
            ->extraModalWindowAttributes(['class' => 'wms-inbound-correction-modal'])
            ->modalHeading('Ubah detail barang')->modalDescription(fn () => $this->correctionCage?->cage_id.' · '.$this->currentOrder?->no)
            ->modalCancelAction(null)->modalCancelActionLabel('Batal')->modalFooterActionsAlignment('end')
            ->modalFooterActions(fn (Action $action) => [$action->getModalCancelAction(), $action->getModalSubmitAction()])
            ->after(fn () => $this->refreshCorrection());
    }

    public function releasePutawayAction(): Action
    {
        return Action::make('releasePutaway')->label('Lepaskan kunci peletakan')
            ->button()->icon('heroicon-o-lock-open')
            ->visible(fn () => auth()->user()->role === UserRole::SUPERVISOR && $this->correctionCage?->putaway_claim_token)
            ->authorize(fn () => auth()->user()->role === UserRole::SUPERVISOR)
            ->modalDescription('Pastikan operator berhenti menangani cage, tidak ada hasil offline yang belum disinkronkan, dan kondisi fisik sudah diperiksa. Kiriman dengan kunci lama akan ditolak setelah pelepasan.')
            ->form([
                Forms\Components\Hidden::make('expected_claim_token')->default(fn () => $this->correctionCage?->putaway_claim_token)->required()->rules(['uuid']),
                Forms\Components\Textarea::make('reason')->label('Alasan')->required()->minLength(5)->maxLength(1000),
                Forms\Components\Checkbox::make('physical_verified')->label('Operator sudah berhenti; kondisi fisik dan antrean offline sudah diperiksa.')->accepted(),
            ])
            ->action(function (array $data) {
                $cage = $this->correctionCage;
                abort_unless($cage, 404);
                app(PdaPutawayService::class)->release($cage, auth()->user(), $data['reason'], $data['expected_claim_token']);
                unset($this->correctionCage);
                Notification::make()->success()->title('Kunci peletakan dilepas')->send();
            });
    }

    public function deletePendingCageAction(): Action
    {
        abort_unless($this->correctionCage, 404);

        return CageResource::deleteCageAction(Action::make('deletePendingCage')->record(fn () => $this->correctionCage), withReason: true)
            ->button()->extraAttributes([])
            ->after(function () {
                if ($this->lastCageId === $this->correctionCageId) {
                    $this->lastCageId = null;
                }
                $this->correctionCageId = null;
                $this->refreshCorrection();
                $this->form->fill(array_replace($this->data, array_fill_keys([
                    'cage_asset_kode', 'untagged_pallet_type_id', 'gross_kg', 'tare_kg',
                    'jumlah_dus', 'lot_no', 'expiry_date', 'planned_location_id',
                ], null), ['stock_status' => 'Normal', 'untagged_pallet' => false]));
                $this->syncDestinationSelectors();
            });
    }

    private function refreshCorrection(): void
    {
        unset($this->correctionCage, $this->currentOrder, $this->lastCage, $this->labelPreview, $this->locationData);
        $this->fillCorrectionData();
    }

    private function fillCorrectionData(): void
    {
        if (! ($cage = $this->correctionCage)) {
            return;
        }

        $this->form->fill(array_replace($this->data ?? [], [
            'customer_id' => $cage->customer_id,
            'product_id' => $cage->product_id,
            'cage_asset_kode' => $cage->cage_id,
            'untagged_pallet' => (bool) $cage->cageAsset?->is_untagged_pallet,
            'untagged_pallet_type_id' => $cage->pallet_type_id,
            'untagged_owner' => $cage->cageAsset?->owner_customer_id ? 'customer' : 'kent',
            'gross_kg' => $cage->inbound_gross_kg,
            'tare_kg' => $cage->tare_kg,
            'jumlah_dus' => $cage->jumlah_dus_awal,
            'lot_no' => $cage->lot_no,
            'expiry_date' => $cage->expiry_date?->toDateString(),
            'stock_status' => $cage->stock_status,
            'pricing_type_id' => $cage->pricing_type_id,
            'planned_location_id' => $cage->location_id ?? $cage->planned_location_id,
        ]));
    }

    public function updatedData(): void
    {
        if ($this->correctionCageId) {
            return;
        }
        if ($this->getErrorBag()->has('data.weight_variance_reason')) {
            $field = $this->form->getFlatFields(withHidden: true)['weight_variance_reason'] ?? null;
            $reasonLength = mb_strlen(trim((string) ($this->data['weight_variance_reason'] ?? '')));
            if ($field && (! InboundCageForm::weightCheck($field->getGetCallback())['outside']
                || ($reasonLength >= 5 && $reasonLength <= 1000))) {
                $this->resetValidation('data.weight_variance_reason');
            }
        }
        session()->put($this->draftKey(), ['order_id' => $this->orderId, 'data' => $this->data]);
    }

    private function validateContainerInput(): void
    {
        $this->resetValidation('data.container_no');
        if ($this->orderId !== null) {
            return;
        }
        $validator = validator(['container_no' => $this->data['container_no'] ?? null], [
            'container_no' => ['nullable', 'string', 'max:255', new ContainerNumber],
        ]);
        if ($validator->fails()) {
            // Keep other batched inputs and unrelated validation messages intact.
            $this->addError('data.container_no', $validator->errors()->first('container_no'));
        }
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->disabled(fn () => $this->correctionCageId !== null)->schema([
            Forms\Components\Section::make('1. Data truk')->id('inbound-truck-step')
                ->view('filament.inbound.foldable-section')
                ->description(fn (Get $get) => new HtmlString(view('filament.inbound.step-summary', [
                    'step' => 'truck', 'customerName' => $this->intakeCustomer($get('customer_id'))?->nama,
                    'plate' => $get('truck_plate'),
                ])->render()))
                ->extraAttributes(['class' => 'wms-intake-section wms-intake-customer-section wms-intake-foldable'])->columns(['default' => 1, 'sm' => 12])->schema([
                    Forms\Components\Select::make('customer_id')->label('Customer / PT')->placeholder('Pilih customer / PT')->required()->searchable()->live()
                        ->columnSpan(['default' => 1, 'sm' => 5])->disabled(fn () => $this->orderId !== null)->dehydrated(true)
                        ->extraFieldWrapperAttributes(['class' => 'wms-intake-master-field'])
                        ->prefixIcon('heroicon-o-building-office-2', isInline: true)
                        ->selectablePlaceholder(false)->searchPrompt('Cari nama customer…')
                        ->options(fn () => Customer::orderBy('nama')->limit(30)->pluck('nama', 'id'))
                        ->getOptionLabelUsing(fn ($value) => $this->intakeCustomer($value)?->nama)
                        ->getSearchResultsUsing(function (string $search) {
                            $this->customerSearch = $search;

                            return Customer::where(fn ($q) => $q->whereRaw("LOWER(REPLACE(REPLACE(nama, '.', ''), ' ', '')) LIKE ?", ['%'.mb_strtolower(str_replace(['.', ' '], '', $search)).'%'])->orWhereRaw('LOWER(kode) LIKE ?', ['%'.mb_strtolower($search).'%']))
                                ->limit(30)->pluck('nama', 'id');
                        })
                        ->afterStateUpdated(function (Forms\Set $set, $state, $old) {
                            if ((string) $state === (string) $old) {
                                return;
                            }
                            if ($this->orderId && InboundOrder::whereKey($this->orderId)->value('customer_id') != $state) {
                                $this->orderId = null;
                            }
                            $this->intakeToken = (string) Str::uuid();
                            $set('product_id', null);
                            $set('storage_plans', []);
                            $set('planned_location_id', null);
                            $this->destinationRoom = $this->destinationRow = $this->destinationGroup = null;
                            $this->suggestedLocationId = null;
                            $this->resetErrorBag('data.planned_location_id');
                            $customer = $this->intakeCustomer($this->data['customer_id'] ?? null);
                            $set('handling_billing_timing', $customer?->handling_billing_timing ?? 'first_invoice');
                            $set('pricing_type_id', $this->defaultStoragePricingType($customer));
                        })
                        ->createOptionForm(fn () => $this->customerCreateFields())
                        ->createOptionUsing(fn (array $data, Form $form) => $this->createOption($data, $form, 'customer'))
                        ->createOptionAction(fn ($action) => $action->label('Tambah Pelanggan')->modalHeading('Tambah Pelanggan')->color('primary')
                            ->extraAttributes(['class' => 'wms-intake-create-master'])
                            ->authorize(fn () => auth()->user()->canCreateOperationalMaster())),
                    Forms\Components\Select::make('product_id')->label('SKU / Produk')->placeholder('Pilih SKU / produk')->required()->searchable()->live()
                        ->columnSpan(['default' => 1, 'sm' => 7])
                        ->extraFieldWrapperAttributes(['class' => 'wms-intake-master-field'])
                        ->prefixIcon('heroicon-o-cube', isInline: true)
                        ->selectablePlaceholder(false)->searchPrompt('Cari kode atau nama produk…')
                        ->disabled(fn (Get $get) => blank($get('customer_id')))
                        ->options(fn (Get $get) => Product::where('customer_id', $get('customer_id'))->limit(30)->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi]))
                        ->getOptionLabelUsing(fn ($value) => ($p = Product::find($value)) ? $p->kode.' — '.$p->deskripsi : null)
                        ->getSearchResultsUsing(function (string $search, Get $get) {
                            $this->productSearch = $search;

                            return Product::where('customer_id', $get('customer_id'))->where(fn ($q) => $q->whereRaw('LOWER(kode) LIKE ?', ['%'.mb_strtolower($search).'%'])->orWhereRaw('LOWER(deskripsi) LIKE ?', ['%'.mb_strtolower($search).'%']))
                                ->limit(30)->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi]);
                        })
                        ->hintAction(Forms\Components\Actions\Action::make('temporarySku')->label('SKU belum diketahui')->button()->color('gray')->size('xs')
                            ->extraAttributes(['class' => 'wms-intake-temporary-sku'])
                            ->disabled(fn (Get $get) => $this->correctionCageId !== null || blank($get('customer_id')))
                            ->action(function (Forms\Set $set, Get $get) {
                                $product = app(TemporarySkuService::class)->forCustomer((int) $get('customer_id'), auth()->user());
                                $set('product_id', $product->id);
                                $this->afterSkuSelection();
                            }))
                        ->afterStateUpdated(fn () => $this->afterSkuSelection())
                        ->createOptionForm(fn () => $this->productCreateFields())
                        ->createOptionUsing(fn (array $data, Form $form) => $this->createOption($data, $form, 'product'))
                        ->createOptionAction(fn ($action) => $action->label('Tambah SKU')->modalHeading('Tambah SKU / Produk')->color('primary')
                            ->extraAttributes(['class' => 'wms-intake-create-master'])
                            ->authorize(fn () => auth()->user()->canCreateOperationalMaster())),
                    Forms\Components\TextInput::make('container_no')->label('Nomor kontainer')->maxLength(255)->live(onBlur: true)
                        ->rules(fn () => $this->orderId === null ? [new ContainerNumber] : [])
                        ->afterStateUpdated(fn () => $this->validateContainerInput())
                        ->helperText('Kosongkan untuk truk tanpa kontainer.')
                        ->readOnly(fn () => $this->orderId !== null)->columnSpan(['default' => 1, 'sm' => 4]),
                    Forms\Components\TextInput::make('truck_plate')->label('Plat truk')->maxLength(50)
                        ->readOnly(fn () => $this->orderId !== null)->columnSpan(['default' => 1, 'sm' => 4]),
                    Forms\Components\TextInput::make('customer_delivery_note_no')->label('Nomor surat jalan customer')->maxLength(255)
                        ->readOnly(fn () => $this->orderId !== null)->columnSpan(['default' => 1, 'sm' => 4]),
                    Forms\Components\Group::make()->columnSpanFull()->columns(['default' => 4])
                        ->extraAttributes(['class' => 'wms-intake-billing-row'])
                        ->schema([
                            Forms\Components\TextInput::make('plugin_jam')->label('Plug-in (jam)')->numeric()->minValue(0)->step(.25)->default(0)->readOnly(fn () => $this->orderId !== null),
                            Forms\Components\TextInput::make('overtime_jam')->label('Lembur (jam)')->numeric()->minValue(0)->step(.25)->default(0)->readOnly(fn () => $this->orderId !== null),
                            Forms\Components\Select::make('handling_billing_timing')->label('Penagihan bongkar muat (BM-KG)')
                                ->options(Customer::HANDLING_TIMINGS)->placeholder('Ikuti pengaturan customer')
                                ->disabled(fn () => $this->orderId !== null)->columnSpan(2),
                        ]),
                    Forms\Components\Repeater::make('storage_plans')->label('Perkiraan cage per SKU')->hiddenLabel()
                        ->view('filament.inbound.storage-plans')
                        ->columnSpanFull()->defaultItems(0)->maxItems(100)->reorderable(false)->addActionLabel('Tambah perkiraan SKU')
                        ->addAction(fn ($action) => $action->iconButton()->icon('heroicon-m-plus')->color('primary')
                            ->extraAttributes(['class' => 'wms-storage-plan-add']))
                        ->extraFieldWrapperAttributes(['class' => 'wms-intake-storage-plan-field'])
                        ->extraAttributes(['class' => 'wms-intake-storage-plans'])
                        ->columns(['default' => 2])->live(debounce: 500)
                        ->afterStateUpdated(fn () => $this->suggestDestination())
                        ->schema([
                            Forms\Components\Select::make('product_id')->label('SKU')->required()->searchable()
                                ->extraFieldWrapperAttributes(['class' => 'wms-storage-plan-input'])
                                ->options(fn () => Product::where('customer_id', $this->data['customer_id'] ?? null)->orderBy('kode')->limit(50)->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi]))
                                ->getSearchResultsUsing(fn (string $search) => Product::where('customer_id', $this->data['customer_id'] ?? null)
                                    ->where(fn ($q) => $q->whereRaw('LOWER(kode) LIKE ?', ['%'.mb_strtolower($search).'%'])->orWhereRaw('LOWER(deskripsi) LIKE ?', ['%'.mb_strtolower($search).'%']))
                                    ->limit(50)->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi]))
                                ->getOptionLabelUsing(fn ($value) => ($p = Product::where('customer_id', $this->data['customer_id'] ?? null)->find($value)) ? $p->kode.' — '.$p->deskripsi : null)
                                ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                ->disabled(fn () => blank($this->data['customer_id'] ?? null)),
                            Forms\Components\TextInput::make('expected_cages')->label('Jumlah cage')->required()->integer()->minValue(1)->maxValue(100000)->suffix('cage')
                                ->extraFieldWrapperAttributes(['class' => 'wms-storage-plan-input']),
                            Forms\Components\ToggleButtons::make('storage_type')->label('Pilihan penyimpanan')->columnSpanFull()
                                ->visible(fn () => config('app.rack_storage_enabled', false))
                                ->options(['auto' => 'Otomatis', 'floor' => 'Lantai', 'rack' => 'Rak'])->default('auto')->required()->inline()
                                ->disableOptionWhen(fn (string $value) => $value === 'rack' && ! app(InboundStoragePlanService::class)->configuredRacks()->exists())
                                ->helperText(fn (Get $get) => app(InboundStoragePlanService::class)->label([
                                    'expected_cages' => $get('expected_cages'), 'storage_type' => $get('storage_type'),
                                ])),
                        ]),
                    Forms\Components\Section::make('Data Truk')
                        ->heading(new HtmlString('Data Truk <span class="wms-truck-details-optional">Opsional</span>'))
                        ->extraAttributes(['class' => 'wms-intake-truck-details'])
                        ->columnSpanFull()->columns(['default' => 1, 'sm' => 2])->schema([
                            Forms\Components\TextInput::make('supplier')->label('Supplier')->maxLength(255)->readOnly(fn () => $this->orderId !== null),
                            Forms\Components\TextInput::make('asn_no')->label('Nomor ASN')->maxLength(255)->readOnly(fn () => $this->orderId !== null),
                        ]),
                ]),
            Forms\Components\Section::make('2. Cage & timbangan')->extraAttributes(['class' => 'wms-intake-section wms-intake-cage-section'])
                ->view('filament.inbound.cage-section')
                ->schema(fn (Get $get) => $this->cageWorkFields($this->intakeCustomer($get('customer_id')))),
            Forms\Components\Section::make('3. Detail barang')->id('inbound-goods-step')
                ->view('filament.inbound.foldable-section')
                ->description(fn (Get $get) => new HtmlString(view('filament.inbound.step-summary', [
                    'step' => 'goods', 'condition' => $get('stock_status'), 'pricingId' => $get('pricing_type_id'),
                    'pricingTypes' => $this->intakeStorageTypes($this->intakeCustomer($get('customer_id')))->pluck('nama', 'id')->all(),
                ])->render()))
                ->extraAttributes(['class' => 'wms-intake-section wms-intake-goods-section wms-intake-foldable'])->columns(1)
                ->schema(fn (Get $get) => $this->cageWorkFields($this->intakeCustomer($get('customer_id')), details: true)),
            Forms\Components\Section::make('4. Lokasi tujuan')->id('inbound-location-step')
                ->view('filament.inbound.foldable-section')
                ->extraAttributes(['class' => 'wms-intake-section wms-intake-location-section wms-intake-foldable'])->schema([
                    Forms\Components\Hidden::make('planned_location_id')->required()->rules(['integer'])->exists('locations', 'id'),
                    Forms\Components\View::make('filament.inbound.location-picker'),
                ]),
        ]);
    }

    private function cageWorkFields(?Customer $customer, bool $details = false): array
    {
        $customer ??= new Customer;
        $order = new InboundOrder(['customer_id' => $customer->id]);
        $order->setRelation('customer', $customer);
        $fields = [];
        foreach (InboundCageForm::schema($order, includeProduct: false, storageTypes: $this->intakeStorageTypes($customer)) as $section) {
            foreach ($section->getChildComponents() as $field) {
                $fields[$field->getName()] = $field;
            }
        }

        foreach (['cage_asset_kode', 'gross_kg', 'jumlah_dus', 'lot_no'] as $name) {
            $fields[$name]->disabled(fn (Get $get) => blank($get('customer_id')) || blank($get('product_id')));
        }
        $fields['cage_asset_kode']->clearAfterStateUpdatedHooks()
            ->extraInputAttributes(['data-scanner-cage' => ''])
            ->helperText(function (Get $get) use ($customer): ?string {
                if (blank($code = $get('cage_asset_kode'))) {
                    return null;
                }
                $lookup = app(CageLookupService::class);
                if (! $asset = $lookup->findAsset($code)) {
                    return $lookup->closedReceiptMessage($code) ?? 'Kode tidak ditemukan.';
                }
                if ($message = $lookup->canBeFilled($asset, (int) $customer->id)) {
                    return "⚠ {$message}";
                }

                return "Pemilik: {$asset->ownerLabel()} — Jenis Palet: {$asset->palletType->nama} — Tare: ".number_format($asset->defaultTareKg(), 2).' kg';
            })
            ->afterStateUpdated(fn ($state) => $this->scanCage((string) $state));
        if ($this->correctionCageId) {
            $fields['cage_asset_kode']->visible()->helperText(fn () => 'Jenis palet: '.$this->correctionCage?->cageAsset?->palletType?->nama.' · Tare sesuai penerimaan.');
        }
        $fields['untagged_pallet']->afterStateUpdated(fn () => $this->resetCageScan());
        $fields['gross_kg']->extraInputAttributes(['data-inbound-weight' => 'gross', 'wire:loading.attr' => 'readonly', 'wire:target' => 'data.cage_asset_kode']);

        $info = fn (string $name, string $label, string $message) => Forms\Components\Actions\Action::make($name)
            ->view('filament.inbound.field-info')->viewData(['infoId' => $name, 'infoLabel' => $label, 'message' => $message]);

        if ($details) {
            return [
                Forms\Components\Grid::make(['default' => 1, 'md' => 2])->extraAttributes(['class' => 'wms-intake-goods-main'])->schema([
                    $fields['lot_no']->label('Nomor lot')->hint('Opsional')->live(onBlur: true)
                        ->helperText(null)->extraFieldWrapperAttributes(['class' => 'wms-intake-info-field'])
                        ->hintAction($info('lot-number-info', 'Informasi nomor lot', 'Kosongkan untuk memakai nomor kontainer, surat jalan customer, atau plat truk + tanggal.')),
                    $fields['expiry_date']->label('Kedaluwarsa')->hint('Opsional'),
                    $fields['stock_status']->label('Kondisi Stok (Barang)')
                        ->helperText(null)->extraFieldWrapperAttributes(['class' => 'wms-intake-info-field'])
                        ->hintAction($info('stock-condition-info', 'Informasi kondisi stok', 'Hold dan Damaged memblokir alokasi outbound. Kondisi fisik cage/palet diatur di Master Data → Cage Asset.')),
                    $fields['pricing_type_id']->label('Jenis tarif')
                        ->helperText($this->intakeStorageTypes($customer)->isEmpty() ? '⚠ Customer ini belum punya tarif storage — cage belum dapat ditagih.' : null)
                        ->extraFieldWrapperAttributes(['class' => 'wms-intake-info-field'])
                        ->hintAction($info('storage-pricing-info', 'Informasi jenis tarif', 'Default dari customer; ganti bila cage ini memakai tipe lain.')),
                ]),
            ];
        }

        return [
            Forms\Components\Group::make([
                $fields['untagged_pallet']->helperText(null)
                    ->extraFieldWrapperAttributes(['class' => 'wms-intake-info-field'])
                    ->hintAction($info('untagged-pallet-info', 'Informasi palet tanpa tag', 'Kode P00001 dan seterusnya dibuat saat disimpan. Cetak 2 label untuk dua sisi palet.'))
                    ->disabled(fn (Get $get) => blank($get('customer_id')) || blank($get('product_id'))),
            ]),
            Forms\Components\Group::make([
                $fields['untagged_pallet_type_id'],
                $fields['untagged_owner'],
                $fields['cage_asset_kode']->label('Barcode cage')
                    ->extraFieldWrapperAttributes(['class' => 'wms-intake-info-field'])
                    ->hintAction($info('barcode-cage-info', 'Informasi barcode cage', 'Jenis palet mengikuti aset. Isi tare hasil timbang setiap penerimaan.')),
                Forms\Components\Grid::make(['default' => 1, 'sm' => 12])
                    ->extraAttributes(['class' => 'wms-intake-weight-equation'])
                    ->schema([
                        $fields['gross_kg']->label('Berat kotor')->live()
                            ->afterStateUpdated(fn () => $this->refreshRackSuggestion())
                            ->columnSpan(['default' => 1, 'sm' => 5]),
                        $fields['tare_kg']->label('Tare')->live()
                            ->afterStateUpdated(fn () => $this->refreshRackSuggestion())
                            ->columnSpan(['default' => 1, 'sm' => 3])
                            ->helperText(null)
                            ->disabled(fn (Get $get) => blank($get('customer_id')) || blank($get('product_id'))
                                || ($get('untagged_pallet') ? blank($get('untagged_pallet_type_id')) : blank($get('cage_asset_kode'))))
                            ->extraInputAttributes(['data-inbound-weight' => 'tare', 'wire:loading.attr' => 'readonly', 'wire:target' => 'data.cage_asset_kode']),
                        $fields['net_kg_preview']->label('Berat bersih')
                            ->columnSpan(['default' => 1, 'sm' => 4])
                            ->extraAttributes(['class' => 'wms-intake-weight-value wms-intake-net-value'])
                            ->content(fn () => view('filament.inbound.weight-value', ['kind' => 'net'])),
                    ]),
                $fields['tare_warning'],
                $fields['jumlah_dus']->label('Jumlah dus')->live(debounce: 500)->placeholder('Contoh 12')
                    ->hint(fn (Forms\Components\TextInput $component, Get $get): ?string => filled($get('product_id')) && ! $component->isRequired() ? 'Opsional' : null)
                    ->helperText(null)->extraFieldWrapperAttributes(['class' => 'wms-intake-info-field'])
                    ->hintAction($info('carton-count-info', 'Informasi jumlah dus', 'Untuk SKU dus, isi jumlah dus yang diterima. Untuk SKU kg atau ton, kolom ini opsional.')),
                $fields['weight_check']->visible(fn (Get $get): bool => filled($get('jumlah_dus'))),
                $fields['weight_variance_reason'],
            ]),
        ];
    }

    private function syncDestinationSelectors(): void
    {
        $location = filled($this->data['planned_location_id'] ?? null)
            ? Location::find($this->data['planned_location_id']) : null;
        $this->destinationRoom = $location?->chamber;
        $this->destinationRow = $location?->baris;
        $this->destinationGroup = $location
            ? ($location->isRackSlot() ? 'rack-'.$location->rack_code : ($location->usesBlockLayout() ? 'block-'.$location->block : 'legacy-'))
            : null;
        $this->destinationFormat = $location
            ? ($location->usesBlockLayout() || $location->isRackSlot() ? 'new' : 'legacy')
            : (collect($this->locationData)->contains('format', 'new') ? 'new' : 'legacy');
    }

    public function browseDestinationFormat(string $format): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(in_array($format, ['new', 'legacy'], true), 422);
        if ($this->destinationFormat === $format) {
            return;
        }
        $this->destinationFormat = $format;
        $this->destinationRoom = collect($this->locationData)->firstWhere('format', $format)['room'] ?? null;
        $this->destinationRow = null;
        $this->destinationGroup = null;
        $this->data['planned_location_id'] = null;
        $this->resetErrorBag('data.planned_location_id');
        $this->updatedData();
    }

    public function browseDestinationRoom(string $room): void
    {
        abort_unless(static::canAccess(), 403);
        if (! collect($this->locationData)->contains(fn ($location) => $location['format'] === $this->destinationFormat && (string) $location['room'] === $room)) {
            throw ValidationException::withMessages(['data.planned_location_id' => 'Kamar tidak ditemukan.']);
        }
        if ($this->destinationRoom === $room) {
            return;
        }
        $this->destinationRoom = $room;
        $this->destinationRow = null;
        $this->destinationGroup = null;
        $this->data['planned_location_id'] = null;
        $this->resetErrorBag('data.planned_location_id');
        $this->updatedData();
    }

    public function browseDestinationGroup(string $group): void
    {
        abort_unless(static::canAccess(), 403);
        $locations = collect($this->locationData)->where('format', $this->destinationFormat);
        $room = $this->destinationRoom ?? $locations->first()['room'] ?? null;
        $roomLocations = $locations->filter(fn ($location) => (string) $location['room'] === (string) $room);
        $groups = $roomLocations->groupBy(fn ($location) => $location['kind'].'-'.($location['block'] ?? $location['rack'] ?? ''));
        if (! $groups->has($group)) {
            throw ValidationException::withMessages(['data.planned_location_id' => 'Blok tidak ditemukan di kamar ini.']);
        }
        if ($this->destinationGroup === $group) {
            return;
        }
        $this->destinationRoom = (string) $room;
        $this->destinationGroup = $group;
        $this->destinationRow = null;
        $this->data['planned_location_id'] = null;
        $this->resetErrorBag('data.planned_location_id');
        $this->updatedData();
    }

    public function updatedDestinationRoom(): void
    {
        $room = $this->destinationRoom;
        $this->destinationRow = null;
        $this->destinationGroup = null;
        $this->data['planned_location_id'] = null;
        $candidate = collect($this->locationData)->first(fn ($location) => (string) $location['room'] === (string) $room && in_array($location['tone'], ['empty', 'occupied']));
        if ($candidate) {
            $this->chooseLocation($candidate['id']);
        } else {
            $this->updatedData();
        }
    }

    public function updatedDestinationRow(): void
    {
        $this->data['planned_location_id'] = null;
        $candidate = collect($this->locationData)->first(fn ($location) => (string) $location['room'] === (string) $this->destinationRoom && (string) $location['row'] === (string) $this->destinationRow && in_array($location['tone'], ['empty', 'occupied']));
        if ($candidate) {
            $this->chooseLocation($candidate['id']);
        } else {
            $this->updatedData();
        }
    }

    #[Computed]
    public function labelPreview(): array
    {
        $untagged = (bool) ($this->data['untagged_pallet'] ?? false);
        $asset = ! $untagged && filled($this->data['cage_asset_kode'] ?? null)
            ? app(CageLookupService::class)->findAsset(trim($this->data['cage_asset_kode'])) : null;
        $customer = $this->intakeCustomer($this->data['customer_id'] ?? null);
        $product = filled($this->data['product_id'] ?? null) ? Product::find($this->data['product_id']) : null;
        $location = Location::find($this->data['planned_location_id'] ?? null);
        $pallet = $untagged ? PalletType::find($this->data['untagged_pallet_type_id'] ?? null) : $asset?->palletType;
        $tare = filled($this->data['tare_kg'] ?? null) ? (float) $this->data['tare_kg'] : null;
        $expiry = (string) ($this->data['expiry_date'] ?? '');
        $expiryDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $expiry);

        return [
            'customer' => $customer?->nama,
            'product' => $product && $product->customer_id === $customer?->id ? ($product->is_temporary ? 'BELUM DIKETAHUI' : $product->kode.' · '.$product->deskripsi) : null,
            'cage' => $this->correctionCage?->cage_id ?? ($untagged ? 'Nomor dibuat saat simpan' : $asset?->kode),
            'untagged' => $untagged,
            'copies' => $untagged ? 2 : ($asset?->inboundLabelCopies() ?? Setting::inboundLabelCopies()),
            'tare' => $tare,
            'expiry' => $expiryDate && $expiryDate->format('Y-m-d') === $expiry ? $expiryDate->format('d/m/Y') : '—',
            'location' => $location?->kode ?? $this->correctionCage?->planned_location_code,
            'room' => $location?->chamber,
            'row' => $location?->baris,
            'column' => $location?->kolom,
            // Existing receipts keep their identity; new receipts allocate it only on save.
            'barcode' => $this->correctionCage ? app(BarcodeService::class)->toSvgDataUri($this->correctionCage->labelBarcode()) : null,
        ];
    }

    private function destinationPreview(): Cage
    {
        $gross = (float) ($this->data['gross_kg'] ?? 0);
        $tare = (float) ($this->data['tare_kg'] ?? 0);
        return new Cage([
            'customer_id' => $this->data['customer_id'] ?? null, 'product_id' => $this->data['product_id'] ?? null,
            'tgl_masuk' => $this->correctionCage?->tgl_masuk ?? today(),
            'gross_kg' => $gross, 'net_kg' => max(0, $gross - $tare), 'tare_kg' => $tare,
        ]);
    }

    private function afterSkuSelection(): void
    {
        $this->suggestDestination();
        if (filled($this->data['product_id'] ?? null)) {
            $this->dispatch('inbound-focus-cage', componentId: $this->getId());
        }
    }

    public function suggestDestination(): void
    {
        unset($this->storageDecision, $this->labelPreview, $this->locationData);
        $suggestion = null;
        if (filled($this->data['customer_id'] ?? null) && filled($this->data['product_id'] ?? null)) {
            $cage = $this->destinationPreview();
            $type = $this->storageDecision['effective_type'];
            $suggestion = $type === 'rack' && $cage->gross_kg <= 0 ? null : app(LocationSuggestionService::class)->suggest($cage, $type, $this->storageDecision['expected_cages'], preferNewLocations: true);
        }
        $this->suggestedLocationId = $suggestion?->kolom !== null ? $suggestion?->id : null;
        $this->data['planned_location_id'] = $this->suggestedLocationId;
        $this->resetErrorBag('data.planned_location_id');
        $this->syncDestinationSelectors();
        $this->updatedData();
    }

    /** A saved destination may no longer match the lane contents or the filling order. */
    private function rerouteIncompatibleLane(): bool
    {
        if (empty($this->data['planned_location_id']) || empty($this->data['customer_id']) || empty($this->data['product_id'])) {
            return false;
        }
        $previous = Location::find($this->data['planned_location_id']);
        if (! $previous?->usesBlockLayout()) {
            return false;
        }
        $cage = $this->destinationPreview();
        $lanes = app(FloorLaneService::class);
        if ($lanes->acceptsLaneContents($previous, $cage)) {
            if (Location::whereKey($previous->id)->rearFirstFor($cage)->exists()) {
                return false;
            }
            $reason = 'Isi petak belakang terlebih dahulu';
        } else {
            $reason = $lanes->conflictLabels([$previous->id], $cage)->get($previous->id);
        }

        $this->suggestDestination();
        $next = $this->labelPreview['location'];
        $message = $next ? "Periksa tujuan baru {$next} sebelum menyimpan." : 'Belum ada lajur yang tersedia untuk kiriman ini.';
        $this->addError('data.planned_location_id', "{$previous->kode} · {$reason}. {$message}");

        return true;
    }

    #[Computed]
    public function storageDecision(): array
    {
        $service = app(InboundStoragePlanService::class);
        $plan = $service->forProduct($this->data['storage_plans'] ?? [], (int) ($this->data['product_id'] ?? 0));

        return $service->decision($plan) + ['label' => $service->label($plan)];
    }

    private function refreshRackSuggestion(): void
    {
        unset($this->storageDecision);
        if ($this->storageDecision['effective_type'] === 'rack'
            && (blank($this->data['planned_location_id'] ?? null) || (int) $this->data['planned_location_id'] === $this->suggestedLocationId)) {
            $this->suggestDestination();
        }
    }

    public function chooseLocation(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $location = Location::findOrFail($id);
        if ($location->kolom === null || ! $location->canReceive()) {
            throw ValidationException::withMessages(['data.planned_location_id' => 'Lokasi penuh, diblokir, atau belum dipetakan.']);
        }
        if (! $location->allowsCustomer((int) ($this->data['customer_id'] ?? 0))) {
            throw ValidationException::withMessages(['data.planned_location_id' => 'Lokasi ini khusus customer lain. Pilih petak lain.']);
        }
        $preview = $this->destinationPreview();
        app(FloorLaneService::class)->assertDestination($location, $preview, 'data.planned_location_id');
        $location->assertCageWeight($preview, 'data.planned_location_id');
        $this->data['planned_location_id'] = $location->id;
        $this->resetErrorBag('data.planned_location_id');
        $this->syncDestinationSelectors();
        $this->updatedData();
    }

    #[Computed]
    public function locationData(): array
    {
        $query = $this->correctionCageId
            ? Location::whereKey($this->correctionCage?->location_id ?? $this->correctionCage?->planned_location_id)
            : Location::forReceiving()->whereNotNull('kolom')->when(filled($this->data['customer_id'] ?? null), fn ($q) => $q->forCustomer((int) $this->data['customer_id']));

        $preview = ! $this->correctionCageId && filled($this->data['customer_id'] ?? null) && filled($this->data['product_id'] ?? null)
            ? $this->destinationPreview()
            : null;
        $eligible = $preview ? app(FloorLaneService::class)->compatibleQuery(clone $query, $preview)->pluck('id')->flip() : null;
        $rearFirst = $preview ? (clone $query)->rearFirstFor($preview)->pluck('id')->flip() : null;
        $reachable = $preview ? (clone $query)->accessibleFromAisle($preview)->pluck('id')->flip() : null;

        $locations = $query->withCount(['occupyingCages', 'pendingInboundCages'])->withMax('occupyingCages', 'stack_position')
            ->withExists(['pendingInboundCages as has_offline_putaway' => fn ($pending) => $pending->whereNotNull('putaway_device_id')])
            ->naturalOrder()->get();

        return $locations->map(fn ($location) => [
            'id' => $location->id, 'code' => $location->kode, 'room' => $location->chamber,
            'row' => (string) $location->baris, 'column' => (int) $location->kolom,
            'format' => $location->usesBlockLayout() || $location->isRackSlot() ? 'new' : 'legacy',
            'kind' => $location->isRackSlot() ? 'rack' : ($location->usesBlockLayout() ? 'block' : 'legacy'),
            'block' => $location->block, 'lane' => $location->lane, 'depth' => $location->depth,
            'rack' => $location->rack_code, 'rack_column' => $location->rack_column, 'rack_level' => $location->rack_level,
            'max_weight_kg' => $location->max_weight_kg,
            'count' => $location->occupying_cages_count + $location->pending_inbound_cages_count,
            'capacity' => $location->kapasitas,
            'remaining' => $location->sisaKapasitas($location->committedStackHeight()),
            'tone' => match (true) {
                $location->status === 'blocked' => 'blocked',
                $location->isFull($location->committedStackHeight()) => 'full',
                $location->has_offline_putaway => 'offline-claim',
                $eligible !== null && ! $eligible->has($location->id) => 'incompatible',
                $reachable !== null && ! $reachable->has($location->id) => 'access-blocked',
                $rearFirst !== null && ! $rearFirst->has($location->id) => 'rear-first',
                $location->occupying_cages_count + $location->pending_inbound_cages_count > 0 => 'occupied',
                default => 'empty',
            },
        ])->all();
    }

    #[Computed]
    public function currentOrder(): ?InboundOrder
    {
        return $this->orderId ? InboundOrder::with('sundryCharges')->find($this->orderId) : null;
    }

    #[Computed]
    public function lastCage(): ?Cage
    {
        return $this->lastCageId ? Cage::with('cageAsset')->find($this->lastCageId) : null;
    }

    public function continueSameGoods(int $savedCageId): bool
    {
        return $this->prepareGoodsForNextCage($savedCageId, sameGoods: true);
    }

    public function startDifferentGoods(int $savedCageId): bool
    {
        return $this->prepareGoodsForNextCage($savedCageId, sameGoods: false);
    }

    private function prepareGoodsForNextCage(int $savedCageId, bool $sameGoods): bool
    {
        if ($this->correctionCageId !== null || $savedCageId !== $this->lastCageId) {
            return false;
        }

        $cage = $this->lastCage;
        if (! $cage || $cage->inbound_id !== $this->orderId) {
            return false;
        }
        // Once either choice has been applied, a retry must preserve the new draft.
        if ($this->preparedNextAfterId === $savedCageId) {
            return $this->preparedSameGoods === $sameGoods;
        }

        if ($sameGoods) {
            $this->data = array_replace($this->data, [
                'customer_id' => $cage->customer_id,
                'product_id' => $cage->product_id,
                'lot_no' => $cage->lot_no,
                'expiry_date' => $cage->expiry_date?->toDateString(),
                'jumlah_dus' => $cage->jumlah_dus_awal,
                'stock_status' => $cage->stock_status,
                'pricing_type_id' => $cage->pricing_type_id,
            ]);
        } else {
            $this->data = array_replace($this->data, [
                'customer_id' => $cage->customer_id,
                'product_id' => null,
                'lot_no' => null,
                'expiry_date' => null,
                'jumlah_dus' => null,
                'stock_status' => 'Normal',
                'pricing_type_id' => $this->defaultStoragePricingType($this->intakeCustomer($cage->customer_id)),
                'weight_variance_reason' => null,
                'untagged_pallet' => false,
                'untagged_pallet_type_id' => null,
                'untagged_owner' => 'kent',
            ]);
            $this->productSearch = '';
            $this->resetValidation(['data.product_id', 'data.lot_no', 'data.expiry_date', 'data.jumlah_dus',
                'data.stock_status', 'data.pricing_type_id', 'data.weight_variance_reason',
                'data.untagged_pallet', 'data.untagged_pallet_type_id', 'data.untagged_owner']);
        }
        $this->resetCageScan();
        $this->data['gross_kg'] = null;
        $this->resetValidation(['data.cage_asset_kode', 'data.gross_kg', 'data.tare_kg', 'data.tare_alasan']);
        $this->suggestDestination();
        $this->preparedNextAfterId = $savedCageId;
        $this->preparedSameGoods = $sameGoods;

        return true;
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_if($this->correctionCageId !== null, 403, 'Gunakan drawer Ubah untuk melakukan koreksi penerimaan.');
        if (! ($this->data['untagged_pallet'] ?? false)) {
            if ($this->acceptedCageCode && ! in_array(trim((string) ($this->data['cage_asset_kode'] ?? '')), $this->acceptedScanCodes, true)) {
                $this->data['cage_asset_kode'] = $this->acceptedCageCode;
                $this->updatedData();
                $this->scanFeedback('warning', 'Cage sebelumnya belum disimpan');

                return;
            }
            if (blank($this->data['cage_asset_kode'] ?? null) && $this->scanError) {
                $this->addError('data.cage_asset_kode', $this->scanError);
                $this->scanFeedback('error', $this->scanError);

                return;
            }
        }
        try {
            $state = $this->form->getState();
        } catch (ValidationException $error) {
            if (isset($error->errors()['data.cage_asset_kode'])) {
                $this->failCageScan($error->errors()['data.cage_asset_kode'][0]);
                $this->dispatch('inbound-scan-failed');
            }
            throw $error;
        }
        try {
            $cage = app(InboundIntakeService::class)->store($this->orderId, $state, auth()->user(), $this->intakeToken);
        } catch (ValidationException $error) {
            if (isset($error->errors()['planned_location_id']) && $this->rerouteIncompatibleLane()) {
                return;
            }
            if (isset($error->errors()['cage_asset_kode'])) {
                $this->failCageScan($error->errors()['cage_asset_kode'][0]);
                $this->dispatch('inbound-scan-failed');
            }
            throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(fn ($messages, $key) => ['data.'.$key => $messages])->all());
        }
        $this->orderId = $cage->inbound_id;
        $this->resetCageScan();
        $this->lastCageId = $cage->id;
        $this->correctionCageId = null;
        $this->intakeToken = (string) Str::uuid();
        unset($this->currentOrder, $this->lastCage, $this->locationData);
        $order = $cage->inboundOrder;
        $this->form->fill([
            'customer_id' => $state['customer_id'], 'product_id' => $state['product_id'],
            'pricing_type_id' => $state['pricing_type_id'] ?? null, 'stock_status' => 'Normal',
            'supplier' => $order->supplier, 'container_no' => $order->container_no, 'truck_plate' => $order->truck_plate,
            'customer_delivery_note_no' => $order->customer_delivery_note_no, 'asn_no' => $order->asn_no,
            'plugin_jam' => $order->plugin_jam, 'overtime_jam' => $order->overtime_jam,
            'handling_billing_timing' => $order->handling_billing_timing,
            'storage_plans' => $order->storage_plans ?? [],
            'untagged_pallet' => $state['untagged_pallet'] ?? false,
            'untagged_pallet_type_id' => $state['untagged_pallet_type_id'] ?? null,
            'untagged_owner' => $state['untagged_owner'] ?? 'kent',
            'tare_kg' => ($state['untagged_pallet'] ?? false) ? app(TareCalculatorService::class)->initialInput(null, $cage->palletType) : null,
        ]);
        $this->suggestDestination();
        $this->updatedData();
        $product = $cage->product;
        $quantity = $cage->jumlah_dus_awal !== null && ! in_array($product->outboundUnit(), ['kg', 'ton'], true)
            ? number_format($cage->jumlah_dus_awal).' dus'
            : number_format($cage->inbound_net_kg, 2).' kg';
        $this->dispatch('inbound-label-requested',
            componentId: $this->getId(),
            url: route('inbound-cages.label', $cage),
            nextCage: [
                'code' => $cage->cage_id,
                'sku' => $product->kode,
                'lot' => filled($cage->lot_no) ? $cage->lot_no : '—',
                'quantity' => $quantity,
                'product' => $product->deskripsi ?: $product->kode,
            ],
        );
        $this->dispatch('inbound-focus-cage');
        Notification::make()->success()->title('Cage '.$cage->cage_id.' tersimpan')->body('Penerimaan '.$cage->receipt_number.'. Menunggu peletakan. Siap mencatat cage berikutnya.')
            ->actions([\Filament\Notifications\Actions\Action::make('printInboundLabel')->label('Cetak ulang label')->button()->url(route('inbound-cages.label', $cage), shouldOpenInNewTab: true)])->send();
    }

    #[Computed]
    public function incompleteSkuCount(): int
    {
        return Cage::awaitingSkuCompletion()->count();
    }

    #[Computed]
    public function incompleteSkuCages()
    {
        if (! $this->skuReminderOpen) {
            return (new Cage)->newCollection();
        }

        if ($this->incompleteSkuCount === 0) {
            $this->skuReminderOpen = false;
            $this->skuReminderPage = 1;

            return (new Cage)->newCollection();
        }

        $this->skuReminderPage = min(max(1, $this->skuReminderPage), max(1, (int) ceil($this->incompleteSkuCount / 5)));

        return Cage::awaitingSkuCompletion()->with(['cageAsset', 'customer'])
            ->orderBy('created_at')->orderBy('id')->forPage($this->skuReminderPage, 5)->get();
    }

    public function openSkuReminder(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->skuReminderOpen = true;
        $this->skuReminderPage = 1;
        $this->refreshIncompleteSkus();
    }

    public function changeSkuReminderPage(int $direction): void
    {
        abort_unless(static::canAccess(), 403);
        $this->refreshIncompleteSkus();
        $this->skuReminderPage = min(max(1, $this->skuReminderPage + ($direction < 0 ? -1 : 1)),
            max(1, (int) ceil($this->incompleteSkuCount / 5)));
    }

    public function refreshIncompleteSkus(): void
    {
        abort_unless(static::canAccess(), 403);
        unset($this->incompleteSkuCount, $this->incompleteSkuCages);
    }

    public function completeSkuAction(): Action
    {
        return Action::make('completeSku')->label('Lengkapi SKU')->modalHeading('Lengkapi SKU cage')
            ->form(function (array $arguments) {
                $cage = Cage::findOrFail($arguments['cage'] ?? 0);

                return [
                    Forms\Components\Select::make('product_id')->label('SKU / Produk')->required()->searchable()->live()
                        ->options(Product::where('customer_id', $cage->customer_id)->where('is_temporary', false)->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi])),
                    InboundCageForm::cartonCountField()->helperText(null)
                        ->visible(fn (Forms\Components\TextInput $component): bool => $cage->jumlah_dus_awal === null && $component->isRequired()),
                ];
            })->action(function (array $arguments, array $data) {
                try {
                    $context = Cage::findOrFail($arguments['cage'] ?? 0);
                    $previousDestination = $context->planned_location_id;
                    $completed = app(TemporarySkuService::class)->complete($context, (int) $data['product_id'], auth()->user(), $data['jumlah_dus'] ?? null);
                } catch (ValidationException $error) {
                    $prefix = $this->getMountedActionForm()->getStatePath().'.';
                    throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(fn ($messages, $key) => [$prefix.$key => $messages])->all());
                }
                unset($this->incompleteSkuCount, $this->incompleteSkuCages, $this->correctionCage, $this->lastCage, $this->currentOrder, $this->locationData);
                if ($this->correctionCageId === $completed->id) {
                    $this->refreshCorrection();
                    $this->syncDestinationSelectors();
                }
                $notification = Notification::make()->success()->title('SKU cage sudah dilengkapi');
                if ($previousDestination !== $completed->planned_location_id) {
                    $notification->body('Tujuan '.$completed->cage_id.' diperbarui ke '.$completed->planned_location_code.'. Cetak ulang label sebelum peletakan.')
                        ->actions([\Filament\Notifications\Actions\Action::make('printCompletedSku')->label('Cetak ulang label')->button()
                            ->url(route('inbound-cages.label', $completed), shouldOpenInNewTab: true)])->persistent();
                }
                $notification->send();
            });
    }

    public function newReceipt(): void
    {
        $this->dismissSundry();
        $this->sundryDetailsOpen = false;
        abort_unless(static::canAccess(), 403);
        $this->resetCageScan();
        $this->orderId = null;
        $this->lastCageId = null;
        $this->correctionCageId = null;
        $this->intakeToken = (string) Str::uuid();
        unset($this->currentOrder, $this->lastCage, $this->storageDecision, $this->correctionCage, $this->labelPreview, $this->locationData);
        $this->form->fill(['stock_status' => 'Normal', 'untagged_owner' => 'kent']);
        $this->suggestedLocationId = null;
        $this->syncDestinationSelectors();
        $this->updatedData();
        $this->dispatch('inbound-receipt-reset', componentId: $this->getId());
    }

    public function scanCage(string $value): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->data['untagged_pallet'] ?? false) {
            return;
        }
        $value = trim($value);
        if ($value === '') {
            $this->resetCageScan();
            $this->resetValidation('data.cage_asset_kode');
            $this->updatedData();

            return;
        }
        try {
            $pickId = OperationalDataQuery::waitingPickForScan($value);
        } catch (ValidationException $error) {
            $this->data['cage_asset_kode'] = $this->acceptedCageCode;
            $this->scanFeedback('weighing', $error->getMessage());

            return;
        }
        if ($pickId !== null) {
            $this->data['cage_asset_kode'] = $this->acceptedCageCode;
            $this->scanFeedback('weighing');
            $this->dispatch('open-scanned-weigh', pickId: $pickId);

            return;
        }
        if ($this->acceptedCageCode !== null) {
            $this->data['cage_asset_kode'] = $this->acceptedCageCode;
            $this->updatedData();
            $this->scanFeedback(in_array($value, $this->acceptedScanCodes, true) ? 'duplicate' : 'warning',
                in_array($value, $this->acceptedScanCodes, true) ? null : 'Cage sebelumnya belum disimpan');

            return;
        }
        $this->data['cage_asset_kode'] = $value;
        try {
            if (blank($this->data['customer_id'] ?? null) || blank($this->data['product_id'] ?? null)) {
                throw ValidationException::withMessages(['data.cage_asset_kode' => 'Pilih customer dan SKU terlebih dahulu.']);
            }
            $this->validateOnly('data.cage_asset_kode');
        } catch (ValidationException $error) {
            $this->failCageScan(collect($error->errors())->flatten()->first());

            return;
        }
        $asset = app(CageLookupService::class)->findAsset($value);
        if (! $asset) {
            $this->failCageScan('Kode Cage tidak ditemukan di Master Data Cage Asset.');

            return;
        }
        $this->acceptedCageCode = $value;
        $this->acceptedScanCodes = array_values(array_unique([$asset->kode, $asset->barcode]));
        $this->scanError = null;
        $this->data['tare_kg'] = app(TareCalculatorService::class)->initialInput($asset);
        $this->data['tare_alasan'] = null;
        $this->resetValidation('data.cage_asset_kode');
        $this->updatedData();
        $this->scanFeedback('accepted');
    }

    private function resetCageScan(): void
    {
        $this->acceptedCageCode = null;
        $this->acceptedScanCodes = [];
        $this->scanError = null;
        $this->data['cage_asset_kode'] = null;
        $this->data['tare_kg'] = null;
        $this->data['tare_alasan'] = null;
        $this->dispatch('inbound-scan-reset', componentId: $this->getId());
    }

    private function failCageScan(string $message): void
    {
        $this->resetCageScan();
        $this->scanError = $message;
        $this->addError('data.cage_asset_kode', $message);
        $this->updatedData();
        $this->scanFeedback('error', $message);
    }

    private function scanFeedback(string $status, ?string $message = null): void
    {
        $this->dispatch('inbound-scan-result', status: $status, code: $this->data['cage_asset_kode'] ?? null,
            message: $message, componentId: $this->getId());
    }

    private function intakeCustomer(mixed $id): ?Customer
    {
        if (blank($id)) {
            return null;
        }
        if (! array_key_exists($id, $this->intakeCustomers)) {
            $this->intakeCustomers[$id] = Customer::find($id);
        }

        return $this->intakeCustomers[$id];
    }

    private function intakeStorageTypes(?Customer $customer): Collection
    {
        if (! $customer?->exists) {
            return collect();
        }

        return $this->intakePricingTypes[$customer->id] ??= $customer->storagePricingTypes();
    }

    private function defaultStoragePricingType(?Customer $customer): ?int
    {
        if ($customer?->default_pricing_type_id !== null) {
            return $customer->default_pricing_type_id;
        }

        $types = $this->intakeStorageTypes($customer);

        return $types->count() === 1 ? $types->first()->id : null;
    }

    private function customerCreateFields(): array
    {
        return [
            Forms\Components\TextInput::make('search')->label('Cari pelanggan terlebih dahulu')->required()->minLength(2)->live(onBlur: true)->default(fn () => $this->customerSearch),
            Forms\Components\Placeholder::make('matches')->label('Hasil pencarian')->content(fn (Get $get) => $this->customerMatches((string) $get('search'))),
            Forms\Components\TextInput::make('nama')->label('Nama PT / Pelanggan')->required()->maxLength(255)->default(fn () => $this->customerSearch),
            Forms\Components\TextInput::make('kode')->label('Kode Customer')->maxLength(255)->helperText('Kosongkan untuk membuat kode otomatis.'),
        ];
    }

    public function customerMatches(string $search): string
    {
        return MasterDataIdentity::customerMatches($search);
    }

    private function productCreateFields(): array
    {
        return [
            Forms\Components\TextInput::make('search')->label('Cari SKU terlebih dahulu')->required()->minLength(2)->live(onBlur: true)->default(fn () => $this->productSearch),
            Forms\Components\Placeholder::make('matches')->label('Hasil pencarian')->content(fn (Get $get) => $this->productMatches((string) $get('search'))),
            Forms\Components\TextInput::make('kode')->label('Kode SKU')->required()->maxLength(255)->default(fn () => $this->productSearch),
            Forms\Components\TextInput::make('deskripsi')->label('Deskripsi produk')->required()->maxLength(255),
            Forms\Components\Select::make('uom')->label('Satuan')->options(['dus' => 'Dus', 'kg' => 'Kg'])->default('dus')->required(),
        ];
    }

    public function productMatches(string $search): string
    {
        return MasterDataIdentity::productMatches(isset($this->data['customer_id']) ? (int) $this->data['customer_id'] : null, $search);
    }

    private function createOption(array $data, Form $form, string $type): int
    {
        try {
            return $type === 'customer' ? $this->createCustomer($data) : $this->createProduct($data);
        } catch (ValidationException $error) {
            throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(
                fn ($messages, $key) => [$form->getStatePath().'.'.$key => $messages]
            )->all());
        }
    }

    public function createCustomer(array $data): int
    {
        Gate::authorize('create', Customer::class);
        validator($data, ['search' => 'required|string|min:2', 'nama' => 'required|string|max:255', 'kode' => 'nullable|string|max:255|unique:customers,kode'])->validate();

        return Customer::create(['nama' => $data['nama'], 'kode' => filled($data['kode'] ?? null) ? $data['kode'] : 'CUS-'.Str::upper(Str::random(8))])->id;
    }

    public function createProduct(array $data): int
    {
        Gate::authorize('create', Product::class);
        validator($data, ['search' => 'required|string|min:2', 'kode' => 'required|string|max:255', 'deskripsi' => 'required|string|max:255', 'uom' => 'required|in:dus,kg'])->validate();
        $customer = Customer::findOrFail($this->data['customer_id'] ?? null);

        return Product::create(['customer_id' => $customer->id, 'kode' => $data['kode'], 'deskripsi' => $data['deskripsi'], 'uom' => $data['uom']])->id;
    }
}

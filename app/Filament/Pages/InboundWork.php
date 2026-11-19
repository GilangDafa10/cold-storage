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
use App\Services\PdaPutawayService;
use App\Services\TemporarySkuService;
use App\UserRole;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

    public ?array $data = [];

    public ?string $destinationRoom = null;

    public string $destinationFormat = 'new';

    public ?string $destinationRow = null;

    #[Locked]
    public ?int $suggestedLocationId = null;

    #[Locked]
    public ?int $orderId = null;

    #[Locked]
    public ?int $lastCageId = null;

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
        $this->syncDestinationSelectors();
    }

    public function getSubheading(): ?string
    {
        return $this->correctionCageId
            ? 'Data penerimaan awal ditampilkan sebagai referensi. Gunakan Ubah untuk melakukan koreksi.'
            : 'Isi data penerimaan, cek label, lalu simpan dan cetak.';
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
            ->button()->icon(null)->tooltip(null)->extraAttributes([])
            ->after(fn () => $this->refreshCorrection());
    }

    public function releasePutawayAction(): Action
    {
        return Action::make('releasePutaway')->label('Lepaskan kunci peletakan')
            ->button()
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
            ->button()->icon(null)->tooltip(null)->extraAttributes([])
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
            Forms\Components\Section::make('1. Data truk — isi sekali')->extraAttributes(['class' => 'wms-intake-section wms-intake-customer-section'])->columns(['default' => 1, 'sm' => 12])->schema([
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
                        $this->destinationRoom = $this->destinationRow = null;
                        $this->suggestedLocationId = null;
                        $customer = $this->intakeCustomer($this->data['customer_id'] ?? null);
                        $set('handling_billing_timing', $customer?->handling_billing_timing ?? 'first_invoice');
                        $types = $this->intakeStorageTypes($customer);
                        $set('pricing_type_id', $customer?->default_pricing_type_id ?? ($types?->count() === 1 ? $types->first()->id : null));
                    })
                    ->createOptionForm(fn () => $this->customerCreateFields())
                    ->createOptionUsing(fn (array $data, Form $form) => $this->createOption($data, $form, 'customer'))
                    ->createOptionAction(fn ($action) => $action->label('Tambah Pelanggan')->modalHeading('Tambah Pelanggan')->color('primary')
                        ->extraAttributes(['class' => 'wms-intake-create-master'])
                        ->authorize(fn () => auth()->user()->canCreateOperationalMaster())),
                Forms\Components\Select::make('product_id')->afterStateUpdated(fn () => $this->dispatch('inbound-focus-cage', componentId: $this->getId()))->label('SKU / Produk')->placeholder('Pilih SKU / produk')->required()->searchable()->live()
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
                            $this->suggestDestination();
                        }))
                    ->afterStateUpdated(fn () => $this->suggestDestination())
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
                Forms\Components\TextInput::make('plugin_jam')->label('Plug-in (jam)')->numeric()->minValue(0)->step(.25)->default(0)->readOnly(fn () => $this->orderId !== null)->columnSpan(['default' => 1, 'sm' => 6]),
                Forms\Components\TextInput::make('overtime_jam')->label('Lembur (jam)')->numeric()->minValue(0)->step(.25)->default(0)->readOnly(fn () => $this->orderId !== null)->columnSpan(['default' => 1, 'sm' => 6]),
                Forms\Components\Select::make('handling_billing_timing')->label('Penagihan bongkar muat (BM-KG)')
                    ->options(Customer::HANDLING_TIMINGS)->placeholder('Ikuti pengaturan customer')
                    ->disabled(fn () => $this->orderId !== null)->columnSpanFull()
                    ->helperText('Berlaku untuk penerimaan ini. Ubah lewat Data Inbound → Edit order.'),
                Forms\Components\Repeater::make('storage_plans')->label('Perkiraan cage per SKU — kedatangan ini')
                    ->columnSpanFull()->defaultItems(0)->maxItems(100)->reorderable(false)->addActionLabel('Tambah perkiraan SKU')
                    ->helperText('Isi sekali per SKU per kedatangan. Jumlah aktual bebas; tanpa perkiraan, saran ke lantai.')
                    ->extraFieldWrapperAttributes(['class' => 'wms-intake-storage-plan-field'])
                    ->extraAttributes(['class' => 'wms-intake-storage-plans'])
                    ->columns(['default' => 1, 'sm' => 2])->live(debounce: 500)
                    ->afterStateUpdated(fn () => $this->suggestDestination())
                    ->schema([
                        Forms\Components\Select::make('product_id')->label('SKU')->required()->searchable()
                            ->options(fn () => Product::where('customer_id', $this->data['customer_id'] ?? null)->orderBy('kode')->limit(50)->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi]))
                            ->getSearchResultsUsing(fn (string $search) => Product::where('customer_id', $this->data['customer_id'] ?? null)
                                ->where(fn ($q) => $q->whereRaw('LOWER(kode) LIKE ?', ['%'.mb_strtolower($search).'%'])->orWhereRaw('LOWER(deskripsi) LIKE ?', ['%'.mb_strtolower($search).'%']))
                                ->limit(50)->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi]))
                            ->getOptionLabelUsing(fn ($value) => ($p = Product::where('customer_id', $this->data['customer_id'] ?? null)->find($value)) ? $p->kode.' — '.$p->deskripsi : null)
                            ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                            ->disabled(fn () => blank($this->data['customer_id'] ?? null)),
                        Forms\Components\TextInput::make('expected_cages')->label('Perkiraan jumlah cage')->required()->integer()->minValue(1)->maxValue(100000)->suffix('cage'),
                        Forms\Components\ToggleButtons::make('storage_type')->label('Pilihan penyimpanan')->columnSpanFull()
                            ->visible(fn () => config('app.rack_storage_enabled', false))
                            ->options(['auto' => 'Otomatis', 'floor' => 'Lantai', 'rack' => 'Rak'])->default('auto')->required()->inline()
                            ->disableOptionWhen(fn (string $value) => $value === 'rack' && ! app(InboundStoragePlanService::class)->configuredRacks()->exists())
                            ->helperText(fn (Get $get) => app(InboundStoragePlanService::class)->label([
                                'expected_cages' => $get('expected_cages'), 'storage_type' => $get('storage_type'),
                            ])),
                    ]),
                Forms\Components\Section::make('Lainnya — data truk')->collapsible()->collapsed()->columnSpanFull()->columns(['default' => 1, 'sm' => 2])->schema([
                    Forms\Components\TextInput::make('supplier')->label('Supplier')->maxLength(255)->readOnly(fn () => $this->orderId !== null),
                    Forms\Components\TextInput::make('asn_no')->label('Nomor ASN')->maxLength(255)->readOnly(fn () => $this->orderId !== null),
                ]),
            ]),
            Forms\Components\Section::make('2. Cage & timbangan')->extraAttributes(['class' => 'wms-intake-section wms-intake-cage-section'])
                ->schema(fn (Get $get) => $this->cageWorkFields($this->intakeCustomer($get('customer_id')))),
            Forms\Components\Section::make('3. Lainnya — detail barang')->collapsible()->collapsed()->extraAttributes(['class' => 'wms-intake-section wms-intake-goods-section'])->columns(1)
                ->schema(fn (Get $get) => $this->cageWorkFields($this->intakeCustomer($get('customer_id')), details: true)),
            Forms\Components\Section::make('4. Lokasi tujuan')->extraAttributes(['class' => 'wms-intake-section'])->schema([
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
            ->afterStateUpdated(fn ($state) => $this->scanCage((string) $state));
        if ($this->correctionCageId) {
            $fields['cage_asset_kode']->visible()->helperText(fn () => 'Jenis palet: '.$this->correctionCage?->cageAsset?->palletType?->nama.' · Tare sesuai penerimaan.');
        }
        $fields['untagged_pallet']->afterStateUpdated(fn () => $this->resetCageScan());
        $fields['gross_kg']->extraInputAttributes(['wire:loading.attr' => 'readonly', 'wire:target' => 'data.cage_asset_kode']);

        if ($details) {
            return [
                Forms\Components\Grid::make(['default' => 1, 'md' => 2])->extraAttributes(['class' => 'wms-intake-goods-main'])->schema([
                    $fields['lot_no']->label('Nomor lot')->live(onBlur: true),
                    $fields['expiry_date']->label('Kedaluwarsa')->hint('Opsional'),
                    $fields['stock_status']->label('Kondisi Stok (Barang)'),
                    $fields['pricing_type_id']->label('Jenis tarif'),
                ]),
            ];
        }

        return [
            $fields['untagged_pallet']->helperText('Kode P00001 dst. dibuat saat disimpan. Cetak 2 label untuk dua sisi palet.')
                ->disabled(fn (Get $get) => blank($get('customer_id')) || blank($get('product_id'))),
            $fields['untagged_pallet_type_id'],
            $fields['untagged_owner'],
            $fields['cage_asset_kode']->label('Barcode cage'),
            Forms\Components\Grid::make(['default' => 1, 'sm' => 12])
                ->extraAttributes(['class' => 'wms-intake-weight-equation'])
                ->schema([
                    $fields['gross_kg']->label('Berat kotor')->live(debounce: 500)
                        ->afterStateUpdated(fn () => $this->refreshRackSuggestion())
                        ->columnSpan(['default' => 1, 'sm' => 5]),
                    $fields['tare_kg']->label('Tare')->live(debounce: 500)
                        ->afterStateUpdated(fn () => $this->refreshRackSuggestion())
                        ->columnSpan(['default' => 1, 'sm' => 3])
                        ->helperText('Otomatis dari jenis palet.')
                        ->disabled(fn (Get $get) => blank($get('customer_id')) || blank($get('product_id'))
                            || ($get('untagged_pallet') ? blank($get('untagged_pallet_type_id')) : blank($get('cage_asset_kode'))))
                        ->extraInputAttributes(['wire:loading.attr' => 'readonly', 'wire:target' => 'data.cage_asset_kode']),
                    $fields['net_kg_preview']->label('Berat bersih')
                        ->columnSpan(['default' => 1, 'sm' => 4])
                        ->extraAttributes(['class' => 'wms-intake-weight-value wms-intake-net-value'])
                        ->content(fn () => view('filament.inbound.weight-value', ['kind' => 'net'])),
                ]),
            $fields['jumlah_dus']->label('Jumlah dus')->hint('Opsional')->live(debounce: 500)->placeholder('Tanpa dus')
                ->helperText('Tanpa dus, kosongkan. Stok dan pengambilan dihitung dalam kg.'),
            $fields['weight_check'],
            $fields['weight_variance_reason'],
        ];
    }

    private function syncDestinationSelectors(): void
    {
        $location = filled($this->data['planned_location_id'] ?? null)
            ? Location::find($this->data['planned_location_id']) : null;
        $this->destinationRoom = $location?->chamber;
        $this->destinationRow = $location?->baris;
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
        $this->data['planned_location_id'] = null;
        $this->resetErrorBag('data.planned_location_id');
        $this->updatedData();
    }

    public function updatedDestinationRoom(): void
    {
        $room = $this->destinationRoom;
        $this->destinationRow = null;
        $this->data['planned_location_id'] = null;
        $candidate = collect($this->locationData)->first(fn ($location) => (string) $location['room'] === (string) $room && ! in_array($location['tone'], ['blocked', 'full']));
        if ($candidate) {
            $this->chooseLocation($candidate['id']);
        } else {
            $this->updatedData();
        }
    }

    public function updatedDestinationRow(): void
    {
        $this->data['planned_location_id'] = null;
        $candidate = collect($this->locationData)->first(fn ($location) => (string) $location['room'] === (string) $this->destinationRoom && (string) $location['row'] === (string) $this->destinationRow && ! in_array($location['tone'], ['blocked', 'full']));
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
        $tare = filled($this->data['tare_kg'] ?? null) ? (float) $this->data['tare_kg'] : ($asset?->defaultTareKg() ?? ($pallet ? (float) $pallet->tare_kg : null));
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

    public function suggestDestination(): void
    {
        unset($this->storageDecision);
        if (empty($this->data['customer_id']) || empty($this->data['product_id'])) {
            return;
        }
        $gross = (float) ($this->data['gross_kg'] ?? 0);
        $tare = (float) ($this->data['tare_kg'] ?? 0);
        $cage = new Cage(['customer_id' => $this->data['customer_id'], 'product_id' => $this->data['product_id'],
            'net_kg' => max(0, $gross - $tare), 'tare_kg' => $tare]);
        $type = $this->storageDecision['effective_type'];
        $suggestion = $type === 'rack' && $gross <= 0 ? null : app(LocationSuggestionService::class)->suggest($cage, $type, $this->storageDecision['expected_cages'], preferNewLocations: true);
        $this->suggestedLocationId = $suggestion?->kolom !== null ? $suggestion?->id : null;
        $this->data['planned_location_id'] = $this->suggestedLocationId;
        $this->resetErrorBag('data.planned_location_id');
        $this->syncDestinationSelectors();
        $this->updatedData();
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
        $gross = (float) ($this->data['gross_kg'] ?? 0);
        $tare = (float) ($this->data['tare_kg'] ?? 0);
        $preview = new Cage([
            'customer_id' => $this->data['customer_id'] ?? null, 'product_id' => $this->data['product_id'] ?? null,
            'net_kg' => max(0, $gross - $tare), 'tare_kg' => $tare,
        ]);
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

        return $query->withCount(['occupyingCages', 'pendingInboundCages'])->naturalOrder()->get()->map(fn ($location) => [
            'id' => $location->id, 'code' => $location->kode, 'room' => $location->chamber,
            'row' => (string) $location->baris, 'column' => (int) $location->kolom,
            'format' => $location->usesBlockLayout() || $location->isRackSlot() ? 'new' : 'legacy',
            'kind' => $location->isRackSlot() ? 'rack' : ($location->usesBlockLayout() ? 'block' : 'legacy'),
            'block' => $location->block, 'lane' => $location->lane, 'depth' => $location->depth,
            'rack' => $location->rack_code, 'rack_column' => $location->rack_column, 'rack_level' => $location->rack_level,
            'max_weight_kg' => $location->max_weight_kg,
            'count' => $location->occupying_cages_count + $location->pending_inbound_cages_count,
            'capacity' => $location->kapasitas,
            'tone' => $location->status === 'blocked' ? 'blocked' : ($location->isFull($location->occupying_cages_count + $location->pending_inbound_cages_count) ? 'full' : (($location->occupying_cages_count + $location->pending_inbound_cages_count) > 0 ? 'occupied' : 'empty')),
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
            'tare_kg' => ($state['untagged_pallet'] ?? false) ? $cage->palletType?->tare_kg : null,
        ]);
        $this->suggestDestination();
        $this->updatedData();
        $this->dispatch('inbound-label-requested', url: route('inbound-cages.label', $cage));
        $this->dispatch('inbound-focus-cage');
        Notification::make()->success()->title('Cage '.$cage->cage_id.' tersimpan')->body('Penerimaan '.$cage->receipt_number.'. Menunggu peletakan. Siap mencatat cage berikutnya.')
            ->actions([\Filament\Notifications\Actions\Action::make('printInboundLabel')->label('Cetak ulang label')->button()->url(route('inbound-cages.label', $cage), shouldOpenInNewTab: true)])->send();
    }

    #[Computed]
    public function incompleteSkuCages()
    {
        return Cage::awaitingSkuCompletion()->with(['cageAsset', 'customer'])
            ->orderBy('created_at')->orderBy('id')->get();
    }

    public function refreshIncompleteSkus(): void
    {
        abort_unless(static::canAccess(), 403);
        unset($this->incompleteSkuCages);
    }

    public function completeSkuAction(): Action
    {
        return Action::make('completeSku')->label('Lengkapi SKU')->modalHeading('Lengkapi SKU cage')
            ->form(function (array $arguments) {
                $cage = Cage::findOrFail($arguments['cage'] ?? 0);

                return [Forms\Components\Select::make('product_id')->label('SKU / Produk')->required()->searchable()
                    ->options(Product::where('customer_id', $cage->customer_id)->where('is_temporary', false)->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi]))];
            })->action(function (array $arguments, array $data) {
                try {
                    $context = Cage::findOrFail($arguments['cage'] ?? 0);
                    $previousDestination = $context->planned_location_id;
                    $completed = app(TemporarySkuService::class)->complete($context, (int) $data['product_id'], auth()->user());
                } catch (ValidationException $error) {
                    $prefix = $this->getMountedActionForm()->getStatePath().'.';
                    throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(fn ($messages, $key) => [$prefix.$key => $messages])->all());
                }
                unset($this->incompleteSkuCages, $this->correctionCage, $this->lastCage, $this->currentOrder, $this->locationData);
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
        $this->data['tare_kg'] = $asset->defaultTareKg();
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

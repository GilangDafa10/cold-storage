<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CageResource;
use App\Filament\Support\InboundCageForm;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\Product;
use App\Services\InboundIntakeService;
use App\Services\LocationSuggestionService;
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

class InboundWork extends Page implements Forms\Contracts\HasForms
{
    use Forms\Concerns\InteractsWithForms;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $title = 'Inbound';

    protected static string $view = 'filament.pages.inbound-work';

    protected array $extraBodyAttributes = ['class' => 'wms-inbound-screen'];

    public ?array $data = [];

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
            $this->form->fill(['customer_id' => $order->customer_id, 'stock_status' => 'Normal', 'supplier' => $order->supplier, 'container_no' => $order->container_no, 'asn_no' => $order->asn_no, 'plugin_jam' => $order->plugin_jam, 'overtime_jam' => $order->overtime_jam, 'pricing_type_id' => $order->customer?->default_pricing_type_id]);
        } else {
            $this->orderId = $draft['order_id'] ?? null;
            if ($this->orderId && ! InboundOrder::whereKey($this->orderId)->exists()) {
                $this->orderId = null;
            }
            $this->form->fill($draft['data'] ?? ['stock_status' => 'Normal']);
        }
        $this->intakeToken = (string) Str::uuid();
    }

    private function draftKey(): string
    {
        return 'inbound.work.'.auth()->id();
    }

    #[Computed]
    public function correctionCage(): ?Cage
    {
        if (! $this->correctionCageId) {
            return null;
        }
        $cage = Cage::with(['cageAsset', 'product'])->where('inbound_id', $this->orderId)->find($this->correctionCageId);
        if ($cage) {
            Gate::authorize('view', $cage);
        }

        return $cage;
    }

    public function correctCageAction(): Action
    {
        abort_unless($this->correctionCage, 404);

        return CageResource::editCageAction(Action::make('correctCage')->record(fn () => $this->correctionCage), withReason: true)
            ->after(fn () => $this->refreshCorrection());
    }

    public function deletePendingCageAction(): Action
    {
        abort_unless($this->correctionCage, 404);

        return CageResource::deleteCageAction(Action::make('deletePendingCage')->record(fn () => $this->correctionCage), withReason: true)
            ->after(function () {
                if ($this->lastCageId === $this->correctionCageId) {
                    $this->lastCageId = null;
                }
                $this->correctionCageId = null;
                $this->refreshCorrection();
            });
    }

    private function refreshCorrection(): void
    {
        unset($this->correctionCage, $this->currentOrder, $this->lastCage);
    }

    public function updatedData(): void
    {
        session()->put($this->draftKey(), ['order_id' => $this->orderId, 'data' => $this->data]);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Penerimaan barang')->columns(2)->schema([
                Forms\Components\Select::make('customer_id')->label('Pelanggan / PT')->required()->searchable()->live()
                    ->options(fn () => Customer::orderBy('nama')->limit(30)->pluck('nama', 'id'))
                    ->getOptionLabelUsing(fn ($value) => Customer::find($value)?->nama)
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
                        $set('planned_location_id', null);
                        $customer = Customer::find($this->data['customer_id'] ?? null);
                        $types = $customer?->storagePricingTypes();
                        $set('pricing_type_id', $customer?->default_pricing_type_id ?? ($types?->count() === 1 ? $types->first()->id : null));
                    })
                    ->createOptionForm(fn () => $this->customerCreateFields())
                    ->createOptionUsing(fn (array $data, Form $form) => $this->createOption($data, $form, 'customer'))
                    ->createOptionAction(fn ($action) => $action->label('Tambah Pelanggan')->modalHeading('Tambah Pelanggan')->authorize(fn () => auth()->user()->canCreateOperationalMaster())),
                Forms\Components\Select::make('product_id')->label('SKU / Produk')->required()->searchable()->live()
                    ->disabled(fn (Get $get) => blank($get('customer_id')))
                    ->options(fn (Get $get) => Product::where('customer_id', $get('customer_id'))->limit(30)->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi]))
                    ->getOptionLabelUsing(fn ($value) => ($p = Product::find($value)) ? $p->kode.' — '.$p->deskripsi : null)
                    ->getSearchResultsUsing(function (string $search, Get $get) {
                        $this->productSearch = $search;

                        return Product::where('customer_id', $get('customer_id'))->where(fn ($q) => $q->whereRaw('LOWER(kode) LIKE ?', ['%'.mb_strtolower($search).'%'])->orWhereRaw('LOWER(deskripsi) LIKE ?', ['%'.mb_strtolower($search).'%']))
                            ->limit(30)->get()->mapWithKeys(fn ($p) => [$p->id => $p->kode.' — '.$p->deskripsi]);
                    })
                    ->afterStateUpdated(fn () => $this->suggestDestination())
                    ->createOptionForm(fn () => $this->productCreateFields())
                    ->createOptionUsing(fn (array $data, Form $form) => $this->createOption($data, $form, 'product'))
                    ->createOptionAction(fn ($action) => $action->label('Tambah SKU')->modalHeading('Tambah SKU / Produk')->authorize(fn () => auth()->user()->canCreateOperationalMaster())),
            ]),
            Forms\Components\Group::make()->schema(function (Get $get): array {
                if (! ($customer = Customer::find($get('customer_id')))) {
                    return [];
                }
                $order = new InboundOrder(['customer_id' => $customer->id]);
                $order->setRelation('customer', $customer);

                return InboundCageForm::schema($order, includeProduct: false);
            }),
            Forms\Components\Section::make('Lokasi tujuan')->description('Lokasi ini tercetak pada label. Posisi aktual diperbarui setelah peletakan dikonfirmasi.')->schema([
                Forms\Components\Select::make('planned_location_id')->label('Lokasi tujuan pada label')->required()->searchable()->live()
                    ->options(fn () => app(LocationSuggestionService::class)->availableLocations()->whereNotNull('kolom')->pluck('kode', 'id'))
                    ->getOptionLabelUsing(fn ($value) => Location::find($value)?->kode),
                Forms\Components\View::make('filament.inbound.location-picker'),
            ]),
            Forms\Components\Section::make('Detail tambahan')->collapsed()->collapsible()->columns(3)->schema([
                Forms\Components\TextInput::make('supplier')->readOnly(fn () => $this->orderId !== null)->label('Supplier')->maxLength(255),
                Forms\Components\TextInput::make('container_no')->readOnly(fn () => $this->orderId !== null)->label('No. Container')->maxLength(255),
                Forms\Components\TextInput::make('asn_no')->readOnly(fn () => $this->orderId !== null)->label('No. ASN')->maxLength(255),
                Forms\Components\TextInput::make('plugin_jam')->label('Plug In (jam)')->numeric()->minValue(0)->step(0.25)->default(0)->readOnly(fn () => $this->orderId !== null),
                Forms\Components\TextInput::make('overtime_jam')->label('Overtime (jam)')->numeric()->minValue(0)->step(0.25)->default(0)->readOnly(fn () => $this->orderId !== null),
            ]),
        ]);
    }

    public function suggestDestination(): void
    {
        if (empty($this->data['customer_id']) || empty($this->data['product_id'])) {
            return;
        }
        $cage = new Cage(['customer_id' => $this->data['customer_id'], 'product_id' => $this->data['product_id']]);
        $suggestion = app(LocationSuggestionService::class)->suggest($cage);
        $this->data['planned_location_id'] = $suggestion?->kolom !== null ? $suggestion?->id : null;
    }

    public function chooseLocation(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $location = Location::findOrFail($id);
        if ($location->kolom === null || ! $location->canReceive()) {
            throw ValidationException::withMessages(['data.planned_location_id' => 'Lokasi penuh, diblokir, atau belum dipetakan.']);
        }
        $this->data['planned_location_id'] = $location->id;
        $this->updatedData();
    }

    #[Computed]
    public function locationData(): array
    {
        return Location::withCount(['occupyingCages', 'pendingInboundCages'])->naturalOrder()->get()->map(fn ($location) => [
            'id' => $location->id, 'code' => $location->kode, 'room' => $location->chamber,
            'row' => (int) $location->baris, 'column' => (int) $location->kolom,
            'count' => $location->occupying_cages_count + $location->pending_inbound_cages_count,
            'capacity' => $location->kapasitas,
            'tone' => $location->status === 'blocked' ? 'blocked' : ($location->isFull($location->occupying_cages_count + $location->pending_inbound_cages_count) ? 'full' : (($location->occupying_cages_count + $location->pending_inbound_cages_count) > 0 ? 'occupied' : 'empty')),
        ])->all();
    }

    #[Computed]
    public function currentOrder(): ?InboundOrder
    {
        return $this->orderId ? InboundOrder::find($this->orderId) : null;
    }

    #[Computed]
    public function lastCage(): ?Cage
    {
        return $this->lastCageId ? Cage::with('cageAsset')->find($this->lastCageId) : null;
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $state = $this->form->getState();
        try {
            $cage = app(InboundIntakeService::class)->store($this->orderId, $state, auth()->user(), $this->intakeToken);
        } catch (ValidationException $error) {
            throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(fn ($messages, $key) => ['data.'.$key => $messages])->all());
        }
        $this->orderId = $cage->inbound_id;
        $this->lastCageId = $cage->id;
        $this->correctionCageId = null;
        $this->intakeToken = (string) Str::uuid();
        unset($this->currentOrder, $this->lastCage, $this->locationData);
        $this->form->fill([
            'customer_id' => $state['customer_id'], 'product_id' => $state['product_id'],
            'pricing_type_id' => $state['pricing_type_id'] ?? null, 'stock_status' => 'Normal',
            'supplier' => $state['supplier'] ?? null, 'container_no' => $state['container_no'] ?? null, 'asn_no' => $state['asn_no'] ?? null,
            'plugin_jam' => $state['plugin_jam'] ?? 0, 'overtime_jam' => $state['overtime_jam'] ?? 0,
        ]);
        $this->suggestDestination();
        $this->updatedData();
        $this->dispatch('inbound-label-requested', url: route('inbound-cages.label', $cage));
        $this->dispatch('inbound-focus-cage');
        Notification::make()->success()->title('Cage '.$cage->cage_id.' tersimpan')->body('Menunggu peletakan. Siap mencatat cage berikutnya.')->send();
    }

    public function newReceipt(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->orderId = null;
        $this->lastCageId = null;
        $this->correctionCageId = null;
        $this->intakeToken = (string) Str::uuid();
        unset($this->currentOrder, $this->lastCage);
        $this->form->fill(['stock_status' => 'Normal']);
        $this->updatedData();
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
        if (mb_strlen(trim($search)) < 2) {
            return 'Ketik minimal 2 karakter untuk mencari.';
        }
        $names = Customer::whereRaw("LOWER(REPLACE(REPLACE(nama, '.', ''), ' ', '')) LIKE ?", ['%'.mb_strtolower(str_replace(['.', ' '], '', trim($search))).'%'])->limit(8)->pluck('nama');

        return $names->isEmpty() ? 'Belum ditemukan. Periksa ejaan sebelum menambah.' : $names->implode(' · ').'. Jika sudah ada, batalkan dan pilih pelanggan tersebut.';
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
        if (mb_strlen(trim($search)) < 2) {
            return 'Ketik minimal 2 karakter untuk mencari.';
        }
        $names = Product::where('customer_id', $this->data['customer_id'] ?? null)
            ->where(fn ($q) => $q->whereRaw('LOWER(kode) LIKE ?', ['%'.mb_strtolower(trim($search)).'%'])->orWhereRaw('LOWER(deskripsi) LIKE ?', ['%'.mb_strtolower(trim($search)).'%']))
            ->limit(8)->pluck('kode');

        return $names->isEmpty() ? 'Belum ditemukan untuk pelanggan ini.' : $names->implode(' · ').'. Jika sudah ada, batalkan dan pilih SKU tersebut.';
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

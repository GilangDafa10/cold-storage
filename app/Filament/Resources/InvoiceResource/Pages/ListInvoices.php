<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Concerns\HasStatusTabs;
use App\Filament\Concerns\InteractsWithInvoicingTable;
use App\Filament\Concerns\OpensRecordDrawers;
use App\Filament\Exports\EFakturInvoiceExporter;
use App\Filament\Resources\InvoiceResource;
use App\Models\Customer;
use App\Services\Billing\BillingBlocked;
use App\Services\InvoiceGenerationService;
use App\Services\MonthlyInvoiceService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

/** Invoice drafts are generated from a customer/month preview, never entered manually. */
class ListInvoices extends ListRecords
{
    use HasStatusTabs;
    use InteractsWithInvoicingTable;
    use OpensRecordDrawers {
        rendering as protected renderBookmarkedDrawer;
        getFooter as protected getBookmarkedDrawerFooter;
    }

    protected bool $openBookmarkedInvoice = false;

    public function rendering(): void
    {
        $this->renderBookmarkedDrawer();

        if ($this->defaultAction !== 'generate' || count($this->mountedActions ?? [])) {
            return;
        }

        // Prepare the form before Filament's lazy table initializes in the browser.
        $arguments = $this->defaultActionArguments ?? [];
        $this->defaultAction = null;
        $this->defaultActionArguments = null;
        $this->mountAction('generate', $arguments);
        $this->openBookmarkedInvoice = (bool) $this->getMountedAction();
    }

    public function getFooter(): ?View
    {
        return $this->openBookmarkedInvoice
            ? view('filament.partials.bookmarked-drawer', ['modalId' => $this->getId().'-action'])
            : $this->getBookmarkedDrawerFooter();
    }

    protected array $extraBodyAttributes = ['class' => 'wms-invoice-screen'];

    protected static string $resource = InvoiceResource::class;

    #[Url(as: 'customer')]
    public ?int $generateCustomerId = null;

    #[Url(as: 'month')]
    public ?string $generateMonth = null;

    #[Computed]
    public function filteredStatusCounts(): array
    {
        $query = InvoiceResource::getEloquentQuery();
        $this->applyFiltersToTableQuery($query);
        $this->applySearchToTableQuery($query);

        return $query->reorder()->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status')->map(fn ($count) => (int) $count)->all();
    }

    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make('Semua')->badge(fn () => array_sum($this->filteredStatusCounts))];
        foreach ($this->statusTabOptions() as $status => $label) {
            $tabs[$status] = Tab::make($label)->badge(fn () => $this->filteredStatusCounts[$status] ?? 0)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));
        }

        return $tabs;
    }

    protected function initialInvoiceContext(): array
    {
        $month = $this->generateMonth ?? now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        validator(['customer_id' => $this->generateCustomerId, 'bulan' => $month], [
            'customer_id' => 'nullable|integer|exists:customers,id',
            'bulan' => ['required', Rule::in(array_keys(InvoiceResource::bulanOptions()))],
        ])->validate();
        if ($this->generateCustomerId !== null) {
            $this->prepareInvoicePreview($this->generateCustomerId, $month);
        }

        return ['customer_id' => $this->generateCustomerId, 'bulan' => $month];
    }

    public function table(Table $table): Table
    {
        return $this->invoicingTable(parent::table($table));
    }

    #[On('invoice-lines-updated')]
    public function refreshInvoiceSummary(int $invoiceId): void
    {
        $this->flushCachedTableRecords();
        $record = $this->getMountedTableAction()?->getRecord();
        if ($record?->getKey() === $invoiceId) {
            $record->refresh();
        }
    }

    public function getSubheading(): string
    {
        return 'Tinjau tagihan bulanan, periksa rincian, lalu terbitkan invoice setelah nominal sesuai.';
    }

    /** Summary follows table filters/search and includes every matching row. */
    #[Computed]
    public function statusSummary(): array
    {
        $summary = $this->getFilteredTableQuery()->reorder()->toBase()
            ->selectRaw('COUNT(*) as invoice_count')
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END), 0) as draft_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'terbit' THEN 1 ELSE 0 END), 0) as issued_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'lunas' THEN 1 ELSE 0 END), 0) as paid_count")
            ->first();

        return ['total' => (int) $summary->invoice_count, 'draft' => (int) $summary->draft_count,
            'terbit' => (int) $summary->issued_count, 'lunas' => (int) $summary->paid_count];
    }

    #[Locked]
    public ?array $preview = null;

    #[Locked]
    public ?array $monthlyReview = null;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('prepareMonthly')
                ->label('Draft Bulanan')->icon('heroicon-o-calendar-days')->color('warning')
                ->authorize(fn (): bool => InvoiceResource::canCreate())
                ->modalHeading('Draft Invoice Bulanan')->modalWidth('5xl')
                ->modalDescription('Otomatis setiap tanggal 1 pukul 00.10 WIB untuk bulan sebelumnya. Proses ulang menambahkan tagihan baru ke Draft; invoice Terbit/Lunas tetap.')
                ->modalSubmitActionLabel('Siapkan Draft')->stickyModalHeader()->stickyModalFooter()
                ->fillForm(fn (): array => $this->monthlyDefaults())
                ->form(fn (): array => $this->monthlyForm())
                ->action(fn (array $data) => $this->prepareMonthly($data['bulan'])),
            Actions\Action::make('issueMonthly')
                ->label('Terbitkan Draft')->icon('heroicon-o-check-circle')
                ->authorize(fn (): bool => auth()->user()?->role?->canIssueInvoice() ?? false)
                ->modalHeading('Tinjau Invoice Bulanan')->modalWidth('5xl')
                ->modalDescription('Periksa rincian dan nominal draft sebelum menerbitkan. Hanya draft berstatus Siap yang diterbitkan; pelanggan yang tertahan dilewati.')
                ->modalSubmitActionLabel('Terbitkan Draft yang Siap')->stickyModalHeader()->stickyModalFooter()
                ->fillForm(fn (): array => $this->monthlyDefaults())
                ->form(fn (): array => $this->monthlyForm())
                ->modalSubmitAction(fn (Actions\StaticAction $action) => $action->disabled(fn (): bool => ! collect($this->monthlyReview['rows'] ?? [])->contains('status', 'ready')))
                ->action(fn (array $data) => $this->issueMonthly($data['bulan'])),
            Actions\ExportAction::make('exportEFaktur')
                ->label('Ekspor e-Faktur')->color('primary')->icon('heroicon-o-document-arrow-down')
                ->authorize(fn (): bool => InvoiceResource::canViewAny())
                ->modalHeading('Export e-Faktur')
                ->modalDescription('Export mencakup invoice Terbit dan Lunas. Invoice Draft dikecualikan.')
                ->modalSubmitActionLabel('Export e-Faktur')->stickyModalHeader()
                ->exporter(EFakturInvoiceExporter::class)
                ->modifyQueryUsing(fn ($query) => $query->where('status', '!=', 'draft')),
            Actions\Action::make('generate')
                ->label('Invoice')->icon('heroicon-o-plus')
                ->authorize(fn (): bool => InvoiceResource::canCreate())
                ->modalHeading('Buat Invoice')->modalWidth('3xl')
                ->extraModalWindowAttributes(['class' => 'kent-invoice-create-modal'])
                ->modalDescription(null)
                ->modalSubmitActionLabel('Buat Draft')->stickyModalHeader()->stickyModalFooter()
                ->beforeFormFilled(fn () => $this->preview = null)
                ->fillForm(fn () => $this->initialInvoiceContext())
                ->form([
                    Forms\Components\Grid::make(['default' => 1, 'md' => 2])->schema([
                        Forms\Components\Group::make()->extraAttributes(['class' => 'kent-invoice-create-fields'])->schema([
                            Forms\Components\Select::make('customer_id')->label('Pelanggan')
                                ->options(fn () => Customer::orderBy('nama')->pluck('nama', 'id'))
                                ->searchable()->required()->live()
                                ->afterStateUpdated(fn (Forms\Get $get) => $this->refreshInvoicePreview($get('customer_id'), $get('bulan'))),
                            Forms\Components\Select::make('bulan')->label('Bulan tagihan')
                                ->options(fn () => InvoiceResource::bulanOptions())
                                ->default(fn () => now()->subMonthNoOverflow()->startOfMonth()->toDateString())
                                ->required()->live()
                                ->afterStateUpdated(fn (Forms\Get $get) => $this->refreshInvoicePreview($get('customer_id'), $get('bulan')))
                                ->helperText('Invoice dibuat untuk bulan yang sudah berakhir.'),
                        ]),
                        Forms\Components\View::make('filament.invoices.creation-preview')
                            ->viewData(fn (): array => ['preview' => $this->preview]),
                    ]),
                ])
                ->modalSubmitAction(fn (Actions\StaticAction $action) => $action
                    ->disabled(fn (): bool => $this->preview === null || (filled($this->preview['blocked']) || $this->preview['lines'] === []))
                    ->extraAttributes([
                        // Preserve the billing block alongside Filament's form-processing state.
                        'x-bind:disabled' => 'isProcessing || !$wire.preview || !!$wire.preview?.blocked || !($wire.preview?.lines?.length)',
                    ]))
                ->action(fn (array $data) => $this->generateDraft($data)),
        ];
    }

    protected function monthlyDefaults(): array
    {
        $month = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $this->reviewMonthlyInvoices($month);

        return ['bulan' => $month];
    }

    protected function monthlyForm(): array
    {
        return [
            Forms\Components\Select::make('bulan')->label('Bulan tagihan')
                ->options(fn (): array => collect(InvoiceResource::bulanOptions())
                    ->filter(fn ($label, $key): bool => $key < now()->startOfMonth()->toDateString())->all())
                ->required()->live()
                ->afterStateUpdated(fn (?string $state) => $this->reviewMonthlyInvoices($state)),
            Forms\Components\View::make('filament.invoices.monthly-review')
                ->viewData(fn (): array => ['review' => $this->monthlyReview]),
        ];
    }

    public function reviewMonthlyInvoices(?string $month): void
    {
        abort_unless(InvoiceResource::canViewAny(), 403);
        $this->monthlyReview = null;
        if (! $month) {
            return;
        }
        validator(['bulan' => $month], ['bulan' => 'required|date_format:Y-m-d'])->validate();
        try {
            $this->monthlyReview = app(MonthlyInvoiceService::class)->review(Carbon::parse($month));
        } catch (BillingBlocked $error) {
            Notification::make()->title('Bulan belum dapat diproses')->body($error->getMessage())->warning()->send();
        }
    }

    protected function prepareMonthly(string $month): void
    {
        abort_unless(InvoiceResource::canCreate(), 403);
        try {
            $results = app(MonthlyInvoiceService::class)->prepare(Carbon::parse($month));
        } catch (BillingBlocked $error) {
            Notification::make()->title('Draft bulanan ditolak')->body($error->getMessage())->warning()->send();

            return;
        }
        $counts = $results->countBy('status');
        Notification::make()->title('Draft bulanan selesai diproses')
            ->body(($counts['ready'] ?? 0).' siap ditinjau, '.($counts['blocked'] ?? 0).' tertahan, '
                .($counts['empty'] ?? 0).' tanpa tagihan, '.($counts['issued'] ?? 0).' sudah terbit/lunas, '
                .($counts['failed'] ?? 0).' gagal. Buka tinjauan bulanan untuk melihat alasannya.')
            ->status(($counts['failed'] ?? 0) > 0 ? 'warning' : 'success')->persistent()->send();
        $this->refreshMonthlyTable();
    }

    protected function issueMonthly(string $month): void
    {
        abort_unless(auth()->user()?->role?->canIssueInvoice(), 403);
        if ($month !== ($this->monthlyReview['month'] ?? null)) {
            Notification::make()->title('Buka ulang tinjauan untuk bulan yang dipilih')->warning()->send();

            return;
        }
        $reviewed = collect($this->monthlyReview['rows'])->where('status', 'ready')->pluck('fingerprint', 'invoice_id')->all();
        $result = app(MonthlyInvoiceService::class)->issue(Carbon::parse($month), $reviewed, auth()->user());
        Notification::make()->title($result['issued'].' invoice diterbitkan')->success()->send();
        if ($result['skipped'] !== []) {
            Notification::make()->title(count($result['skipped']).' invoice dilewati')
                ->body(implode("\n", array_slice($result['skipped'], 0, 8)))->warning()->persistent()->send();
        }
        $this->monthlyReview = null;
        $this->refreshMonthlyTable();
    }

    protected function refreshMonthlyTable(): void
    {
        $this->flushCachedTableRecords();
        unset($this->statusSummary, $this->filteredStatusCounts);
    }

    public function refreshInvoicePreview(?string $customerId, ?string $month): void
    {
        $this->preview = null;
        if (filled($customerId) && filled($month)) {
            $this->prepareInvoicePreview((int) $customerId, $month);
        }
    }

    public function prepareInvoicePreview(int $customerId, string $month): void
    {
        abort_unless(InvoiceResource::canCreate(), 403);
        $customer = Customer::findOrFail($customerId);
        $result = app(InvoiceGenerationService::class)->previewForCustomer($customer, Carbon::parse($month));
        $this->preview = [
            'customer' => $customer->kode.' — '.$customer->nama,
            'bulan' => $result['month']->translatedFormat('F Y'),
            'blocked' => $result['blocked'], 'warnings' => $result['warnings'], 'lines' => $result['lines'],
            'subtotal' => $result['subtotal'], 'dpp' => $result['dpp'], 'ppn' => $result['ppn'], 'total' => $result['total'],
        ];
    }

    protected function generateDraft(array $data): void
    {
        abort_unless(InvoiceResource::canCreate(), 403);
        try {
            $customer = Customer::findOrFail($data['customer_id']);
            $service = app(InvoiceGenerationService::class);
            // Recompute under the existing billing locks; the preview never supplies amounts.
            $invoices = $service->generateForCustomer($customer, Carbon::parse($data['bulan']));
        } catch (BillingBlocked $e) {
            Notification::make()->title('Generate ditolak')->body($e->getMessage())->warning()->persistent()->send();

            return;
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->title('Gagal generate invoice')->body('Invoice belum dapat dibuat. Silakan coba kembali.')->danger()->persistent()->send();

            return;
        }
        if ($service->warnings !== []) {
            Notification::make()->title(count($service->warnings).' cage tidak bisa ditagih')
                ->body(implode("\n", array_slice($service->warnings, 0, 8)))->warning()->persistent()->send();
        }
        if ($invoices->isEmpty()) {
            Notification::make()->title('Tidak ada yang perlu ditagih')->body('Tidak ada baris tagihan baru untuk pelanggan dan bulan ini.')->warning()->send();

            return;
        }
        $this->preview = null;
        $this->flushCachedTableRecords();
        unset($this->statusSummary, $this->filteredStatusCounts);
        Notification::make()->title($service->appendedToExisting
            ? 'Invoice Draft bulan ini diperbarui (baris baru ditambahkan)'
            : $invoices->count().' invoice berhasil dibuat')->success()->send();
    }

    protected static string $view = 'filament.resources.invoice-resource.pages.list-invoices';

    protected function statusTabOptions(): array
    {
        return ['draft' => 'Draft', 'terbit' => 'Terbit', 'lunas' => 'Lunas'];
    }
}

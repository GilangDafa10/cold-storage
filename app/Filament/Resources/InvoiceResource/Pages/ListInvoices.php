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
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/** Invoice drafts are generated from a customer/month preview, never entered manually. */
class ListInvoices extends ListRecords
{
    use HasStatusTabs;
    use InteractsWithInvoicingTable;
    use OpensRecordDrawers; // Mount legacy edit bookmarks; the action itself is a centered modal.

    protected array $extraBodyAttributes = ['class' => 'wms-invoice-screen'];

    protected static string $resource = InvoiceResource::class;

    public function table(\Filament\Tables\Table $table): \Filament\Tables\Table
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

    protected function getHeaderActions(): array
    {
        return [
            Actions\ExportAction::make('exportEFaktur')
                ->label('Export e-Faktur')->color('primary')->icon('heroicon-o-document-arrow-down')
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
        unset($this->statusSummary);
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

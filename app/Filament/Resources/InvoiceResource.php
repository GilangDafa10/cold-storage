<?php

namespace App\Filament\Resources;

use App\Filament\Pages\LaporanJatuhTempoPeriode;
use App\Filament\Resources\InvoiceResource\Pages;
use App\Filament\Resources\InvoiceResource\RelationManagers\LinesRelationManager;
use App\Filament\Support\CompanyIdentityWarning;
use App\Models\Customer;
use App\Models\Invoice;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?string $navigationGroup = 'Invoicing';

    protected static ?string $navigationLabel = 'Invoice';

    protected static ?string $modelLabel = 'Invoice';

    protected static ?string $pluralModelLabel = 'Invoice';

    /**
     * Review 3 P5 (2026-09-08): sidebar kehilangan status aktif ("active
     * sidebar items: NONE") saat di halaman "Jatuh Tempo Periode" --
     * halaman itu DAFTAR KEDUA di bawah tab "Invoice" (lihat
     * `filament.pages.partials.invoicing-tabs`, disertakan di kedua
     * halaman), tapi route-nya (`LaporanJatuhTempoPeriode`, page
     * TERPISAH, bukan bagian dari Resource ini) tidak pernah cocok pola
     * default `Resource::getNavigationItems()`
     * (`request()->routeIs(getRouteBaseName().'.*')` -- cuma cocok route
     * MILIK resource ini sendiri: index/create/edit). Akibatnya user
     * kehilangan jejak posisinya di sidebar padahal secara konsep masih
     * di dalam menu Invoice. Override method dasar Filament SENGAJA
     * disalin utuh (bukan panggil parent lalu modifikasi array hasil --
     * NavigationItem immutable/fluent, tidak ada API publik buat "ambil
     * item lama, ganti isActiveWhen-nya saja"), cuma `isActiveWhen()`
     * yang beda: tambah pola route `LaporanJatuhTempoPeriode` juga.
     */
    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make(static::getNavigationLabel())
                ->group(static::getNavigationGroup())
                ->parentItem(static::getNavigationParentItem())
                ->icon(static::getNavigationIcon())
                ->activeIcon(static::getActiveNavigationIcon())
                ->isActiveWhen(fn () => request()->routeIs(
                    static::getRouteBaseName().'.*',
                    LaporanJatuhTempoPeriode::getRouteName(),
                    \App\Filament\Pages\RincianTagihan::getRouteName(),
                ))
                ->badge(static::getNavigationBadge(), color: static::getNavigationBadgeColor())
                ->badgeTooltip(static::getNavigationBadgeTooltip())
                ->sort(static::getNavigationSort())
                ->url(static::getNavigationUrl()),
        ];
    }

    // UI redesign — global search topbar (2026-09-02): lihat catatan
    // panjang di CageResource soal kenapa ini perlu di-set eksplisit.
    protected static ?string $recordTitleAttribute = 'no';

    public static function getGloballySearchableAttributes(): array
    {
        return ['no'];
    }

    /**
     * Billing C8: pilihan Bulan Tagihan -- bulan berjalan + 23 bulan ke belakang
     * (nilai = tanggal 1 bulan itu).
     *
     * @return array<string, string>
     */
    public static function bulanOptions(): array
    {
        $opsi = [];
        for ($m = now()->startOfMonth(), $i = 0; $i < 24; $i++, $m = $m->copy()->subMonthNoOverflow()) {
            $opsi[$m->toDateString()] = $m->translatedFormat('F Y');
        }

        return $opsi;
    }

    protected static function invoiceHelp(string $name, string $heading, string|\Closure $description): Forms\Components\Actions\Action
    {
        return Forms\Components\Actions\Action::make('info_'.$name)
            ->label('Info '.$heading)
            ->view('filament.actions.info-popover', ['description' => $description]);
    }

    public static function form(Form $form, bool $compact = false): Form
    {
        $schema = [
                Forms\Components\Section::make('Identitas invoice')
                    ->columnSpanFull()
                    ->headerActions([static::invoiceHelp('invoiceIdentity', 'Identitas invoice', 'Nomor tagihan dan pelanggan yang ditagih.')])
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\Placeholder::make('no')
                            ->label('No. Invoice')
                            ->content(fn (?Invoice $record) => $record?->no),
                        // Review #1 T-6 (2026-09-02): dulu tidak ditampilkan sama
                        // sekali di form -- read-only (bukan Select) karena metode
                        // dipatok saat generate dari rate_cards pelanggan, mengubahnya
                        // di sini akan membuat metode form tidak sinkron dengan cara
                        // baris-baris invoice_lines sudah dihitung.
                        Forms\Components\Placeholder::make('metode')
                            ->label('Metode')
                            ->content(fn (?Invoice $record) => $record?->metode),
                        Forms\Components\Select::make('customer_id')
                            ->label('Pelanggan')
                            ->relationship('customer', 'nama')
                            ->disabled()
                            ->dehydrated(),
                    ]),
                Forms\Components\Section::make('Periode & jatuh tempo')
                    ->columnSpanFull()
                    ->headerActions([static::invoiceHelp('invoicePeriod', 'Periode & jatuh tempo', 'Periode pencatatan dan batas waktu pembayaran.')])
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\DatePicker::make('periode_awal')
                            ->label('Periode Awal')
                            ->required(),
                        Forms\Components\DatePicker::make('periode_akhir')
                            ->label('Periode Akhir')
                            ->required(),
                        // Review 3 P2 (2026-09-08): field baru -- tanggal jatuh
                        // tempo PEMBAYARAN, beda dari periode_akhir (akhir periode
                        // BILLING yang ditagih). Default-nya sama dengan periode_akhir
                        // (InvoiceGenerationService, zero grace period yang
                        // diasumsikan) -- admin bisa ubah manual di sini kalau
                        // kesepakatan pembayaran dengan customer beda. Dipakai
                        // Laporan Piutang buat hitung umur piutang (lihat
                        // Invoice::umurPiutangHari()), TIDAK PERNAH lagi negatif.
                        Forms\Components\DatePicker::make('jatuh_tempo')
                            ->label('Tanggal Jatuh Tempo')
                            ->hintAction(static::invoiceHelp('dueDate', 'Tanggal jatuh tempo', 'Dipakai Laporan Piutang untuk hitung umur piutang. Default sama dengan Periode Akhir, bisa diubah kalau kesepakatan pembayaran dengan pelanggan ini beda.')),
                    ]),
                Forms\Components\Section::make('Ringkasan tagihan')
                    ->columnSpanFull()
                    ->headerActions([static::invoiceHelp('invoiceSummary', 'Ringkasan tagihan', 'Diskon dan pengaturan PPN pada Draft langsung memperbarui perhitungan. Status dan tanggal disimpan melalui tombol Simpan.')])
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        // Review #1 T-6: Subtotal dulu tidak ditampilkan -- read-only
                        // (dihitung Invoice::recalculateTotals() dari SUM(invoice_lines.jumlah),
                        // bukan field yang diisi manual).
                        Forms\Components\Placeholder::make('pph23_information')->label('Informasi PPh 23 — tidak mengurangi total')
                            ->visible(fn (?Invoice $record) => $record?->pph23Information() !== null)
                            ->content(fn (?Invoice $record) => $record ? 'Rp '.number_format($record->fresh()->pph23Information() ?? 0, 0, ',', '.') : null),
                        Forms\Components\Placeholder::make('subtotal')
                            ->label('Subtotal')
                            ->content(fn (?Invoice $record) => $record ? 'Rp '.number_format((float) $record->subtotal, 0, ',', '.') : null),
                        // Review 2 O9 (2026-09-07, keputusan user: nominal Rp):
                        // prd.md §9.2 "Admin bisa tambah baris manual ... dan beri
                        // diskon" -- field diskon-nya sendiri belum pernah ada
                        // sebelum ini (bisa diakali baris manual bernilai negatif,
                        // tapi itu bukan yang diminta & rawan salah input).
                        // Dikurangkan dari subtotal SEBELUM ppn (lihat
                        // Invoice::recalculateTotals()). Pola sama persis field
                        // ppn di bawah (live + afterStateUpdated).
                        Forms\Components\TextInput::make('diskon')
                            ->label('Diskon (Rp)')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->hintAction(static::invoiceHelp('discount', 'Diskon', 'Nominal Rupiah, dikurangkan dari subtotal. Kosongkan bila tidak ada diskon.'))
                            ->live()
                            // Revisi C1: diskon hanya bisa diubah saat Draft (UI + sisi simpan).
                            ->disabled(fn (?Invoice $record) => $record && ! $record->isDraft())
                            ->afterStateUpdated(function (?Invoice $record, $state, Set $set) {
                                if ($record && $record->isDraft()) {
                                    $record->update(['diskon' => $state]);
                                    $record->recalculateTotals();
                                    $set('ppn', (float) $record->fresh()->ppn);
                                }
                            }),
                        // Revisi P2-3 (spek 9.9): PPN otomatis = tarif x DPP Nilai
                        // Lain (faktor x (subtotal - diskon)), snapshot tarif tersimpan
                        // per invoice. Toggle & override manual HANYA untuk draft --
                        // invoice terbit/lunas terkunci (tidak bisa dimatikan/diubah
                        // manual), tapi tetap dihitung ulang memakai snapshot-nya
                        // sendiri kalau barisnya berubah (tidak terpengaruh Pengaturan).
                        Forms\Components\Toggle::make('ppn_auto')
                            ->label('Hitung PPN otomatis')
                            ->hintAction(static::invoiceHelp('autoTax', 'PPN otomatis', 'Matikan untuk invoice tanpa PPN atau PPN manual (hanya bisa saat Draft).'))
                            ->disabled(fn (?Invoice $record) => $record && $record->status !== 'draft')
                            ->live()
                            ->afterStateUpdated(function (?Invoice $record, $state, Set $set) {
                                if (! $record || ! $record->isDraft()) {
                                    return;
                                }

                                $record->update($state
                                    ? $record->snapshotPpnFromSetting()
                                    : ['ppn_auto' => false, 'ppn' => 0]);
                                $record->recalculateTotals();
                                $set('ppn', (float) $record->fresh()->ppn);
                            }),
                        Forms\Components\TextInput::make('ppn')
                            ->label('PPN (Rp)')
                            ->numeric()
                            ->default(0)
                            ->hintAction(static::invoiceHelp('tax', 'PPN', fn (?Invoice $record) => $record?->ppn_auto
                                ? 'Otomatis: '.number_format((float) $record->ppn_rate, 2, ',', '.').'% x DPP Nilai Lain ('.$record->dpp_numerator.'/'.$record->dpp_denominator.' x (subtotal - diskon)), dibulatkan rupiah penuh.'
                                : 'PPN manual. Kosongkan (0) bila invoice tidak dikenakan PPN.'))
                            ->disabled(fn (?Invoice $record) => $record && ($record->ppn_auto || $record->status !== 'draft'))
                            ->dehydrated(false)
                            ->live()
                            ->afterStateUpdated(function (?Invoice $record, $state) {
                                if ($record && ! $record->ppn_auto && $record->status === 'draft') {
                                    $record->update(['ppn' => $state]);
                                    $record->recalculateTotals();
                                }
                            }),
                        Forms\Components\Placeholder::make('total')
                            ->label('Total')
                            ->extraAttributes(['class' => 'wms-invoice-total-field'])
                            ->content(fn (?Invoice $record) => $record ? 'Rp '.number_format((float) $record->total, 0, ',', '.') : null),
                    ]),
                Forms\Components\Section::make('Status invoice')
                    ->columnSpanFull()
                    ->headerActions([static::invoiceHelp('invoiceStatus', 'Status invoice', 'Kelola status sesuai hak akses dan tahap penagihan.')])
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        // Revisi C1: hanya transisi yang sah -- maju satu langkah;
                        // membuka kembali (mundur) hanya Supervisor. Divalidasi juga
                        // di sisi simpan (EditInvoice), bukan cuma opsi form ini.
                        Forms\Components\Select::make('status')
                            ->label('Status')
                            ->options(fn (?Invoice $record) => $record
                                ? $record->statusOptionsFor(auth()->user())
                                : ['draft' => 'Draft'])
                            ->disabled(fn (?Invoice $record) => $record?->isDraft() && ! (auth()->user()?->role?->canIssueInvoice() ?? false))
                            ->hintAction(static::invoiceHelp('status', 'Status invoice', fn (?Invoice $record) => $record?->isDraft()
                                ? 'Admin dapat menyiapkan Draft. Penerbitan invoice hanya oleh Supervisor.'
                                : 'Invoice sudah Terbit/Lunas: baris & diskon terkunci. Membuka kembali (mundur) hanya oleh Supervisor.'))
                            ->required(),
                    ]),
            ];

        if ($compact) {
            $periodFields = $schema[1]->getChildComponents();
            $amountFields = $schema[2]->getChildComponents();
            $statusFields = $schema[3]->getChildComponents();
            $schema = [
                Forms\Components\View::make('filament.invoices.edit-identity')->columnSpanFull(),
                Forms\Components\Group::make([
                    Forms\Components\View::make('filament.invoices.edit-section-heading')
                        ->viewData(['title' => 'Periode & pembayaran', 'help' => 'Periode menentukan rentang tagihan. Jatuh tempo digunakan untuk menghitung umur piutang.'])->columnSpanFull(),
                    ...$periodFields, ...$statusFields,
                ])->columns(2)->columnSpanFull()->extraAttributes(['class' => 'kent-invoice-edit-group']),
                Forms\Components\Group::make([
                    Forms\Components\View::make('filament.invoices.edit-section-heading')
                        ->viewData(['title' => 'Nominal & PPN', 'help' => 'Diskon dan PPN hanya dapat disesuaikan saat Draft. Perubahan langsung memperbarui perhitungan.'])->columnSpanFull(),
                    ...$amountFields,
                ])->columns(2)->columnSpanFull()->extraAttributes(['class' => 'kent-invoice-edit-group']),
            ];
        }

        return $form->schema($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->withoutRecordDrawer()->recordAction(null)->recordUrl(null)
            ->defaultSort('id', 'desc')
            ->inlineFilters()
            ->searchPlaceholder('Cari invoice, pelanggan, atau referensi')
            ->emptyStateHeading('Belum ada invoice sesuai pilihan')
            ->emptyStateDescription('Gunakan pratinjau untuk memeriksa tagihan, lalu generate invoice untuk bulan yang sudah berakhir.')
            ->columns([
                Tables\Columns\TextColumn::make('no')
                    ->label('No. Invoice')
                    ->weight('bold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('billing_month')
                    ->label('Bulan / Tahun')
                    ->date('F Y')
                    ->placeholder('Tagihan historis')
                    ->sortable(),
                Tables\Columns\TextColumn::make('customer.nama')
                    ->label('Pelanggan')
                    ->wrap()
                    ->sortable()
                    ->searchable(),
                // Billing C7: referensi tagihan bulanan & tanggal terbit (invoice lama: "—" / tanggal dibuat).
                Tables\Columns\TextColumn::make('billing_reference')
                    ->label('Referensi Tagihan')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('tanggal')
                    ->label('Tanggal Terbit')
                    ->state(fn (Invoice $record) => $record->tanggalTerbit()->format('d/m/Y'))
                    ->sortable(query: fn ($query, string $direction) => $query->orderByRaw('coalesce(tanggal, created_at) '.$direction)),
                Tables\Columns\TextColumn::make('metode')
                    ->label('Metode')
                    ->toggleable(isToggledHiddenByDefault: true)
                    // Revisi P0 Item 4 (2026-09-22): Invoice::metode sekarang
                    // diisi langsung dari PricingType::nama saat generate
                    // (lihat InvoiceGenerationService::generateForCustomer) --
                    // sudah berupa label siap tampil, bukan lagi kode enum
                    // ("per_palet_periode") yang butuh di-parse ulang di sini.
                    ->badge()->color('success'),
                // Header transaction bounds differ from the billed periods on each line.
                Tables\Columns\TextColumn::make('periode_awal')
                    ->label('Awal Transaksi')->date('d/m/Y')->toggleable(),
                Tables\Columns\TextColumn::make('periode_akhir')->label('Akhir Transaksi')->date('d/m/Y')->toggleable(),
                Tables\Columns\TextColumn::make('jatuh_tempo')->label('Jatuh Tempo')->date('d/m/Y')->placeholder('—')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('subtotal')->label('Subtotal')->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.'))->alignEnd()->toggleable(),
                Tables\Columns\TextColumn::make('diskon')->label('Diskon')->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.'))->alignEnd()->toggleable(),
                Tables\Columns\TextColumn::make('ppn')->label('PPN')->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.'))->alignEnd()->toggleable(),
                Tables\Columns\TextColumn::make('total')
                    ->label('Total')
                    ->weight('bold')
                    ->alignEnd()
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'draft' => 'Draft',
                        'terbit' => 'Terbit',
                        'lunas' => 'Lunas',
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state) => match ($state) {
                        'draft' => 'gray',
                        'terbit' => 'warning',
                        'lunas' => 'success',
                        default => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('customer_id')
                    ->placeholder('Semua pelanggan')
                    ->modifyFormFieldUsing(fn (Forms\Components\Select $field) => $field->hiddenLabel()->extraInputAttributes(['aria-label' => 'Pelanggan']))
                    ->label('Pelanggan')
                    ->options(fn () => Customer::pluck('nama', 'id')),
                Tables\Filters\SelectFilter::make('status')
                    ->placeholder('Semua status')
                    ->modifyFormFieldUsing(fn (Forms\Components\Select $field) => $field->hiddenLabel()->extraInputAttributes(['aria-label' => 'Status']))
                    ->options([
                        'draft' => 'Draft',
                        'terbit' => 'Terbit',
                        'lunas' => 'Lunas',
                    ]),
                Tables\Filters\Filter::make('belum_lunas')
                    ->label('Belum Lunas (Piutang)')
                    ->form([
                        Forms\Components\Select::make('isActive')
                            ->label('Piutang')->hiddenLabel()->extraInputAttributes(['aria-label' => 'Piutang'])
                            ->options([0 => 'Semua invoice', 1 => 'Belum lunas'])
                            ->default(0)
                            ->selectablePlaceholder(false),
                    ])
                    ->resetState(['isActive' => 0])
                    ->query(fn ($query) => $query->where('status', '!=', 'lunas')),
            ])
            ->actions([
                Tables\Actions\Action::make('rincianTagihan')->label('Rincian tagihan')->icon('heroicon-o-list-bullet')->color('primary')
                    ->url(fn (Invoice $record) => \App\Filament\Pages\RincianTagihan::getUrl(['invoice' => $record->id])),
                CompanyIdentityWarning::confirmBeforePrint(
                    Tables\Actions\Action::make('cetak')
                        ->label('Cetak PDF')
                        ->color('gray')
                        ->icon('heroicon-o-printer')
                        ->url(fn (Invoice $record) => route('invoices.print', $record))
                        ->openUrlInNewTab()
                ),
                \App\Filament\Support\InvoiceQuickEdit::configure(Tables\Actions\EditAction::make()),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            LinesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoices::route('/'),
            'edit' => Pages\EditInvoice::route('/{record}/edit'),
        ];
    }
}

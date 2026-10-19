<?php

namespace App\Filament\Resources;

use App\Filament\Exports\EFakturInvoiceExporter;
use App\Filament\Pages\LaporanJatuhTempoPeriode;
use App\Filament\Resources\InvoiceResource\Pages;
use App\Filament\Resources\InvoiceResource\RelationManagers\LinesRelationManager;
use App\Filament\Support\CompanyIdentityWarning;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\Billing\BillingBlocked;
use App\Services\InvoiceGenerationService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;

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

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas invoice')
                    ->columnSpanFull()
                    ->description('Nomor tagihan dan pelanggan yang ditagih.')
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
                    ->description('Periode pencatatan dan batas waktu pembayaran.')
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
                            ->helperText('Dipakai Laporan Piutang untuk hitung umur piutang. Default sama dengan Periode Akhir, bisa diubah kalau kesepakatan pembayaran dengan pelanggan ini beda.'),
                    ]),
                Forms\Components\Section::make('Ringkasan tagihan')
                    ->columnSpanFull()
                    ->description('Diskon dan pengaturan PPN pada Draft langsung memperbarui perhitungan. Status dan tanggal disimpan melalui tombol Simpan.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        // Review #1 T-6: Subtotal dulu tidak ditampilkan -- read-only
                        // (dihitung Invoice::recalculateTotals() dari SUM(invoice_lines.jumlah),
                        // bukan field yang diisi manual).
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
                            ->helperText('Nominal Rupiah, dikurangkan dari subtotal. Kosongkan bila tidak ada diskon.')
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
                            ->helperText('Matikan untuk invoice tanpa PPN atau PPN manual (hanya bisa saat Draft).')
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
                            ->helperText(fn (?Invoice $record) => $record?->ppn_auto
                                ? 'Otomatis: '.number_format((float) $record->ppn_rate, 2, ',', '.').'% x DPP Nilai Lain ('.$record->dpp_numerator.'/'.$record->dpp_denominator.' x (subtotal - diskon)), dibulatkan rupiah penuh.'
                                : 'PPN manual. Kosongkan (0) bila invoice tidak dikenakan PPN.')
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
                    ->description('Kelola status sesuai hak akses dan tahap penagihan.')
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
                            ->helperText(fn (?Invoice $record) => $record?->isDraft()
                                ? 'Admin dapat menyiapkan Draft. Penerbitan invoice hanya oleh Supervisor.'
                                : 'Invoice sudah Terbit/Lunas: baris & diskon terkunci. Membuka kembali (mundur) hanya oleh Supervisor.')
                            ->required(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Belum ada invoice sesuai pilihan')
            ->emptyStateDescription('Gunakan pratinjau untuk memeriksa tagihan, lalu generate invoice untuk bulan yang sudah berakhir.')
            ->columns([
                Tables\Columns\TextColumn::make('no')
                    ->label('No. Invoice')
                    ->weight('bold')
                    ->description(fn (Invoice $record): string => $record->billing_month?->translatedFormat('F Y') ?? 'Tagihan historis')
                    ->searchable(),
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
                    ->badge(),
                // Review 3 S7 (2026-09-08): kolom ini dulu berlabel
                // "Periode" polos -- padahal periode_awal/periode_akhir
                // BUKAN "periode yang ditagih" (itu ada per-BARIS di
                // invoice_lines, mis. "Periode 3 (28/09-27/10)" per cage,
                // bisa beda-beda per baris kalau invoice ini gabungan
                // beberapa cage) -- periode_akhir cuma tanggal GENERATE
                // dijalankan (lihat InvoiceGenerationService::createInvoiceFromPlan()),
                // periode_awal cuma tanggal transaksi PALING AWAL yang
                // ikut tertagih. Reviewer eksternal ketemu invoice yang
                // kepala-nya "28/09–30/09" (rentang generate 2 hari)
                // padahal baris tagihannya "Periode 3 (28/09–27/10)"
                // (periode 30 hari sungguhan) -- MEMBINGUNGKAN kalau
                // invoice ini sampai ke tangan pelanggan. Label diganti
                // jujur sesuai isinya, BUKAN mengubah data/logic apa pun
                // (blast radius nol ke perhitungan invoice).
                Tables\Columns\TextColumn::make('periode_awal')
                    ->label('Periode Transaksi')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->date()
                    ->formatStateUsing(fn (Invoice $record) => $record->periode_awal->format('d/m/Y').' – '.$record->periode_akhir->format('d/m/Y')),
                Tables\Columns\TextColumn::make('total')
                    ->label('Total')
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
                    ->label('Pelanggan')
                    ->options(fn () => Customer::pluck('nama', 'id')),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'terbit' => 'Terbit',
                        'lunas' => 'Lunas',
                    ]),
                Tables\Filters\Filter::make('belum_lunas')
                    ->label('Belum Lunas (Piutang)')
                    ->query(fn ($query) => $query->where('status', '!=', 'lunas')),
            ])
            ->headerActions([
                Tables\Actions\Action::make('generate')
                    ->label('Generate Invoice Bulanan')
                    ->icon('heroicon-o-bolt')
                    ->modalHeading('Generate Invoice Bulanan')
                    ->modalWidth('2xl')
                    ->modalDescription('Pilih satu pelanggan dan bulan yang sudah berakhir. Invoice Draft yang sudah ada akan dilengkapi; invoice Terbit/Lunas tetap terkunci.')
                    ->modalSubmitActionLabel('Generate invoice')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->form([
                        Forms\Components\Select::make('customer_id')
                            ->label('Pelanggan')
                            ->options(fn () => Customer::pluck('nama', 'id'))
                            ->searchable()
                            ->required(),
                        // Billing C8: BULAN TAGIHAN (bukan tanggal acuan). Bulan yang belum
                        // berakhir ditolak (KB8, pakai Pratinjau) dan bulan harus berurutan (R9).
                        Forms\Components\Select::make('bulan')
                            ->label('Bulan Tagihan')
                            ->options(fn () => self::bulanOptions())
                            ->default(fn () => now()->subMonthNoOverflow()->startOfMonth()->toDateString())
                            ->required()
                            ->helperText('Hanya bulan yang sudah berakhir yang bisa di-generate; bulan ditagih berurutan. Untuk bulan berjalan, gunakan Pratinjau Tagihan.'),
                    ])
                    ->action(function (array $data): void {
                        // Review 2 R1 (2026-09-07): reviewer melaporkan tombol
                        // ini "diam total" di browser sungguhan -- tidak ada
                        // modal/invoice/notifikasi/error sama sekali, padahal
                        // logic di InvoiceGenerationService sendiri lolos semua
                        // test otomatis (termasuk lewat Livewire::test()). Tidak
                        // bisa direproduksi ulang di sesi ini (browser tool tidak
                        // tersedia) -- kemungkinan besar exception yang tertelan
                        // diam-diam di suatu titik yang belum ketahuan. Try/catch
                        // eksplisit ini memastikan APAPUN yang gagal di sini
                        // sekarang WAJIB muncul sebagai notifikasi error yang
                        // kelihatan user (bukan menghilang tanpa jejak lagi),
                        // sesuai saran perbaikan di review.
                        try {
                            $customer = Customer::findOrFail($data['customer_id']);
                            $service = app(InvoiceGenerationService::class);
                            $invoices = $service->generateForCustomer($customer, Carbon::parse($data['bulan']));
                            $peringatan = $service->warnings;
                        } catch (BillingBlocked $e) {
                            // Billing C8: aturan penagihan (bulan belum berakhir / urutan bulan) -- bukan error sistem.
                            Notification::make()
                                ->title('Generate ditolak')
                                ->body($e->getMessage())
                                ->warning()
                                ->persistent()
                                ->send();

                            return;
                        } catch (\Throwable $e) {
                            report($e);

                            Notification::make()
                                ->title('Gagal generate invoice')
                                ->body('Terjadi kesalahan saat memproses: '.$e->getMessage())
                                ->danger()
                                ->persistent()
                                ->send();

                            return;
                        }

                        // Billing C5: cage yang tidak bisa ditagih (tanpa pricing type /
                        // belum ada tarif) dilaporkan, tidak diam-diam terlewat.
                        if ($peringatan !== []) {
                            Notification::make()
                                ->title(count($peringatan).' cage tidak bisa ditagih')
                                ->body(implode("\n", array_slice($peringatan, 0, 8)).(count($peringatan) > 8 ? "\n…dan ".(count($peringatan) - 8).' lainnya.' : ''))
                                ->warning()
                                ->persistent()
                                ->send();
                        }

                        if ($invoices->isEmpty()) {
                            Notification::make()
                                ->title('Tidak ada yang perlu ditagih')
                                ->body('Semua periode/movement customer ini sampai tanggal tersebut sudah ditagih sebelumnya.')
                                ->warning()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title($service->appendedToExisting
                                ? 'Invoice Draft bulan ini diperbarui (baris baru ditambahkan)'
                                : $invoices->count().' invoice berhasil dibuat')
                            ->success()
                            ->send();
                    }),
                // Billing C8: generate SEMUA customer untuk satu bulan tagihan -- tiap
                // customer diproses sendiri-sendiri; yang ditolak (bulan belum berakhir /
                // urutan bulan) tidak menghentikan yang lain. Ringkasan per customer.
                Tables\Actions\Action::make('generateSemua')
                    ->label('Generate Semua Customer')
                    ->icon('heroicon-o-rectangle-stack')
                    ->color('gray')
                    ->modalHeading('Generate Semua Customer')
                    ->modalWidth('xl')
                    ->modalSubmitActionLabel('Generate semua pelanggan')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->form([
                        Forms\Components\Select::make('bulan')
                            ->label('Bulan Tagihan')
                            ->options(fn () => self::bulanOptions())
                            ->default(fn () => now()->subMonthNoOverflow()->startOfMonth()->toDateString())
                            ->required(),
                    ])
                    ->modalDescription('Membuat (atau melengkapi Draft) satu invoice per customer untuk bulan yang dipilih.')
                    ->action(function (array $data): void {
                        $bulan = Carbon::parse($data['bulan']);
                        $service = app(InvoiceGenerationService::class);
                        $baris = [];
                        $dibuat = 0;
                        $ditolak = 0;

                        foreach (Customer::whereHas('rateCards')->orderBy('kode')->get() as $customer) {
                            try {
                                $hasil = $service->generateForCustomer($customer, $bulan);
                            } catch (BillingBlocked $e) {
                                $ditolak++;
                                $baris[] = "{$customer->kode}: DITOLAK — ".$e->getMessage();

                                continue;
                            } catch (\Throwable $e) {
                                report($e);
                                $ditolak++;
                                $baris[] = "{$customer->kode}: GAGAL — ".$e->getMessage();

                                continue;
                            }

                            if ($hasil->isEmpty()) {
                                $baris[] = "{$customer->kode}: tidak ada tagihan baru".($service->warnings ? ' ('.count($service->warnings).' peringatan)' : '');

                                continue;
                            }

                            $dibuat++;
                            $invoice = $hasil->first();
                            $baris[] = "{$customer->kode}: {$invoice->no} — {$invoice->lines()->count()} baris, Rp ".number_format((float) $invoice->total, 0, ',', '.').($service->warnings ? ' ('.count($service->warnings).' peringatan)' : '');
                        }

                        Notification::make()
                            ->title("Generate {$bulan->translatedFormat('F Y')}: {$dibuat} invoice dibuat/diperbarui, {$ditolak} ditolak")
                            ->body(implode("\n", $baris))
                            ->color($ditolak ? 'warning' : 'success')
                            ->persistent()
                            ->send();
                    }),
                // Billing C8 (KB8): PRATINJAU tagihan sebuah bulan (boleh bulan berjalan) --
                // tidak menyimpan apa pun; hasilnya tampil sebagai panel di atas tabel.
                Tables\Actions\Action::make('pratinjau')
                    ->label('Pratinjau Tagihan')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading('Pratinjau Tagihan')
                    ->modalWidth('2xl')
                    ->modalSubmitActionLabel('Lihat pratinjau')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->form([
                        Forms\Components\Select::make('customer_id')
                            ->label('Pelanggan')
                            ->options(fn () => Customer::pluck('nama', 'id'))
                            ->required(),
                        Forms\Components\Select::make('bulan')
                            ->label('Bulan Tagihan')
                            ->options(fn () => self::bulanOptions())
                            ->default(fn () => now()->startOfMonth()->toDateString())
                            ->required(),
                    ])
                    ->modalDescription('Menghitung perkiraan invoice tanpa menyimpan apa pun.')
                    ->action(function (array $data, ListRecords $livewire): void {
                        $customer = Customer::findOrFail($data['customer_id']);
                        $hasil = app(InvoiceGenerationService::class)->previewForCustomer($customer, Carbon::parse($data['bulan']));

                        $livewire->preview = [
                            'customer' => "{$customer->kode} — {$customer->nama}",
                            'bulan' => $hasil['month']->translatedFormat('F Y'),
                            'blocked' => $hasil['blocked'],
                            'warnings' => $hasil['warnings'],
                            'lines' => $hasil['lines'],
                            'subtotal' => $hasil['subtotal'],
                            'dpp' => $hasil['dpp'],
                            'ppn' => $hasil['ppn'],
                            'total' => $hasil['total'],
                        ];
                    }),
                // Revisi lanjutan #16 (2026-09-23): export untuk kebutuhan
                // upload e-Faktur (kolom NPWP/DPP/PPN/No. Invoice/Tanggal,
                // lihat App\Filament\Exports\EFakturInvoiceExporter).
                // Invoice `draft` SENGAJA dikecualikan tanpa syarat (bukan
                // cuma lewat filter status opsional) -- draft belum benar-
                // benar diterbitkan, tidak boleh ikut terlaporkan ke pajak
                // walau admin lupa set filter status dulu.
                Tables\Actions\ExportAction::make('exportEFaktur')
                    ->label('Export e-Faktur')
                    ->color('gray')
                    ->modalHeading('Export e-Faktur')
                    ->modalDescription('Export mencakup invoice Terbit dan Lunas. Invoice Draft dikecualikan dari data pajak.')
                    ->modalSubmitActionLabel('Export e-Faktur')
                    ->stickyModalHeader()
                    ->icon('heroicon-o-document-arrow-down')
                    ->exporter(EFakturInvoiceExporter::class)
                    ->modifyQueryUsing(fn ($query) => $query->where('status', '!=', 'draft')),
            ])
            ->actions([
                CompanyIdentityWarning::confirmBeforePrint(
                    Tables\Actions\Action::make('cetak')
                        ->label('Cetak PDF')
                        ->color('gray')
                        ->icon('heroicon-o-printer')
                        ->url(fn (Invoice $record) => route('invoices.print', $record))
                        ->openUrlInNewTab()
                ),
                Tables\Actions\EditAction::make(),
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

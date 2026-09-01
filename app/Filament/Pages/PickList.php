<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Models\Cage;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Services\FifoService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * Pick List + FIFO (screen 14, prd.md §5.4 poin 2-3). Admin pilih Outbound
 * Order, klik "Generate Pick List" -> FifoService pilih cage FIFO otomatis
 * per baris SKU. Admin boleh override SATU baris (ganti cage lain) tapi
 * wajib isi alasan (prd.md §5.4 poin 3) -- lihat action `override` di
 * bawah, kolom `alasan_override` di tabel `picks`.
 */
class PickList extends Page implements HasTable
{
    use InteractsWithTable;

    /**
     * Layar back office (prd.md §4) — Forklift Driver/Gate Security
     * dibatasi "HANYA" ke layar scan mereka, jadi tidak termasuk ini.
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $navigationLabel = 'Pick List + FIFO';

    protected static ?string $title = 'Pick List + FIFO';

    protected static string $view = 'filament.pages.pick-list';

    #[Url]
    public ?int $outboundOrderId = null;

    #[Computed]
    public function outboundOrder(): ?OutboundOrder
    {
        return $this->outboundOrderId ? OutboundOrder::with('customer')->find($this->outboundOrderId) : null;
    }

    #[Computed]
    public function selectableOrders(): array
    {
        return OutboundOrder::whereIn('status', ['draft', 'proses'])
            ->orderByDesc('id')
            ->get()
            ->mapWithKeys(fn (OutboundOrder $o) => [$o->id => "{$o->no} — {$o->customer->nama}"])
            ->all();
    }

    public function selectOrder(?int $orderId): void
    {
        $this->outboundOrderId = $orderId;
    }

    public function generate(): void
    {
        $order = $this->outboundOrder;

        if (! $order) {
            return;
        }

        $result = app(FifoService::class)->generatePickList($order);

        if ($order->status === 'draft') {
            $order->update(['status' => 'proses']);
        }

        $totalShortage = collect($result['lines'])->sum('shortage_dus');

        if ($totalShortage > 0) {
            Notification::make()
                ->title('Pick List dibuat, tapi stock tidak cukup')
                ->body("Kurang {$totalShortage} dus dari total kebutuhan — cage yang tersedia sudah dialokasikan semua.")
                ->warning()
                ->send();
        } else {
            Notification::make()
                ->title('Pick List berhasil dibuat')
                ->success()
                ->send();
        }

        unset($this->outboundOrder);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Pick::query()
                ->when(
                    $this->outboundOrderId,
                    fn (Builder $q) => $q->where('outbound_id', $this->outboundOrderId),
                    fn (Builder $q) => $q->whereRaw('1 = 0'),
                )
                ->with(['cage.product', 'cage.location', 'outboundLine.product']))
            ->columns([
                Tables\Columns\TextColumn::make('outboundLine.product.kode')
                    ->label('SKU'),
                Tables\Columns\TextColumn::make('cage.cage_id')
                    ->label('Cage')
                    ->fontFamily('mono')
                    ->url(fn (Pick $record) => \App\Filament\Resources\CageResource::getUrl('view', ['record' => $record->cage]))
                    ->openUrlInNewTab(),
                Tables\Columns\TextColumn::make('cage.location.kode')
                    ->label('Lokasi'),
                Tables\Columns\TextColumn::make('dus_rencana')
                    ->label('Dus Rencana')
                    ->numeric(),
                Tables\Columns\TextColumn::make('cage.jumlah_dus_sisa')
                    ->label('Sisa di Cage')
                    ->numeric(),
                // Review #1 T-7 (2026-09-02): prd.md §7.2 minta "no. cage,
                // lokasi, jumlah dus yang diambil, berat" -- kolom berat
                // sebelumnya tidak ada sama sekali. Sebelum discan
                // (net_kg_keluar belum terisi), berat aktual belum ada --
                // ditampilkan estimasi dari dus_rencana x berat_per_dus
                // produk (jelas ditandai "≈" bukan angka final). Setelah
                // discan, berat AKTUAL (net_kg_keluar dari PartialPickService)
                // yang ditampilkan, bukan estimasi lagi.
                Tables\Columns\TextColumn::make('berat')
                    ->label('Berat (kg)')
                    ->state(function (Pick $record) {
                        if ($record->net_kg_keluar !== null) {
                            // Format polos (bukan format Rp) -- konsisten
                            // dengan tampilan berat kg lain di aplikasi
                            // (pdf.surat-jalan, View Cage), bukan gaya baru.
                            return number_format((float) $record->net_kg_keluar, 2).' kg';
                        }

                        $estimasi = $record->dus_rencana * (float) $record->outboundLine->product->berat_per_dus;

                        return '≈ '.number_format($estimasi, 2).' kg';
                    }),
                Tables\Columns\IconColumn::make('picked_at')
                    ->label('Sudah Discan')
                    ->boolean(),
                Tables\Columns\TextColumn::make('alasan_override')
                    ->label('Alasan Override')
                    ->placeholder('—'),
            ])
            ->actions([
                Tables\Actions\Action::make('override')
                    ->label('Override Cage')
                    ->icon('heroicon-o-arrow-path')
                    ->visible(fn (Pick $record) => $record->picked_at === null)
                    ->form([
                        Forms\Components\Select::make('cage_id')
                            ->label('Ganti ke Cage')
                            ->options(function (Pick $record) {
                                return Cage::query()
                                    ->where('product_id', $record->outboundLine->product_id)
                                    ->where('customer_id', $record->outboundLine->outboundOrder->customer_id)
                                    ->whereIn('status', [CageStatus::STORED->value, CageStatus::PARTIAL->value])
                                    ->where('id', '!=', $record->cage_id)
                                    ->get()
                                    ->mapWithKeys(fn (Cage $c) => [$c->id => "{$c->cage_id} (sisa {$c->jumlah_dus_sisa} dus, masuk {$c->tgl_masuk->format('d/m/Y')})"]);
                            })
                            ->required(),
                        Forms\Components\Textarea::make('alasan_override')
                            ->label('Alasan Override')
                            ->required()
                            ->helperText('Wajib diisi — kenapa cage FIFO otomatis diganti manual (prd.md §5.4).'),
                    ])
                    ->action(function (Pick $record, array $data): void {
                        $newCage = Cage::findOrFail($data['cage_id']);

                        $record->update([
                            'cage_id' => $newCage->id,
                            'dus_rencana' => min($record->dus_rencana, $newCage->jumlah_dus_sisa),
                            'alasan_override' => $data['alasan_override'],
                        ]);

                        Notification::make()->title('Cage berhasil diganti')->success()->send();
                    }),
            ]);
    }
}

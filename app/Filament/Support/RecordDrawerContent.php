<?php

namespace App\Filament\Support;

use App\Filament\Resources\CageResource;
use App\Filament\Resources\InboundOrderResource;
use App\Filament\Resources\InvoiceResource;
use App\Models\Cage;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Support\LocationCode;
use App\UserRole;
use Filament\Infolists\Components\Livewire;
use Filament\Infolists\Components\Group;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Illuminate\Database\Eloquent\Model;

class RecordDrawerContent
{
    public static function resource(string $kind): string
    {
        return match ($kind) {
            'cage' => CageResource::class,
            'inbound' => InboundOrderResource::class,
            'invoice' => InvoiceResource::class,
            default => abort(404),
        };
    }

    public static function authorize(string $kind, Model $record): void
    {
        // Floor staff receive stock information only, without prices or billing links.
        if ($kind === 'cage' && auth()->user()?->role === UserRole::FORKLIFT_DRIVER) {
            return;
        }
        abort_unless(static::resource($kind)::canView($record), 403);
    }

    public static function infolist(Infolist $infolist, Model $record): Infolist
    {
        if ($record instanceof Cage) {
            if (auth()->user()?->role === UserRole::FORKLIFT_DRIVER) {
                return $infolist->schema([
                    Section::make('Informasi cage')->columns(2)->schema([
                        TextEntry::make('cage_id')->label('Cage'),
                        TextEntry::make('status')->formatStateUsing(fn ($state) => $state->label())->badge(),
                        TextEntry::make('customer.nama')->label('Pelanggan')->columnSpanFull(),
                        TextEntry::make('product.kode')->label('SKU'),
                        TextEntry::make('location.kode')->formatStateUsing(fn (?string $state) => LocationCode::html($state))->label('Lokasi')->placeholder('—'),
                        TextEntry::make('stack_position')->label('Level')->placeholder('—'),
                        TextEntry::make('jumlah_dus_sisa')->label('Dus sisa'),
                        TextEntry::make('net_kg')->label('Berat bersih (kg)')->numeric(2),
                    ]),
                ]);
            }

            return CageResource::infolist($infolist);
        }
        if ($record instanceof InboundOrder) {
            return $infolist->schema(InboundOrderResource::detailSchema());
        }
        if ($record instanceof Invoice) {
            return $infolist->schema([
                Group::make()->columnSpanFull()->extraAttributes([
                    'class' => 'kent-invoice-steps',
                    'x-data' => '{ invoiceStep: "summary" }',
                    'x-on:invoice-section.window' => 'if ($event.detail.id === '.(int) $record->id.') { invoiceStep = "charges"; $el.closest(".fi-modal-content").scrollTop = 0; }',
                ])->schema([
                Group::make()->columnSpanFull()->extraAttributes(['x-show' => 'invoiceStep === "summary"', 'class' => 'kent-invoice-step-summary'])->schema([
                Section::make('Ringkasan invoice')->extraAttributes(['class' => 'kent-invoice-summary-section'])->columns(['default' => 1, 'sm' => 2])->schema([
                    TextEntry::make('customer.nama')->label('Pelanggan')->columnSpanFull(),
                    TextEntry::make('no')->label('No. Invoice'),
                    TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => ucfirst($state))
                        ->color(fn ($state) => match ($state) {
                            'lunas' => 'success', 'terbit' => 'warning', default => 'gray'
                        }),
                    TextEntry::make('billing_reference')->label('Referensi Tagihan')->placeholder('—'),
                    TextEntry::make('metode')->label('Metode'),
                    TextEntry::make('periode_awal')->date('d/m/Y')->label('Periode Awal'),
                    TextEntry::make('periode_akhir')->date('d/m/Y')->label('Periode Akhir'),
                    TextEntry::make('jatuh_tempo')->date('d/m/Y')->label('Jatuh Tempo')->placeholder('—'),
                ]),
                Section::make('Rincian nominal')->extraAttributes(['class' => 'kent-invoice-summary-section'])->columns(2)->schema(array_map(
                    fn ($name, $label) => TextEntry::make($name)->label($label)->formatStateUsing(fn ($state) => 'Rp '.number_format((float) $state, 0, ',', '.')),
                    ['subtotal', 'diskon', 'ppn', 'total'], ['Subtotal', 'Diskon', 'PPN', 'Total']
                )),
                ]),
                Group::make()->columnSpanFull()->extraAttributes(['x-show' => 'invoiceStep === "charges"', 'x-cloak' => '', 'class' => 'kent-invoice-step-charges'])->schema([
                    ViewEntry::make('charge_navigation')->view('filament.invoices.charge-navigation')->columnSpanFull(),
                        Livewire::make(InvoiceResource\RelationManagers\LinesRelationManager::class, fn (Invoice $record): array => [
                            'ownerRecord' => $record, 'pageClass' => InvoiceResource\Pages\EditInvoice::class,
                        ])->key(fn (Invoice $record): string => 'invoice-drawer-lines-'.$record->id),
                ]),
                ]),
            ]);
        }

        return $infolist;
    }
}

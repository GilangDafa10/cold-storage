{{--
    Review 2 Y13 (2026-09-07): view kustom (default-nya pakai blade
    vendor Filament tanpa tab) -- ditambah <x-invoicing-tabs> di atas
    tabel, sisanya replika struktur vendor
    (filament/filament/resources/views/resources/pages/list-records.blade.php)
    supaya render hook & class wrapper resource tetap sama, cuma
    disisipi tab bar.
--}}
<x-filament-panels::page
    @class([
        'fi-resource-list-records-page',
        'fi-resource-'.str_replace('/', '-', $this->getResource()::getSlug()),
    ])
>
    <div class="flex flex-col gap-y-6">
        <x-invoicing-tabs active="invoice" />

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE, scopes: $this->getRenderHookScopes()) }}

        {{-- Billing C8: panel Pratinjau Tagihan (perkiraan, TIDAK disimpan). Warna/ukuran
             inline (class Tailwind sembarang tidak ada di CSS bundle). --}}
        @if ($preview)
            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200" data-testid="pratinjau-tagihan">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem;">
                    <div>
                        <div style="font-size: 1.05rem; font-weight: 700;">Pratinjau Tagihan — {{ $preview['bulan'] }}</div>
                        <div style="font-size: 0.85rem; color: #555;">{{ $preview['customer'] }} · perkiraan, belum disimpan</div>
                    </div>
                    <x-filament::button wire:click="tutupPratinjau" color="gray" size="sm">Tutup</x-filament::button>
                </div>

                @if ($preview['blocked'])
                    <div style="margin-top: 0.75rem; padding: 0.6rem 0.8rem; border-radius: 0.5rem; background-color: rgb(var(--warning-50)); border: 1px solid rgb(var(--warning-500)); font-size: 0.85rem;">
                        ⚠ {{ $preview['blocked'] }}
                    </div>
                @endif

                @foreach ($preview['warnings'] as $peringatan)
                    <div style="margin-top: 0.5rem; padding: 0.5rem 0.8rem; border-radius: 0.5rem; background-color: rgb(var(--warning-50)); font-size: 0.82rem;">⚠ {{ $peringatan }}</div>
                @endforeach

                @if (count($preview['lines']) === 0)
                    <p style="margin-top: 1rem; font-size: 0.9rem; color: #555;">Tidak ada tagihan untuk bulan ini.</p>
                @else
                    <div style="overflow-x: auto; margin-top: 1rem;">
                        <table style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
                            <thead>
                                <tr style="background: #f3f4f6; text-align: left;">
                                    <th style="padding: 6px 8px;">Deskripsi</th>
                                    <th style="padding: 6px 8px; text-align: right;">Qty</th>
                                    <th style="padding: 6px 8px;">Satuan</th>
                                    <th style="padding: 6px 8px; text-align: right;">Tarif</th>
                                    <th style="padding: 6px 8px; text-align: right;">Jumlah</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($preview['lines'] as $baris)
                                    <tr style="border-top: 1px solid #e5e7eb;">
                                        <td style="padding: 6px 8px;">{{ $baris['deskripsi'] }}</td>
                                        <td style="padding: 6px 8px; text-align: right;">{{ number_format($baris['qty'], 2, ',', '.') }}</td>
                                        <td style="padding: 6px 8px;">{{ $baris['satuan'] }}</td>
                                        <td style="padding: 6px 8px; text-align: right;">Rp {{ number_format($baris['tarif'], 0, ',', '.') }}</td>
                                        <td style="padding: 6px 8px; text-align: right;">Rp {{ number_format($baris['jumlah'], 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div style="margin-top: 0.75rem; margin-left: auto; max-width: 20rem; font-size: 0.9rem;">
                        <div style="display: flex; justify-content: space-between;"><span>Subtotal</span><span>Rp {{ number_format($preview['subtotal'], 0, ',', '.') }}</span></div>
                        <div style="display: flex; justify-content: space-between;"><span>DPP Nilai Lain</span><span>Rp {{ number_format($preview['dpp'], 0, ',', '.') }}</span></div>
                        <div style="display: flex; justify-content: space-between;"><span>PPN</span><span>Rp {{ number_format($preview['ppn'], 0, ',', '.') }}</span></div>
                        <div style="display: flex; justify-content: space-between; font-weight: 700; border-top: 1px solid #999; margin-top: 0.25rem; padding-top: 0.25rem;"><span>Total (perkiraan)</span><span>Rp {{ number_format($preview['total'], 0, ',', '.') }}</span></div>
                    </div>
                @endif
            </div>
        @endif

        <x-filament-panels::resources.tabs />

        {{ $this->table }}

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</x-filament-panels::page>

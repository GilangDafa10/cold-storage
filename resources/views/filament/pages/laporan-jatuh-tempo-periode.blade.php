<x-filament-panels::page>
    <x-invoicing-tabs active="jatuh-tempo-periode" />

    {{--
        Billing C9: Pratinjau Tagihan Bulan -- semua customer, dihitung dengan
        mesin yang sama dengan Generate Invoice (dry-run, tidak menyimpan). Warna
        & ukuran pakai inline style / komponen Filament (class Tailwind sembarang
        tidak ada di CSS bundle -- lihat NoDeadTailwindClassesTest).
    --}}
    <x-filament::section>
        <x-slot name="heading">
            <div class="flex items-center gap-2">
                <x-filament::icon icon="heroicon-o-calendar-days" class="h-5 w-5" style="color: rgb(var(--primary-500));" />
                Pratinjau Tagihan — {{ \Illuminate\Support\Carbon::parse($bulan)->translatedFormat('F Y') }}
            </div>
        </x-slot>

        <x-slot name="description">
            Perkiraan invoice tiap customer untuk bulan yang dipilih, dihitung dengan mesin yang sama dengan
            "Generate Invoice Bulanan" — tidak ada yang disimpan. Generate sungguhan baru bisa setelah bulan berakhir dan
            bulan-bulan sebelumnya sudah di-generate.
        </x-slot>

        <x-slot name="headerEnd">
            <x-filament::badge color="primary" size="lg">
                Total perkiraan Rp {{ number_format($this->totalPerkiraan(), 0, ',', '.') }}
            </x-filament::badge>
        </x-slot>

        <div class="wms-workspace-toolbar wms-billing-filters">
            <label class="wms-workspace-label">
                Bulan Tagihan
                <select wire:model.live="bulan" class="wms-workspace-control">
                    @foreach ($this->bulanOptions as $nilai => $label)
                        <option value="{{ $nilai }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="wms-workspace-label">
                Pelanggan
                <select wire:model.live="customerId" class="wms-workspace-control">
                    <option value="">Semua pelanggan</option>
                    @foreach ($this->customers as $customer)
                        <option value="{{ $customer->id }}">{{ $customer->kode }} — {{ $customer->nama }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        @if ($this->rows->isEmpty())
            <div class="flex flex-col items-center gap-2 py-8 text-center">
                <x-filament::icon icon="heroicon-o-check-circle" class="h-8 w-8" style="color: rgb(var(--success-500));" />
                <p class="text-sm font-medium text-gray-700">Belum ada customer dengan tarif.</p>
            </div>
        @else
            <div class="wms-billing-rows" data-testid="pratinjau-rows">
                @foreach ($this->rows as $row)
                    @php($p = $row['preview'])
                    <div wire:key="row-{{ $row['customer']->id }}" class="wms-billing-row">
                        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 0.5rem;">
                            <div>
                                <span style="font-weight: 700;">{{ $row['customer']->kode }}</span>
                                <span style="color: #555;"> — {{ $row['customer']->nama }}</span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 0.75rem;">
                                <x-filament::badge :color="\App\Filament\Pages\LaporanJatuhTempoPeriode::statusColor($row['status'])">
                                    {{ \App\Filament\Pages\LaporanJatuhTempoPeriode::statusLabel($row['status']) }}
                                </x-filament::badge>
                                <span style="font-weight: 700;">Rp {{ number_format($p['total'], 0, ',', '.') }}</span>
                            </div>
                        </div>

                        @if ($row['invoice'])
                            <div style="margin-top: 0.4rem; font-size: 0.8rem; color: #555;">
                                Invoice bulan ini: <a href="{{ \App\Filament\Resources\InvoiceResource::getUrl('edit', ['record' => $row['invoice']]) }}" target="_blank" style="color: rgb(var(--primary-600)); font-weight: 600;">{{ $row['invoice']->no }}</a>
                                ({{ ucfirst($row['invoice']->status) }})
                            </div>
                        @endif

                        @if ($row['status'] === 'diblokir' && $p['blocked'])
                            <div style="margin-top: 0.5rem; padding: 0.5rem 0.75rem; border-radius: 0.5rem; background-color: rgb(var(--danger-50)); font-size: 0.82rem;">⛔ {{ $p['blocked'] }}</div>
                        @endif

                        @foreach ($p['warnings'] as $peringatan)
                            <div style="margin-top: 0.4rem; padding: 0.45rem 0.75rem; border-radius: 0.5rem; background-color: rgb(var(--warning-50)); font-size: 0.82rem;">⚠ {{ $peringatan }}</div>
                        @endforeach

                        @if (count($p['lines']) > 0)
                            <details style="margin-top: 0.6rem;">
                                <summary style="cursor: pointer; font-size: 0.85rem; font-weight: 600; color: rgb(var(--primary-600));">
                                    {{ count($p['lines']) }} baris · subtotal Rp {{ number_format($p['subtotal'], 0, ',', '.') }} · PPN Rp {{ number_format($p['ppn'], 0, ',', '.') }}
                                </summary>
                                <div class="wms-workspace-scroll">
                                    <table class="wms-workspace-table">
                                        <thead>
                                            <tr >
                                                <th>Deskripsi</th>
                                                <th class="wms-number">Qty</th>
                                                <th>Satuan</th>
                                                <th class="wms-number">Tarif</th>
                                                <th class="wms-number">Jumlah</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($p['lines'] as $baris)
                                                <tr >
                                                    <td>{{ $baris['deskripsi'] }}</td>
                                                    <td class="wms-number">{{ number_format($baris['qty'], 2, ',', '.') }}</td>
                                                    <td>{{ $baris['satuan'] }}</td>
                                                    <td class="wms-number">Rp {{ number_format($baris['tarif'], 0, ',', '.') }}</td>
                                                    <td class="wms-number">Rp {{ number_format($baris['jumlah'], 0, ',', '.') }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>

</x-filament-panels::page>

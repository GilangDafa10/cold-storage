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

        <div style="display: flex; flex-wrap: wrap; gap: 1rem; margin-bottom: 1rem;">
            <label style="display: flex; flex-direction: column; gap: 0.25rem; font-size: 0.8rem; font-weight: 600;">
                Bulan Tagihan
                <select wire:model.live="bulan" style="min-height: 2.5rem; padding: 0 0.75rem; border-radius: 0.5rem; border: 1px solid #d1d5db; background: #fff; font-weight: 400;">
                    @foreach ($this->bulanOptions as $nilai => $label)
                        <option value="{{ $nilai }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label style="display: flex; flex-direction: column; gap: 0.25rem; font-size: 0.8rem; font-weight: 600;">
                Pelanggan
                <select wire:model.live="customerId" style="min-height: 2.5rem; padding: 0 0.75rem; border-radius: 0.5rem; border: 1px solid #d1d5db; background: #fff; font-weight: 400;">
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
            <div style="display: flex; flex-direction: column; gap: 0.75rem;" data-testid="pratinjau-rows">
                @foreach ($this->rows as $row)
                    @php($p = $row['preview'])
                    <div wire:key="row-{{ $row['customer']->id }}" style="border: 1px solid #e5e7eb; border-radius: 0.75rem; padding: 0.9rem 1rem;">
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
                                <div style="overflow-x: auto; margin-top: 0.5rem;">
                                    <table style="width: 100%; border-collapse: collapse; font-size: 0.82rem;">
                                        <thead>
                                            <tr style="background: #f3f4f6; text-align: left;">
                                                <th style="padding: 5px 8px;">Deskripsi</th>
                                                <th style="padding: 5px 8px; text-align: right;">Qty</th>
                                                <th style="padding: 5px 8px;">Satuan</th>
                                                <th style="padding: 5px 8px; text-align: right;">Tarif</th>
                                                <th style="padding: 5px 8px; text-align: right;">Jumlah</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($p['lines'] as $baris)
                                                <tr style="border-top: 1px solid #e5e7eb;">
                                                    <td style="padding: 5px 8px;">{{ $baris['deskripsi'] }}</td>
                                                    <td style="padding: 5px 8px; text-align: right;">{{ number_format($baris['qty'], 2, ',', '.') }}</td>
                                                    <td style="padding: 5px 8px;">{{ $baris['satuan'] }}</td>
                                                    <td style="padding: 5px 8px; text-align: right;">Rp {{ number_format($baris['tarif'], 0, ',', '.') }}</td>
                                                    <td style="padding: 5px 8px; text-align: right;">Rp {{ number_format($baris['jumlah'], 0, ',', '.') }}</td>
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

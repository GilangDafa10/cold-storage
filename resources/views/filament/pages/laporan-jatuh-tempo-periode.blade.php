<x-filament-panels::page>
    <x-invoicing-tabs active="jatuh-tempo-periode" />

    {{--
        UI redesign (2026-09-08, user lapor halaman ini "flat banget"):
        sebelumnya cuma <p> deskripsi + <table> mentah tanpa pembungkus
        apa pun -- diganti <x-filament::section> (kartu konsisten dengan
        halaman lain di app ini), ditambah badge Metode berwarna
        (<x-filament::badge>, dipilih SENGAJA karena pewarnaannya lewat
        CSS variable inline, bukan class Tailwind mentah yang bisa
        hilang dari compiled bundle -- lihat catatan panjang soal pola
        bug ini di AdminPanelProvider), ringkasan jumlah di header
        section, dan empty state positif + ikon (pola sama dengan
        attention-widget.blade.php: "aman" lebih baik dari "tidak ada."
        polos).
    --}}
    <x-filament::section>
        <x-slot name="heading">
            <div class="flex items-center gap-2">
                <x-filament::icon icon="heroicon-o-calendar-days" class="h-5 w-5" style="color: rgb(var(--primary-500));" />
                Cage Jatuh Tempo Periode Baru — {{ now()->translatedFormat('F Y') }}
            </div>
        </x-slot>

        <x-slot name="description">
            Cage dengan tarif per periode (per palet/periode atau per kg/periode) yang periode 30 harinya
            memasuki periode baru bulan ini dan belum ditagih — cek ini sebelum klik "Generate Invoice Bulanan".
        </x-slot>

        <x-slot name="headerEnd">
            <x-filament::badge :color="$this->dueCages->isEmpty() ? 'success' : 'warning'" size="lg">
                {{ $this->dueCages->count() }} cage
            </x-filament::badge>
        </x-slot>

        @if ($this->dueCages->isEmpty())
            <div class="flex flex-col items-center gap-2 py-8 text-center">
                <x-filament::icon icon="heroicon-o-check-circle" class="h-8 w-8" style="color: rgb(var(--success-500));" />
                <p class="text-sm font-medium text-gray-700">Tidak ada cage yang jatuh tempo periode baru bulan ini.</p>
                <p class="text-sm text-gray-500">Semua cage bertarif periode sudah tertagih sampai bulan ini.</p>
            </div>
        @else
            <div class="overflow-x-auto rounded-lg border border-gray-200">
                <table class="w-full text-sm">
                    <thead style="background-color: rgb(var(--gray-50));">
                        <tr>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500" style="text-transform: uppercase; letter-spacing: 0.05em;">Cage ID</th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500" style="text-transform: uppercase; letter-spacing: 0.05em;">Pelanggan</th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500" style="text-transform: uppercase; letter-spacing: 0.05em;">Produk</th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500" style="text-transform: uppercase; letter-spacing: 0.05em;">Metode</th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500" style="text-transform: uppercase; letter-spacing: 0.05em;">Periode Ke</th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500" style="text-transform: uppercase; letter-spacing: 0.05em;">Tgl Mulai</th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500" style="text-transform: uppercase; letter-spacing: 0.05em;">Tgl Selesai</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach ($this->dueCages as $row)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 font-mono">
                                    <a href="{{ \App\Filament\Resources\CageResource::getUrl('view', ['record' => $row['cage']]) }}" target="_blank" class="font-medium wms-hover-underline" style="color: rgb(var(--primary-600));">
                                        {{ $row['cage']->cage_id }}
                                    </a>
                                </td>
                                <td class="px-4 py-3">{{ $row['cage']->customer->nama }}</td>
                                <td class="px-4 py-3 font-mono text-xs">{{ $row['cage']->product->kode }}</td>
                                <td class="px-4 py-3">
                                    <x-filament::badge :color="$row['metode'] === \App\RateCardMethod::PER_PALET_PERIODE ? 'info' : 'warning'">
                                        {{ $row['metode']->label() }}
                                    </x-filament::badge>
                                </td>
                                <td class="px-4 py-3 text-center font-semibold">{{ $row['periode_ke'] }}</td>
                                <td class="px-4 py-3">{{ $row['tgl_mulai']->format('d/m/Y') }}</td>
                                <td class="px-4 py-3">{{ $row['tgl_selesai']->format('d/m/Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

</x-filament-panels::page>

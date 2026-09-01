<x-filament-panels::page>
    <div class="space-y-4">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Cage dengan tarif per periode (per palet/periode atau per kg/periode) yang periode 30 harinya
            memasuki periode baru di bulan {{ now()->translatedFormat('F Y') }} dan belum ditagih —
            cek ini sebelum klik "Generate Invoice Bulanan".
        </p>

        @if ($this->dueCages->isEmpty())
            <p class="text-sm text-gray-500">Tidak ada cage yang jatuh tempo periode baru bulan ini.</p>
        @else
            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="px-4 py-2 text-left font-medium">Cage ID</th>
                            <th class="px-4 py-2 text-left font-medium">Pelanggan</th>
                            <th class="px-4 py-2 text-left font-medium">Produk</th>
                            <th class="px-4 py-2 text-left font-medium">Metode</th>
                            <th class="px-4 py-2 text-left font-medium">Periode Ke</th>
                            <th class="px-4 py-2 text-left font-medium">Tgl Mulai</th>
                            <th class="px-4 py-2 text-left font-medium">Tgl Selesai</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach ($this->dueCages as $row)
                            <tr>
                                <td class="px-4 py-2 font-mono">
                                    <a href="{{ \App\Filament\Resources\CageResource::getUrl('view', ['record' => $row['cage']]) }}" target="_blank" class="text-primary-600 hover:underline">
                                        {{ $row['cage']->cage_id }}
                                    </a>
                                </td>
                                <td class="px-4 py-2">{{ $row['cage']->customer->nama }}</td>
                                <td class="px-4 py-2">{{ $row['cage']->product->kode }}</td>
                                <td class="px-4 py-2">{{ $row['metode']->label() }}</td>
                                <td class="px-4 py-2">{{ $row['periode_ke'] }}</td>
                                <td class="px-4 py-2">{{ $row['tgl_mulai']->format('d/m/Y') }}</td>
                                <td class="px-4 py-2">{{ $row['tgl_selesai']->format('d/m/Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>

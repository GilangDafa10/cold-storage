<x-filament-panels::page>
    <form wire:submit="create">
        {{ $this->form }}

        <div class="mt-6">
            <x-filament::button type="submit">
                Buat Cage
            </x-filament::button>
        </div>
    </form>

    @if ($recentCages->isNotEmpty())
        {{--
            Audit sistematis (2026-09-08): mt-8 & mb-3 TIDAK ADA di
            compiled CSS (dicek literal, sama pola dengan bug lain di
            sesi ini) -- diganti mt-6/mb-4 yang terverifikasi ada
            (mt-6 juga sudah dipakai & terbukti jalan di baris 5 di atas).
        --}}
        <div class="mt-6">
            <h3 class="text-base font-semibold mb-4">Cage Dibuat Sesi Ini</h3>
            <div class="overflow-x-auto rounded-lg border border-gray-200">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left font-medium">Cage ID</th>
                            <th class="px-4 py-2 text-left font-medium">SKU</th>
                            <th class="px-4 py-2 text-left font-medium">Jml Dus</th>
                            <th class="px-4 py-2 text-left font-medium">Berat Bersih</th>
                            <th class="px-4 py-2 text-left font-medium">Lot</th>
                            <th class="px-4 py-2 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach ($recentCages as $cage)
                            <tr>
                                <td class="px-4 py-2 font-mono">{{ $cage->cage_id }}</td>
                                <td class="px-4 py-2">{{ $cage->product->kode }}</td>
                                <td class="px-4 py-2">{{ $cage->jumlah_dus_awal }}</td>
                                <td class="px-4 py-2">{{ $cage->net_kg }} kg</td>
                                <td class="px-4 py-2">{{ $cage->lot_no }}</td>
                                <td class="px-4 py-2 text-right">
                                    <a
                                        href="{{ route('cages.label', $cage) }}"
                                        target="_blank"
                                        class="text-primary-600 wms-hover-underline font-medium"
                                    >
                                        Cetak Label
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-filament-panels::page>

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
                <x-table-row-details>
<table class="w-full text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left font-medium">Cage ID</th>
                            <th class="px-4 py-2 text-left font-medium">SKU</th>
                            <th class="px-4 py-2 text-left font-medium">Jml Dus</th>
                            <th class="px-4 py-2 text-left font-medium">Berat Bersih</th>
                            <th class="px-4 py-2 text-left font-medium">Lot</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        {{-- Revisi P0 Item 1 (2026-09-22): kolom "Aksi/Cetak
                        Label" dihapus -- label sudah ditempel fisik di cage
                        SEBELUM inbound ini terjadi (dicetak sekali saat
                        registrasi aset), tidak ada lagi yang perlu dicetak
                        di titik ini. --}}
                        @foreach ($recentCages as $cage)
                            <tr tabindex="0" data-detail-row="true" aria-label="Lihat detail baris">
                                <td class="px-4 py-2 font-mono">{{ $cage->cage_id }}</td>
                                <td class="px-4 py-2">{{ $cage->product->kode }}</td>
                                <td class="px-4 py-2"><x-table-value :value="$cage->jumlah_dus_awal" /></td>
                                <td class="px-4 py-2">{{ $cage->net_kg }} kg</td>
                                <td class="px-4 py-2"><x-table-value :value="$cage->lot_no" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
</x-table-row-details>
            </div>
        </div>
    @endif
</x-filament-panels::page>

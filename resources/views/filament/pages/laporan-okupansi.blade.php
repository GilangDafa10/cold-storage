@php
    $summary = $this->getOccupancySummary();
@endphp

<x-filament-panels::page>
    <x-laporan-tabs active="okupansi" />

    {{-- Bug ditemukan & diperbaiki (2026-09-02, sweep menyeluruh): "Kosong"
         & "Terisi Sebagian" di bawah SEBELUMNYA tidak berwarna sama sekali
         (rendering warna teks default/hitam) -- text-success-600/400 &
         text-warning-600/400 class Tailwind yang tidak ada di compiled CSS
         Filament (lihat catatan panjang di AdminPanelProvider::renderHook()).
         "Penuh" kebetulan tetap merah (text-danger-600 KEBETULAN ada di
         compiled CSS-nya) -- itu yang bikin bug ini kepakai lama tanpa
         ketauan, cuma 2 dari 3 warna yang kelihatan salah. Diganti inline
         style pakai CSS variable warna asli. --}}

    {{-- Ringkasan cuma menghitung lokasi aktif (lihat komentar
         LaporanOkupansi::getOccupancySummary()) --}}
    {{--
        User lapor (2026-09-08): 5 kartu ini tampil SATU KOLOM PENUH
        bertumpuk ke bawah (banyak ruang kosong), bukan sejajar satu
        baris. `grid grid-cols-2 md:grid-cols-5` sebelumnya kelihatan
        benar di kode, TAPI `grid-cols-2` & `md:grid-cols-5` TERNYATA
        TIDAK ADA di compiled CSS Filament (dicek literal ke
        public/css/filament/filament/app.css -- pola bug yang sama
        persis sudah didokumentasikan panjang lebar di
        AdminPanelProvider) -- yang ADA cuma `.grid{display:grid}`
        (base-nya doang, tanpa grid-template-columns apa pun), jadi
        browser otomatis jadikan SATU kolom implisit. Diganti inline
        style (grid-template-columns langsung, bukan bergantung utility
        class yang bisa ada/tidak ada tanpa diketahui) -- auto-fit +
        minmax supaya kartu-kartu ini sejajar dalam satu baris di layar
        lebar, otomatis turun jumlah kolomnya di layar sempit tanpa
        perlu breakpoint manual.
    --}}
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem;">
        <x-filament::section>
            <div class="text-sm text-gray-500">Total Lokasi Aktif</div>
            <div class="text-2xl font-bold">{{ $summary['total'] }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500">Kosong</div>
            <div class="text-2xl font-bold" style="color: rgb(var(--success-600));">{{ $summary['kosong'] }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500">Terisi Sebagian</div>
            <div class="text-2xl font-bold" style="color: rgb(var(--warning-600));">{{ $summary['sebagian'] }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500">Penuh</div>
            <div class="text-2xl font-bold" style="color: rgb(var(--danger-600));">{{ $summary['penuh'] }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500">Okupansi Keseluruhan</div>
            <div class="text-2xl font-bold">{{ $summary['persen'] }}%</div>
        </x-filament::section>
    </div>

    {{ $this->table }}
</x-filament-panels::page>

{{--
    Komponen scan barcode HID — SHARED, dipakai di 3 layar:
    Scan Putaway (Developer A), Scan Pick & Scan Gate-Out (Developer B).
    Lihat AGENTS-developer-A.md §7 & AGENTS-developer-B.md §7 titik
    integrasi no. 2 — JANGAN duplikasi implementasi sendiri per layar,
    reuse partial ini. Kalau perlu penyesuaian perilaku, ubah di sini.

    Sengaja dibuat sebagai Blade partial biasa (BUKAN Livewire component
    tersendiri) supaya $wire di dalam mengacu langsung ke Livewire
    component pemanggil (layar Scan Putaway/Pick/Gate-Out itu sendiri) —
    menghindari lapisan nested-component & round-trip AJAX ganda.

    KONTRAK WAJIB — Livewire component pemanggil harus punya method publik:

        public function scan(string $value): void
        {
            // ...validasi ke backend, idempotency check di server (WAJIB,
            // guard di komponen ini di sisi klien saja)...
            $this->dispatch('scan-fed-back', status: 'success'); // atau 'error'
        }

    Pemakaian:
        <x-barcode-scan-input label="Scan barcode cage" :status="$scanStatus" :message="$scanMessage" />

    $scanStatus / $scanMessage adalah properti publik biasa di Livewire
    component pemanggil (idle|success|error), di-set di dalam method
    scan() di atas sebelum method selesai — komponen ini re-render
    otomatis dengan warna border yang sesuai begitu request scan() selesai.
--}}
@props([
    'label' => 'Scan barcode',
    'status' => 'idle', // idle | success | error
    'message' => null,
])

<div
    x-data="{
        lastScanned: null,
        lastScannedAt: 0,
        beep(ok) {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.connect(gain); gain.connect(ctx.destination);
                osc.frequency.value = ok ? 880 : 220;
                gain.gain.setValueAtTime(0.15, ctx.currentTime);
                osc.start();
                osc.stop(ctx.currentTime + (ok ? 0.12 : 0.25));
            } catch (e) {}
        },
        submit(el) {
            const v = el.value.trim();
            el.value = '';
            if (!v) return;
            const now = Date.now();
            // Guard sisi klien: cegah value sama terkirim dobel dalam 1.5
            // detik (mis. trigger scanner nge-bounce / Enter kepencet 2x).
            // BUKAN pengganti idempotency check di server — endpoint
            // Putaway/Pick/Gate-Out WAJIB tetap cek sendiri (RULES.md §8).
            if (v === this.lastScanned && (now - this.lastScannedAt) < 1500) {
                return;
            }
            this.lastScanned = v;
            this.lastScannedAt = now;
            $wire.scan(v);
        }
    }"
    @scan-fed-back.window="
        beep($event.detail.status === 'success');
        setTimeout(() => $refs.scanInput.focus(), $event.detail.status === 'error' ? 1200 : 300);
    "
>
    <div
        @class([
            'rounded-lg border-2 p-4 transition-colors duration-150',
            'border-gray-300 bg-white dark:bg-gray-800 dark:border-gray-600' => $status === 'idle',
            'border-green-500 bg-green-50 dark:bg-green-900/30' => $status === 'success',
            'border-red-500 bg-red-50 dark:bg-red-900/30' => $status === 'error',
        ])
    >
        <label class="block text-sm font-medium mb-2">{{ $label }}</label>

        <input
            x-ref="scanInput"
            x-init="$refs.scanInput.focus()"
            @keydown.enter.prevent="submit($event.target)"
            @blur="setTimeout(() => $refs.scanInput.focus(), 100)"
            type="text"
            inputmode="text"
            autocomplete="off"
            autocapitalize="off"
            placeholder="Scan barcode, atau ketik manual lalu Enter"
            class="w-full text-lg font-mono px-4 py-3 rounded-md border-gray-300 focus:ring-2 focus:ring-primary-500 dark:bg-gray-900 dark:text-white"
        >

        @if ($message)
            <p @class([
                'mt-2 text-sm font-medium',
                'text-green-700 dark:text-green-400' => $status === 'success',
                'text-red-700 dark:text-red-400' => $status === 'error',
            ])>
                {{ $message }}
            </p>
        @endif
    </div>
</div>

{{--
    Komponen scan barcode/QR — SHARED, dipakai di 3 layar:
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
    'fallbackExpanded' => false,
    'captureFirst' => false,
    'mobileCaptureFirst' => false,
    'cameraTile' => false,
    'cameraOnly' => false,
    'presentation' => false,
    'scanStep' => null,
])

@if($presentation)
    @vite('resources/js/presentation-scan.js')
    <presentation-scan hidden aria-hidden="true"></presentation-scan>
@else
@unless($cameraOnly)
@once
    @push('scripts')
        {{-- Kamera harus bisa baca Code128 (label cage & lokasi) DAN QR.
             jsQR HANYA QR -- jangan dijadikan satu-satunya decoder lagi
             (bug: label Code128 tidak terbaca kamera). Urutan decode di
             decodeCanvas(): BarcodeDetector bawaan browser (Chrome
             Android) -> ZXing (1D + QR, browser tanpa BarcodeDetector)
             -> jsQR (cadangan QR terakhir). --}}
        <script data-navigate-once src="https://cdn.jsdelivr.net/npm/@zxing/library@0.21.3/umd/index.min.js"></script>
        <script data-navigate-once src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js"></script>
    @endpush
@endonce
@endunless

<div
    @if($cameraOnly) {{ $attributes }} data-camera-only="true" x-on:livewire:navigating.document="if(cameraOpen) closeCamera()" @endif
    data-camera-tile="{{ $cameraTile ? 'true' : 'false' }}"
    @if ($scanStep) data-scan-step="{{ $scanStep }}" @endif
    x-data="{
        destroyed: false,
        cameraTile: false,
        cameraOnly: false,
        manualOpen: false,
        torchAvailable: false,
        torchOn: false,
        async toggleTorch() {
            const track = this.videoStream?.getVideoTracks()[0];
            if (!track || !this.torchAvailable) return;
            try { await track.applyConstraints({ advanced: [{ torch: !this.torchOn }] }); this.torchOn = !this.torchOn; }
            catch { this.scanError = 'Flash tidak tersedia pada perangkat ini.'; }
        },
        ownedTimers: new Set(),
        cameraFrame: null,
        cameraGeneration: 0,
        galleryUrl: null,
        later(callback, delay) {
            if (this.destroyed) return null;
            const timer = setTimeout(() => {
                this.ownedTimers.delete(timer);
                if (!this.destroyed) callback();
            }, delay);
            this.ownedTimers.add(timer);
            return timer;
        },
        cancelTimer(timer) {
            clearTimeout(timer);
            this.ownedTimers.delete(timer);
        },
        nextCameraFrame() {
            if (this.destroyed || !this.cameraOpen) return;
            cancelAnimationFrame(this.cameraFrame);
            this.cameraFrame = requestAnimationFrame(() => {
                this.cameraFrame = null;
                if (!this.destroyed) this.tickCamera();
            });
        },
        focusInput() {
            if (!this.destroyed && !this.cameraOpen && (!this.cameraTile || this.manualOpen)) this.$refs.scanInput?.focus({ preventScroll: true });
        },
        destroy() {
            this.destroyed = true;
            this.stopEarlyKeyCapture();
            this.earlyCaptureBuffer = '';
            this.ownedTimers.forEach(timer => clearTimeout(timer));
            this.ownedTimers.clear();
            this.closeCamera();
            if (this.audioCtx) this.audioCtx.close()?.catch(() => {});
            this.audioCtx = null;
            if (this.galleryUrl) URL.revokeObjectURL(this.galleryUrl);
            this.galleryUrl = null;
        },
        lastScanned: null,
        lastScannedAt: 0,
        earlyCaptureBuffer: '',
        earlyCaptureHandler: null,
        // Review 3 P9 (2026-09-08): reviewer eksternal scan barcode
        // SEGERA setelah halaman Scan Putaway dibuka (klik kotak scan,
        // langsung ketik+Enter) -- hasilnya diam total (tidak sukses,
        // tidak error), tapi barcode yang SAMA PERSIS langsung berhasil
        // begitu diulang setelah halaman 'hangat'. Dugaan reviewer:
        // kotak scan sudah menerima ketikan SEBELUM Alpine/Livewire
        // selesai terpasang (x-init fokus baru jalan setelah $nextTick,
        // dan Livewire sendiri butuh waktu terhubung -- lebih lama lagi
        // kalau server lambat, lihat K1 di PROGRESS.md), jadi karakter
        // yang diketik ke elemen yang BELUM benar-benar siap itu hilang
        // tanpa jejak. WAJIB diuji ulang dengan scanner HID fisik
        // (bukan ketik manual) -- lihat PROGRESS.md untuk status
        // verifikasi ini.
        //
        // Fix: SELAIN fokus otomatis yang sudah ada (x-init di elemen
        // input, tetap dipertahankan sebagai jalur UTAMA), tambah
        // JARING PENGAMAN global -- tangkap keydown di level `document`
        // dari saat komponen ini pertama kali di-init (paling awal Alpine
        // BISA campur tangan -- tidak bisa lebih awal dari itu, kalau
        // Alpine sendiri belum sempat load, tidak ada JS apa pun yang
        // bisa jalan, itu balik ke soal K1/kecepatan server, bukan yang
        // bisa diperbaiki di sini). Kalau HID scanner menembak sebelum
        // fokus resmi mendarat di kotak scan (fokus MASIH di <body> atau
        // elemen non-form lain), karakter & Enter-nya ditampung di sini
        // dulu, BUKAN dibuang -- begitu Enter terdeteksi, nilainya
        // dikirim lewat submit() yang SAMA PERSIS dengan alur normal
        // (guard dobel-scan, AudioContext, dst -- satu jalur, bukan
        // logic terpisah yang bisa DIVERGEN dari alur utama). Jendela
        // waktu 5 detik (lebih dari cukup dibanding ±1,9 detik yang
        // diukur reviewer) -- listener dilepas otomatis setelah itu ATAU
        // begitu fokus resmi sudah mendarat di kotak scan, supaya tidak
        // nempel selamanya & tidak mengganggu elemen form lain di
        // halaman (search box topbar, dst -- listener SENGAJA berhenti
        // begitu ada elemen form lain yang aktif difokus, tidak
        // membajak ketikan user yang genuinely sedang mengisi field
        // lain).
        startEarlyKeyCapture() {
            if (this.destroyed) return;
            this.stopEarlyKeyCapture();
            this.earlyCaptureHandler = (e) => {
                const active = document.activeElement;

                if (active === this.$refs.scanInput) {
                    this.stopEarlyKeyCapture();
                    return;
                }

                const tag = active?.tagName;
                if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || active?.isContentEditable) {
                    return;
                }

                if (e.key === 'Enter') {
                    e.preventDefault();
                    const value = this.earlyCaptureBuffer;
                    this.earlyCaptureBuffer = '';
                    this.stopEarlyKeyCapture();

                    if (value.trim() && this.$refs.scanInput) {
                        this.$refs.scanInput.value = value;
                        this.submit(this.$refs.scanInput);
                    }

                    return;
                }

                if (e.key.length === 1) {
                    this.earlyCaptureBuffer += e.key;
                }
            };

            document.addEventListener('keydown', this.earlyCaptureHandler);
            this.later(() => this.stopEarlyKeyCapture(), 5000);
        },
        stopEarlyKeyCapture() {
            if (this.earlyCaptureHandler) {
                document.removeEventListener('keydown', this.earlyCaptureHandler);
                this.earlyCaptureHandler = null;
            }
        },
        init() {
            this.cameraTile = this.$el?.dataset.cameraTile === 'true';
            this.cameraOnly = this.$el?.dataset.cameraOnly === 'true';
            this.scanStep = this.$el?.dataset.scanStep || null;
            this.offline = !navigator.onLine;
            if (!this.cameraOnly) this.startEarlyKeyCapture();
        },
        // Revisi B4 (spek 11.4): pesan jelas saat koneksi putus, tanpa
        // menyimpan dobel. Scan yang belum dikonfirmasi server disimpan di
        // `pendingScan` (variabel JS terpisah) -- SENGAJA tidak dibiarkan
        // di kotak input: scanner HID akan menempelkan scan berikutnya di
        // belakang sisa nilai lama. Konfirmasi = event scan-fed-back dari
        // server. Server tetap penjaga idempotensi (scan ulang yang sudah
        // tersimpan ditolak 'sudah diproses'), banner ini hanya memberi tahu.
        offline: false,
        scanStep: null,
        pendingScan: null,
        get waitingForScan() { return this.scanStep !== null && this.pendingScan !== null; },
        noResponse: false,
        responseTimer: null,
        sendScan(v) {
            if (this.destroyed) return;
            if (!navigator.onLine) {
                this.offline = true;
                this.failScan(v);
                return;
            }
            this.pendingScan = v;
            this.noResponse = false;
            this.cancelTimer(this.responseTimer);
            this.responseTimer = this.later(() => {
                if (this.pendingScan === v) this.noResponse = true;
            }, 10000);
            const parameters = this.scanStep === null ? [v] : [v, this.scanStep];
            const p = $wire.scan(...parameters);
            if (p && p.catch) p.catch(() => this.failScan(v));
        },
        failScan(v) {
            if (this.destroyed) return;
            this.pendingScan = v;
            this.noResponse = true;
            // Guard 1,5 detik jangan menolak scan ulang nilai yang sama.
            this.lastScanned = null;
            this.cancelTimer(this.responseTimer);
        },
        confirmed() {
            this.pendingScan = null;
            this.noResponse = false;
            this.cancelTimer(this.responseTimer);
        },
        resend() {
            const v = this.pendingScan;
            if (!v) return;
            this.lastScanned = null;
            this.sendScan(v);
        },
        cameraOpen: false,
        fallbackOpen: false,
        videoStream: null,
        scanning: false,
        scanError: null,
        cameras: [],
        selectedCameraId: null,
        preferredFacing: 'environment',
        galleryDecoding: false,
        galleryError: null,
        detectedValue: null,
        detectedAt: 0,
        audioCtx: null,
        // Review 2 O1 (2026-09-07): bunyi TIDAK pernah kedengaran di
        // browser walau beep() sendiri sudah ada sejak Fase 0 -- akar
        // masalahnya bukan kode beep()-nya, tapi KAPAN AudioContext
        // dibuat. beep() dulu bikin `new AudioContext()` BARU tiap kali
        // dipanggil dari handler @scan-fed-back.window, yang terpicu
        // SETELAH request Livewire ($wire.scan()) selesai bolak-balik ke
        // server -- browser (Chrome dkk) menganggap itu bukan lagi
        // bagian dari user gesture langsung (submit dari Enter), jadi
        // AudioContext baru itu lahir dalam status 'suspended' dan
        // osc.start() tidak menghasilkan suara apa pun, TANPA error (try/
        // catch tidak pernah nangkap apa-apa, persis gejala 'diam total'
        // yang dilaporkan reviewer). PENTING: komentar di dalam atribut
        // x-data ini WAJIB pakai kutip satu, bukan kutip dua -- atribut
        // ini sendiri dibungkus x-data=&lt;kutip-dua&gt;...&lt;kutip-dua&gt;, jadi kutip dua
        // literal DI DALAM SINI menutup atribut HTML lebih awal secara
        // diam-diam (ini soal parser HTML BROWSER, beda sama sekali dari
        // directive Blade/PHP semacam pengecekan status di bawah -- itu
        // semua aman, sudah dieksekusi & jadi HTML biasa sebelum sampai
        // ke browser). Insiden nyata 2026-09-08: baris
        // ini (versi lama, pakai kutip dua) bikin x-data GAGAL PARSE TOTAL
        // di production -- semua state (cameraOpen, scanning, dst) jadi
        // undefined, layar Scan Putaway/Pick/Gate-Out (komponen shared
        // ini) kehilangan fokus otomatis DAN bunyi sekaligus, ironisnya
        // ini PERSIS fitur yang lagi diperbaiki (R3/O1) waktu bug ini
        // tanpa sadar diperkenalkan. Fix: satu AudioContext dibuat +
        // di-resume() SEKALI, SINKRON di dalam submit() (dipanggil
        // langsung dari @keydown.enter, gesture asli) -- context yang
        // sudah pernah resume tetap bisa dipakai lagi belakangan dari
        // handler async, beda dari context yang baru lahir di luar
        // gesture.
        ensureAudioContext() {
            if (this.destroyed) return null;
            if (!this.audioCtx) {
                const Ctx = window.AudioContext || window.webkitAudioContext;
                if (!Ctx) return null;
                this.audioCtx = new Ctx();
            }
            if (this.audioCtx.state === 'suspended') {
                this.audioCtx.resume();
            }

            return this.audioCtx;
        },
        beep(ok) {
            try {
                const ctx = this.ensureAudioContext();
                if (!ctx) return;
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
            if (this.destroyed) return;
            const v = el.value.trim();
            el.value = '';
            if (!v || this.waitingForScan) return;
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
            // Buka/resume AudioContext DI SINI -- masih sinkron di dalam
            // gesture Enter asli, sebelum $wire.scan() melempar kita ke
            // alur async. Lihat komentar ensureAudioContext().
            this.ensureAudioContext();
            this.sendScan(v);
        },
        async listCameras(generation) {
            let permissionStream = null;
            try {
                // Pastikan permission kamera sudah diberikan supaya label kamera tersedia.
                permissionStream = await navigator.mediaDevices.getUserMedia({ video: true });
                permissionStream.getTracks().forEach(t => t.stop());
                permissionStream = null;
                if (this.destroyed || generation !== this.cameraGeneration) return;
                const devices = await navigator.mediaDevices.enumerateDevices();
                if (this.destroyed || generation !== this.cameraGeneration) return;
                this.cameras = devices.filter(d => d.kind === 'videoinput').map((d, i) => ({
                    id: d.deviceId,
                    label: d.label || `Kamera ${i + 1}`,
                    facing: (d.label.toLowerCase().includes('back') || d.label.toLowerCase().includes('belakang')) ? 'environment' : 'user'
                }));
            } catch (err) {
                if (!this.destroyed && generation === this.cameraGeneration) this.cameras = [];
            } finally {
                permissionStream?.getTracks().forEach(t => t.stop());
            }
        },
        async openCamera(loadDecoder) {
            if (this.destroyed || this.cameraOpen) return;
            const generation = ++this.cameraGeneration;
            this.scanError = null;
            this.cameraOpen = true;
            if (this.cameraOnly) {
                this.lastScanned = null;
                this.$refs.cameraDialog.showModal();
                if (!navigator.mediaDevices?.getUserMedia) {
                    this.scanError = 'Kamera tidak tersedia di browser ini. Ketik barcode atau gunakan scanner fisik.';
                    return;
                }
                try {
                    await loadDecoder();
                } catch {
                    if (this.cameraOpen && generation === this.cameraGeneration) {
                        this.scanError = 'Pembaca barcode gagal dimuat. Tutup kamera dan coba lagi.';
                    }
                    return;
                }
            } else {
                await this.listCameras(generation);
            }
            if (this.destroyed || !this.cameraOpen || generation !== this.cameraGeneration) return;
            await this.startStream();
        },
        async startStream() {
            if (this.destroyed || !this.cameraOpen) return;
            const generation = ++this.cameraGeneration;
            cancelAnimationFrame(this.cameraFrame);
            this.decoding = false;
            this.scanning = false;
            if (this.videoStream) {
                this.videoStream.getTracks().forEach(t => t.stop());
                this.videoStream = null;
            }

            const constraints = { video: {} };
            if (this.selectedCameraId) {
                constraints.video = { deviceId: { exact: this.selectedCameraId } };
            } else {
                constraints.video = { facingMode: this.preferredFacing };
            }

            try {
                const stream = await navigator.mediaDevices.getUserMedia(constraints);
                if (this.destroyed || !this.cameraOpen || generation !== this.cameraGeneration) {
                    stream.getTracks().forEach(t => t.stop());
                    return;
                }
                this.videoStream = stream;
                this.torchAvailable = Boolean(stream.getVideoTracks?.()?.[0]?.getCapabilities?.().torch);
                this.torchOn = false;
                this.$refs.videoEl.srcObject = this.videoStream;
                await this.$refs.videoEl.play();
                if (this.destroyed || !this.cameraOpen || generation !== this.cameraGeneration) return;
                this.tickCamera();
            } catch (err) {
                if (this.destroyed || !this.cameraOpen || generation !== this.cameraGeneration) return;
                this.scanError = this.cameraOnly && err.name === 'NotAllowedError'
                    ? 'Izin kamera ditolak. Izinkan kamera di browser atau ketik barcode cage.'
                    : 'Tidak bisa mengakses kamera: ' + (err.message || err.name);
                // Kalau gagal pakai kamera pilihan, coba fallback ke default.
                if (this.selectedCameraId) {
                    this.selectedCameraId = null;
                    this.preferredFacing = 'environment';
                    this.later(() => {
                        if (generation === this.cameraGeneration) this.startStream();
                    }, 300);
                }
            }
        },
        closeCamera() {
            ++this.cameraGeneration;
            cancelAnimationFrame(this.cameraFrame);
            this.cameraFrame = null;
            this.cameraOpen = false;
            this.torchOn = false;
            this.torchAvailable = false;
            this.scanning = false;
            if (this.videoStream) {
                this.videoStream.getTracks().forEach(t => t.stop());
                this.videoStream = null;
            }
            if (this.$refs.videoEl) this.$refs.videoEl.srcObject = null;
            if (this.$refs.cameraDialog?.open) this.$refs.cameraDialog.close();
            // Optional chaining (2026-09-08, temuan live-test production):
            // komponen shared ini bisa saja sudah tidak ada lagi di DOM
            // begitu $nextTick jalan -- Livewire component pemanggil
            // (Scan Putaway/Pick/Gate-Out) sering pindah step (mis.
            // scan cage ke confirm-dus) yang tidak lagi merender elemen
            // x-ref scanInput ini sama sekali. Tanpa '?.', itu
            // TypeError: Cannot read properties of undefined (reading
            // 'focus') -- tidak menggagalkan scan (request Livewire-nya
            // sendiri sudah selesai duluan), tapi bikin noise error di
            // console yang bisa menyamarkan error JS lain yang genuinely
            // penting. Sama untuk 2 titik focus() lain di bawah. PENTING:
            // komentar di dalam x-data WAJIB kutip satu, bukan kutip dua
            // -- lihat insiden 2026-09-08 di riwayat commit kalau lupa
            // kenapa.
            this.$nextTick(() => this.focusInput());
        },
        switchFacing() {
            // Kalau ada deviceId yang dipilih, cari kamera berlawanan dari daftar.
            if (this.selectedCameraId && this.cameras.length > 1) {
                const current = this.cameras.find(c => c.id === this.selectedCameraId);
                const nextFacing = current?.facing === 'environment' ? 'user' : 'environment';
                const next = this.cameras.find(c => c.facing === nextFacing) || this.cameras.find(c => c.id !== this.selectedCameraId);
                if (next) {
                    this.selectedCameraId = next.id;
                    this.preferredFacing = next.facing;
                    this.startStream();
                    return;
                }
            }
            // Fallback pakai facingMode biasa.
            this.selectedCameraId = null;
            this.preferredFacing = this.preferredFacing === 'environment' ? 'user' : 'environment';
            this.startStream();
        },
        selectCamera(id) {
            this.selectedCameraId = id;
            const cam = this.cameras.find(c => c.id === id);
            this.preferredFacing = cam?.facing || 'environment';
            this.startStream();
        },
        triggerGallery() {
            if (this.destroyed) return;
            this.galleryError = null;
            this.$refs.galleryInput.click();
        },
        // Decode satu canvas -> string atau null. Objek native
        // (BarcodeDetector/ZXing reader) SENGAJA disimpan di window, BUKAN
        // di properti x-data: Alpine membungkus properti dengan Proxy dan
        // memanggil method native lewat Proxy memunculkan 'Illegal
        // invocation'.
        async decodeCanvas(canvas) {
            // 1) BarcodeDetector bawaan browser (Chrome Android): cepat.
            if ('BarcodeDetector' in window && window.__wmsDetector !== false) {
                try {
                    if (!window.__wmsDetector) {
                        const supported = await BarcodeDetector.getSupportedFormats();
                        const wanted = ['code_128', 'qr_code'].filter((f) => supported.includes(f));
                        window.__wmsDetector = wanted.length ? new BarcodeDetector({ formats: wanted }) : false;
                    }
                    if (window.__wmsDetector) {
                        const found = await window.__wmsDetector.detect(canvas);
                        if (found.length && found[0].rawValue) return found[0].rawValue;
                    }
                } catch (e) {
                    window.__wmsDetector = false;
                }
            }

            // 2) ZXing: Code128 + QR.
            if (window.ZXing) {
                try {
                    if (!window.__wmsZxing) {
                        const hints = new Map();
                        hints.set(ZXing.DecodeHintType.POSSIBLE_FORMATS, [ZXing.BarcodeFormat.CODE_128, ZXing.BarcodeFormat.QR_CODE]);
                        hints.set(ZXing.DecodeHintType.TRY_HARDER, true);
                        const reader = new ZXing.MultiFormatReader();
                        reader.setHints(hints);
                        window.__wmsZxing = reader;
                    }
                    const source = new ZXing.HTMLCanvasElementLuminanceSource(canvas);
                    const bitmap = new ZXing.BinaryBitmap(new ZXing.HybridBinarizer(source));
                    return window.__wmsZxing.decode(bitmap).getText();
                } catch (e) {
                    // NotFoundException = frame ini tidak ada barcode; lanjut.
                }
            }

            // 3) jsQR: cadangan QR terakhir.
            if (window.jsQR) {
                const ctx = canvas.getContext('2d', { willReadFrequently: true });
                const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                const code = jsQR(imageData.data, canvas.width, canvas.height, { inversionAttempts: 'attemptBoth' });
                if (code && code.data) return code.data;
            }

            return null;
        },
        async handleGalleryImage(event) {
            if (this.destroyed || this.galleryDecoding) return;
            const file = event.target.files[0];
            if (!file) return;

            this.galleryDecoding = true;
            this.galleryError = null;
            this.scanError = null;

            const imageUrl = URL.createObjectURL(file);
            this.galleryUrl = imageUrl;
            try {
                const img = new Image();
                img.src = imageUrl;

                await new Promise((resolve, reject) => {
                    img.onload = resolve;
                    img.onerror = reject;
                });
                if (this.destroyed) return;

                const canvas = this.$refs.galleryCanvas;
                const ctx = canvas.getContext('2d', { willReadFrequently: true });
                canvas.width = img.naturalWidth;
                canvas.height = img.naturalHeight;
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

                const decoded = await this.decodeCanvas(canvas);

                if (this.destroyed || this.waitingForScan) return;

                if (decoded) {
                    const v = decoded.trim();
                    if (v) {
                        const now = Date.now();
                        if (v !== this.lastScanned || (now - this.lastScannedAt) >= 1500) {
                            this.lastScanned = v;
                            this.lastScannedAt = now;
                            this.beep(true);
                            this.sendScan(v);
                        }
                    }
                } else {
                    this.galleryError = 'Tidak bisa membaca barcode/QR dari gambar ini. Coba foto lebih terang atau lebih dekat.';
                }
            } catch (err) {
                if (!this.destroyed) this.galleryError = 'Gagal memproses gambar: ' + (err.message || err.name);
            } finally {
                URL.revokeObjectURL(imageUrl);
                if (this.galleryUrl === imageUrl) this.galleryUrl = null;
                this.galleryDecoding = false;
                event.target.value = '';
            }
        },
        decoding: false,
        tickCamera() {
            if (this.destroyed || !this.cameraOpen || !this.videoStream) return;
            const generation = this.cameraGeneration;

            const video = this.$refs.videoEl;
            const canvas = this.$refs.canvasEl;
            const ctx = canvas.getContext('2d', { willReadFrequently: true });

            if (video.readyState !== video.HAVE_ENOUGH_DATA || this.decoding) {
                this.nextCameraFrame();
                return;
            }

            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

            // decodeCanvas async -> flag `decoding` mencegah frame menumpuk.
            this.decoding = true;
            this.decodeCanvas(canvas).then((decoded) => {
                if (this.destroyed || !this.cameraOpen || generation !== this.cameraGeneration) return;
                this.decoding = false;
                const v = decoded ? decoded.trim() : '';
                const now = Date.now();

                if (!this.waitingForScan && v && (v !== this.lastScanned || (now - this.lastScannedAt) >= 1500)) {
                    if (this.cameraOnly) {
                        this.closeCamera();
                        this.$dispatch('camera-scan', { value: v });
                        return;
                    }
                    this.lastScanned = v;
                    this.lastScannedAt = now;
                    this.detectedValue = v;
                    this.detectedAt = now;
                    this.scanning = true;
                    this.beep(true);
                    this.sendScan(v);
                    // Kamera tetap terbuka; jeda 1 detik sebelum lanjut scan
                    // berikutnya supaya barcode yang sama tidak terbaca berulang.
                    this.later(() => {
                        if (generation !== this.cameraGeneration) return;
                        this.scanning = false;
                        this.tickCamera();
                    }, 1000);
                    return;
                }

                this.nextCameraFrame();
            }).catch(() => {
                if (this.destroyed || !this.cameraOpen || generation !== this.cameraGeneration) return;
                this.decoding = false;
                this.nextCameraFrame();
            });
        },
    }"
    @scan-fed-back.window="
        confirmed();
        if (cameraTile && $event.detail.status === 'success') closeCamera();
        beep($event.detail.status === 'success');
        scanning = false;
        later(() => focusInput(), $event.detail.status === 'error' ? 1200 : 300);
    "
    @gate-tab-changed.window="closeCamera()"
    @pagehide.window="if(cameraTile || cameraOnly) closeCamera()"
    @visibilitychange.document="if((cameraTile || cameraOnly) && document.hidden) closeCamera()"
    @offline.window="offline = true"
    @online.window="offline = false"
>
    {{--
        Review 2 O1 (2026-09-07): border/background feedback hijau/merah
        di bawah dulu pakai class Tailwind mentah (border-green-500,
        bg-green-50, border-red-500, bg-red-50, text-green-700,
        text-red-700, text-red-600 -- semuanya dicek satu-satu ke
        public/css/filament/filament/app.css, NOL yang benar-benar ada di
        compiled bundle) -- persis pola bug yang sudah didokumentasikan
        panjang lebar di beberapa tempat lain (LaporanOkupansi,
        LaporanInbound, ScanPutaway) tapi belum sempat menyentuh
        komponen shared ini. Diganti ke inline style pakai CSS variable
        Filament (--danger-*/--success-*, terbukti jalan di
        scan-putaway.blade.php) lewat @style, bukan @class -- gray/white
        di status idle TETAP class biasa karena itu TERBUKTI ada di
        compiled CSS (dicek juga).
    --}}
    @if($cameraOnly)
        <dialog x-ref="cameraDialog" aria-label="{{ $label }}" @cancel.prevent="closeCamera()"
            class="mx-auto w-full max-w-sm rounded-xl bg-white p-4 shadow-xl">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold">{{ $label }}</h2>
                <x-filament::icon-button icon="heroicon-o-x-mark" label="Tutup kamera" x-on:click="closeCamera()" />
            </div>
            <p class="text-sm">Arahkan kamera ke barcode atau QR pada label cage.</p>
            <video x-ref="videoEl" width="640" height="480" playsinline muted class="mt-3 w-full rounded-lg" style="aspect-ratio: 4 / 3; background: var(--wms-ink); object-fit: contain"></video>
            <canvas x-ref="canvasEl" hidden></canvas>
            <p x-show="scanError" x-text="scanError" role="alert" class="mt-3 text-sm text-danger-600"></p>
        </dialog>
    @elseif($cameraTile)
        @include('components.pda-camera-scan-tile')
    @else
    <div
        @class([
            'wms-scan-surface rounded-lg border-2 p-6 transition-colors duration-150',
            // border-gray-300/bg-white DIKONFIRMASI ada di compiled CSS
            // (beda dari green-500/red-500/dst di bawah), aman tetap
            // class Tailwind biasa.
            'border-gray-300 bg-white' => $status === 'idle',
        ])
        @style([
            'border-color: rgb(var(--success-500)); background-color: rgb(var(--success-50))' => $status === 'success',
            'border-color: rgb(var(--danger-500)); background-color: rgb(var(--danger-50))' => $status === 'error',
        ])
        data-scan-status="{{ $status }}"
    >
        {{--
            Review #1 3.7 (2026-09-02): cara utama dibalik -- HID/keyboard
            scan & ketik manual sekarang paling menonjol (fokus otomatis,
            tampil duluan), kamera+galeri diturunkan jadi opsi cadangan
            kecil di bawah (bukan tombol besar berwarna di paling atas).
            Alasan: kamera paling sulit dipakai di dalam chamber −25°C oleh
            driver bersarung tangan tebal (RULES.md/AGENTS-developer-A.md
            §11.3), sementara scanner HID tinggal tembak & otomatis masuk
            ke kolom yang sudah fokus. Kata "QR" SENGAJA tetap dipertahankan
            (bukan diganti "Barcode" semata) -- label cage memang benar-benar
            QR sejak T-8 (lihat PROGRESS.md, keputusan eksplisit pemilik
            proyek 2026-08-27, sebelum review ini ditulis), jadi
            menghilangkan kata QR justru bikin teks tidak akurat lagi.

            Spacing (2026-09-03, user lapor "spacingnya dibagusin dong" di
            Scan Gate-Out -- berlaku ke Scan Putaway/Pick juga karena
            komponen ini shared): dicek dulu ke compiled CSS Filament
            sebelum diperbaiki (pola yang sama seperti bug warna invisible
            yang sudah didokumentasikan panjang lebar di AdminPanelProvider)
            -- ketemu `mb-3` (jarak label->input) dan `space-y-3` (jarak
            di blok preview kamera, lihat bawah) TERNYATA TIDAK ADA sama
            sekali di compiled bundle, dua-duanya dead class dari awal,
            bukan cuma "kurang lega". Diganti ke class yang dikonfirmasi
            ADA (`mb-4`, `p-6` naik dari `p-4`) + kartu dilebarin sedikit
            paddingnya biar tidak sempit.
        --}}
        {{-- Revisi B4: banner koneksi. Merah saat offline / belum ada respons
             server; scan yang menggantung ditampilkan supaya operator tahu
             persis mana yang belum tersimpan. Warna inline (CSS variable). --}}
        <div
            x-show="offline || noResponse"
            x-cloak
            role="alert"
            data-testid="banner-koneksi"
            style="margin-bottom: 1rem; padding: 0.75rem 1rem; border-radius: 0.5rem; border: 2px solid rgb(var(--danger-700)); background-color: rgb(var(--danger-50)); color: rgb(var(--danger-700)); font-size: 0.9rem;"
        >
            <div style="font-weight: 700;" x-text="offline ? 'Koneksi terputus. Scan belum tersimpan.' : 'Belum ada respons dari server. Scan belum terkonfirmasi.'"></div>
            <div x-show="pendingScan" x-cloak style="margin-top: 0.25rem;">
                Scan tertunda: <span class="font-mono" style="font-weight: 700;" x-text="pendingScan"></span>.
                Jika koneksi sudah pulih, cek dulu status di layar, lalu kirim ulang. Bila ternyata sudah tersimpan, sistem menolak scan dobel.
            </div>
            <div x-show="pendingScan" x-cloak style="display: flex; gap: 0.5rem; margin-top: 0.5rem;">
                <button type="button" x-on:click="resend()" x-bind:disabled="offline" style="min-height: 2.5rem; padding: 0 1rem; border-radius: 0.5rem; font-weight: 600; background-color: rgb(var(--danger-700)); color: #fff;">Kirim ulang</button>
                <button type="button" x-on:click="confirmed()" style="min-height: 2.5rem; padding: 0 1rem; border-radius: 0.5rem; font-weight: 600; border: 1px solid rgb(var(--danger-700)); background-color: #fff; color: rgb(var(--danger-700));">Abaikan</button>
            </div>
        </div>

        @if ($captureFirst || $mobileCaptureFirst)
            <div @class(['wms-putaway-capture', 'wms-mobile-capture' => $mobileCaptureFirst && !$captureFirst]) x-show="!cameraOpen">
                <button type="button" @click="openCamera()" class="wms-putaway-capture-camera">
                    <x-heroicon-o-camera /><strong>Pindai dengan kamera</strong><span>Arahkan kamera ke barcode atau QR cage</span>
                </button>
                <button type="button" @click="triggerGallery()" :disabled="galleryDecoding" class="wms-putaway-capture-gallery">
                    <x-heroicon-o-photo /><span x-text="galleryDecoding ? 'Membaca gambar…' : 'Pilih dari galeri'"></span>
                </button>
            </div>
        @endif

        <label for="barcode-scan-input" class="block text-base font-semibold mb-4">{{ $label }}</label>

        {{--
            Review 2 R3 (2026-09-07): x-init dulu langsung
            "$refs.scanInput.focus()" di elemen yang sama dengan x-ref
            itu sendiri -- Alpine memproses x-init SEBELUM x-ref
            terdaftar untuk elemen itu, jadi $refs.scanInput masih
            undefined saat x-init jalan (TypeError, terulang tiap
            reload). Efeknya: input TIDAK pernah ke-fokus otomatis di
            page load, jadi scan cepat (scanner HID ketik+Enter dalam
            hitungan puluhan ms) tidak masuk ke input sama sekali --
            baru "berhasil" kalau ada jeda yang kebetulan memberi waktu
            elemen lain memicu fokus. Dibungkus $nextTick supaya
            berjalan setelah Alpine selesai mendaftarkan x-ref.
        --}}
        {{-- Input HID / fallback manual -- CARA UTAMA, fokus otomatis --}}
        <div class="wms-scan-input-row" x-show="!cameraOpen">
        <input
            id="barcode-scan-input"
            aria-describedby="barcode-scan-help"
            x-show="!cameraOpen"
            x-ref="scanInput"
            x-init="$nextTick(() => focusInput())"
            @keydown.enter.prevent="submit($event.target)"
            @blur="later(() => {
                const active = document.activeElement;
                if (!active?.matches('input, textarea, select, button, a[href], [contenteditable=true]')) focusInput();
            }, 100)"
            type="text"
            inputmode="text"
            autocomplete="off"
            autocapitalize="off"
            placeholder="Pindai barcode/QR"
            class="w-full text-lg font-mono px-4 py-3 rounded-md border-gray-300 wms-focus-ring-primary"
        >
        <button type="button" class="wms-scan-submit" @click="submit($refs.scanInput)" :disabled="offline || !!pendingScan">
            <x-heroicon-o-arrow-right />
            @if ($scanStep)
                <span aria-live="polite" x-text="waitingForScan && !noResponse && !offline ? 'Memeriksa…' : 'Lanjut'">Lanjut</span>
            @else
                <span>Lanjut</span>
            @endif
        </button>
        </div>
        <p id="barcode-scan-help" class="text-sm text-gray-600" style="margin-top: 0.75rem;">Gunakan scanner. Untuk input manual, ketik kode lalu tekan Enter.</p>

        {{-- Kamera & galeri -- OPSI CADANGAN, sengaja kecil & netral warnanya
             (bukan tombol utama) supaya tidak menyaingi input di atas. --}}
        <button type="button" class="wms-scan-fallback-toggle" x-init="fallbackOpen = @js((bool) $fallbackExpanded)" x-show="!cameraOpen && !@js($captureFirst)" @click="fallbackOpen = !fallbackOpen" :aria-expanded="fallbackOpen.toString()" aria-expanded="false">
            Cara lain <x-heroicon-o-chevron-down />
        </button>
        <div x-show="!cameraOpen && fallbackOpen && !@js($captureFirst)" x-cloak class="wms-scan-fallback-actions mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
            <button
                type="button"
                @click="openCamera()"
                class="wms-scan-secondary-action inline-flex items-center gap-1.5 font-medium wms-hover-text-gray-700"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span>Pakai kamera (cadangan)</span>
            </button>

            <input
                type="file"
                x-ref="galleryInput"
                @change="handleGalleryImage($event)"
                accept="image/*"
                class="hidden"
            >
            <canvas x-ref="galleryCanvas" class="hidden"></canvas>

            <button
                type="button"
                @click="triggerGallery"
                :disabled="galleryDecoding"
                class="wms-scan-secondary-action inline-flex items-center gap-1.5 font-medium wms-hover-text-gray-700 wms-disabled-opacity-60"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
                <span x-text="galleryDecoding ? 'Membaca gambar...' : 'Pilih dari galeri'"></span>
            </button>
        </div>

        <p x-show="galleryError" x-cloak x-text="galleryError" class="mt-2 text-sm" style="color: rgb(var(--danger-600))"></p>

        {{--
            Camera preview -- audit sistematis (2026-09-08) menemukan
            HAMPIR SEMUA class Tailwind di seksi ini tidak ada di
            compiled CSS: w-56/h-56 (ukuran kotak panduan), border-white/70
            & shadow-[...] (sintaks opacity-modifier & arbitrary value --
            project ini TIDAK PUNYA build Tailwind custom sama sekali,
            jadi sintaks JIT-only seperti ini pasti tidak pernah ter-compile),
            top-3/left-0/right-0, bg-black & varian opacity-nya
            (bg-black/60, bg-black/50, bg-green-600/70), opacity-25/75.
            Diganti inline style semua -- lebih eksplisit sekaligus lebih
            aman daripada nebak satu-satu class Tailwind mana yang
            kebetulan ikut ter-compile.
        --}}
        <div x-show="cameraOpen" x-cloak class="mt-3 flex flex-col gap-3">
            <div class="relative rounded-xl overflow-hidden w-full" style="aspect-ratio: 4/3; min-height: 280px; background-color: #000000;">
                <video x-ref="videoEl" class="absolute inset-0 w-full h-full object-cover" playsinline muted></video>
                <canvas x-ref="canvasEl" class="hidden"></canvas>

                {{-- Panduan scan --}}
                <div class="absolute inset-0 pointer-events-none">
                    <div class="absolute inset-0 flex items-center justify-center">
                        <div class="rounded-xl" style="width: 14rem; height: 14rem; border: 2px solid rgba(255, 255, 255, 0.7); box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.35);"></div>
                    </div>
                    <div class="absolute text-center" style="top: 0.75rem; left: 0; right: 0;">
                        <span class="inline-block text-white text-xs font-medium px-3 py-1 rounded-full" style="background-color: rgba(0, 0, 0, 0.6);">
                            Arahkan barcode/QR ke dalam kotak
                        </span>
                    </div>
                </div>

                {{-- Overlay scanning --}}
                <div x-show="scanning" x-cloak class="absolute inset-0 flex flex-col items-center justify-center text-white" style="background-color: rgba(0, 0, 0, 0.5);">
                    <svg class="animate-spin h-8 w-8 mb-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle style="opacity: 0.25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path style="opacity: 0.75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    <span class="text-sm font-medium">Memproses scan...</span>
                </div>

                {{-- Overlay QR terdeteksi --}}
                <div
                    x-show="detectedValue && (Date.now() - detectedAt) < 1000"
                    x-cloak
                    class="absolute inset-0 flex flex-col items-center justify-center text-white"
                    style="background-color: rgba(var(--success-600), 0.7);"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-10 w-10 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                    <span class="text-sm font-medium">Barcode terdeteksi</span>
                    <span class="text-xs font-mono mt-1 px-2" x-text="detectedValue"></span>
                </div>
            </div>

            {{-- Kontrol kamera --}}
            <div class="flex flex-col sm:flex-row gap-3">
                <template x-if="cameras.length > 1">
                    <select
                        @change="selectCamera($event.target.value)"
                        class="border block w-full rounded-lg border-gray-300 bg-white py-2.5 px-3 text-sm shadow-sm wms-focus-ring-primary"
                    >
                        <option value="" x-text="'Pilih kamera (' + (preferredFacing === \'environment\' ? 'belakang' : 'depan') + ')'" selected></option>
                        <template x-for="cam in cameras" :key="cam.id">
                            <option
                                :value="cam.id"
                                :selected="cam.id === selectedCameraId"
                                x-text="cam.label + (cam.facing === 'environment' ? ' (belakang)' : ' (depan)')"
                            ></option>
                        </template>
                    </select>
                </template>

                <button
                    type="button"
                    @click="switchFacing"
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-gray-100 px-4 py-2.5 text-sm font-semibold text-gray-700 wms-hover-bg-gray-200 shrink-0"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    <span x-text="preferredFacing === 'environment' ? 'Ganti kamera depan' : 'Ganti kamera belakang'"></span>
                </button>

                <button
                    type="button"
                    @click="closeCamera()"
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-gray-100 px-4 py-2.5 text-sm font-semibold text-gray-700 wms-hover-bg-gray-200 shrink-0"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                    <span>Tutup kamera</span>
                </button>
            </div>
        </div>

        <p x-show="scanError" x-cloak x-text="scanError" class="mt-3 text-sm" style="color: rgb(var(--danger-600))"></p>

        @if ($message)
            <p
                class="mt-3 text-sm font-medium"
                @style([
                    'color: rgb(var(--success-700))' => $status === 'success',
                    'color: rgb(var(--danger-700))' => $status === 'error',
                ])
            >
                {{ $message }}
            </p>
        @endif
    </div>
    @endif
</div>

@endif

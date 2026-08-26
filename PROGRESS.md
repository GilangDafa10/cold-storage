# PROGRESS.md — Status Pengerjaan WMS Cold Storage

> **Cara pakai file ini (wajib untuk semua AI Agent):**
> - Sebelum mulai task, cek dulu di sini apakah itemnya sudah `[x]` atau masih `[ ]`.
> - Kalau kamu **baru selesai** mengerjakan satu item (sudah jalan & sudah dites, bukan cuma di-generate kerangkanya) → **update file ini**, ubah `[ ]` jadi `[x]`, dan tambahkan catatan singkat (tanggal + apa yang sebenarnya sudah jalan) di kolom Catatan.
> - Jangan centang kalau baru sebagian (generate model tanpa isi logic, atau resource tanpa validasi bisnis) — pakai status `[~]` (sedang jalan/partial) dan jelaskan di Catatan sisa apa yang belum.
> - Update file ini **di commit yang sama** dengan kode yang menyelesaikan item tsb, supaya progress selalu sinkron dengan kode aktual — jangan percaya centang lama begitu saja, cek kode/DB sungguhan kalau ragu.
> - List dipisah per pemilik modul sesuai `pembagian-tugas.md` §3: **Developer A**, **Developer B**, **Bersama**. Jangan kerjakan item milik developer lain tanpa konfirmasi user (lihat `CLAUDE.md` §2).

Legenda: `[x]` selesai & teruji · `[~]` sedang jalan / partial · `[ ]` belum mulai

---

## Fase 0 — Pondasi Bersama

Acuan: `pembagian-tugas.md` §2

- [x] Setup project Laravel + Filament + DB — **Catatan (2026-08-24):** Laravel 12.67.0 + Filament v3.3.54 (bukan Laravel 11 — branch itu sudah lewat masa dukungan security fix per tanggal ini, lihat commit `bd63148`). DB pakai **Neon PostgreSQL** (bukan MySQL), host **direct** bukan pooler (endpoint `-pooler` gagal untuk migration DDL, lihat catatan di `.env`).
- [x] **Bugfix retroaktif (2026-08-24, dev-a branch, ditemukan saat kerja Laporan):** Fitur import/export bawaan Filament (`ImportAction`/`ExportAction`, dipakai `LocationImporter` sejak Fase 0 & `CageExporter` di Laporan) butuh tabel `imports`, `exports`, `failed_import_rows` dari package `filament/actions`. Migrasinya **TIDAK auto-jalan** (Spatie package-tools defaultnya `runsMigrations = false`, cuma bisa lewat `vendor:publish --tag=filament-actions-migrations --force` lalu `migrate` manual). **Artinya `LocationImporter` dari Fase 0 diam-diam gagal total (`SQLSTATE... no such table: imports`) sejak awal dibuat sampai baru ketahuan sekarang** — CSV import Master Lokasi TIDAK PERNAH benar-benar jalan sebelum commit ini, walau kodenya sendiri sudah benar. Sudah di-publish & di-migrate ke Neon, ada test regresi (`LocationImporterTest::test_imports_and_failed_import_rows_tables_exist`) supaya tidak kejadian lagi diam-diam. **Developer B: kalau nanti pakai `ExportAction`/`ImportAction` di modul manapun (Invoicing export, dll), tabel ini sudah ada — tidak perlu publish ulang.**
- [~] Struktur tabel inti sesuai `prd.md` §7 — **Catatan (2026-08-24, dev-a branch):** `customers`, `products`, `pallet_types`, `locations`, `inbound_orders`, `cages`, `stock_movements` sudah ada (Developer A, lihat bagian Developer A di bawah — `cages` punya tambahan kolom `stock_status` di luar skema ringkas §7, lihat catatan di baris layar 10). **Belum ada**: `rate_cards`, `outbound_orders`, `outbound_lines`, `picks`, `billing_periods`, `invoices`, `invoice_lines`, `activity_logs`.
- [~] Auth + role (Admin, Supervisor, Forklift Driver, Gate/Security) + middleware akses per layar — **Catatan (2026-08-24):** Auth dasar Filament sudah jalan (login/logout, `App\Models\User` implement `FilamentUser::canAccessPanel()`). **Belum ada** kolom `role`, belum ada middleware pembatasan akses per role/layar — saat ini SEMUA user yang login otomatis boleh akses seluruh panel. Lihat komentar di `app/Models/User.php`.
- [x] Komponen scan barcode HID reusable (dipakai di Putaway, Pick, Gate-Out) — **Dibuat (2026-08-24, dev-a branch):** `resources/views/components/barcode-scan-input.blade.php`, dipakai via `<x-barcode-scan-input label="..." :status="$scanStatus" :message="$scanMessage" />`. Sengaja **Blade partial biasa, bukan Livewire component tersendiri** (`$wire` di dalamnya mengacu ke Livewire component pemanggil — hindari nested-component & round-trip ganda). **Kontrak wajib**: Livewire component pemanggil (Scan Putaway/Pick/Gate-Out) harus punya method publik `scan(string $value): void`, dan dispatch event `scan-fed-back` (status: success/error) setelah selesai proses — komponen ini yang urus refocus input + bunyi feedback. Ada guard idempotency sisi klien (tolak value sama dalam <1.5 detik) tapi **itu bukan pengganti** idempotency check di server, tetap wajib diimplementasi di endpoint masing-masing. Auto-focus + refocus-after-blur untuk device yang menetap. **Belum dites di layar sungguhan** (Scan Putaway/Pick/Gate-Out belum ada) — baru dites render Blade-nya saja, verifikasi penuh menyusul begitu salah satu layar scan pertama dibangun.
- [~] State machine status cage (`PENDING → STORED → PARTIAL/PICKED → OUT`) — **(2026-08-24, dev-a branch):** Model `Cage` + `App\CageStatus` (native PHP backed enum) sudah ada, cage baru dibuat mulai di `PENDING`. Transisi `PENDING → STORED` menyusul di Scan Putaway (Developer A), `STORED → PARTIAL/PICKED → OUT` adalah bagian Developer B — enum sudah siap dipakai kedua sisi, jangan bikin representasi status baru.
- [x] Konvensi kode: format Cage ID, Code128, layout PDF dasar (A4) — **Diputuskan (2026-08-24, dev-a branch):**
  - **Cage ID**: `CG-{YYMMDD}-{urutan 4 digit, reset harian}` — formalisasi dari contoh yang sudah dipakai di `RULES.md`/`AGENTS-developer-A.md` (`CG-260819-0007`). Generator-nya akan diimplementasi bareng model `Cage` (belum ada tabelnya, jadi belum bisa generate beneran).
  - **Barcode**: Code128, isi = Cage ID persis (sesuai prd.md §6). Wrapper generator sudah jadi: `App\Services\BarcodeService` (pakai `picqer/php-barcode-generator`, sudah di-`composer require`), method `toSvg()`/`toSvgDataUri()`/`toPng()`/`toPngDataUri()` — dites, jalan. **Pakai service ini, jangan generate barcode dari nol di modul lain** (Scan Pick/Gate-Out juga boleh reuse untuk menampilkan barcode cage kalau perlu).
  - **PDF dasar**: `resources/views/pdf/layout.blade.php` (extend, isi section `title` + `content`), margin/header/kop dibaca dari `config/print.php` (bukan hardcode — lihat komentar di file itu, ini config sementara sampai ada layar setting sungguhan). Package: `barryvdh/laravel-dompdf`, sudah di-`composer require` & dites render (`%PDF-1.7` valid). Dokumen spesifik (Label Cage/Tanda Terima punya A, Surat Jalan/Invoice punya B) tinggal `@extends('pdf.layout')`.

- [x] **Bugfix infra testing (2026-08-26, Developer B):** `phpunit.xml` belum override `APP_URL` — otomatis warisan `/cold-storage` dari `.env` (dipakai `AppServiceProvider` untuk deployment subpath, lihat item konvensi kode di atas). Laravel sendiri pakai `url()` untuk build URI di helper testing (`$this->get('/')`, dan transitif di `Livewire::test()` untuk full-page component), jadi prefix itu ikut ke-inject ke SEMUA request test. Efeknya: **`php artisan test` fresh gagal total (23 dari 27 test merah)** — bukan bug di kode manapun, murni salah konfigurasi testing environment. Ditemukan & diverifikasi saat Developer B jalankan full suite sebelum mulai kerja (bukan cuma percaya centang di dokumen ini). Fix: `<env name="APP_URL" value="http://localhost"/>` ditambahkan ke `phpunit.xml`. Setelah fix: **27/27 test lolos (146 assertion)** — mengonfirmasi klaim testing Developer A di atas memang valid, bukan cuma ditulis. **Siapa pun yang bikin test baru**: kalau tiba-tiba dapat 404/null aneh di `Livewire::test()`/`$this->get()` yang harusnya jalan, cek dulu apakah `phpunit.xml` di working copy kamu sudah punya baris ini sebelum curiga ke tempat lain.

### Infrastruktur & Deployment (di luar 18 layar, tapi prasyarat kerja semua orang)

- [x] Admin user pertama dibuat — **Catatan (2026-08-24):** `cold@getcore.id`, via `php artisan make:filament-user`. Ini **bukan** Master User (layar 8) — itu masih di bawah, punya Developer B.
- [x] Live di `https://intern.getcore.id/cold-storage` — nginx reverse-proxy (path prefix, full passthrough — bukan strip) + app jalan via `php artisan serve` di-manage pm2 (`cold-storage`, port 8020).
- [x] CI/CD GitHub Actions (`.github/workflows/deploy.yml`) — push/merge ke `main` otomatis: test → SSH ke server → `composer install` → `migrate --force` → restart pm2 → health check. Deploy key terpisah dari key personal, secrets di GitHub Actions repo `Getcore-ID/cold-storage`.
- [x] Server-side notes yang wajib diketahui siapa pun yang deploy/edit infra lagi:
  - PHP built-in server (`php artisan serve`) salah deteksi base URL untuk app yang di-reverse-proxy di bawah subpath → sudah di-fix di `public/index.php` (force `SCRIPT_NAME`). **Jangan dihapus** kalau tidak paham kenapa itu ada di sana.
  - Livewire generate URL script/update-nya sendiri tanpa lewat helper `url()` Laravel — override-nya ada di `app/Providers/AppServiceProvider.php`. Kalau nanti pakai fitur Livewire file upload/preview (`livewire/upload-file`, `livewire/preview-file/{filename}`), route itu **belum** di-override untuk subpath — akan 404 sampai ditambahkan serupa.
  - Symlink `public/cold-storage → .` wajib ada supaya asset statis ke-serve lewat prefix URL — dibuat otomatis tiap deploy oleh `deploy/scripts/deploy.sh`, tidak di-commit ke git (lihat `.gitignore`).

---

## Developer A — Barang Masuk & Lokasi

Acuan: `AGENTS-developer-A.md`. Kerja paralel dengan Developer B di branch `dev-a` (belum di-merge ke `main`).

| # | Layar | Status | Catatan |
|---|---|---|---|
| 3 | Master Customer | [x] | **(2026-08-24)** Model+migration+`CustomerResource` jalan, CRUD teruji (create/read/relasi/delete via tinker terhadap Neon). |
| 4 | Master Produk | [x] | **(2026-08-24)** Model+migration+`ProductResource` jalan, relasi `belongsTo(Customer)` teruji, unique index `(customer_id, kode)`. |
| 5 | Master Jenis Palet | [x] | **(2026-08-24)** Model+migration+`PalletTypeResource` jalan, `tare_kg` teruji — dipakai `LocationSuggestionService`/penimbangan nanti untuk auto-deduct. |
| 6 | Master Lokasi (+ import CSV) | [x] | **(2026-08-24)** Model+migration+`LocationResource` jalan & teruji (default kapasitas=1, status=aktif, badge warna). `LocationImporter` (`make:filament-importer`, bukan `make:filament-import` — command lama tidak ada di Filament 3.3.54) wired ke `ImportAction`, upsert by `kode`. **Update (2026-08-24, chunk Laporan)**: sempat diam-diam gagal total karena tabel `imports` belum ada (lihat bugfix Fase 0 di atas) — sekarang sudah fix & ada test (`LocationImporterTest`, 3 test lolos, cover upsert-by-kode & create-baru lewat `Importer::__invoke()`). |
| 9 | Inbound Order (list + form) | [x] | **(2026-08-24)** Model+migration+`InboundOrderResource` jalan. `no` auto-generate format `IN-{YYMMDD}-{4 digit harian}` (`InboundOrder::booted()`), tidak ada di form create. Status order: draft/proses/selesai (bukan status cage) — asumsi sendiri, tidak ada di prd.md secara eksplisit, ditandai kalau perlu direvisi. |
| 10 | Layar Penimbangan & Buat Cage | [x] | **(2026-08-24)** Custom Filament page `App\Filament\Pages\Penimbangan`. Auto-deduct tare via `TareCalculatorService` (net = gross − tare, preview live di form). Cage ID via `CageIdGenerator` (format `CG-{YYMMDD}-{4 digit harian}`, disepakati Fase 0), retry-on-collision 3x kalau race condition kena unique constraint. Satu cage = satu SKU + satu lot dipaksa lewat bentuk form (satu product_id + satu lot_no per submit) — SKU juga difilter ke customer milik Inbound Order yang dipilih + divalidasi ulang di server. Tulis `stock_movements` tipe IN sesuai kontrak §5/§7. **Tambahan di luar skema ringkas prd.md §7**: kolom `stock_status` (Normal/Hold/Damaged) di `cages` — diminta prd.md §5.2.2 & §5.5 tapi tidak tercantum di §7, field terpisah dari `status` lifecycle (bukan pelanggaran RULES.md §7). **Update (2026-08-24, recheck)**: sempat ada bug nyata yang lolos dari verifikasi pertama — `Select::make('pallet_type_id')->relationship('palletType','nama')` crash (`isRelation() on null`) begitu benar-benar di-render lewat Livewire, karena halaman ini custom Page tanpa Eloquent record terikat (beda dari Filament Resource biasa yang punya record kosong otomatis). Ketauan karena verifikasi awal cuma lewat tinker (bypass form Filament sepenuhnya), bukan lewat form sungguhan. Sudah diperbaiki (ganti ke `->options(fn () => PalletType::pluck(...))`), dan sekarang **dites lewat form Livewire sungguhan** (`PenimbanganTest`, 70 assertion) yang secara literal membuktikan acceptance item §12 #1 & #2: 1 Inbound Order → generate 20 cage unik, 2 jenis palet berbeda dengan auto-deduct tare yang benar untuk masing-masing. |
| 11 | Cetak Label Cage | [x] | **(2026-08-24)** `CageLabelController@show` (route `cages.label`, auth-protected) + `resources/views/pdf/label-cage.blade.php` — sticker (default 100mm×60mm, **belum final**, urusan pengadaan label fisik per prd.md §6.3), isi Code128 (via `BarcodeService`) + Cage ID + SKU + tgl masuk sesuai prd.md §5.7. Tombol "Cetak Label" muncul di tabel "Cage Dibuat Sesi Ini" pada layar Penimbangan. **Update (2026-08-24, recheck)**: ukuran & margin sticker sempat **hardcode langsung di CSS Blade** (`@page { size: 100mm 60mm; margin: 3mm; }`) — pelanggaran nyata AGENTS-developer-A.md §6 ("jangan hardcode margin... di layout cetak"), lolos dari verifikasi pertama karena cuma dicek "render jadi PDF valid", bukan dicek isi/sumber nilainya. Sudah diperbaiki: dipindah ke `config('print.label.*')` (config baru, bukan hardcode), dipakai bareng oleh CSS `@page` di Blade DAN `setPaper()` di controller (sebelumnya dua tempat itu masing-masing hardcode angka berbeda satuan yang berpotensi tidak sinkron). Sekarang dites end-to-end lewat HTTP request sungguhan (bukan cuma tinker) di `PenimbanganTest`, assert response PDF valid. |
| 12 | Layar Scan Putaway (mobile) | [x] | **(2026-08-24)** Custom Filament page `App\Filament\Pages\ScanPutaway`, pakai `<x-barcode-scan-input>` shared (satu input dipakai bergantian: scan cage dulu, lalu scan lokasi — step disimpan di properti `$step`). `LocationSuggestionService` baru dibuat di chunk ini (lokasi kosong terdekat = urutan kanonik chamber→baris→level, **bukan** jarak fisik sungguhan — skema `locations` tidak punya koordinat, lihat komentar di service; kelompokkan per customer+SKU kalau ada cage lain dari kombinasi sama). Alasan **wajib** kalau lokasi aktual ≠ saran (radio: lokasi penuh/rusak/lainnya), tidak bisa disimpan tanpa itu — dites eksplisit. Idempotency: `lockForUpdate()` di kedua row (cage & lokasi) dalam transaction, cage yang sudah bukan PENDING ditolak (bukan diproses ulang diam-diam) — ini yang jadi guard utama terhadap scan dobel, bukan cuma guard client di komponen shared. Kapasitas lokasi dicek ulang di server saat commit (bukan cuma waktu scan awal), jadi race dua driver scan lokasi sama nyaris bersamaan tetap aman. **Dites penuh** — `tests/Feature/ScanPutawayTest.php` (7 test: sukses langsung, wajib-alasan, reason kosong ditolak, override dengan alasan, barcode tidak ditemukan, double-scan cage yang sudah STORED ditolak, lokasi penuh ditolak), semua lolos. **Belum diuji lewat UI Livewire sungguhan di browser** (baru via Livewire::test() otomatis). |

**Belum dikerjakan sama sekali**: Cetak Tanda Terima (prd.md §5.2.5) **DAN Laporan Inbound** (prd.md §5.5, §17) — **blocked**, belum ada contoh fisik/scan form dari pemilik. **Catatan recheck (2026-08-24)**: sebelumnya cuma "Tanda Terima" yang saya tandai blocked — ternyata AGENTS-developer-A.md §4.9 eksplisit menyebut **keduanya** dalam satu kalimat ("Cetak Tanda Terima & Laporan Inbound: layout mengikuti form fisik... jangan mengarang layout"), jadi "Laporan Inbound" (bukan Stock by Location/Aging yang sudah dibuat) juga masih belum dikerjakan dan statusnya sama: blocked, bukan lupa.

---

## 🐛 Bugfix dari uji coba manual di browser (test-dev-a.md, 2026-08-26)

Setelah recheck di atas, dilakukan satu putaran uji coba manual sungguhan lewat browser (`intern.getcore.id`, dicatat detail per skenario di `test-dev-a.md`) — bukan `Livewire::test()` lagi, tapi klik langsung seperti user asli. Ketemu 2 bug produksi baru, **keduanya sudah diperbaiki**:

1. **Export Excel Laporan macet permanen** — ternyata **2 lapis bug bertumpuk**, ketemu satu-satu lewat verifikasi live setelah tiap fix:
   - **Lapis 1**: `QUEUE_CONNECTION=database` di production, tapi tidak ada proses queue worker yang jalan sama sekali. Job export nyangkut selamanya di tabel `jobs`. **Fix**: `deploy/scripts/deploy.sh` start/restart proses pm2 kedua (`cold-storage-queue`, `php artisan queue:work --max-time=3600`) tiap deploy, idempotent (`pm2 describe` dulu). **Sudah live & terverifikasi bekerja** (PR #10) — job yang tadinya nyangkut permanen sekarang benar-benar diproses.
   - **Lapis 2 (baru ketahuan setelah lapis 1 live)**: job yang diproses ternyata **gagal** — `relation "notifications" does not exist`. `Filament\Actions\Exports\Jobs\ExportCompletion` (vendor) kirim notifikasi selesai lewat `->sendToDatabase()` kalau queue connection BUKAN `sync` (production pakai `database`) — butuh tabel `notifications` yang **tidak pernah ada** (migrasi bawaan Laravel `notifications:table` tidak pernah dijalankan). Testing tidak pernah menyentuh cabang kode ini karena `phpunit.xml` pakai `QUEUE_CONNECTION=sync`, yang lewat cabang kode LAIN (flash notification, tidak butuh tabel). Pola identik dengan bug `imports`/`exports`/`failed_import_rows` di Fase 0. **Fix**: migrasi baru `2026_08_26_045005_create_notifications_table.php`. Test regresi baru (`LaporanStockByLocationTest::test_export_excel_job_actually_completes_and_notifies_user`) sengaja override `queue.default=database` di dalam test + jalankan `queue:work` manual supaya benar-benar menembus code path production, bukan cabang `sync` yang menyamarkan bug ini — dikonfirmasi gagal tanpa migrasi, lolos dengan migrasi.
   
   **Perlu deploy lagi + re-test manual lewat browser** sebelum item ini final selesai — baru migrasinya yang sudah ditulis & dites lokal, belum di-merge/deploy.
2. **Delete Master Data yang masih dipakai FK restrict → 500 error mentah** — constraint-nya sendiri benar (tidak ada data loss, sudah diverifikasi lewat tinker), tapi Filament `DeleteAction`/`DeleteBulkAction` default tidak menangkap `QueryException`-nya, jadi admin lihat halaman 500 generik alih-alih pesan yang jelas. **Fix**: `app/Filament/Support/GuardedDelete.php` (helper baru, dipakai di `CustomerResource`, `ProductResource`, `PalletTypeResource`, `LocationResource`, `InboundOrderResource` — kelima Master Data/Inbound resource Developer A) — bungkus delete dengan try/catch, tangkap `QueryException` khusus FK violation (SQLSTATE 23503 Postgres, fallback cocokkan pesan case-insensitive untuk MySQL/SQLite), tampilkan notifikasi Filament yang manusiawi + `$action->halt()` (bukan redirect seolah berhasil). Ada test regresi (`tests/Feature/GuardedDeleteTest.php`, 2 test: delete diblokir FK → notifikasi bukan 500 + data tetap ada; delete tanpa referensi lain tetap berhasil normal).

Full test suite: **29/29 lolos** setelah kedua fix ini (`php artisan test`).

---

## 🔍 Recheck Menyeluruh (2026-08-24) — Temuan & Perbaikan

User eksplisit minta di-cek ulang apakah sisi Developer A benar-benar lengkap. Hasil cross-check kode aktual (bukan cuma baca ulang catatan di atas) terhadap `AGENTS-developer-A.md` §4/§6/§12 poin per poin, dengan menambah test yang benar-benar menembus lapisan Livewire/Filament (bukan cuma tinker/Eloquent langsung seperti sebelumnya). Ketemu 2 bug nyata + 1 gap dokumentasi:

1. **Bug**: `pallet_type_id` Select di Penimbangan crash kalau di-render sungguhan (`->relationship()` butuh Eloquent record yang tidak ada di custom Page). **Diperbaiki.**
2. **Bug**: margin/ukuran label cage hardcode di Blade, melanggar §6 eksplisit. **Diperbaiki**, dipindah ke `config('print.label.*')`.
3. **Gap dokumentasi**: "Laporan Inbound" (bagian dari §4.9) belum pernah disebut sebagai item terpisah dari Tanda Terima — sekarang eksplisit ditandai blocked juga (lihat di atas).

Kenapa bug #1 & #2 lolos dari verifikasi awal: verifikasi sebelumnya andalkan tinker (manggil Service/Model langsung) untuk business logic, dan render PDF manual untuk cetak — keduanya **melewati lapisan form Filament/Livewire yang sesungguhnya dipakai user**. Setelah recheck ini, ditambahkan test yang benar-benar men-drive form lewat `Livewire::test(...)->fillForm([...])->call(...)` untuk: Penimbangan (termasuk skenario literal §12 #1 dan #2 — 20 cage, 2 jenis palet), dan create form Customer/PalletType/Location/Product/InboundOrder yang sebelumnya juga cuma pernah dites lewat Eloquent langsung.

**Status jujur acceptance checklist §12 sekarang:**
- [x] Input inbound 1 container → generate 20 cage → cetak label — **dibuktikan literal** oleh `PenimbanganTest`, bukan diasumsikan.
- [x] Auto-deduct tare 2 jenis palet — **dibuktikan literal** di test yang sama.
- [~] Scan putaway dari perangkat di area gudang → lokasi terupdate — logic teruji lengkap (`ScanPutawayTest`, 7 test), tapi **belum pernah dites dari perangkat/browser sungguhan**, baru simulasi `Livewire::test()`. Belum bisa dicentang penuh sampai ada uji coba manual di perangkat asli.
- [ ] Laporan Stock by Location sama isinya dengan hitungan fisik — **tidak bisa diverifikasi sama sekali sampai ada data gudang fisik sungguhan**; kolom & logic sudah sesuai prd.md §5.5 tapi ini bukan klaim "sudah sama dengan fisik", itu klaim yang cuma bisa dibuktikan pas go-live.
- [ ] Cetak Tanda Terima sesuai form fisik — blocked, belum ada referensi.

**Kesimpulan**: kode & test sudah jauh lebih solid setelah recheck ini (2 bug nyata ketemu & diperbaiki, bukan cuma dites ulang tanpa berubah), tapi **belum bisa disebut "100% lengkap"** — 2 dari 5 acceptance item di §12 secara struktural tidak bisa diklaim selesai sampai ada: (a) uji coba di perangkat/browser sungguhan untuk Scan Putaway, (b) data & laporan fisik sungguhan untuk validasi Stock by Location, (c) referensi form fisik untuk Tanda Terima & Laporan Inbound. Ini bukan kode yang kurang — semuanya butuh input dari luar (perangkat gudang, data operasional, dokumen fisik) yang belum tersedia di tahap ini.

**Perlu perhatian — tensi arsitektur dengan RULES.md §6 (standar response JSON):** `RULES.md`/`AGENTS-developer-A.md` §9 mewajibkan struktur `{status, message, data}` untuk "endpoint yang kamu buat untuk Scan Putaway dan endpoint AJAX lain dari layar custom kamu". Implementasi di sini **tidak** membuat endpoint AJAX/JSON terpisah — komponen shared HID (Fase 0) sengaja didesain memanggil `$wire.scan()` langsung (protokol Livewire, bukan `fetch()`/JSON mentah), supaya tidak perlu lapisan endpoint terpisah. Pola `status/message/data` tetap dipertahankan **secara konseptual** (properti `$status`/`$message` di komponen + event `scan-fed-back`), tapi tidak pernah benar-benar diserialisasi sebagai JSON HTTP response karena memang tidak ada request AJAX terpisah untuk alur scan ini. Ini keputusan yang dibuat sadar (konsisten dengan arsitektur shared component dari Fase 0), tapi berpotensi dianggap tidak sesuai baca literal RULES.md §9 — **perlu dikonfirmasi ke user/Developer B apakah ini dapat diterima**, sebelum pola yang sama dipakai lagi di Scan Pick/Gate-Out (B).

---

## Developer B — Barang Keluar & Uang

Acuan: `AGENTS-developer-B.md`. **Belum ada satu pun yang dimulai** (kode-nya) — tapi per pengecekan kesiapan (2026-08-26), **semua dependency dari Developer A sudah terpenuhi**, jadi seluruh layar di bawah **sudah bisa mulai dikerjakan**, bukan cuma Master Tarif/User yang independen:

- Cage `STORED` **sudah ada** — `App\Models\Cage` + `App\CageStatus` enum + transisi `PENDING → STORED` lewat Scan Putaway sudah jalan & teruji (`ScanPutawayTest`, 7/7 lolos). → FIFO & Pick List **tidak lagi terblokir**.
- Barcode cage (`Cage::$barcode`, Code128 via `App\Services\BarcodeService`) **sudah ada** dari Inbound A. → Scan Pick **tidak lagi terblokir**.
- Struktur `cages` (`net_kg`, `location_id`, `tare_kg`, `status`, `tgl_masuk`) **persis sesuai kontrak** yang dibutuhkan Partial Pick & Invoicing — sudah diverifikasi field-by-field terhadap `AGENTS-developer-B.md` §5.
- `stock_movements` (tipe IN sudah ditulis Developer A saat inbound) **sudah ada**, format kolom sesuai kontrak §7 — tinggal ditulis tipe OUT dari sisi B.
- Komponen scan barcode HID shared (`<x-barcode-scan-input>`) **sudah ada & siap dipakai ulang** untuk Scan Pick/Gate-Out (kontrak: method `scan()` + event `scan-fed-back`, lihat catatan Fase 0 di atas).
- `Customer`, `Product` model **sudah ada** — dipakai `rate_cards`/Outbound tanpa perlu bikin ulang.

**Belum ada dari sisi B sendiri** (bukan blocker dari A, ini yang harus dibangun): `rate_cards`, `outbound_orders`, `outbound_lines`, `picks`, `billing_periods`, `invoices`, `invoice_lines`. Urutan kerja internal tetap harus FIFO → Pick List → Scan Pick → Scan Gate-Out → Partial Pick (AGENTS-developer-B.md §3), tapi Master Tarif/User/Outbound Order form bisa disisipkan kapan saja karena independen.

| # | Layar | Status | Catatan |
|---|---|---|---|
| 7 | Master Tarif | [ ] | Independen, siap dikerjakan sekarang |
| 8 | Master User | [ ] | Beda dari 1 admin user yang sudah ada — ini CRUD resource-nya. Independen, siap dikerjakan sekarang |
| 13 | Outbound Order (list + form) | [ ] | Form-nya siap dibangun sekarang (§5.5); logic FIFO menyusul |
| 14 | Pick List + FIFO (dengan tombol override) | [ ] | ✅ Dependency terpenuhi — cage `STORED` sudah ada, siap dikerjakan |
| 15 | Layar Scan Pick (mobile) | [ ] | ✅ Dependency terpenuhi — komponen HID & barcode cage sudah ada |
| 16 | Layar Scan Gate-Out (mobile) | [ ] | Wajib nunggu Scan Pick jalan (status `PICKED`) — dependency internal B, bukan ke A |
| 18 | Invoicing (list, generate, cetak) | [ ] | ✅ Dependency terpenuhi — cage `STORED` dengan `tgl_masuk` valid sudah ada; `stock_movements` OUT menyusul dari Scan Pick/Gate-Out B sendiri |

---

## Bersama

Acuan: `pembagian-tugas.md` §3 tabel "Bersama".

| # | Layar | Status | Catatan |
|---|---|---|---|
| 1 | Login | [~] | **(2026-08-24)** Login/logout admin sudah jalan di `/cold-storage/admin/login`. Belum ada pembedaan akses per role (Admin/Supervisor/Driver/Security) — lihat item role di Fase 0. |
| 2 | Dashboard | [ ] | Masih halaman default Filament (widget "Welcome" + versi Filament). Belum ada widget okupansi, inbound/outbound hari ini, stock mendekati expiry. |
| 17 | Laporan (Stock by Location, Aging, Okupansi — sisi A; Outbound, Movement — sisi B) | [~] | **(2026-08-24, dev-a branch)** Sisi A: `LaporanStockByLocation` & `LaporanAgingStock` (custom Filament page, `HasTable`/`InteractsWithTable`), keduanya export Excel (native Filament `ExportAction` + `CageExporter`) & PDF (custom action, base template `pdf.layout`). Filter customer/produk/lokasi (+ tanggal masuk khusus Stock by Location). Kolom Stock by Location mengikuti daftar prd.md §5.5 persis, tapi **layout/urutan visual belum diverifikasi ke laporan fisik asli** (belum ada contoh, sama seperti kendala Tanda Terima). Diuji: 11 test (`LaporanStockByLocationTest`, `LaporanAgingStockTest`) — filter kerja, status PENDING/OUT ter-exclude, QTY Available=0 kalau stock_status≠Normal, urutan aging (proxy lewat `tgl_masuk` karena `aging_hari` kolom turunan bukan kolom DB), export Excel & PDF jalan tanpa error. **Okupansi belum dibuat**. Sisi B (Outbound, Movement) belum disentuh sama sekali — lihat catatan kontradiksi kepemilikan Movement Log di bawah. |

**⚠️ Kontradiksi di dokumen — perlu keputusan user, TIDAK diasumsikan sepihak:** `AGENTS-developer-A.md` §2 bilang "jangan sentuh bagian Laporan Outbound/Movement/Invoicing" (Movement = bukan punya A), tapi §3 di file yang SAMA bilang "Laporan Aging Stock & Kartu Stock/Movement (dipegang A)" (Movement = punya A). `AGENTS-developer-B.md` §2 pula bilang slice B mencakup "Outbound, Movement Log". Karena kontradiksi ini ada di sumber aturan itu sendiri (bukan salah tafsir saya), **Kartu Stock/Movement Log sengaja TIDAK dikerjakan di chunk ini** sampai user/pemilik proyek menentukan siapa pemegangnya.

---

## Referensi Cepat

- Detail aturan bisnis & skema tabel lengkap → `prd.md`
- Diagram alur proses → `system-flow.md`
- Siapa nunggu siapa (dependency) → `pembagian-tugas.md` §5
- Aturan generator/scaffolding, standar response JSON → `RULES.md`

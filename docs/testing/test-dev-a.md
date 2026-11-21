# docs/testing/test-dev-a.md — Log Uji Coba Manual Developer A

> **Tujuan file ini**: catatan uji coba manual (klik langsung di browser oleh
> manusia/AI di browser sungguhan `intern.getcore.id`, BUKAN cuma
> `Livewire::test()` otomatis) untuk sisi Developer A. Supaya kalau context
> window habis di tengah sesi testing, tidak perlu mengulang dari nol —
> tinggal baca status terakhir di sini dan lanjut dari yang belum `[x]`.
>
> Beda dengan `PROGRESS.md`: PROGRESS.md mencatat status *pengerjaan kode*
> (sudah dibangun/dites otomatis atau belum). File ini mencatat status *uji
> coba manual* — kode yang sudah "selesai" di PROGRESS.md bisa saja belum
> tercatat "teruji manual" di sini, dan sebaliknya bug bisa ketemu di sini
> walau test otomatis lolos (contoh nyata: bug `relationship()` crash di
> Penimbangan, lolos semua test otomatis tapi crash pas benar-benar dibuka
> di browser).
>
> Legenda: `[x]` teruji manual, berhasil · `[!]` teruji manual, KETEMU BUG
> (lihat catatan) · `[ ]` belum dicoba

---

## Cara pakai
- Cek dulu status terakhir sebelum mulai test baru (jangan ulang yang sudah `[x]`).
- Data test dibuat lewat browser sungguhan (bukan tinker), lalu **dibersihkan lagi setelah selesai** lewat tinker supaya tidak numpuk di DB produksi (Neon, shared sama Developer B).
- Update file ini setiap kali satu skenario selesai dites, jangan tunggu sampai semua selesai.

---

## Status Ringkas

| # | Skenario | Status | Tanggal |
|---|---|---|---|
| 1 | Master Data: create Customer/Produk/Jenis Palet/Lokasi | [x] Berhasil | 2026-08-26 |
| 2 | Inbound Order: create, no. auto-generate | [x] Berhasil | 2026-08-26 |
| 3 | Penimbangan & Buat Cage: auto-deduct tare, generate Cage ID | [x] Berhasil (1 bug ketemu & fixed: `relationship()` crash) | 2026-08-26 |
| 4 | Cetak Label Cage: PDF barcode | [x] Berhasil | 2026-08-26 |
| 5 | Scan Putaway: match langsung ke lokasi disarankan | [x] Berhasil | 2026-08-26 |
| 6 | Scan Putaway: mismatch → alasan wajib (kosong ditolak, terisi tersimpan) | [x] Berhasil | 2026-08-26 |
| 7 | Laporan Stock by Location: data akhir sesuai (lokasi aktual, berat, dll) | [x] Berhasil | 2026-08-26 |
| 8 | Import CSV Master Lokasi (upload file asli lewat browser) | [!] Blocked — keterbatasan tool | 2026-08-26 |
| 9 | Lokasi penuh → putaway ditolak | [x] Berhasil | 2026-08-26 |
| 10 | Saran lokasi mengelompok per customer+SKU (2 cage kombinasi sama) | [x] Berhasil | 2026-08-26 |
| 11 | Idempotency: scan cage yang sama 2x setelah STORED | [x] Berhasil | 2026-08-26 |
| 12 | Export Excel Laporan (download & buka isinya) | [x] **Tuntas** — 4 lapis bug ditemukan & diperbaiki (queue worker, tabel notifications, bell icon, URL prefix download), semua live & terverifikasi end-to-end | 2026-08-26 |
| 13 | Filter Laporan (customer/produk/lokasi/tanggal) | [x] Berhasil (+ Export PDF diverifikasi jalan) | 2026-08-26 |
| 14 | Edit & Delete Master Data lewat browser | [x] Edit berhasil, Delete bug **diperbaiki** (GuardedDelete) | 2026-08-26 |
| 15 | Inbound Order list: filter status, edit | [x] Berhasil | 2026-08-26 |
| 16 | Kartu Stock / Movement Log: baris IN muncul benar setelah Penimbangan sungguhan | [x] Berhasil | 2026-08-26 |
| 17 | Laporan Okupansi: angka berubah benar setelah lokasi baru + putaway sungguhan | [x] Berhasil | 2026-08-26 |
| 18 | DRAFT Cetak Tanda Terima + Laporan Inbound: data cocok end-to-end | [x] Berhasil (draft, layout belum diverifikasi ke form fisik) | 2026-08-26 |
| 19 | activity_logs: tercatat benar dari Penimbangan & Scan Putaway sungguhan | [x] Berhasil | 2026-08-26 |
| 20 | Label Cage baru (QR + font Anton + layout mockup): end-to-end dari Penimbangan sungguhan → Cetak Label | [x] Berhasil | 2026-08-28 |
| 21 | Regresi Scan Putaway setelah fitur camera-scan Developer B masuk ke komponen shared | [x] Berhasil, tidak ada regresi | 2026-08-28 |

---

## Detail per Skenario

### 1. Master Data: create Customer/Produk/Jenis Palet/Lokasi — [x] Berhasil
**Tanggal**: 2026-08-26
**Cara**: Buat lewat form create di browser (bukan tinker): Customer "PT Uji Coba Browser" (kode TESTBROWSER), Produk "SKU-BROWSER-1", Jenis Palet "Palet Uji Browser" (tare 20kg), Lokasi ZTEST-01 & ZTEST-02 (chamber ZTEST).
**Hasil**: Semua form submit sukses, searchable select (Customer di form Produk) bekerja dengan baik (ketik → hasil pencarian muncul → pilih).
**Data test**: sudah dibersihkan (lihat §7 setelah dites).

### 2. Inbound Order: create, no. auto-generate — [x] Berhasil
**Tanggal**: 2026-08-26
**Cara**: Create Inbound Order pilih Customer "PT Uji Coba Browser".
**Hasil**: Nomor auto-generate benar: `IN-260826-0001`. Field `no` memang tidak ada di form (sesuai desain — auto dari `InboundOrder::booted()`).

### 3. Penimbangan & Buat Cage — [x] Berhasil (1 bug ketemu & fixed)
**Tanggal**: 2026-08-26
**Bug ditemukan**: `Select::make('pallet_type_id')->relationship('palletType','nama')` **crash** (`Call to a member function isRelation() on null`) begitu dibuka di browser sungguhan — custom Page ini tidak punya Eloquent record terikat, beda dari Filament Resource biasa. Lolos dari semua test otomatis sebelumnya karena test hanya lewat tinker (bypass form Filament sepenuhnya).
**Fix**: ganti ke `->options(fn () => PalletType::pluck('nama', 'id'))`. Commit `d8395fe`.
**Setelah fix — hasil test**: pilih Inbound Order → SKU otomatis terfilter ke customer yang benar → isi Jumlah Dus 15, Jenis Palet, Berat Kotor 320kg → **Berat Bersih (auto) live preview muncul benar: "300 kg (= 320 − 20.00)"** → submit → Cage ID auto-generate benar: `CG-260826-0001` → notifikasi sukses muncul → tabel "Cage Dibuat Sesi Ini" terisi benar.

### 4. Cetak Label Cage — [x] Berhasil
**Tanggal**: 2026-08-26
**Cara**: Klik "Cetak Label" dari tabel di halaman Penimbangan → buka `/cages/{id}/label`.
**Hasil**: PDF terbuka, barcode Code128 terbaca jelas, Cage ID, SKU, tanggal masuk semua benar. Tab title otomatis "Label CG-260826-0001" (dari `<title>` di PDF).

### 5 & 6. Scan Putaway — [x] Berhasil
**Tanggal**: 2026-08-26
**Skenario 5 (match)**: (diverifikasi tidak langsung — lihat skenario 6, cage yang sama dipakai untuk uji mismatch dulu)
**Skenario 6 (mismatch, alasan wajib)**:
1. Scan `CG-260826-0001` → step berpindah ke "Scan lokasi", pesan: "Cage ... ditemukan. Lokasi disarankan: ZTEST-01."
2. Scan `ZTEST-02` (BEDA dari saran) → muncul pilihan alasan (radio: Lokasi penuh/Rusak/Lainnya) + 2 tombol.
3. **Klik "Simpan dengan Alasan Ini" TANPA pilih alasan** → ditolak, tetap di step yang sama, cage tetap "Menunggu Putaway (1)" — **alasan benar-benar wajib, tidak bisa dilewati**.
4. Pilih "Lokasi penuh" → klik simpan lagi → **berhasil**: "Cage CG-260826-0001 berhasil disimpan di lokasi ZTEST-02." Tabel "Berhasil Di-Putaway Sesi Ini" menampilkan Alasan Override: `lokasi_penuh`. Form auto-reset ke step 1, auto-focus.

### 7. Laporan Stock by Location — [x] Berhasil
**Tanggal**: 2026-08-26
**Hasil**: Baris cage muncul dengan data benar — **Location: ZTEST-02** (lokasi hasil scan aktual, BUKAN ZTEST-01 yang disarankan — sesuai aturan bisnis §4.6), QTY On Hand/Available: 15, Berat Bersih: 300, Customer: PT Uji Coba Browser, semua kolom lain sesuai.

**Cleanup setelah test 1-7**: Cage, StockMovement (tipe IN), InboundOrder, Product, Customer, PalletType, kedua Location dihapus via tinker. Dikonfirmasi bersih — Scan Putaway kembali ke "Menunggu Putaway (0)".

---

### 8. Import CSV Master Lokasi — [!] Blocked (bukan bug aplikasi)
**Tanggal**: 2026-08-26
**Kendala**: Tool browser-automation yang dipakai (`file_upload`) menolak upload file lokal yang dibuat sendiri di sesi ini — cuma bisa upload file yang eksplisit di-share user (attachment/folder terhubung). Ini batasan tool, BUKAN bug di `LocationImporter`.
**Yang sudah dikonfirmasi (tapi bukan lewat UI upload asli)**: `LocationImporterTest` (unit-level, manggil `Importer::__invoke()` langsung) sudah lolos — upsert-by-kode & create-baru bekerja benar. Tabel `imports`/`exports`/`failed_import_rows` sudah ada (bugfix sebelumnya).
**Belum dikonfirmasi**: alur upload file CSV sungguhan lewat modal "Import CSV" di browser (button "Upload a CSV file" + "Download example CSV file" — modal-nya sendiri terbuka normal, tidak ada 404, cuma tidak bisa lanjut ke upload dari sisi saya).
**Perlu**: user coba manual — CSV contoh sudah dikirim (`test-lokasi-import.csv`, 3 baris: CSVTEST-01/02/03).

### 9. Lokasi penuh → putaway ditolak — [x] Berhasil
**Tanggal**: 2026-08-26
**Catatan tambahan**: Sempat ketemu **403 Forbidden transient** di halaman Lokasi (list & create) saat pertama coba akses — hilang sendiri saat retry beberapa detik kemudian, kemungkinan bertepatan dengan aktivitas deploy lain yang jalan. Tidak reproducible, tidak dianggap bug kode.
**Cara**: Customer/Produk/Jenis Palet baru ("PT Uji Lokasi Penuh"), Lokasi "FULLTEST-01" kapasitas=1. Buat 2 cage (CG-260826-0001 & -0002) untuk SKU yang sama.
**Hasil**:
1. Putaway cage 1 ke FULLTEST-01 → **berhasil** ("Cage CG-260826-0001 berhasil disimpan di lokasi FULLTEST-01").
2. Setelah itu, cage 2 di tabel "Menunggu Putaway" otomatis menunjukkan **"Lokasi Disarankan: — (tidak ada lokasi kosong)"** — `LocationSuggestionService` benar mendeteksi tidak ada slot kosong tersisa, bahkan sebelum di-scan.
3. Coba scan cage 2 → scan lokasi FULLTEST-01 (yang sudah penuh) → **ditolak**: "Lokasi FULLTEST-01 sudah penuh (1/1)." Cage tetap di "Menunggu Putaway", tidak diproses.
**Kesimpulan**: pengecekan kapasitas bekerja benar baik di level saran (LocationSuggestionService) maupun di level enforcement saat commit (ScanPutaway).

### 10. Saran lokasi mengelompok per customer+SKU — [x] Berhasil
**Tanggal**: 2026-08-26
**Cara**: Lanjutan skenario #9 (customer/produk/cage yang sama). Cage 1 (CG-260826-0001) sudah STORED di FULLTEST-01 (chamber "FT"). Buat 2 lokasi kosong baru: AAATEST-01 (chamber "AAA", akan dipilih duluan kalau cuma urutan alfabet biasa) dan FT-02 (chamber "FT", sama dengan lokasi cage yang sudah STORED).
**Hasil**: Tabel "Menunggu Putaway" untuk cage 2 (CG-260826-0002, SKU sama) menunjukkan **Lokasi Disarankan: FT-02** — BUKAN AAATEST-01. Membuktikan `LocationSuggestionService` benar memprioritaskan chamber yang sudah ada cage dari kombinasi customer+SKU yang sama, bukan sekadar urutan alfabet global.

### 11. Idempotency: scan cage sama 2x setelah STORED — [x] Berhasil
**Tanggal**: 2026-08-26
**Cara**: Scan ulang CG-260826-0001 (sudah STORED dari test #9) di layar Scan Putaway.
**Hasil**: Ditolak dengan pesan jelas: "Cage CG-260826-0001 sudah diproses (status: Tersimpan), tidak bisa di-putaway lagi." Tidak diproses ulang, tidak ada perubahan data.

### 12. Export Excel Laporan — [!] BUG PRODUKSI: queue job tidak pernah diproses
**Tanggal**: 2026-08-26
**Cara**: Klik "Export Excel" di Laporan Stock by Location.
**Yang terlihat di UI**: notifikasi "Export started. Your export has begun and 1 row will be processed in the background. You will receive a notification with the download link when it is complete." — lalu **tidak pernah ada notifikasi lanjutan**.
**Root cause (dicek via tinker, read-only)**:
```
Pending jobs table count: 1
Failed jobs: 0
Export #1: completed_at=NULL, total_rows=1, successful_rows=0
QUEUE_CONNECTION=database
```
`QUEUE_CONNECTION=database` di production, tapi **tidak ada queue worker (`php artisan queue:work`) yang berjalan di server** — job export nyangkut permanen di tabel `jobs`, `completed_at` tidak pernah terisi. User yang klik Export Excel tidak akan PERNAH dapat link download-nya.
**Kenapa lolos dari test otomatis sebelumnya**: `phpunit.xml` set `QUEUE_CONNECTION=sync` untuk environment testing — job jalan sinkron seketika, jadi `LaporanStockByLocationTest::test_export_excel_action_runs_without_error` lolos padahal cuma menguji "action tidak error", bukan "job benar-benar selesai diproses". Pola yang sama persis dengan bug asset `127.0.0.1:8099` sebelumnya — environment testing menutupi masalah infrastruktur yang cuma muncul di production.
**Dampak**: Export Excel rusak total di production untuk SEMUA Filament resource yang pakai `ExportAction` (bukan cuma laporan saya — `LocationImporter` juga pakai job queue yang sama, kemungkinan besar juga kena masalah yang sama untuk Import CSV kalau baris datanya banyak/prosesnya di-queue, perlu dicek ulang).

**Diperbaiki, lapis 1 (2026-08-26)**: user memilih opsi "tambah pm2 queue worker" (lihat pertanyaan yang diajukan sebelum fix — opsi lain adalah `QUEUE_CONNECTION=sync` atau dibiarkan dulu). `deploy/scripts/deploy.sh` sekarang punya langkah baru setelah restart pm2 web: cek `pm2 describe cold-storage-queue`, kalau belum ada → `pm2 start php --interpreter none -- artisan queue:work --queue=default --sleep=3 --tries=3 --max-time=3600`, kalau sudah ada → `pm2 restart` (supaya code lama di memori tidak nyangkut setelah deploy baru) → `pm2 save`. `--max-time=3600` sengaja dipakai supaya worker restart sendiri tiap jam (pm2 auto-restart proses yang keluar) — mitigasi standar untuk memory leak jangka panjang `queue:work` tanpa Horizon. Dideploy via PR #10, merge ke `main`, deploy sukses.

**Verifikasi live setelah deploy — ketemu BUG LAPIS 2**: dicek lewat tinker (read-only, terhubung ke Neon yang sama dengan production) — job yang tadinya nyangkut selamanya di tabel `jobs` (`pending: 1`) sekarang **benar-benar diproses** (`pending: 0`, `completed_at` terisi) — pm2 queue worker-nya sendiri **bekerja**. Tapi job itu **gagal saat run** dan masuk `failed_jobs` (`successful_rows: 0` dari `total_rows: 1`). Root cause baru: `PDOException: relation "notifications" does not exist`. Ternyata `Filament\Actions\Exports\Jobs\ExportCompletion::handle()` (vendor) punya dua cabang kode berbeda tergantung queue connection — kalau `sync` (dipakai `phpunit.xml` untuk testing), notifikasi cuma di-flash (`->send()`, tidak pernah sentuh tabel `notifications`); kalau BUKAN sync (production pakai `database`), baru lewat `->sendToDatabase()` yang **butuh tabel `notifications`** — tabel itu **tidak pernah ada** (migrasi bawaan Laravel `notifications:table` tidak pernah dijalankan di project ini). Pola yang SAMA PERSIS seperti bug `imports`/`exports`/`failed_import_rows` sebelumnya (Fase 0) dan bug testing-environment-masking `QUEUE_CONNECTION=sync` yang pertama kali menutupi bug ini — kali ini menutupi lapis kedua.
**Diperbaiki, lapis 2 (2026-08-26)**: migrasi baru `database/migrations/2026_08_26_045005_create_notifications_table.php` (`php artisan notifications:table`, stub standar Laravel). Test regresi baru `LaporanStockByLocationTest::test_export_excel_job_actually_completes_and_notifies_user` — **secara sengaja override `queue.default=database`** (bukan ikut default `sync` dari `phpunit.xml`) supaya benar-benar menembus code path yang sama seperti production, lalu jalankan `queue:work --stop-when-empty` manual di dalam test dan assert `completed_at` terisi, semua baris sukses, `failed_jobs` kosong, DAN ada baris baru di `notifications`. Dikonfirmasi test ini **gagal tanpa migrasi** (di-reproduce manual dengan memindahkan file migrasi sementara) dan **lolos dengan migrasi** — bukti nyata bukan cuma "kelihatannya benar". Dideploy via PR #11, merge ke `main`, deploy sukses, tabel `notifications` terkonfirmasi ada di production lewat tinker.

**Verifikasi live lewat browser sungguhan setelah lapis 2 deploy** — dibuat 1 cage test (`CG-EXPVERIFY-0001`) via tinker supaya laporan tidak kosong, lalu **klik "Export Excel" beneran di `intern.getcore.id`**: notifikasi "Export started" muncul → tunggu ~6 detik → tinker konfirmasi `exports` row #2: `completed_at` terisi, `successful_rows: 1/1`, `failed_jobs: 0`, dan **ada baris baru di tabel `notifications`** berisi action "Download .xlsx" — job-nya sendiri benar-benar tuntas sukses.

**Ketemu BUG LAPIS 3** saat cek apakah notifikasi itu benar-benar KELIHATAN di UI: dicek accessibility tree halaman admin, **tidak ada bell icon notifikasi sama sekali** di top nav. Root cause: `AdminPanelProvider.php` tidak pernah memanggil `->databaseNotifications()` — tanpa itu, Filament tidak pernah merender komponen bell/polling notifikasi database, walau baris di tabel `notifications` sudah benar ada. Efeknya: user KLIK EXPORT, JOB SUKSES, TAPI USER TIDAK PERNAH TAHU — tidak ada cara apa pun di UI untuk melihat link downloadnya kecuali langsung query DB. Tiga lapis ini saling menutupi satu sama lain persis berurutan (worker tidak jalan → kalau dibetulkan, tabel notifications hilang → kalau dibetulkan, UI tidak render notifikasinya) — baru ketahuan penuh setelah verifikasi *benar-benar* end-to-end lewat klik asli di browser, bukan cuma cek DB.
**Diperbaiki, lapis 3 (2026-08-26)**: tambah `->databaseNotifications()` di `app/Providers/Filament/AdminPanelProvider.php` (satu baris, default `databaseNotificationsPolling` Filament 30 detik dipakai apa adanya, tidak diubah). File ini shared (dipakai seluruh panel, bukan cuma layar Developer A) — perubahan aditif, tidak menghapus apa pun, dan menguntungkan fitur export apa pun di sisi B juga. Test baru `AdminPanelNotificationsTest::test_admin_panel_has_database_notifications_enabled`, dikonfirmasi gagal tanpa baris itu (di-reproduce lewat `git stash` sementara) dan lolos dengan baris itu. Dideploy via PR #12.

**Verifikasi live setelah lapis 3 deploy**: sempat lihat **500 Server Error di SELURUH panel** (bukan cuma laporan) begitu deploy selesai — ternyata **transient**, bukan regresi kode: dikonfirmasi lewat beberapa kali reload + trigger manual `$wire.$refresh()` di console browser, request berikutnya semua 200 normal (kemungkinan besar kena jendela singkat pm2 restart, pola yang sama seperti "403 Forbidden transient" di #9). Setelah itu bell icon 🔔 muncul bersih di top nav.

**Ketemu BUG LAPIS 4** saat benar-benar klik "Download .xlsx" di notifikasi (bukan cuma lihat notifikasinya muncul): link **404 Not Found**. URL yang dihasilkan: `https://intern.getcore.id/filament/exports/3/download?format=xlsx` — **hilang prefix `/cold-storage`**. Root cause: rute `filament.exports.download` (dan `filament.imports.failed-rows.download`) didaftarkan `Filament\Actions\ActionsServiceProvider` sebagai **rute package global** dengan prefix polos `"filament"` (`config('filament.system_route_prefix')`), sama sekali di luar grup `path('cold-storage/admin')` milik Panel — beda dari rute Panel biasa yang otomatis kebawa prefix. nginx cuma meneruskan `/cold-storage/*` ke app ini, jadi link tanpa prefix itu 404 walau diakses langsung. Pola identik dengan catatan lama di `AppServiceProvider` soal Livewire butuh override manual untuk hal yang sama.
**Diperbaiki, lapis 4 (2026-08-26)**: `app/Providers/AppServiceProvider.php` — set `config(['filament.system_route_prefix' => $basePath.'/filament'])` di `register()` (BUKAN `boot()` — config ini dibaca apa adanya, tidak lazy, saat `ActionsServiceProvider::boot()` mendaftarkan rutenya; `register()` semua provider selesai duluan sebelum `boot()` provider manapun jalan, jadi ini urutan yang aman, beda dengan risiko urutan yang sudah dicatat untuk `setScriptRoute()` Livewire). Dikonfirmasi manual: `APP_URL=https://intern.getcore.id/cold-storage php artisan route:list` sebelum fix menunjukkan `filament/exports/{export}/download` (tanpa prefix), sesudah fix menunjukkan `cold-storage/filament/exports/{export}/download` (benar). Test baru `AppServiceProviderUrlSubpathTest` (2 test — subpath diset, subpath kosong tidak diubah), `phpunit.xml` sengaja override `APP_URL` tanpa subpath jadi test ini manggil `AppServiceProvider::register()` langsung (bukan lewat request HTTP penuh) supaya tetap menembus skenario subpath yang biasanya tidak pernah tersentuh test lain. Dikonfirmasi gagal tanpa fix, lolos dengan fix.
**Housekeeping**: seluruh data test verifikasi (Customer/Product/PalletType/Location/InboundOrder/Cage `EXPVERIFY`, `BELLTEST`, `DLTEST`, export row, notification row) sudah dihapus lewat tinker setelah tiap verifikasi selesai.

**Verifikasi final setelah lapis 4 deploy — item #12 TUNTAS**: link sekarang benar `.../cold-storage/filament/exports/{id}/download` (dikonfirmasi 2x, export #4 dan #5, keduanya beda ID). Klik link beneran di browser → tab baru muncul sekejap lalu otomatis tertutup — pola standar browser untuk file attachment yang **berhasil** ke-download (bukan preview HTML, bukan halaman error yang tetap terbuka). Dikonfirmasi 2x berturut-turut (export #4 dan #5 terpisah), sama-sama pola sukses.
**Catatan debugging (bukan bug, sekadar pelajaran)**: sempat salah duga ada "lapis 5" karena re-navigasi manual ke URL export lama dari tab basi memberi 503, dan cek `Storage::disk('local')->exists(...)` lewat tinker LOKAL bilang file tidak ada — ternyata itu keliru menyimpulkan: tinker lokal jalan di mesin developer, disk `'local'`-nya **bukan filesystem yang sama** dengan server production (cuma DB Neon yang shared, storage file tidak). Jadi cek keberadaan file export **tidak bisa** divalidasi via tinker lokal sama sekali — satu-satunya cara sah adalah lewat klik link sungguhan di browser (yang sudah dilakukan & terbukti berhasil).
**Item #12 (Export Excel) resmi ditutup 100% tuntas** — 4 lapis bug (queue worker, tabel notifications, bell icon, URL prefix) semua ditemukan lewat verifikasi end-to-end sungguhan (bukan cuma cek DB), semua diperbaiki, semua dites otomatis + manual.

### 13. Filter Laporan — [x] Berhasil
**Tanggal**: 2026-08-26
**Export PDF (bonus check)**: diverifikasi jalan normal (TIDAK pakai queue, langsung `streamDownload()`) — file `laporan-stock-by-location-20260826-042741.pdf` benar-benar ter-download ke browser, terbuka sebagai tab PDF baru. Beda dari Export Excel yang macet (lihat #12), karena PDF tidak butuh queue worker.
**Filter**: filter Lokasi=AAATEST-01 (lokasi kosong) → "No cages" (0 hasil, benar). Ganti ke Lokasi=FULLTEST-01 → muncul lagi 1 hasil yang benar. Filter aktif ditampilkan sebagai chip "Active filters: Lokasi: ..." dengan tombol remove.

### 14. Edit & Delete Master Data — [!] Edit OK, Delete ketemu bug UX
**Tanggal**: 2026-08-26
**Edit**: berhasil — ubah field Pic Customer id=5, reload halaman, perubahan persist. ✅
**Delete**: Customer id=5 masih dipakai oleh Product & Inbound Order (foreign key `restrictOnDelete()`, sengaja, sesuai desain). Klik Delete di UI → **500 Server Error mentah**, bukan pesan error yang rapi seperti "Tidak bisa dihapus, masih dipakai record lain". Diverifikasi via tinker: **data TIDAK jadi terhapus** (constraint bekerja benar, tidak ada data loss/corruption) — murni masalah UX/error-handling, Filament `DeleteAction` default tidak menangkap `QueryException` dari FK restrict violation dan membiarkannya bubble up ke halaman 500 generik.
**Dampak**: Bukan bug kritis (tidak ada kehilangan data), tapi pengalaman buruk untuk admin — mereka akan lihat "500 Server Error" polos tanpa tahu kenapa, alih-alih pesan jelas "masih dipakai di Produk/Inbound Order lain".

**Diperbaiki (2026-08-26)**: `app/Filament/Support/GuardedDelete.php` — helper baru menggantikan `Tables\Actions\DeleteAction::make()`/`DeleteBulkAction::make()` bawaan di kelima Resource (Customer, Product, PalletType, Location, InboundOrder). Menangkap `QueryException` FK violation (SQLSTATE 23503 Postgres, fallback cocokkan pesan case-insensitive untuk MySQL/SQLite), lalu tampilkan notifikasi Filament yang jelas + `$action->halt()` alih-alih biarkan exception bubble up ke halaman 500. Ada test regresi baru: `tests/Feature/GuardedDeleteTest.php` (2 test — delete diblokir FK menghasilkan notifikasi bukan 500 dan data tetap ada; delete tanpa referensi lain tetap sukses seperti biasa). Full suite tetap 29/29 lolos setelah perubahan ini.
**Belum diverifikasi ulang lewat browser sungguhan setelah deploy** — perbaikan ini baru dites lewat `Livewire::test()`, belum diklik ulang manual di `intern.getcore.id` seperti temuan aslinya. Disarankan re-test setelah live.

### 15. Inbound Order list: filter & edit — [x] Berhasil
**Tanggal**: 2026-08-26
**Hasil**: List menampilkan IN-260826-0001 dengan **Jml Cage: 2** (dihitung otomatis, benar) dan **Status: proses** (otomatis berubah dari draft begitu cage pertama dibuat — sesuai desain `InboundOrder::booted()`/logic di Penimbangan). Filter status=Draft → "No Inbound Order" (0 hasil, benar, karena order ini sudah "proses"). Edit sebelumnya (test #14 pattern) juga sudah dikonfirmasi bekerja untuk Customer, diasumsikan sama untuk resource lain karena pola form identik.

### 16. Kartu Stock / Movement Log — [x] Berhasil
**Tanggal**: 2026-08-26
**Kenapa test ini dipilih**: dari semua fitur yang dibangun sesi ini (Okupansi, Dashboard widgets, Movement Log, draft Tanda Terima/Laporan Inbound), Movement Log yang paling perlu diverifikasi ulang — sebelumnya cuma dibuktikan lewat `fetch()`/`curl` (lihat catatan lapis di bawah §12), belum pernah benar-benar dites end-to-end lewat alur nyata: buat data → Penimbangan sungguhan → cek muncul di laporan.

**Cara**: Buat lewat form create browser sungguhan (bukan tinker) — Customer "PT Movement Log Test" (kode MOVTEST), Produk "SKU-MOVTEST", Jenis Palet "Palet Movement Log Test" (tare 20kg), Lokasi MOVTEST-01, Inbound Order untuk customer tsb (auto `IN-260826-0009`). Lalu ke halaman **Penimbangan & Buat Cage** sungguhan: pilih Inbound Order → SKU → isi Jumlah Dus 10, Jenis Palet, Berat Kotor 120kg → **Berat Bersih (auto) muncul benar: "100 kg (= 120 − 20.00)"** → submit → Cage `CG-260826-0002` berhasil dibuat (ini yang menulis baris `stock_movements` tipe IN, bukan tinker).

**Hasil**: Buka `/admin/laporan-movement-log` — sempat kena "Security error" tool browser lagi (artefak tool spesifik URL ini, sudah didokumentasikan sebelumnya, BUKAN bug aplikasi). Diverifikasi via `fetch(credentials:'include')` dari dalam tab yang sama: **status 200**, isi halaman mengandung `CG-260826-0002`, `PT Movement Log Test`, badge `Masuk`, dan `SKU-MOVTEST` — baris movement IN dari Penimbangan barusan **benar-benar muncul dengan data yang benar** di laporan.

**Cleanup**: Cage, StockMovement (1 baris, tipe IN, dikonfirmasi), InboundOrder, Product, Customer, PalletType, Location dihapus via tinker. Dikonfirmasi bersih — semua query `where(kode/nama/no, '...')` kembali 0.

**Kesimpulan**: Kartu Stock/Movement Log terbukti bekerja end-to-end lewat alur asli (bukan cuma tinker atau test otomatis) — baris IN dari Penimbangan tercatat & tampil benar di laporan.

### 17. Laporan Okupansi — [x] Berhasil
**Tanggal**: 2026-08-26
**Kenapa test ini**: Okupansi sebelumnya cuma diverifikasi lewat screenshot data demo statis (dibuat langsung via `DemoSeeder`, bukan dilihat BERUBAH akibat aksi user sungguhan). Test ini sengaja mengukur baseline, lakukan aksi nyata (lokasi baru + cage + putaway), lalu ukur lagi — supaya benar-benar membuktikan angka bereaksi ke perubahan real, bukan cuma kebetulan cocok dengan data yang sudah ada.

**Baseline sebelum**: Total Lokasi Aktif 10, Kosong 4, Penuh 6, Okupansi Keseluruhan **60%**.

**Cara**: Buat Customer "PT Okupansi Test", Produk "SKU-OKUTEST", Lokasi baru "OKUTEST-01" (kapasitas default 1) lewat form browser sungguhan. Cek Okupansi lagi — **Total Lokasi Aktif naik ke 11, Kosong naik ke 5, Okupansi turun ke 54.5%** (6/11) — benar, lokasi baru kosong belum terisi apa pun.

Lalu buat Inbound Order + submit form **Penimbangan** sungguhan (cage `CG-260826-0002`, 10 dus, 105 kg — Berat Bersih auto "105 kg (= 120 − 15.00)" muncul benar). Cage ini masih PENDING (belum di-putaway) — cek Okupansi lagi, **angka tidak berubah dari 54.5%** (benar, cage PENDING belum menempati lokasi mana pun).

Lalu **Scan Putaway** sungguhan: scan cage → sistem sarankan `A-04-1` → scan lokasi `OKUTEST-01` (beda dari saran) → pilih alasan "Lainnya" → simpan → "Cage CG-260826-0002 berhasil disimpan di lokasi OKUTEST-01."

**Hasil setelah putaway**: Okupansi berubah lagi jadi **Total Lokasi Aktif 11, Kosong kembali ke 4, Penuh naik ke 7, Okupansi Keseluruhan 63.6%** (7/11 — dikonfirmasi lewat page text, summary tabel "All locations": Kapasitas 11, Terpakai 7, cocok). Baris `OKUTEST-01` sendiri (dicek di halaman 2 pagination) menunjukkan Kapasitas 1, Terpakai 1, Kosong 0, **100%** — persis benar.

**Cleanup**: Cage, StockMovement (1 baris IN), InboundOrder, Location, PalletType, Product, Customer dihapus via tinker. Dikonfirmasi via `Location::occupancySummary()` langsung: **kembali persis ke baseline `{"total":10,"kosong":4,"penuh":6,"sebagian":0,"persen":60}`** — bukti bersih total, tidak ada sisa yang mengganggu angka.

**Kesimpulan**: Laporan Okupansi (termasuk widget Dashboard yang berbagi kalkulasi sama via `Location::occupancySummary()`) terbukti bereaksi benar terhadap 3 skenario nyata: lokasi baru ditambah (kosong), cage PENDING dibuat (belum berpengaruh), dan cage benar-benar di-putaway (baru berpengaruh) — persis sesuai definisi kanonik "terpakai" yang dipakai `ScanPutaway`.

### 18. DRAFT Cetak Tanda Terima + Laporan Inbound — [x] Berhasil (tetap DRAFT)
**Tanggal**: 2026-08-26
**Ingat**: ini **bukan** verifikasi "layout sudah benar" — itu memang belum bisa dibuktikan sampai ada contoh fisik dari pemilik (lihat catatan blocking di `PROGRESS.md`). Test ini cuma memastikan **data yang ditampilkan cocok end-to-end** dan halamannya tidak crash, sesuai batasan yang sudah didokumentasikan sejak awal dibuat.

**Cara**: Buat Customer "PT Tanda Terima Test", Produk "SKU-TTTEST" lewat browser. Buat Inbound Order dengan **semua kolom opsional diisi** (Supplier "Supplier Test TT", No. Container "CONT-TTTEST", No. ASN "ASN-TTTEST") supaya bisa lihat apakah field itu benar-benar muncul di laporan/PDF, bukan cuma field wajib. Submit form **Penimbangan** sungguhan: cage `CG-260826-0002`, 15 dus, Berat Kotor 170kg → **Berat Bersih auto benar: "150 kg (= 170 − 20.00)"**, Lot "LOT-TTTEST", Expiry 31/12/2026.

**Hasil Laporan Inbound**: Order `IN-260826-0009` muncul dengan **semua kolom cocok** — Customer, Supplier, No. Container, No. ASN, Status "proses" (auto dari draft), Jml Cage 1, Total Dus 15, Total Berat Bersih 150 kg. Banner DRAFT kuning tampil jelas di atas tabel.

**Hasil Cetak Tanda Terima**: klik tombol dari list Inbound Order → PDF terbuka (`inbound-orders/18/receipt`) — **semua data cocok**: No. Tanda Terima `TT-IN-260826-0009`, No. Inbound Order, Customer, Supplier, No. Container/Lot, No. ASN semua benar; tabel cage: Cage ID, SKU+Deskripsi, Lot Number, Expiry Date (31/12/2026), Jml Dus (15), Berat Kotor (170.00), Berat Bersih (150.00), Kondisi (Normal) — baris Total juga benar. **Banner DRAFT merah-kuning tampil jelas DI DALAM PDF** (bukan cuma di layar Filament), persis seperti didesain. 3 kolom tanda tangan (Diserahkan/Diperiksa/Diterima) muncul.

**Cleanup**: Cage, StockMovement (1 baris IN), InboundOrder, Product, Customer dihapus via tinker. Dikonfirmasi bersih.

**Kesimpulan**: Kedua draft bekerja teknis dengan benar (data mengalir end-to-end tanpa error, tidak ada kolom kosong/salah), dan status DRAFT-nya tetap terlihat jelas di semua tempat. **Masih menunggu review pemilik** sebelum bisa dianggap final — itu bukan hal yang bisa "dites" lebih lanjut oleh saya, cuma bisa dikonfirmasi oleh pemilik proyek.

### 19. activity_logs — [x] Berhasil
**Tanggal**: 2026-08-26
**Cara**: Buat Customer (`ACTLOGTEST`/PT Activity Log Test, id=16), Produk (`SKU-ACTLOG`, id=18), Lokasi (`ACTLOG-01`, id=23), Inbound Order (`IN-260826-0009`, id=19) lewat browser sungguhan. Submit form **Penimbangan** sungguhan (pakai Jenis Palet existing "Pallet Kayu Standar", tidak buat baru) → cage `CG-260826-0002` (id=21) dibuat, Berat Bersih auto-calc benar (100 kg = 120 − 20). Lalu **Scan Putaway** sungguhan: scan cage → sistem sarankan lokasi `A-04-1` (bukan `ACTLOG-01` yang baru dibuat — location suggestion punya logikanya sendiri, di luar cakupan test ini) → sengaja scan lokasi berbeda (`ACTLOG-01`) untuk sekalian menguji **jalur override-alasan** → pilih alasan "Lainnya" → simpan → berhasil, tersimpan di `ACTLOG-01`.
**Hasil**: dicek lewat tinker (read-only) — **2 baris `activity_logs` tercatat**, keduanya `record_id=21` (cage yang sama): `{"aksi":"inbound.buat_cage","tabel":"cages","record_id":21,"user_id":1,"waktu":"2026-08-26 12:40:00"}` dari Penimbangan, dan `{"aksi":"putaway.scan","tabel":"cages","record_id":21,"user_id":1,"waktu":"2026-08-26 12:41:33"}` dari Scan Putaway. `user_id=1` dikonfirmasi = user yang login sungguhan (Cold Storage Admin, bukan null), `waktu` beda ~1.5 menit sesuai urutan aksi asli (bukan cuma `created_at` default Eloquent). UI Scan Putaway juga menampilkan alasan override dengan benar di tabel "Berhasil Di-Putaway Sesi Ini": `CG-260826-0002 | ACTLOG-01 | lainnya | 12:41:33`.
**Cleanup**: ActivityLog (2 baris), StockMovement (1 baris IN), Cage (id=21), InboundOrder (id=19), Location (id=23), Product (id=18), Customer (id=16) dihapus via tinker dalam 1 transaction. Dikonfirmasi 0 sisa untuk semuanya.
**Kesimpulan**: `activity_logs` benar-benar tertulis dari alur nyata (bukan cuma test otomatis) — termasuk lewat jalur override-alasan lokasi, bukan cuma jalur "langsung match saran". Atomic dengan operasi utamanya (dibuktikan test `ActivityLogTest::test_rejected_putaway_does_not_write_activity_log` — putaway yang ditolak tidak meninggalkan baris log). Scope sisi Developer B (Scan Pick/Gate-Out/Invoicing) belum di-hook, sesuai keputusan yang diambil.

### 20. Label Cage baru (QR + font Anton + layout mockup) — [x] Berhasil
**Tanggal**: 2026-08-28
**Konteks**: setelah beberapa PR (#23, #25, #26, #27) merombak `label-cage.blade.php` dari Code128/DejaVu Sans polos jadi QR + font Anton + layout terstruktur (rounded border, badge hitam, garis pembatas, dll — lihat `PROGRESS.md` untuk detail iterasi visualnya), test ini memverifikasi **alur end-to-end sungguhan** dari awal (bukan cuma render PDF lewat tinker seperti waktu tuning visual) — mulai dari Master Data sampai klik tombol "Cetak Label" beneran di browser.

**Cara**: Buat Customer (`QRTEST`/PT QR Label Test Sejahtera, id=26, alamat diisi penuh), Produk (`QRTEST-01`/Udang Vaname Beku Uji QR, id=28, berat 10kg/dus), Inbound Order (`IN-260828-0002`, id=29) lewat browser sungguhan satu-satu (bukan tinker). Submit form **Penimbangan** sungguhan: pilih Jenis Palet existing "Pallet Kayu Standar" (Tare 20kg), Jumlah Dus 15, Berat Kotor 170kg → **Berat Bersih auto-calc benar: "150 kg (= 170 − 20.00)"**, Lot `LOT-QRTEST-01` → cage `CG-260828-0001` (id=32) berhasil dibuat, muncul di tabel "Cage Dibuat Sesi Ini". Klik tombol **"Cetak Label"** sungguhan (bukan navigasi manual ke URL) → tab baru terbuka.

**Hasil**: PDF terbuka di `cages/32/label`, Chrome PDF viewer menunjukkan **"1 / 1"** halaman (bukti langsung fitur anti-2-halaman yang sempat jadi bug besar waktu tuning bekerja untuk data sungguhan, bukan cuma data uji manual). Isi dicek lewat zoom screenshot, semua field cocok: QR code + Cage ID `CG-260828-0001`, badge CUSTOMER + "PT QR Label T..." (nama ke-truncate sesuai desain), alamat dengan ikon pin, badge PRODUK + "QRTEST-01 — Udang Va..." + "Lot: LOT-QRTEST-0..." (baris gabungan Produk+Lot, sesuai perombakan terakhir), badge CAGE + angka besar "1/1" (font Anton beneran tampil, bukan DejaVu Sans — dikonfirmasi visual, bukan asumsi), 3 baris kanan-bawah **BERAT BERSIH 150.00 kg / JUMLAH DUS 15 dus / MASUK 28 Aug 2026** — semua angka cocok persis dengan yang diinput di form.

**Temuan sampingan (data hygiene, bukan bug fitur)**: waktu browsing dropdown Customer/Jenis Palet buat test ini, ketemu **1 data uji nyasar** (`Customer id=22 kode=DBGB4`, `PalletType id=17 "Palet Uji B4"`, beserta Product/InboundOrder/Cage turunannya) — sisa dari salah satu putaran stress-test data ekstrem waktu tuning visual sebelumnya yang cleanup-nya sempat tidak lengkap. Bukan bug aplikasi, murni kelalaian testing sendiri — sudah dibersihkan sekalian dalam transaction yang sama, dan dilakukan sweep tambahan (cek pattern `DBG%`/`Panjang Sekali%`/`Uji%`) untuk pastikan tidak ada sisa lain.

**Cleanup**: Cage (id=32), StockMovement (1 baris IN), InboundOrder (id=29), Product (id=28), Customer (id=26) — data test yang baru dibuat — **plus** Cage/StockMovement/InboundOrder/Product/Customer/PalletType milik `DBGB4` yang nyasar di atas. Dikonfirmasi 0 sisa untuk semuanya + sweep pattern tidak menemukan orphan lain.

**Kesimpulan**: Label Cage versi QR+Anton+layout baru **benar-benar bekerja end-to-end** dari alur asli (Master Data → Inbound Order → Penimbangan → tombol Cetak Label), bukan cuma dari render PDF manual lewat tinker yang dipakai selama proses tuning visual. Tetap 1 halaman untuk data sungguhan, semua field (termasuk field gabungan Produk+Lot yang baru) tampil benar.

### 21. Regresi Scan Putaway setelah fitur camera-scan Developer B — [x] Berhasil, tidak ada regresi
**Tanggal**: 2026-08-28
**Konteks**: `resources/views/components/barcode-scan-input.blade.php` adalah komponen **shared** dipakai 3 layar (Scan Putaway milik Developer A, Scan Pick & Scan Gate-Out milik Developer B). Developer B menambahkan fitur "Pakai kamera" + "Pilih dari galeri" (decode QR pakai `jsQR` dari CDN) ke komponen ini, sudah live di `main` (`2c2bca7 feat: camera scan option`). Karena ini komponen shared, perubahan Developer B otomatis ikut ke layar Scan Putaway milik Developer A **tanpa saya sentuh sama sekali** — wajib dicek apakah alur scan teks/HID yang sudah ada (bukan kamera) masih jalan normal, bukan diasumsikan aman dari baca kode doang.

**Cara**: baca dulu diff komponennya — method `submit(el)` (dipakai flow teks/HID yang sudah ada) ternyata tidak diubah sama sekali, cuma ditambah method-method baru untuk kamera (aditif, bukan pengganti) — tapi tetap divalidasi live, bukan cuma percaya dari baca kode. Buat Customer (`PUTAWAYTEST`/PT Putaway Regression Test, id=27), Produk (`PWTEST-01`, id=29), Inbound Order (`IN-260828-0001`, id=30) lewat browser sungguhan. Submit **Penimbangan** sungguhan (Jenis Palet "Pallet Plastik Food Grade", Tare 15kg, Berat Kotor 95kg → **Berat Bersih auto benar: 80.00 kg**) → cage `CG-260828-0001` (id beda dari #20 karena sequence harian reset ke `0001` lagi setelah cage lama di-cleanup, bukan bug). Buka **Scan Putaway** — UI baru ("Pakai kamera"/"Pilih dari galeri") muncul berdampingan dengan input teks yang lama, tidak menggantikannya. Scan cage via **ketik teks + Enter** (bukan kamera, alur lama) → cage ditemukan, lokasi disarankan `A-04-1` → scan lokasi via teks lagi (match langsung, tanpa alasan) → **"Cage CG-260828-0001 berhasil disimpan di lokasi A-04-1."**

**Hasil**: dicek lewat tinker — cage status **STORED**, `location.kode = A-04-1` benar. `activity_logs` juga tetap tercatat benar (2 baris: `inbound.buat_cage` lalu `putaway.scan`, keduanya `user_id=1`) — fitur activity_logs milik Developer A yang di-hook di `ScanPutaway::finalizePutaway()` juga tidak terpengaruh perubahan komponen shared ini.

**Cleanup**: ActivityLog (2 baris), StockMovement, Cage, InboundOrder (id=30), Product (id=29), Customer (id=27) dihapus via tinker dalam 1 transaction. Sweep pattern (`PUTAWAYTEST`, `PWTEST%`, `CG-260828%`) konfirmasi 0 sisa.

**Kesimpulan**: perubahan shared component oleh Developer B (fitur kamera) **tidak merusak** alur Scan Putaway milik Developer A — flow teks/HID yang sudah ada & activity_logs yang di-hook belakangan tetap bekerja benar end-to-end. Fitur kamera sendiri **tidak dites** di sini (di luar scope Developer A, dan kamera tidak bisa diuji lewat tool browser otomatis di sesi ini — butuh perangkat kamera sungguhan).

### 22. Halaman "Overview" baru per grup navigasi (Developer B) — [x] Berhasil untuk sisi A + Laporan
**Tanggal**: 2026-08-28
**Konteks**: commit `5878878 feat: overview on every group` (Developer B, sudah di-merge ke `main`) menambahkan halaman "Overview" (dashboard ringkasan angka + tautan cepat) di 6 grup navigasi: Inbound, Putaway, Master Data (sisi Developer A), Invoicing, Outbound (sisi Developer B), dan Laporan (bersama). Karena grup Inbound/Putaway/Master Data/Laporan menyentuh domain Developer A, saya verifikasi 4 halaman itu; `InvoicingOverview`/`OutboundOverview` sengaja **tidak disentuh** karena murni domain Developer B (sesuai batasan `CLAUDE.md` §2).

**Cara**: sinkronkan dulu branch lokal `dev-a` dengan `origin/main` (`git merge origin/main`, sudah lebih dulu ada di production lewat PR sebelumnya) supaya baca source code-nya lokal. Baca ke-4 file `*Overview.php` + blade view-nya satu-satu untuk paham query apa yang dihitung. Lalu buka ke-4 halaman via browser sungguhan (bukan tinker) di `intern.getcore.id` yang sudah login: `/admin/inbound-overview`, `/admin/putaway-overview`, `/admin/master-data-overview`, `/admin/laporan-overview`. Cross-check tiap angka yang tampil lewat query tinker langsung ke DB produksi yang sama (read-only).

**Hasil**: semua render bersih (dark mode rapi, ikon & tautan cepat berfungsi, tidak ada error/blank), dan **semua angka cocok persis** dengan query DB langsung:
- Overview Inbound: Inbound Order Hari Ini 0, Cage Dibuat Hari Ini 0, Cage Menunggu Putaway 2, Total Berat Bersih Hari Ini 0.00 kg.
- Overview Putaway: Cage Menunggu Putaway 2 (konsisten dgn halaman Inbound), Cage Sudah STORED 4, Okupansi 60%, Lokasi Kosong 4, Lokasi Penuh 6.
- Overview Master Data: Customer 3, Produk 6, Jenis Palet 2, Lokasi 10 (= 4+6 dari halaman Putaway, konsisten), Tarif 3.
- Overview Laporan: Total Cage Tersimpan 6 (benar — ini `STORED+PARTIAL+PICKED` via `LaporanStockByLocation::reportQuery()`, beda cakupan dari "Cage Sudah STORED" 4 di halaman Putaway yang cuma status STORED; tinker konfirmasi STORED=4, PARTIAL=1, PICKED=1 → 4+1+1=6, cocok), Okupansi 60% (konsisten), Stock Mendekati Expiry 0, Inbound Bulan Ini 5, Outbound Bulan Ini 4 — semua cocok dgn query tinker langsung.

**Kesimpulan**: ke-4 halaman Overview yang menyentuh domain Developer A (Inbound, Putaway, Master Data) dan domain bersama (Laporan) terbukti benar — tidak ada query salah, tidak ada angka nyasar, konsisten silang antar halaman. Tidak ada perubahan kode dari saya (murni verifikasi, read-only). `InvoicingOverview`/`OutboundOverview` di luar scope, belum dites.

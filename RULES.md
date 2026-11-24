# RULES.md — Aturan Kerja untuk AI Agent

Proyek: WMS Cold Storage · Stack: **Laravel 12 + Filament + PostgreSQL/MySQL**
Acuan lain di repo ini: `docs/product/prd.md`, `docs/product/system-flow.md`, `docs/development/pembagian-tugas.md`

AI Agent (Claude Code, Cursor, Copilot Agent, dsb.) yang mengerjakan repo ini **wajib** mengikuti aturan di bawah ini sebelum menulis kode.

---

## 0. Fokus pada Inti Task — Arahan Pemilik, 17 November 2026

**Kerjakan tepat yang diminta pengguna, tanpa memperluas pekerjaan yang membuat revisi sederhana menjadi lama.** Instruksi terbaru pengguna menentukan cakupan task.

1. Baca bagian dokumentasi dan file yang relevan saja. Ubah hanya bagian yang diminta serta dependensi yang benar-benar diperlukan agar hasilnya berfungsi.
2. Jangan menambahkan fitur, refactor, dependency, perapian atau perbaikan lain di luar task. Temuan lain cukup dilaporkan singkat untuk dikerjakan terpisah.
3. Sesuaikan pemeriksaan dengan dampak perubahan. Revisi teks/layout sederhana cukup dengan pemeriksaan sumber, lint/kompilasi/build atau pengecekan tampilan yang relevan. Jangan membuat database, akun uji, lingkungan browser baru atau menjalankan seluruh suite hanya untuk revisi kecil, kecuali ada kebutuhan nyata yang dijelaskan singkat.
4. Untuk perubahan alur bisnis, akses, stok, billing atau offline, tetap jalankan pengujian terkait yang diperlukan. Fokus tidak berarti melewatkan validasi penting. Setelah pemeriksaan terkait lulus, jangan mengulang atau memperluas pengujian tanpa perubahan baru, kegagalan atau risiko yang belum terselesaikan.
5. Gunakan alat dan lingkungan yang sudah tersedia. Jika pemeriksaan benar-benar membutuhkan penyiapan tambahan yang besar, jelaskan alasannya sebelum melanjutkan penyiapan tersebut.
6. Sampaikan hasil secara ringkas: apa yang berubah, pemeriksaan yang dilakukan dan kendala nyata bila ada. Jangan membuat dokumen tutorial E2E terpisah kecuali diminta; berikan langkahnya di chat.
7. Untuk revisi Blade, jalankan `php scripts/check-blade.php` dan tes render/alur komponen terkait sebelum deploy; `view:cache` saja tidak memeriksa sintaks PHP hasil kompilasi. Pada checkout server aktif, siapkan perubahan di file sementara dan verifikasi kompilasinya sebelum mengganti sumber secara atomik, agar pengguna tidak membaca file yang sedang ditulis.
8. Commit dan push hanya jika diminta pengguna. Permintaan revisi bukan otomatis izin commit atau push.

---

## 0.1. Styling UI — Arahan Pemilik, 17 November 2026

Aturan ini wajib diterapkan secara konsisten pada perubahan UI berikutnya:

1. **Utamakan komponen Filament dan utility Tailwind yang tersedia** untuk layout sederhana, termasuk flex/grid, jarak, alignment dan responsivitas. Jangan otomatis membuat class CSS custom baru jika kebutuhan sudah tercakup oleh komponen atau utility yang bekerja pada halaman tersebut.
2. **Gunakan token UI untuk nilai desain bersama**, seperti warna, jarak, tipografi dan radius. Pakai token yang sudah ada di `resources/css/wms/tokens.css`; tambahkan token baru hanya jika memang diperlukan, bukan menduplikasi nilai/konsep yang tersedia.
3. **Komponen/class custom diperbolehkan untuk pola berulang atau kebutuhan khusus**, misalnya integrasi grafik, animasi khusus dan penyesuaian Filament. Kebutuhan khusus satu komponen juga merupakan alasan yang sah; class custom tidak harus selalu dipakai di beberapa tempat. Batasi selector pada komponen/halaman yang dituju.
4. **Pastikan utility benar-benar tersedia dalam CSS yang dimuat halaman.** Stylesheet admin `resources/css/wms/admin.css` memakai tema bawaan Filament secara terpisah dan tidak mengimpor Tailwind aplikasi. Jangan menganggap utility yang ditulis otomatis terkompilasi atau tersedia. Untuk utility tambahan, cek jalur build dan hasil CSS yang dimuat; jangan menambahkan seluruh stylesheet/preflight Tailwind ke admin tanpa kebutuhan dan pemeriksaan kompatibilitas.
5. Terapkan aturan ini dalam cakupan task aktif. Jangan melakukan migrasi massal CSS lama atau refactor halaman lain tanpa permintaan pengguna. Pemeriksaan tetap sebanding dengan perubahan, mengikuti §0.

---

## 1. Prinsip Utama: Scaffolding-First, Bukan Write-File-First

Laravel dan Filament sudah menyediakan generator (`php artisan make:...`) untuk hampir semua jenis file dalam proyek ini. Generator ini menghasilkan struktur file yang **konsisten dengan konvensi Laravel/Filament** (namespace, boilerplate, registrasi otomatis ke service container/panel).

**Aturan wajib:**

1. Sebelum membuat file baru (model, migration, controller, request, policy, resource, dst), agent **wajib cek dulu** apakah ada command `php artisan make:...` atau `php artisan filament:make-...` yang sesuai.
2. Jika ada → **jalankan command tersebut lebih dulu** untuk generate file kerangkanya.
3. Setelah file kerangka terbuat → baru edit/isi file tersebut dengan logic sesuai kebutuhan fitur.
4. **Jangan** langsung menulis file baru dari nol (`create_file` / write manual) untuk jenis file yang punya generator resminya, meskipun agent tahu persis isi filenya harus seperti apa.
5. Command generator dijalankan dari root project via `php artisan ...`, bukan disusun manual meniru strukturnya.

> Alasan: generator memastikan file terdaftar otomatis di tempat yang benar (service provider, panel Filament, dsb), penamaan konsisten dengan konvensi tim, dan menghindari drift antara proyek ini dengan versi Laravel/Filament yang dipakai.

---

## 2. Tabel Command Template — Laravel Inti

| Jenis File | Command | Kapan Dipakai |
|---|---|---|
| Model | `php artisan make:model NamaModel` | Entity baru, mis. `Cage`, `InboundOrder` |
| Model + Migration | `php artisan make:model NamaModel -m` | Model baru yang langsung butuh tabel |
| Model + Migration + Factory + Seeder + Controller + Request (lengkap) | `php artisan make:model NamaModel -mfscr` | Entity besar yang butuh semua sekaligus (jarang, cek dulu mana yang benar-benar perlu) |
| Migration saja | `php artisan make:migration nama_migration` | Ubah struktur tabel yang sudah ada (tambah kolom, index, dsb) |
| Controller | `php artisan make:controller NamaController` | Endpoint non-Filament, mis. API scan barcode |
| Controller resource (API) | `php artisan make:controller Api/NamaController --api` | Endpoint CRUD API untuk mobile scan screens |
| Form Request | `php artisan make:request NamaRequest` | Validasi input (mis. `StorePenimbanganRequest`) |
| Policy | `php artisan make:policy NamaPolicy --model=NamaModel` | Aturan akses per role (Admin/Supervisor/Driver/Security) |
| Seeder | `php artisan make:seeder NamaSeeder` | Data awal (mis. jenis palet default, role default) |
| Factory | `php artisan make:factory NamaFactory` | Data dummy untuk testing (mis. testing invoice siklus 30 hari tanpa nunggu data real) |
| Job | `php artisan make:job NamaJob` | Proses async, mis. generate invoice bulanan massal |
| Notification | `php artisan make:notification NamaNotification` | Notifikasi (mis. cage mendekati expiry) |
| Event & Listener | `php artisan make:event` / `php artisan make:listener` | Mis. event `CageStatusChanged` untuk trigger update lokasi |
| Middleware | `php artisan make:middleware NamaMiddleware` | Mis. pembatasan akses layar per role |
| Enum | `php artisan make:enum NamaEnum` | Mis. status cage (`PENDING`, `STORED`, `PARTIAL`, `PICKED`, `OUT`) |
| Command (artisan custom) | `php artisan make:command NamaCommand` | Mis. scheduled command cek periode billing jatuh tempo |
| Test | `php artisan make:test NamaTest` / `--unit` | Selalu generate test lewat command, jangan tulis manual |

---

## 3. Tabel Command Template — Filament

| Jenis File | Command | Kapan Dipakai |
|---|---|---|
| Resource (CRUD admin lengkap) | `php artisan make:filament-resource NamaModel` | Master Data (Customer, Produk, Lokasi, dll), Inbound/Outbound Order, Invoice list |
| Resource + generate dari tabel existing | `php artisan make:filament-resource NamaModel --generate` | Kalau tabel sudah ada duluan (migration sudah jalan) |
| Custom Page (bukan CRUD biasa) | `php artisan make:filament-page NamaPage` | Layar non-CRUD, mis. Layar Penimbangan & Buat Cage, Dashboard, Pick List+FIFO |
| Widget | `php artisan make:filament-widget NamaWidget` | Komponen Dashboard (total cage, okupansi %, dsb) |
| Relation Manager | `php artisan make:filament-relation-manager NamaResource NamaRelasi kolom` | Mis. daftar cage di dalam detail Inbound Order |
| Import/Export | `php artisan make:filament-import` / `make:filament-export` | Import CSV Master Lokasi |
| Panel baru | `php artisan make:filament-panel nama` | Hanya jika butuh panel terpisah untuk role Driver/Security (opsional, evaluasi dulu apakah cukup pakai 1 panel + role gate) |

**Catatan khusus proyek ini:**
- Layar mobile (Scan Putaway, Scan Pick, Scan Gate-Out) kemungkinan besar **bukan** Filament Resource biasa karena butuh UI custom (tombol besar, feedback hijau/merah + bunyi). Gunakan `make:filament-page` untuk custom page, atau buatkan sebagai controller+Blade/Livewire kalau di luar konteks panel Filament — tetap generate dulu lewat command yang sesuai (`make:livewire` untuk komponen Livewire), jangan tulis file `.blade.php`/class PHP dari nol.

---

## 4. Alur Kerja Wajib per Task

Setiap kali agent mengerjakan satu fitur/layar (mis. dari daftar 18 layar di `docs/product/prd.md` bagian 8):

1. **Cek dulu** apakah file/model/resource yang relevan sudah ada di repo (jangan generate ulang yang sudah ada — pakai `str_replace`/edit).
2. Kalau belum ada, **identifikasi jenis file** yang dibutuhkan (model? migration? Filament resource? custom page? request?).
3. **Cocokkan ke tabel command di Bagian 2 & 3.**
4. **Jalankan command generator**-nya.
5. **Baru edit file hasil generate** untuk isi field, relasi, form schema, validasi, logic bisnis sesuai kebutuhan (rujuk `docs/product/prd.md` & `docs/product/system-flow.md` untuk detail aturan bisnisnya, mis. auto-deduct tare, FIFO, partial pick).
6. Jika file butuh migration, jalankan `php artisan migrate` setelah migration diedit — jangan biarkan migration menumpuk belum dijalankan.
7. Commit/jelaskan perubahan per fitur, jangan gabung banyak fitur tak berhubungan dalam satu batch perubahan.

---

## 5. Kapan Boleh Write File Baru Langsung (Tanpa Command)

Menulis file baru secara langsung **hanya diperbolehkan** jika:

- Tidak ada `artisan make:...` atau `filament:make-...` yang sesuai untuk jenis file tersebut. Contoh yang **valid** untuk write langsung:
  - Class PHP murni yang bukan salah satu jenis di atas: Service class (mis. `FifoService`, `BillingPeriodCalculator`), DTO/ValueObject, Trait, Interface, Helper/util class.
  - File konfigurasi (`config/*.php`) tambahan.
  - File front-end non-generator: CSS/JS custom, komponen Blade partial kecil yang bukan Livewire component penuh.
  - File dokumentasi (`.md`), file `.env.example`, `routes/*.php` (menambah baris route, bukan generate file route).
- **Sebelum** menyimpulkan "tidak ada command"-nya, agent wajib cek lewat `php artisan list make` (atau `php artisan list` filter `make:`) untuk memastikan bukan sekadar lupa.
- Jika ragu apakah suatu jenis file punya generator resmi, **default-nya coba command dulu** — kalau command gagal/tidak ditemukan, baru fallback ke write manual.

**Tidak diperbolehkan** menulis manual untuk: model, migration, controller, Filament resource/page/widget, request, policy, seeder, factory, job, notification, event, listener, middleware, test — karena semuanya punya generator resmi.

---

## 6. Standar Struktur Response JSON

Semua endpoint yang mengembalikan JSON (API scan barcode, AJAX dari layar Filament custom, endpoint mobile) **wajib** mengikuti struktur berikut agar konsisten di seluruh proyek.

### 6.1 Response Sukses

```json
{
  "status": "success",
  "data": { }
}
```

- `status` — string, salah satu dari: `"success"`.
- `data` — object atau array, isi hasil sebenarnya. Kosongkan sebagai `{}` atau `[]` jika memang tidak ada data (bukan `null`), kecuali menghapus resource — boleh `null`.

Contoh nyata (hasil validasi scan cage saat putaway):

```json
{
  "status": "success",
  "data": {
    "cage_id": "CG-260819-0007",
    "location_code": "1C-15-4",
    "cage_status": "STORED"
  }
}
```

### 6.2 Response Gagal / Error

```json
{
  "status": "error",
  "message": "Barcode cage tidak cocok dengan pick list",
  "data": null
}
```

- `status` selalu `"error"`.
- `message` — string singkat, human-readable, dalam Bahasa Indonesia (mengikuti bahasa aplikasi sesuai `docs/product/prd.md` bagian 11 poin 7).
- `data` — `null`, kecuali error butuh detail tambahan (mis. validasi per-field), lihat 6.3.

### 6.3 Response Validasi Gagal

```json
{
  "status": "error",
  "message": "Data tidak valid",
  "data": {
    "errors": {
      "jumlah_dus": ["Jumlah dus tidak boleh lebih dari sisa dus di cage"]
    }
  }
}
```

### 6.4 Response List/Pagination

```json
{
  "status": "success",
  "data": {
    "items": [ ],
    "meta": {
      "current_page": 1,
      "per_page": 20,
      "total": 134
    }
  }
}
```

- Jangan taruh field pagination sejajar dengan `items` di level `data` langsung tanpa dibungkus `meta` — supaya bentuknya konsisten dipakai berulang di semua endpoint list (Laporan, daftar cage, dsb).

### 6.5 Aturan Tambahan

- **HTTP status code tetap dipakai secara benar** (200, 201, 422, 404, 500, dst) — struktur `status`/`data` ini melengkapi HTTP status code, bukan menggantikannya.
- Jangan bikin variasi struktur baru per endpoint (mis. `{success: true, result: ...}` di satu tempat, `{status, data}` di tempat lain). Kalau menemukan endpoint lama yang tidak konsisten, laporkan/tandai untuk diseragamkan, jangan tambah endpoint baru dengan struktur berbeda hanya karena "lebih cepat".
- Gunakan **Laravel API Resource** (`php artisan make:resource NamaResource`) untuk membentuk `data` di response — jangan `return response()->json([...])` dengan array manual yang menduplikasi logic transformasi data di banyak tempat.
- Feedback scan (hijau/merah + bunyi di layar mobile) tetap memakai struktur di atas; frontend membaca `status` untuk menentukan warna/bunyi, `message` untuk teks yang ditampilkan.

---

## 7. Aturan Skema Data & Status (Wajib Dipatuhi, Bukan Diinterpretasi Ulang)

**Revisi Users, 29 Oktober 2026:** Akses Users sepenuhnya khusus Supervisor.
Admin tidak boleh melihat daftar/detail akun, membuat, mengubah atau menghapus
akun; navigasi Users disembunyikan dan akses URL/Livewire langsung ditolak.
Log Aktivitas tetap dapat dibaca Admin. Ketentuan ini menggantikan hak baca
Users Admin pada revisi 19 Oktober di bawah.

**Revisi Users Admin, 19 Oktober 2026:** Pengaturan untuk Admin berisi Users
dan Log Aktivitas. Revisi client berikutnya mencabut seluruh hak hapus user
Admin: daftar/log tetap dapat dibaca, pengelolaan akun hanya Supervisor.
Tambah/ubah akun, password dan role tetap Supervisor. Supervisor juga tidak
dapat menghapus akun sendiri. Pembatasan ini khusus Users; hak hapus Admin
pada modul lain dan akses konfigurasi perusahaan/tarif tidak diperluas.

**Revisi akses client tahap 1, 19 Oktober 2026:** Admin boleh generate invoice
Draft tetapi tidak menerbitkannya. Tambah/ubah/hapus baris tagihan manual,
termasuk tarif dan nominalnya, hanya Supervisor pada invoice Draft. Hak
pelunasan, diskon/PPN, sesi/PIN PDA dan koreksi tanggal mundur belum diubah
oleh tahap ini; permintaan client lainnya dikerjakan terpisah.

**Revisi akses client tahap 2, 19 Oktober 2026:** Admin dan Supervisor dapat
mencatat waktu keluar sebenarnya pada pick yang belum gate-out. Alasan wajib,
waktu tidak boleh sebelum pengambilan atau di masa depan. Waktu kejadian,
waktu pencatatan dan petugas diaudit terpisah. Peninjauan tagihan lama tetap
Supervisor; pencatatan waktu tidak mengubah nominal invoice otomatis.

**Revisi pemilik 19 Oktober 2026, poin 3:** Mode PDA offline untuk pengambilan
diizinkan. Tugas dikunci per perangkat/pengguna, kiriman memakai ID tetap untuk
retry, waktu aplikasi mengikuti server, dan peta/pick list disimpan di perangkat.
Aturan lama yang melarang offline tidak berlaku untuk alur pengambilan ini.

**Revisi akses client tahap 3, 19 Oktober 2026:** Pada session driver database,
sesi Forklift aktif bertahan 960 menit tanpa aktivitas online (16 jam), dapat
diatur lewat PDA_SESSION_LIFETIME. Role lain tetap SESSION_LIFETIME (120 menit).
Cookie, pembacaan sesi database dan pembersihan sesi harus memakai batas per
role yang sama. Akun nonaktif/perubahan role tidak mempertahankan jendela PDA.
Login ulang dari PDA kembali ke workspace dan menyinkronkan antrean akun yang
sama; antrean tidak dihapus saat 401/419. PIN/pergantian operator belum masuk
tahap ini. Jam offline mengikuti batas PDA; reload offline tetap perlu
menyelaraskan jam saat kembali online sebelum membuat catatan baru.

Struktur data di `docs/product/prd.md` bagian 7 adalah **acuan tetap** — AI Agent tidak boleh mengubah nama tabel/kolom yang sudah didefinisikan di sana tanpa alasan kuat & dikonfirmasi dulu, karena kedua developer (lihat `docs/development/pembagian-tugas.md`) saling bergantung pada skema ini.

Aturan bisnis yang **tidak boleh diimplementasikan berbeda** dari spesifikasi:

- **[Revisi pemilik, 19 Oktober 2026]** Lokasi baru adalah titik lantai kamar–baris–kolom (4K-03-05), bukan level rak. Level cage otomatis saat peletakan/pindah. Koordinat lama dipetakan secara eksplisit; barcode lama tetap valid. Perpindahan hanya cage paling atas, tidak dialokasikan, tujuan tersedia, dengan audit. Cage PICKED tidak lagi dihitung sebagai tumpukan fisik. Semua pengambilan terakhir, termasuk partial, menunggu gate-out (PICKED → OUT); ketentuan lama PARTIAL → OUT langsung digantikan. Waktu gate-out aktual dan pencatatan terpisah; backdate oleh Admin atau Supervisor dengan alasan (revisi client tahap 2). Gate hanya mengonfirmasi waktu server sekarang. Tagihan pelanggan/periode terdampak diblokir selama gate-out atau peninjauan invoice lama belum selesai. Invoice lama tidak ditimpa otomatis.
- Status cage hanya: `PENDING → STORED → PARTIAL/PICKED → OUT`. Jangan menambah status baru tanpa persetujuan.
- Saat partial pick: `tgl_masuk` cage sisa **tidak boleh berubah**, Cage ID & barcode **tetap sama**.
- **[Revisi P0 Item 1 & 2, 2026-09-22, disetujui user]** Identitas fisik cage (kode `{letter_prefix}-{4 digit}`, mis. `A-0001`, dan `barcode`-nya) **pindah kepemilikan ke tabel baru `cage_assets`**, BUKAN lagi kolom `cage_id`/`barcode` di tabel `cages` — kolom itu sudah dihapus. `cages` sekarang = "1 baris per siklus isi", terhubung ke asetnya lewat FK `cage_asset_id`. Aset didaftarkan SEKALI (lewat `CageAssetResource`, manual atau generate-massal) dan dipakai ulang lintas banyak siklus inbound→outbound, tidak dibuat ulang tiap inbound seperti sebelumnya. Model `Cage` menyediakan accessor baca-saja `getCageIdAttribute()`/`getBarcodeAttribute()` (proxy ke `cageAsset->kode`/`cageAsset->barcode`) untuk kompatibilitas kode lama yang masih memanggil `$cage->cage_id`/`$cage->barcode` — TAPI kedua kolom itu **tidak ada lagi di DB** dan tidak boleh ditulis manual (`fillable` sudah dilepas). Invarian "Cage ID & barcode tetap sama saat partial pick" sekarang otomatis benar by construction (asetnya sama, cuma isinya yang berubah) — jangan sentuh `cage_asset_id` di update partial pick. Label dicetak dari `CageAsset` (`CageAssetLabelController`), bukan lagi dari `Cage`. Barcode symbology juga sudah balik dari QR ke **Code128** (`BarcodeService::toSvg()`), lihat komentar deviasi di file tersebut.
- **[Aturan Billing FINAL, Paket Billing v2, disetujui user 2026-09-24 s.d. 2026-09-27 — MENGGANTIKAN semua catatan billing sebelumnya (30 hari, bulan kalender, Item 3, Gap 1/2)]** Baca ini sebelum menyentuh invoicing:
  1. **Satu customer = satu invoice per bulan kalender** (`invoices.billing_month` + `UNIQUE (customer_id, billing_month)`; `billing_reference` = `{kode customer}-{YYYYMM}`; `tanggal` = tanggal terbit = HARI TERAKHIR bulan tagihan, dihitung dinamis 28/29/30/31; `jatuh_tempo` = tanggal terbit + termin pelanggan (kosong mengikuti bawaan Pengaturan; bawaan awal 0 hari). Revisi 20 November 2026: termin dan referensi pajak di-snapshot pada invoice baru; invoice lama tidak ditulis ulang). Invoice memuat SEMUA baris: sewa bulanan, sewa harian, biaya transaksi. Invoice lama (sebelum C7) `billing_month` NULL — tetap terbaca (tanggal = `created_at`).
  2. **Pricing type per CAGE** (`cages.pricing_type_id`, default dari `customers.default_pricing_type_id`); satu cage ditagih di SATU tipe (R8). Cage tanpa tipe: dipakai tipe storage tunggal customer (KB4) — selain itu TIDAK ditagih dan muncul peringatan. Tiga basis (`pricing_types.billing_basis`): `period_based` (Month), `per_event_per_day` (Day), `transaction` (per kejadian; pemicu `inbound|outbound|plug_in|overtime`).
  3. **Hari INKLUSIF** (tanggal awal & akhir sama-sama dihitung). **Basis Day** dihitung PER BULAN TAGIHAN oleh `App\Services\Billing\BillingCalculator`: `awal = max(awal bulan, tgl_masuk)`; satu baris per kejadian keluar di bulan itu = `kg keluar × MAX(hari(awal→tgl keluar), minimum_hari) × tarif` (minimum hari default 10, PER BARIS); satu baris untuk kg yang masih tersimpan di akhir bulan = `kg sisa × hari(awal→akhir bulan) × tarif` (TANPA minimum). Kg dihitung dari RIWAYAT `stock_movements`, bukan `cage.net_kg` terkini. `rate_cards.minimum` (nominal) tetap per baris keluar/bulan penuh.
  4. **Tanggal keluar = tanggal GATE-OUT** (`picks.gateout_at`), bukan tanggal pick; pick yang belum gate-out = kg masih tersimpan. `cages.tgl_keluar` diisi otomatis saat cage jadi OUT (`Cage::booted()`).
  5. **Basis Month** (`period_based`): bulan penuh ROLLING dari `tgl_masuk` + sisa hari (tarif÷30, tanpa minimum), kursor `cages.tgl_tertagih_sampai` (`BillingPeriodCalculator::billableMonthsAndDays()`); tidak ada refund.
  6. **Basis Transaction**: `qty × tarif`; Inbound = 1 baris per cage pada Inbound Order; Outbound = 1 baris per cage BERBEDA pada Outbound Order (KB5); Plug In/Overtime = jam (`plugin_jam`/`overtime_jam` di order) × tarif; tarif 0 pada rate card yang ADA tetap menghasilkan baris. Tarif ada di `rate_cards` bertipe Transaction — kolom lama `rate_cards.biaya_handling`, `customers.biaya_plugin/overtime`, `*_orders.pakai_plugin/pakai_overtime` TIDAK dibaca lagi.
  7. **Generate** (`InvoiceGenerationService::generateForCustomer`, layar: pilih BULAN TAGIHAN / "Generate Semua Customer" / "Pratinjau Tagihan"): bulan yang belum berakhir DITOLAK (KB8; pratinjau boleh); bulan ditagih BERURUTAN — bulan sebelumnya yang masih punya tagihan tapi belum ber-invoice harus di-generate lebih dulu (R9); invoice Draft bulan itu → baris baru ditambahkan; invoice **Terbit/Lunas TIDAK PERNAH diubah** (R10) — item yang ketahuan terlambat otomatis ikut invoice bulan berikutnya (KB7). Parameter `strict: false` HANYA untuk uji/impor.
  8. **Anti-dobel-tagih**: `invoice_lines.ledger_key` UNIQUE (kunci tunggal per sumber tagihan — jangan diganti index gabungan: NULL tidak bentrok di Postgres) + penanda lama (`stock_movements.invoice_line_id/handling_invoice_line_id`, `*_orders.*_invoice_line_id`, kursor). Baris sewa harian LAMA (satu baris sepanjang masa simpan, `periode_awal` NULL) dihormati: movement itu tidak ditagih lagi dan kg-nya tidak dihitung sebagai kg tersimpan.
  9. **Baris/diskon/status invoice terkunci setelah Draft** (tambah/ubah/hapus baris, diskon, toggle PPN otomatis); status hanya maju satu langkah (Draft→Terbit→Lunas), membuka kembali hanya Supervisor (`UserRole::canReopenInvoice()`). PPN otomatis = tarif% × DPP Nilai Lain (faktor di Pengaturan, snapshot per invoice).
  10. Uji banding penuh dengan sheet "Tagihan" lama (Rp 4.404.000, acceptance §18 no. 18) **TIDAK terverifikasi** — sheet tidak tersedia; pengganti terbatas = fixture spek 9.3a di `FixtureEmasSpekTest`.
- FIFO dihitung per kombinasi `customer_id + product_id`, bukan global.

Jika agent menemukan kebutuhan yang tampaknya mengharuskan penyimpangan dari aturan ini, **berhenti dan tanya**, jangan diasumsikan sendiri.

---

## 8. Larangan Lain

- Jangan menjalankan `php artisan migrate:fresh` di lingkungan yang sudah ada data (kecuali eksplisit diminta) — gunakan `migrate` biasa atau `migrate:rollback` terarah.
- Jangan edit langsung file migration yang **sudah pernah dijalankan** di environment manapun yang sudah punya data — buat migration baru untuk perubahan susulan.
- Jangan menambah dependency/package baru (`composer require`) untuk hal yang bisa dikerjakan dengan fitur bawaan Laravel/Filament, kecuali sudah disebutkan di `docs/product/prd.md` (mis. library barcode & PDF yang sudah ada — pakai yang sudah dipilih tim, jangan ganti-ganti).
- Jangan menulis ulang komponen scan barcode HID yang sudah dibuat di Fase 0 (`docs/development/pembagian-tugas.md` bagian 2) — reuse, jangan duplikasi per layar.

## Revisi akses PDA tahap 4–5 — 19 Oktober 2026

- PIN operator adalah 6 digit personal, disimpan sebagai hash dan disembunyikan dari serialisasi. Hanya Supervisor mengatur PIN melalui Users. Revisi pemilik 26 Oktober 2026: login PIN untuk akun Forklift aktif di `/cold-storage/forklift` dan Gate/Security aktif di `/cold-storage/gate`; setiap portal memeriksa role. Supervisor dan Admin memiliki portal password masing-masing. Username tidak peka huruf besar/kecil, percobaan dibatasi, PIN tidak masuk flash session/cache/offline storage. Login password lama tetap tersedia. Kredensial akun yang diminta pemilik diatur secara terarah, bukan melalui default untuk semua akun baru.
- Revisi pemilik 30 Oktober 2026: Logout Forklift langsung mengakhiri sesi meski ada tugas dikunci, kiriman lokal tertunda, atau form terbuka. Server logout dan rotasi sesi memerlukan koneksi. Perubahan form yang belum disimpan ditutup; tugas dan antrean tersimpan tidak dihapus atau dipindahkan kepemilikannya. Identitas pengguna disimpan pada setiap event; antrean lama tetap memerlukan akun asal untuk dikirim.
- Lapor Kendala menyatakan barang belum diambil, memerlukan alasan dan waktu aplikasi server. Laporan menggunakan claim pengguna/perangkat dan ID event tetap; retry tidak membuat laporan ganda, termasuk setelah pick yang sudah ditangani di-generate ulang. Laporan menyimpan cage/order saat kejadian dan pelaku; tidak mengurangi stok atau mengonfirmasi pick.
- Sesudah laporan diterima, claim dilepas dan tugas ditahan sampai Admin/Supervisor menangani melalui Pick List: Ganti Cage atau Selesaikan Kendala dengan catatan. Regenerasi FIFO tidak menghapus laporan yang belum ditangani; Forklift tetap tidak dapat override/menyelesaikan laporan sendiri. Perubahan cage dan penanganan dicatat dalam log aktivitas.

## Revisi 27 Oktober 2026 — poin 3, outbound loading dock

- Outbound baru dibuat melalui Kerja dan diberi `outbound_orders.dock_finalization`. Simpan membuat alokasi FIFO/FEFO dan tugas secara atomik; kekurangan stok membatalkan penyimpanan beserta reservasinya.
- Pada alur baru, Forklift memfinalisasi muat di loading dock: satu scan penuh, atau scan diikuti isian aktual partial pada layar sama. Pengambilan, movement OUT, dan `gateout_at` dicatat dalam satu transaksi. Full menjadi OUT; sisa partial tetap beridentitas/tanggal/lokasi asal.
- Gate membaca Pantauan Keluar saja. Gate tidak dapat memanggil konfirmasi keluar, koreksi waktu, API pengambilan atau penanganan tagihan. Rekonsiliasi transaksi lama tetap Admin/Supervisor dengan kewenangan/alasan yang berlaku.
- Transaksi lama dan event antrean lama mempertahankan alur pick-only. Jangan mengubah otomatis order yang sudah diproses/dikunci PDA menjadi alur baru. Kiriman loading dock menyertakan operation, barcode, claim, ID event tetap, dan waktu server terselaraskan; retry tidak menggandakan transaksi.
- Waktu keluar berasal dari kejadian muat, waktu diterima server terpisah. Invoice pelanggan/periode yang terkait tugas loading dock terkunci di PDA ditahan sampai sinkronisasi/pelepasan tugas; rumus tarif tidak berubah.
- Permintaan kg/ton pada outbound loading dock mengurutkan stok berdus dan tanpa dus dalam satu FIFO/FEFO. Cage berdus tetap direservasi dan dikonfirmasi dalam dus utuh; estimasi kg rencana berasal dari saldo berat/dus cage saat ini, bukan berat nominal produk. Estimasi tidak menjadi berat aktual: partial wajib timbang ulang sisa, full memakai saldo aktual cage. Pemenuhan order kg memakai jumlah kg aktual keluar, bukan dus atau estimasi; transaksi lama mempertahankan mekanisme sebelumnya.

## Revisi 27 Oktober 2026 — poin 4, struktur Data dan Warehouse

- Inbound Data menampilkan satu baris per siklus isi cage, termasuk order tanpa cage. Berat masuk berasal dari riwayat IN (fallback saldo + OUT), bukan saldo terkini. Outbound Data menampilkan tiap baris SKU/pick, termasuk order kosong dan baris belum dialokasikan; permintaan SKU yang berulang pada beberapa pick tidak dijumlahkan ulang sebagai permintaan baru.
- Proyeksi OperationalDataRow bersifat baca saja di atas transaksi asli, tanpa tabel stok salinan. CSV mengikuti filter/pencarian dan menyertakan satuan. Pemilih kolom hanya diaktifkan pada tabel Data/Stok baru; tabel lain mempertahankan desain sebelumnya.
- Sidebar Cage dilepas. Stok aktif berada di Warehouse bersama Peta Kamar dan Pindah Lokasi; aset/barcode permanen tetap di Master Data Cage Asset. Tautan Cage lama menuju Data Inbound atau Stok Aktif sesuai konteks.
- Koreksi metadata dan hapus siklus PENDING berada di Inbound Kerja untuk cage terpilih. Kebijakan role, validasi revisi, reservasi, transaksi/billing dan audit lama tetap berlaku; alasan koreksi/hapus dicatat. Drawer detail mengarahkan koreksi ke Kerja, bukan menjadi jalur mutasi terpisah.
- Histori masuk/keluar dan perpindahan tetap dibaca per siklus, terpisah dari pemakaian ulang aset fisik. Posisi yang tidak tersimpan dalam histori lama tidak boleh ditebak dari rencana label. Gate/Forklift tetap memakai workspace masing-masing dan tidak memperoleh akses tabel backoffice.

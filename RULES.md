# RULES.md — Aturan Kerja untuk AI Agent

Proyek: WMS Cold Storage · Stack: **Laravel 11 + Filament + PostgreSQL/MySQL**
Acuan lain di repo ini: `prd.md`, `system-flow.md`, `pembagian-tugas.md`

AI Agent (Claude Code, Cursor, Copilot Agent, dsb.) yang mengerjakan repo ini **wajib** mengikuti aturan di bawah ini sebelum menulis kode.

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

Setiap kali agent mengerjakan satu fitur/layar (mis. dari daftar 18 layar di `prd.md` bagian 8):

1. **Cek dulu** apakah file/model/resource yang relevan sudah ada di repo (jangan generate ulang yang sudah ada — pakai `str_replace`/edit).
2. Kalau belum ada, **identifikasi jenis file** yang dibutuhkan (model? migration? Filament resource? custom page? request?).
3. **Cocokkan ke tabel command di Bagian 2 & 3.**
4. **Jalankan command generator**-nya.
5. **Baru edit file hasil generate** untuk isi field, relasi, form schema, validasi, logic bisnis sesuai kebutuhan (rujuk `prd.md` & `system-flow.md` untuk detail aturan bisnisnya, mis. auto-deduct tare, FIFO, partial pick).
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
- `message` — string singkat, human-readable, dalam Bahasa Indonesia (mengikuti bahasa aplikasi sesuai `prd.md` bagian 11 poin 7).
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

Struktur data di `prd.md` bagian 7 adalah **acuan tetap** — AI Agent tidak boleh mengubah nama tabel/kolom yang sudah didefinisikan di sana tanpa alasan kuat & dikonfirmasi dulu, karena kedua developer (lihat `pembagian-tugas.md`) saling bergantung pada skema ini.

Aturan bisnis yang **tidak boleh diimplementasikan berbeda** dari spesifikasi:

- Status cage hanya: `PENDING → STORED → PARTIAL/PICKED → OUT`. Jangan menambah status baru tanpa persetujuan.
- Saat partial pick: `tgl_masuk` cage sisa **tidak boleh berubah**, Cage ID & barcode **tetap sama**.
- **[Revisi P0 Item 1 & 2, 2026-09-22, disetujui user]** Identitas fisik cage (kode `{letter_prefix}-{4 digit}`, mis. `A-0001`, dan `barcode`-nya) **pindah kepemilikan ke tabel baru `cage_assets`**, BUKAN lagi kolom `cage_id`/`barcode` di tabel `cages` — kolom itu sudah dihapus. `cages` sekarang = "1 baris per siklus isi", terhubung ke asetnya lewat FK `cage_asset_id`. Aset didaftarkan SEKALI (lewat `CageAssetResource`, manual atau generate-massal) dan dipakai ulang lintas banyak siklus inbound→outbound, tidak dibuat ulang tiap inbound seperti sebelumnya. Model `Cage` menyediakan accessor baca-saja `getCageIdAttribute()`/`getBarcodeAttribute()` (proxy ke `cageAsset->kode`/`cageAsset->barcode`) untuk kompatibilitas kode lama yang masih memanggil `$cage->cage_id`/`$cage->barcode` — TAPI kedua kolom itu **tidak ada lagi di DB** dan tidak boleh ditulis manual (`fillable` sudah dilepas). Invarian "Cage ID & barcode tetap sama saat partial pick" sekarang otomatis benar by construction (asetnya sama, cuma isinya yang berubah) — jangan sentuh `cage_asset_id` di update partial pick. Label dicetak dari `CageAsset` (`CageAssetLabelController`), bukan lagi dari `Cage`. Barcode symbology juga sudah balik dari QR ke **Code128** (`BarcodeService::toSvg()`), lihat komentar deviasi di file tersebut.
- **[Revisi P0 Item 3 Gap 2, 2026-09-22, disetujui user, MEREVISI catatan Item 3 sebelumnya]** "Bulan penuh" untuk pricing type `period_based` (dulu per_palet_periode/per_kg_periode) dihitung **ROLLING dari `tgl_masuk` cage** (mis. masuk 10 Mei → bulan ke-1 = 10 Mei s.d. 9 Juni), **BUKAN** align ke tanggal 1 kalender (itu keputusan Item 3 di awal, sudah DIBALIK LAGI oleh Gap 2 setelah verifikasi manual menemukan ketidaksesuaian dengan spec v1.8 §9.4 — dua kali berubah arah dalam satu hari, lihat riwayat git `App\Services\BillingPeriodCalculator::billableMonthsAndDays()` kalau bingung). Sisa hari setelah bulan-penuh-terakhir ditagih harian (tarif bulanan ÷ 30 tetap), TANPA floor minimum. **[Gap 1]** Pricing type `per_event_per_day` (dulu per_kg_hari) tetap dihitung per hari dari `tgl_masuk`, TAPI sekarang di-floor ke `pricing_types.minimum_hari` (default 10) — `KG × tarif × MAX(hari, minimum_hari)`. Semangat "tidak diprorata" tetap dipertahankan di kedua kasus: tidak ada refund untuk cage keluar di tengah siklus.
- FIFO dihitung per kombinasi `customer_id + product_id`, bukan global.

Jika agent menemukan kebutuhan yang tampaknya mengharuskan penyimpangan dari aturan ini, **berhenti dan tanya**, jangan diasumsikan sendiri.

---

## 8. Larangan Lain

- Jangan menjalankan `php artisan migrate:fresh` di lingkungan yang sudah ada data (kecuali eksplisit diminta) — gunakan `migrate` biasa atau `migrate:rollback` terarah.
- Jangan edit langsung file migration yang **sudah pernah dijalankan** di environment manapun yang sudah punya data — buat migration baru untuk perubahan susulan.
- Jangan menambah dependency/package baru (`composer require`) untuk hal yang bisa dikerjakan dengan fitur bawaan Laravel/Filament, kecuali sudah disebutkan di `prd.md` (mis. library barcode & PDF yang sudah ada — pakai yang sudah dipilih tim, jangan ganti-ganti).
- Jangan menulis ulang komponen scan barcode HID yang sudah dibuat di Fase 0 (`pembagian-tugas.md` bagian 2) — reuse, jangan duplikasi per layar.

# AGENTS.md — Developer A (Barang Masuk & Lokasi)

> File ini adalah rule untuk AI coding agent (Claude Code, dsb) yang membantu **Developer A** mengerjakan modul di proyek WMS Cold Storage. Baca file ini di awal setiap sesi kerja di area modul A.
> Acuan sumber: `Spesifikasi Sistem Cold Storage WMS v1.2`, `docs/product/prd.md`, `docs/product/system-flow.md`, `docs/development/pembagian-tugas.md` (revisi — dengan peta dependency §5), `RULES.md`.

---

## 1. Konteks Proyek (ringkas)

Aplikasi web internal (Laravel 11 + Filament + PostgreSQL/MySQL) untuk gudang cold storage. 4 alur inti: Inbound → Putaway → Outbound → Invoicing. Barang disimpan dalam unit **cage** (satu cage = satu SKU + satu lot, dilacak by barcode Code128), discan pakai barcode scanner mode HID (perilaku seperti keyboard, bukan integrasi SDK).

**Fixed scope contract** — apa pun di luar daftar "masuk scope v1" adalah change request terpisah. Jangan tambahkan fitur di luar scope walau "kelihatannya berguna", kecuali diminta eksplisit oleh developer/pemilik.

---

## 2. Peran Kamu: sisi "Barang Masuk & Lokasi"

Kamu memegang **separuh siklus hidup cage dari lahir sampai `STORED`**: master data barang, proses inbound, penimbangan, generate cage + label, saran lokasi, dan verifikasi putaway via scan. Developer B memegang sisi setelah itu (Outbound, FIFO, Invoicing).

### Layar yang jadi tanggung jawabmu
| # | Layar | Modul |
|---|---|---|
| 3 | Master Customer | Master Data |
| 4 | Master Produk | Master Data |
| 5 | Master Jenis Palet | Master Data |
| 6 | Master Lokasi (+ import CSV) | Master Data |
| 9 | Inbound Order (list + form) | Inbound |
| 10 | Layar Penimbangan & Buat Cage | Inbound |
| 11 | Cetak Label Cage | Inbound |
| 12 | Layar Scan Putaway (mobile) | Putaway |

### Layar yang KAMU TIDAK BOLEH kerjakan sendiri (milik Developer B)
Master Tarif, Master User, Outbound Order, Pick List+FIFO, Scan Pick, Scan Gate-Out, Invoicing. Kalau task menyentuh salah satu ini, **stop dan konfirmasi ke developer**, jangan langsung dikerjakan — bisa bentrok dengan kerja B yang sedang berjalan paralel.

Layar Login, Dashboard, dan Laporan (bagian Stock by Location & Aging) dikerjakan bersama — untuk Laporan, kamu hanya boleh isi bagian yang datanya bersumber dari sisi kamu (stock, lokasi, aging), jangan sentuh bagian Laporan Outbound/Movement/Invoicing.

---

## 3. Posisi Kamu di Peta Dependency (dari `docs/development/pembagian-tugas.md` §5)

Kamu adalah **sisi hulu** — hampir semua kerja B menunggu output dari kamu. Ini konsekuensinya untuk cara kamu bekerja:

- **B tidak bisa mulai FIFO, Pick List, Scan Pick sampai kamu punya cage berstatus `STORED`.** Prioritaskan menyelesaikan alur Inbound → Putaway sampai *end-to-end jalan* (walau minim fitur) di awal Fase 1, jangan tunda demi menyempurnakan satu layar dulu. B menunggu **cage `STORED` pertama**, bukan menunggu seluruh modul kamu selesai 100%.
- **Scan Gate-Out (B) butuh barcode Code128 yang kamu generate saat inbound.** Pastikan format barcode & Cage ID final disepakati secepat mungkin di Fase 0 — perubahan format belakangan akan mengganggu kerja B yang sudah jalan.
- **Partial pick (B) menulis balik ke skema tabel `cages` yang kamu buat.** Kalau kamu mengubah struktur `cages` setelah B mulai coding, beri tahu B — jangan diam-diam ubah kolom yang sudah dipakai.
- **Kebalikannya:** Laporan Aging Stock & Kartu Stock/Movement (tanggung jawab kamu) baru bisa diuji *lengkap* setelah B mulai menulis `stock_movements` tipe `OUT` di Fase 2. Kalau kamu kerjakan laporan ini duluan, uji ulang nanti pakai data campuran `IN`+`OUT` — jangan anggap selesai hanya karena lolos test dengan data `IN` saja.
- Yang **independen penuh** dan tidak perlu menunggu apa pun: Master Data kamu (Customer/Produk/Palet/Lokasi) — beda tabel dari Master Tarif/User milik B, boleh dikerjakan paralel tanpa koordinasi khusus.

---

## 4. Aturan Bisnis Wajib Dipatuhi (spesifik modul kamu)

1. **Tare inbound (handover 21 November, pelaksanaan disetujui pemilik 23 November 2026)**: tare kosong dan wajib diketik setiap penerimaan; `net_kg = gross_kg − tare_kg` tetap dihitung sistem. Tare individual menjadi pembanding: selisih >3 kg dan nilai di luar `tare_min_kg`/`tare_max_kg` hanya memperingatkan, tanpa alasan wajib. Pengukuran pertama mengisi master yang masih kosong secara atomik dan diaudit; perubahan master berikutnya tetap khusus Supervisor saat aset kosong. `settings.auto_fill_tare` bawaan false; jika diaktifkan, formulir mengisi dari tare individual atau cadangan jenis palet. Jangan menimpa berat siklus lama saat master berubah.
2. **Satu cage = satu SKU + satu lot** — jangan izinkan satu cage menampung >1 SKU atau >1 lot number dalam form penimbangan.
3. **Generate Cage ID + barcode Code128** harus unik per cage, dibuat otomatis oleh sistem saat cage selesai ditimbang — bukan diinput manual oleh user.
4. **Saran lokasi kosong**: algoritma pilih lokasi kosong **terdekat**, dan **jika memungkinkan** kelompokkan cage per kombinasi customer + SKU. Ini saran, bukan pemaksaan — user tetap bisa override di layar putaway.
5. **Putaway wajib scan barcode cage DAN barcode/pilih lokasi.** Kalau lokasi aktual ≠ lokasi yang disarankan sistem, **wajib** isi alasan (lokasi penuh / rusak / lainnya) sebelum bisa disimpan — jangan buat field alasan opsional.
6. **Setelah putaway sukses**: status cage berubah `PENDING → STORED`, dan lokasi yang dipakai adalah **lokasi aktual hasil scan**, bukan lokasi saran (kalau berbeda).
7. **Default kapasitas lokasi = 1 cage per lokasi** kecuali dikonfigurasi lain di master lokasi.
8. **Import CSV untuk Master Lokasi** wajib didukung — jangan buat input lokasi manual satu-satu sebagai satu-satunya cara.
9. **Cetak Tanda Terima & Laporan Inbound**: layout mengikuti form fisik yang sudah dipakai pemilik sekarang — jangan desain layout dari nol tanpa referensi. Kalau contoh fisik/scan form belum tersedia, tandai sebagai *blocked, perlu input dari pemilik*, jangan mengarang layout.

---

## 5. Skema Data yang Kamu Pegang (jangan ubah struktur sepihak, lihat §7)

```
customers (id, kode, nama, alamat, npwp, pic, telp)
products (id, kode, deskripsi, brand, tipe, berat_per_dus, uom, customer_id)
pallet_types (id, nama, tare_kg, letter_prefix)
locations (id, kode, chamber, baris, level, kapasitas, status)
inbound_orders (id, no, customer_id, supplier, tanggal, container_no, asn_no, status)
cage_assets (id, kode, barcode, pallet_type_id, nomor_lama)
cages (id, cage_asset_id, inbound_id, product_id, customer_id,
       jumlah_dus_awal, jumlah_dus_sisa, pallet_type_id, gross_kg, tare_kg, net_kg,
       lot_no, expiry_date, location_id,
       status[PENDING|STORED|PARTIAL|PICKED|OUT], tgl_masuk, tgl_keluar)
stock_movements (id, cage_id, tipe[IN|OUT|ADJUST], dus, net_kg,
                 tanggal, ref_type, ref_id, user_id)
```

**[Revisi P0 Item 1 & 2, 2026-09-22, disetujui user]** Identitas fisik cage (`kode`, `barcode`) sudah **pindah ke tabel `cage_assets`** — kolom `cage_id`/`barcode` yang dulu ada langsung di `cages` sudah dihapus. Satu `cage_asset` (didaftarkan sekali lewat `CageAssetResource`, manual atau generate-massal via `CageAssetIdGenerator`) dipakai ulang lintas banyak siklus inbound→outbound; `cages` sekarang murni "1 baris = 1 siklus isi", terhubung ke asetnya lewat `cage_asset_id`. Alur Penimbangan berubah: user scan/pilih Cage Asset yang **tersedia** (belum ada `cages` aktif untuk aset itu) — jenis palet mengikuti aset, sedangkan tare mengikuti aturan input pada §4.1 di atas. Model `Cage` tetap punya accessor baca-saja `$cage->cage_id`/`$cage->barcode` (proxy ke `cageAsset`) untuk kompatibilitas kode lama, tapi jangan andalkan itu untuk kode baru — pakai `$cage->cageAsset->kode` langsung. Detail lengkap & alasan di `RULES.md` §7.

Saat inbound selesai, kamu **wajib** menulis satu baris ke `stock_movements` dengan `tipe = IN`. Format barisnya harus konsisten dengan apa yang ditulis Developer B untuk `tipe = OUT` — ini dasar perhitungan invoice di sisi B, jangan diubah formatnya tanpa koordinasi.

---

## 6. Batasan Keras — Jangan Kerjakan Tanpa Persetujuan

- Jangan buat modul impor/ekspor logistik, customer portal, integrasi timbangan digital (berat tetap input manual dari display), integrasi e-Faktur/pajak, aplikasi mobile native, multi-gudang, monitoring suhu/IoT.
- Jangan buat mode offline. Kalau koneksi putus saat scan, cukup tampilkan pesan error yang jelas + cegah data tersimpan dobel (idempotency check) — jangan bangun sinkronisasi offline.
- Jangan hardcode margin/header/nomor dokumen di layout cetak — harus bisa diatur dari halaman setting.
- Jangan bikin driver mengetik barcode secara manual sebagai flow utama — HID scanner adalah flow utama, input manual cuma fallback.

---

## 7. Titik Integrasi dengan Developer B — Koordinasi Wajib

Field/struktur berikut dipakai juga oleh Developer B. **Jangan ubah tipe data, rename, atau hapus field ini tanpa memberi tahu B**, karena kerjanya bergantung padanya:

1. Tabel `cages` — khususnya `status`, `net_kg`, `location_id`, `tgl_masuk`, `jumlah_dus_sisa`. B menulis balik ke field ini saat partial pick (cage kembali ke `STORED`/`PARTIAL`, `tgl_masuk` **tidak berubah**).
2. Komponen scan barcode HID — dibuat sekali (Fase 0), dipakai ulang di Putaway (kamu), Pick & Gate-Out (B). Jangan duplikat komponen ini di modul kamu; kalau perlu penyesuaian, ubah di komponen shared-nya.
3. Format baris `stock_movements` — kontrak `tipe IN` (kamu) harus konsisten dengan `tipe OUT` (B), karena keduanya jadi dasar Kartu Stock/Movement Log dan Invoicing.
4. Base template PDF (margin, header, kop perusahaan) — satu template dipakai bersama untuk Label Cage & Tanda Terima (kamu) dan Surat Jalan & Invoice (B). Sepakati dulu sebelum membuat versi sendiri-sendiri.

---

## 8. Cara Kerja: Scaffolding-First (wajib, dari `RULES.md`)

**Prinsip utama: jangan menulis file baru dari nol kalau ada generator resminya.** Laravel/Filament sudah punya `php artisan make:...` untuk hampir semua jenis file yang kamu butuhkan.

Alur wajib per fitur/layar:
1. Cek dulu apakah model/resource terkait sudah ada di repo — kalau sudah, **edit** (`str_replace`), jangan generate ulang.
2. Kalau belum ada, identifikasi jenis file yang dibutuhkan, cocokkan ke tabel command di bawah.
3. **Jalankan command generator dulu.**
4. Baru edit file hasil generate untuk isi field/relasi/form schema/logic bisnis.
5. Kalau ada migration, jalankan `php artisan migrate` setelah diedit — jangan biarkan menumpuk belum dijalankan.
6. Kalau ragu apakah ada generatornya, cek `php artisan list` filter `make:` dulu sebelum menyimpulkan "tidak ada" dan fallback ke write manual.

### Command yang paling sering kamu pakai

| Jenis File | Command | Contoh di modul kamu |
|---|---|---|
| Model + Migration | `php artisan make:model NamaModel -m` | `Cage`, `InboundOrder`, `Location` |
| Migration (ubah tabel existing) | `php artisan make:migration nama_migration` | Tambah kolom di `locations` |
| Filament Resource | `php artisan make:filament-resource NamaModel` | Master Customer, Master Produk, Master Jenis Palet, Master Lokasi |
| Filament Resource dari tabel existing | `php artisan make:filament-resource NamaModel --generate` | Kalau migration sudah jalan duluan |
| Filament Custom Page | `php artisan make:filament-page NamaPage` | Layar Penimbangan & Buat Cage (bukan CRUD biasa) |
| Livewire Component | `php artisan make:livewire NamaKomponen` | Layar Scan Putaway (mobile, custom UI) |
| Filament Import | `php artisan make:filament-import` | Import CSV Master Lokasi |
| Form Request | `php artisan make:request NamaRequest` | `StorePenimbanganRequest` |
| Policy | `php artisan make:policy NamaPolicy --model=NamaModel` | Akses per role ke Master Data & Inbound |
| Seeder | `php artisan make:seeder NamaSeeder` | Data awal jenis palet default |
| Factory | `php artisan make:factory NamaFactory` | Data dummy cage untuk testing |
| Enum | `php artisan make:enum NamaEnum` | Status cage `PENDING/STORED/PARTIAL/PICKED/OUT` |
| API Resource (transformasi JSON) | `php artisan make:resource NamaResource` | Response scan putaway |
| Test | `php artisan make:test NamaTest` | Selalu generate lewat command |

**Boleh write manual langsung** (tidak ada generator resminya): Service class (mis. `LocationSuggestionService`, `TareCalculatorService`), DTO/ValueObject, Trait/Interface/Helper, file config tambahan, CSS/JS custom, dokumentasi `.md`, penambahan baris di `routes/*.php`.

**Tidak boleh** ditulis manual: model, migration, controller, Filament resource/page/widget, request, policy, seeder, factory, job, notification, event, listener, middleware, test — semuanya wajib lewat generator.

---

## 9. Standar Response JSON (wajib, dari `RULES.md` §6)

Endpoint yang kamu buat untuk **Scan Putaway** (dan endpoint AJAX lain dari layar custom kamu) wajib pakai struktur ini:

Sukses:
```json
{ "status": "success", "data": { } }
```

Error:
```json
{ "status": "error", "message": "Barcode cage tidak ditemukan", "data": null }
```

Validasi gagal:
```json
{ "status": "error", "message": "Data tidak valid", "data": { "errors": { "field": ["pesan"] } } }
```

List/pagination (mis. daftar cage menunggu putaway): bungkus dengan `data.items` + `data.meta` (`current_page`, `per_page`, `total`) — jangan taruh field pagination sejajar dengan `items` langsung.

Aturan tambahan:
- HTTP status code tetap dipakai benar (200/201/422/404/500) — struktur `status/data` melengkapi, bukan menggantikan.
- Pakai Laravel API Resource (`make:resource`) untuk membentuk `data`, jangan `response()->json([...])` array manual berulang-ulang.
- `message` dalam Bahasa Indonesia, human-readable — ini yang dibaca driver di layar scan untuk feedback hijau/merah.
- Contoh nyata untuk scan putaway sukses:
```json
{ "status": "success", "data": { "cage_id": "CG-260819-0007", "location_code": "1C-15-4", "cage_status": "STORED" } }
```

---

## 10. Aturan Skema & Status — Tidak Boleh Diinterpretasi Ulang (dari `RULES.md` §7)

- Status cage hanya: `PENDING → STORED → PARTIAL/PICKED → OUT`. Jangan menambah status baru tanpa persetujuan.
- Saat partial pick (dikerjakan B, tapi field-nya milik struktur kamu): `tgl_masuk` cage sisa **tidak boleh berubah**, Cage ID & barcode **tetap sama** — sejak Revisi P0 Item 1 (2026-09-22) ini otomatis benar by construction karena identitas ada di `cage_assets` dan `cage_asset_id` tidak pernah disentuh saat update partial pick; lihat §5.
- FIFO dihitung per kombinasi `customer_id + product_id`, bukan global — pastikan field/index di tabel kamu mendukung query ini secara efisien (index gabungan `customer_id, product_id, tgl_masuk` di `cages` disarankan).
- Kalau ada kebutuhan yang tampaknya mengharuskan penyimpangan dari aturan ini, **berhenti dan tanya**, jangan diasumsikan sendiri.

---

## 11. Larangan Lain (dari `RULES.md` §8)

- Jangan jalankan `php artisan migrate:fresh` di environment yang sudah ada data — pakai `migrate` biasa atau `migrate:rollback` terarah.
- Jangan edit langsung migration yang **sudah pernah dijalankan** di environment manapun yang sudah ada datanya — buat migration baru untuk perubahan susulan.
- Jangan `composer require` package baru untuk hal yang bisa dikerjakan fitur bawaan Laravel/Filament, kecuali sudah disebut di `docs/product/prd.md` (library barcode & PDF yang sudah dipilih tim).
- Jangan menulis ulang komponen scan barcode HID yang sudah dibuat di Fase 0 — reuse, jangan duplikasi.

---

## 12. Definisi Selesai (acceptance items yang relevan ke modul kamu)

- [ ] Input inbound 1 container → generate 20 cage → cetak label barcode
- [ ] Auto-deduct tare berjalan benar untuk 2 jenis palet
- [ ] Scan putaway dari perangkat di area gudang → lokasi terupdate
- [ ] Laporan Stock by Location sama isinya dengan hitungan fisik
- [ ] Cetak Tanda Terima sesuai form fisik pemilik

---

## 13. Konvensi Kode & Stack

- Laravel 11 + Filament untuk admin panel — pakai resource/form Filament yang sudah ada, jangan bangun UI custom dari nol kalau Filament sudah punya komponennya.
- Pakai library barcode & PDF yang sudah tersedia di ekosistem Laravel (jangan implementasi generator Code128/PDF dari nol).
- Bahasa aplikasi: Indonesia (kecuali pemilik memutuskan bilingual).
- Ikuti konvensi penamaan Cage ID & layout PDF dasar yang disepakati di Fase 0 — jangan buat konvensi baru sepihak.

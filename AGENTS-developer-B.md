# AGENTS.md — Developer B (Barang Keluar & Uang)

> File ini adalah rule untuk AI coding agent (Claude Code, dsb) yang membantu **Developer B** mengerjakan modul di proyek WMS Cold Storage. Baca file ini di awal setiap sesi kerja di area modul B.
> Acuan sumber: `Spesifikasi Sistem Cold Storage WMS v1.2`, `prd.md`, `system-flow.md`, `pembagian-tugas.md` (revisi — dengan peta dependency §5), `RULES.md`.

---

## 1. Konteks Proyek (ringkas)

Aplikasi web internal (Laravel 11 + Filament + PostgreSQL/MySQL) untuk gudang cold storage. 4 alur inti: Inbound → Putaway → Outbound → Invoicing. Barang disimpan dalam unit **cage** (satu cage = satu SKU + satu lot, dilacak by barcode Code128), discan pakai barcode scanner mode HID (perilaku seperti keyboard, bukan integrasi SDK).

**Fixed scope contract** — apa pun di luar daftar "masuk scope v1" adalah change request terpisah. Jangan tambahkan fitur di luar scope walau "kelihatannya berguna", kecuali diminta eksplisit oleh developer/pemilik.

---

## 2. Peran Kamu: sisi "Barang Keluar & Uang"

Kamu memegang **separuh siklus hidup cage dari `STORED` sampai `OUT`**, plus seluruh Invoicing. Developer A memegang sisi sebelum itu (Master Data barang, Inbound, Putaway) — cage yang kamu proses adalah hasil kerja A, jangan asumsikan kamu boleh mengubah struktur asal cage tersebut.

### Layar yang jadi tanggung jawabmu
| # | Layar | Modul |
|---|---|---|
| 7 | Master Tarif | Master Data |
| 8 | Master User | Master Data |
| 13 | Outbound Order (list + form) | Outbound |
| 14 | Pick List + FIFO (dengan tombol override) | Outbound |
| 15 | Layar Scan Pick (mobile) | Outbound |
| 16 | Layar Scan Gate-Out (mobile) | Outbound |
| 18 | Invoicing (list, generate, cetak) | Invoicing |

### Layar yang KAMU TIDAK BOLEH kerjakan sendiri (milik Developer A)
Master Customer, Master Produk, Master Jenis Palet, Master Lokasi, Inbound Order, Layar Penimbangan, Cetak Label Cage, Scan Putaway. Kalau task menyentuh salah satu ini, **stop dan konfirmasi ke developer**, jangan langsung dikerjakan — bisa bentrok dengan kerja A yang sedang berjalan paralel.

Layar Login, Dashboard, dan Laporan (bagian Outbound, Movement Log) dikerjakan bersama — untuk Laporan, kamu hanya boleh isi bagian yang datanya bersumber dari sisi kamu (outbound, movement keluar, invoicing), jangan sentuh bagian Stock by Location/Aging/Okupansi.

---

## 3. Posisi Kamu di Peta Dependency (dari `pembagian-tugas.md` §5)

Kamu adalah **sisi hilir** — sebagian besar kerja kamu menunggu output dari A. Ikuti urutan ini supaya tidak menganggur atau membangun di atas data yang belum ada:

**Yang bisa kamu mulai dari hari 1 (independen penuh, tidak menunggu A):**
- Master Tarif, Master User — beda tabel dari Master Data A, tidak saling sentuh.
- Kerangka UI Outbound Order & Pick List (form saja — input customer, tujuan, no. kendaraan, baris SKU+jumlah) — yang menunggu A cuma **logic FIFO-nya**, bukan tampilannya.

**Yang wajib menunggu A:**
| Fitur kamu | Nunggu apa dari A | Kenapa |
|---|---|---|
| FIFO otomatis | Cage pertama berstatus `STORED` (bukan seluruh modul A selesai) | FIFO memilih dari cage nyata (tanggal masuk, lokasi, SKU) |
| Pick List | Sama seperti FIFO | Pick list ditarik dari hasil FIFO |
| Scan Pick | Cage sudah punya barcode Code128 dari Inbound A | Barcode digenerate saat inbound, bukan saat outbound |
| Scan Gate-Out | Scan Pick sudah jalan (status `PICKED`) | Urutan status: `STORED → PICKED → OUT` |
| Partial pick (timbang ulang) | Struktur tabel `cages` dari A sudah fix (net_kg, location_id, tare) | Kamu menulis ulang field yang sama, harus tahu skemanya persis |
| Invoicing per palet (siklus 30 hari) | Cage `STORED` dengan `tgl_masuk` valid | Periode dihitung dari tanggal masuk cage, data milik A |
| Invoicing per kg | `stock_movements` kamu sendiri terisi | Ini dependency internal kamu, bukan ke A |

**Urutan kerja internal kamu tidak bisa dibalik**: FIFO → Pick List → Scan Pick → Scan Gate-Out → Partial Pick, karena masing-masing bergantung status hasil langkah sebelumnya (`STORED → PICKED → OUT`).

**Kebalikannya, A menunggu kamu untuk:** pengujian penuh Laporan Aging Stock & Kartu Stock/Movement (dipegang A) — laporan itu baru valid diuji setelah kamu mulai menulis `stock_movements` tipe `OUT` di Fase 2.

**Untuk testing Invoicing lebih awal** (Fase 3 butuh cage yang sudah lewat siklus 30 hari): pakai Factory/seeder dengan `tgl_masuk` mundur (data dummy), jangan menunggu data real 30 hari berjalan sungguhan.

---

## 4. Aturan Bisnis Wajib Dipatuhi (spesifik modul kamu)

### FIFO & Outbound
1. **FIFO dihitung per kombinasi customer + SKU**, berdasarkan `tgl_masuk` cage paling awal — bukan berdasarkan tanggal dibuat record atau urutan lain.
2. Sistem otomatis memilih cage FIFO untuk mengisi Pick List; admin **boleh override satu baris** (ganti cage lain) tapi **wajib isi alasan**.
3. Scan pick: barcode cocok → centang hijau, status `PICKED`. Barcode salah → alarm merah, **tidak boleh lanjut** (block, bukan warning saja).
4. Scan gate-out adalah verifikasi terakhir sebelum status `OUT` — stock baru berkurang & lokasi baru kosong **setelah** scan gate-out berhasil, bukan setelah scan pick.

### Partial Pick — WAJIB ADA, ini bagian paling kritis
5. Kalau jumlah diminta tidak pas satu cage penuh, cage terakhir dalam urutan FIFO boleh diambil **sebagian dus saja**. Driver input jumlah dus aktual yang diambil.
6. Cage sisa **ditimbang ulang**: admin input gross baru → sistem hitung `net_kg baru = gross baru − tare_kg` (tare tetap dari `pallet_types` yang sama).
7. Cage sisa **kembali ke lokasi semula**, dengan **Cage ID & barcode yang sama** (tidak boleh generate label baru), jumlah dus & berat terupdate otomatis, **tetapi `tgl_masuk` TIDAK BOLEH berubah** — ini menjaga urutan FIFO dan jadi dasar hitung hari simpan untuk billing per kg. Ini invarian paling penting di seluruh sistem — jangan sampai ada kode yang menimpa `tgl_masuk` saat partial pick.
8. Cage sisa otomatis jadi **prioritas FIFO teratas** untuk order berikutnya pada kombinasi customer + SKU yang sama.
9. Kalau semua dus di cage sudah habis (termasuk lewat beberapa kali partial pick), baru status jadi `OUT` dan lokasi kosong.
10. Setiap kali partial pick terjadi, **wajib** tulis satu baris ke `stock_movements` (`tipe = OUT`) berisi cage, jumlah dus keluar, berat keluar, tanggal, user — satu baris per kejadian pengambilan, **bukan** diagregasi jadi satu baris per cage.

### Invoicing

> **[Revisi P0 Item 3, 4, & Gap 2, 2026-09-22, disetujui user]** "Tiga metode tagih tetap" & "siklus 30 hari dari tgl_masuk, BUKAN bulan kalender" (aturan paling awal) sudah dibalik oleh Item 3/4, LALU Gap 2 (verifikasi manual, sore harinya) membalik LAGI sebagian arah Item 3 -- "bulan penuh" ternyata **rolling dari tgl_masuk cage**, BUKAN align ke tanggal 1 kalender seperti keputusan Item 3 semula. Baca poin 11-14 versi TERBARU di bawah. Lihat `.claude/plans/harmonic-sprouting-ember.md` untuk riwayat lengkap kenapa berubah dua kali.

11. Metode tagih (`rate_cards.pricing_type_id`, FK ke tabel `pricing_types`) **bisa ditambah admin bebas** lewat menu "Jenis Tarif" — bukan lagi 3 nilai enum tetap. `billing_basis` pricing type (`period_based` atau `per_event_per_day`) yang jadi diskriminator mesin hitung, cuma 2 mesin hitung nyata di kode (lihat `App\Services\InvoiceGenerationService`).
12. **Pricing type `period_based` -- "bulan penuh" dihitung ROLLING dari `tgl_masuk` cage** (mis. masuk 10 Mei → bulan ke-1 = 10 Mei s.d. 9 Juni, `BillingPeriodCalculator::billableMonthsAndDays()`), BUKAN align ke tanggal 1 kalender. Sisa hari setelah bulan-penuh-terakhir ditagih harian (tarif bulanan ÷ 30 tetap, TANPA floor minimum). Kalau customer punya >1 pricing type `period_based` sekaligus, semua baris (bulan + sisa hari, lintas pricing type) **DIGABUNG jadi SATU invoice per customer per bulan kalender** — trigger generate-nya TETAP bulan kalender (`monthRange()`), cuma hitungan JUMLAH per cage-nya yang rolling. Cursor "sudah ditagih sampai tanggal berapa" per cage ada di `cages.tgl_tertagih_sampai` — WAJIB di-update tiap generate supaya tidak dobel/kelewat. Pricing type `per_event_per_day` TETAP dihitung per hari dari `tgl_masuk` cage, sekarang di-floor ke `pricing_types.minimum_hari` (default 10, Gap 1) — `KG × tarif × MAX(hari, minimum_hari)` — dan TETAP invoice terpisah/immediate (tidak ikut digabung).
13. Tidak ada refund untuk cage keluar di tengah bulan/periode — tetap ditagih sampai tanggal keluar (dibatasi `tgl_keluar`, bukan sampai akhir bulan kalender).
14. Cage yang mengalami partial pick: sisa dus tetap jalan periodenya dengan `tgl_masuk` asli (konsisten dengan aturan §4 poin 7 di atas) — tetap relevan untuk `billableMonthsAndDays()`.
16. **Per kg dengan partial pick**: setiap baris `stock_movements` dihitung **sendiri-sendiri** — `berat keluar × (tanggal keluar − tgl_masuk cage) × tarif`. Satu cage yang keluar 3 kali (3× partial pick) menghasilkan **3 baris tagihan berbeda**, bukan digabung jadi satu baris dengan total berat.
17. Wajib ada laporan "cage yang jatuh tempo periode baru bulan ini" agar admin bisa cek sebelum invoice diterbitkan.
18. Fitur invoicing: tombol Generate Invoice Bulanan (tarik semua stock customer di periode → hitung otomatis), admin bisa tambah baris manual (handling, diskon), nomor invoice otomatis, status `Draft → Terbit → Lunas`, cetak PDF A4 dengan kop perusahaan, laporan piutang sederhana per customer.

---

## 5. Skema Data yang Kamu Pegang (jangan ubah struktur sepihak, lihat §7)

> **Revisi P0 Item 4 (2026-09-22, disetujui user):** `rate_cards.metode`
> (enum tetap `App\RateCardMethod`) diganti `pricing_type_id` (FK ke tabel
> baru `pricing_types` — master data bebas ditambah admin, punya kolom
> `billing_basis` sebagai diskriminator mesin hitung, bukan lagi 3 nilai
> tetap). `invoices.metode` tetap kolom string biasa, sekarang diisi dari
> `PricingType::nama` saat generate. Lihat
> `.claude/plans/harmonic-sprouting-ember.md` untuk detail lengkap.

```
rate_cards (id, customer_id, product_id?, pricing_type_id, tarif, minimum, biaya_handling)
pricing_types (id, nama, unit, billing_basis, qty_basis, minimum_hari)
outbound_orders (id, no, customer_id, tanggal, tujuan, no_kendaraan, status)
outbound_lines (id, outbound_id, product_id, qty_diminta, uom)
picks (id, outbound_id, outbound_line_id, cage_id, dus_rencana, dus_aktual, net_kg_keluar,
       gross_kg_sisa, net_kg_sisa, picked_by, picked_at,
       gateout_by, gateout_at, alasan_override)
stock_movements (id, cage_id, tipe[IN|OUT|ADJUST], dus, net_kg,
                 tanggal, ref_type, ref_id, user_id)
billing_periods (id, cage_id, periode_ke, tgl_mulai, tgl_selesai,
                 tarif, invoice_id, status)
invoices (id, no, customer_id, periode_awal, periode_akhir, metode, subtotal, ppn, total, status)
invoice_lines (id, invoice_id, deskripsi, qty, satuan, tarif, jumlah)
```

> **[Revisi P0 Item 1 & 2, 2026-09-22, disetujui user]** Identitas fisik
> cage (`cage_id`/`barcode` lama) sudah pindah ke tabel baru
> `cage_assets` (id, kode, barcode, pallet_type_id, nomor_lama) milik
> Developer A — `cages.cage_id`/`cages.barcode` sudah **dihapus**, ganti
> jadi FK `cages.cage_asset_id`. Semua lookup scan di sisi kamu (Scan
> Pick, Gate-Out) sekarang pakai `App\Services\CageLookupService`
> (`resolveActiveCage()`/`findAsset()`), bukan query `cages.barcode`
> langsung — jangan query kolom itu lagi, sudah tidak ada. Model `Cage`
> tetap expose `$cage->cage_id`/`$cage->barcode` sebagai accessor
> baca-saja untuk kompatibilitas, tapi kode baru sebaiknya pakai
> `$cage->cageAsset->kode` langsung. Lihat `RULES.md` §7 dan
> `AGENTS-developer-A.md` §5 untuk detail.

Kamu **menulis balik** ke tabel `cages` milik Developer A saat partial pick (update `status`, `net_kg`, `jumlah_dus_sisa`, `location_id`) — lihat aturan invarian `tgl_masuk` di §4 poin 7. Jangan ubah field lain di `cages` yang tidak relevan dengan proses outbound (misalnya jangan sentuh `lot_no`, `expiry_date`, `product_id`).

---

## 6. Batasan Keras — Jangan Kerjakan Tanpa Persetujuan

- Jangan buat integrasi e-Faktur/pajak/software akuntansi otomatis — PPN (kalau diputuskan dipakai) dihitung manual di invoice, bukan terintegrasi ke sistem pajak eksternal.
- Jangan buat fitur konsolidasi cage sisa (gabung cage partial dengan cage lain SKU/lot sama) — ini pertanyaan terbuka, disarankan **tidak** dikerjakan di v1 kecuali dikonfirmasi pemilik.
- Jangan buat mode offline untuk scan pick/gate-out. Kalau koneksi putus, cukup pesan error jelas + idempotency check (cegah data tersimpan dobel saat scan ditekan ulang).
- Jangan hardcode margin/header/nomor dokumen di layout cetak Surat Jalan/Invoice — harus bisa diatur dari halaman setting.
- Jangan buat prorata untuk bulan penuh yang belum genap (revisi 2026-09-22 Gap 2, dulu "30 hari" lalu sempat "bulan kalender" — sekarang rolling dari tgl_masuk), dan jangan buat mekanisme refund untuk cage yang keluar di tengah periode — ini melanggar aturan bisnis eksplisit di §4.

---

## 7. Titik Integrasi dengan Developer A — Koordinasi Wajib

1. Tabel `cages` — kamu menulis balik `status`, `net_kg`, `jumlah_dus_sisa`, `location_id` saat partial pick, tapi **`tgl_masuk` adalah field milik alur A yang tidak boleh kamu ubah**. Kalau perlu perubahan struktur field ini, koordinasi dengan A dulu.
2. Komponen scan barcode HID — pakai komponen shared yang sama dengan Putaway (A), dipakai ulang di Pick & Gate-Out (kamu). Jangan duplikat implementasi sendiri.
3. Format baris `stock_movements` — kontrak `tipe OUT` (kamu) harus konsisten dengan `tipe IN` (A), karena keduanya jadi dasar Kartu Stock/Movement Log bersama.
4. Base template PDF (margin, header, kop perusahaan) — satu template dipakai bersama untuk Surat Jalan & Invoice (kamu) dan Label Cage & Tanda Terima (A). Sepakati dulu sebelum membuat versi sendiri-sendiri.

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
| Model + Migration | `php artisan make:model NamaModel -m` | `OutboundOrder`, `Pick`, `Invoice`, `RateCard` |
| Migration (ubah tabel existing) | `php artisan make:migration nama_migration` | Tambah kolom di `invoices` |
| Filament Resource | `php artisan make:filament-resource NamaModel` | Master Tarif, Master User, Outbound Order, Invoicing list |
| Filament Custom Page | `php artisan make:filament-page NamaPage` | Pick List + FIFO (bukan CRUD biasa) |
| Livewire Component | `php artisan make:livewire NamaKomponen` | Layar Scan Pick, Scan Gate-Out (mobile, custom UI) |
| Job | `php artisan make:job NamaJob` | Generate invoice bulanan massal |
| Form Request | `php artisan make:request NamaRequest` | `StoreOutboundOrderRequest`, `StorePartialPickRequest` |
| Policy | `php artisan make:policy NamaPolicy --model=NamaModel` | Akses per role ke Outbound & Invoicing |
| Seeder | `php artisan make:seeder NamaSeeder` | Data awal rate card default |
| Factory | `php artisan make:factory NamaFactory` | Data dummy cage dengan `tgl_masuk` mundur, untuk testing siklus 30 hari tanpa nunggu data real |
| Command (artisan custom) | `php artisan make:command NamaCommand` | Scheduled command cek periode billing jatuh tempo |
| API Resource (transformasi JSON) | `php artisan make:resource NamaResource` | Response scan pick, scan gate-out |
| Test | `php artisan make:test NamaTest` | Wajib untuk logic periode 30 hari & partial pick — lihat §4 |

**Boleh write manual langsung** (tidak ada generator resminya): Service class (mis. `FifoService`, `BillingPeriodCalculator`, `PartialPickService`), DTO/ValueObject, Trait/Interface/Helper, file config tambahan, CSS/JS custom, dokumentasi `.md`, penambahan baris di `routes/*.php`.

**Tidak boleh** ditulis manual: model, migration, controller, Filament resource/page/widget, request, policy, seeder, factory, job, notification, event, listener, middleware, test — semuanya wajib lewat generator.

---

## 9. Standar Response JSON (wajib, dari `RULES.md` §6)

Endpoint yang kamu buat untuk **Scan Pick** dan **Scan Gate-Out** (dan endpoint AJAX lain dari layar custom kamu) wajib pakai struktur ini:

Sukses:
```json
{ "status": "success", "data": { } }
```

Error (contoh: barcode tidak cocok dengan pick list):
```json
{ "status": "error", "message": "Barcode cage tidak cocok dengan pick list", "data": null }
```

Validasi gagal (contoh: partial pick jumlah dus melebihi sisa):
```json
{
  "status": "error",
  "message": "Data tidak valid",
  "data": { "errors": { "jumlah_dus": ["Jumlah dus tidak boleh lebih dari sisa dus di cage"] } }
}
```

List/pagination (mis. daftar invoice, laporan piutang): bungkus dengan `data.items` + `data.meta` (`current_page`, `per_page`, `total`) — jangan taruh field pagination sejajar dengan `items` langsung.

Aturan tambahan:
- HTTP status code tetap dipakai benar (200/201/422/404/500) — struktur `status/data` melengkapi, bukan menggantikan.
- Pakai Laravel API Resource (`make:resource`) untuk membentuk `data`, jangan `response()->json([...])` array manual berulang-ulang.
- `message` dalam Bahasa Indonesia, human-readable — ini yang dibaca driver/security di layar scan untuk feedback hijau/merah + bunyi.

---

## 10. Aturan Skema & Status — Tidak Boleh Diinterpretasi Ulang (dari `RULES.md` §7)

- Status cage hanya: `PENDING → STORED → PARTIAL/PICKED → OUT`. Jangan menambah status baru tanpa persetujuan.
- Saat partial pick: `tgl_masuk` cage sisa **tidak boleh berubah**, Cage ID & barcode **tetap sama**. (Ini invarian paling sering dilanggar kalau tidak hati-hati — pastikan kode update cage tidak menyentuh kolom `tgl_masuk` sama sekali.) Sejak Revisi P0 Item 1 (2026-09-22) identitas ada di `cage_assets` via `cages.cage_asset_id`, bukan lagi kolom `cage_id`/`barcode` langsung di `cages` — kode update partial pick cukup tidak pernah menulis `cage_asset_id`, invarian otomatis terjaga. Lihat §5.
- **[Revisi P0 Item 3 Gap 2, 2026-09-22]** "Bulan penuh" `period_based` dihitung **rolling dari `tgl_masuk` cage** (bukan align kalender — versi Item 3 awal sudah dikoreksi), sisa hari ditagih harian tarif÷30. `per_event_per_day` di-floor ke `minimum_hari`. Tetap **tidak diprorata**/refund. Lihat §4 poin 11-14 di atas untuk detail lengkap.
- FIFO dihitung per kombinasi `customer_id + product_id`, bukan global.
- Kalau ada kebutuhan yang tampaknya mengharuskan penyimpangan dari aturan ini, **berhenti dan tanya**, jangan diasumsikan sendiri.

---

## 11. Larangan Lain (dari `RULES.md` §8)

- Jangan jalankan `php artisan migrate:fresh` di environment yang sudah ada data — pakai `migrate` biasa atau `migrate:rollback` terarah.
- Jangan edit langsung migration yang **sudah pernah dijalankan** di environment manapun yang sudah ada datanya — buat migration baru untuk perubahan susulan.
- Jangan `composer require` package baru untuk hal yang bisa dikerjakan fitur bawaan Laravel/Filament, kecuali sudah disebut di `prd.md` (library barcode & PDF yang sudah dipilih tim).
- Jangan menulis ulang komponen scan barcode HID yang sudah dibuat di Fase 0 — reuse, jangan duplikasi.

---

## 12. Definisi Selesai (acceptance items yang relevan ke modul kamu)

- [ ] Buat outbound order → FIFO memilih cage tertua secara otomatis
- [ ] Order 3,5 ton → cage terakhir keluar sebagian, sisa ditimbang ulang & balik ke lokasi semula dengan barcode dan tanggal masuk yang sama
- [ ] Cage sisa muncul paling atas di FIFO order berikutnya
- [ ] Scan cage salah → sistem menolak
- [ ] Scan gate-out → stock berkurang, lokasi kosong
- [ ] Cetak Surat Jalan sesuai form fisik pemilik
- [ ] Invoice per palet: cage aktif bulan ini ditagih 1 bulan kalender penuh, dan tertagih lagi otomatis begitu masuk bulan berikutnya (revisi 2026-09-22 — dulu literal "5 Mei ditagih periode 5 Mei–3 Juni")
- [ ] Invoice per kg: satu cage yang keluar 3 kali menghasilkan 3 baris dengan jumlah hari berbeda

---

## 13. Konvensi Kode & Stack

- Laravel 11 + Filament untuk admin panel — pakai resource/form Filament yang sudah ada, jangan bangun UI custom dari nol kalau Filament sudah punya komponennya.
- Pakai library barcode & PDF yang sudah tersedia di ekosistem Laravel (jangan implementasi generator PDF dari nol).
- Bahasa aplikasi: Indonesia (kecuali pemilik memutuskan bilingual).
- Untuk logika periode billing bulan kalender, tulis unit test eksplisit yang menutup batas panjang bulan (28/29 Februari, 30 April, 31 Agustus — lihat `BillingPeriodCalculatorTest`) — jangan hanya andalkan review manual, karena ini logika yang paling gampang salah dan paling kritis untuk billing.

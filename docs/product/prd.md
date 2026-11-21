# PRD — Sistem Manajemen Gudang (WMS) Cold Storage

| | |
|---|---|
| **Versi dokumen sumber** | 1.2 |
| **Tanggal** | 19 Agustus 2026 |
| **Status** | Siap untuk penawaran |
| **Untuk** | Developer |
| **Tipe kontrak** | Fixed scope |

---

## Revisi operasional disetujui — 19 Oktober 2026

Revisi akses tahap 3: sesi akun Forklift/PDA menggunakan batas idle 16 jam
(PDA_SESSION_LIFETIME=960); role lain tetap 120 menit (SESSION_LIFETIME).
Pembersihan sesi database mempertahankan sesi PDA yang masih valid. Login
ulang dari PDA kembali ke Mode PDA tanpa menghapus antrean; kiriman tetap
milik akun awal dan idempotent. PIN/pergantian operator dikerjakan terpisah.

Revisi Users berikutnya: Pengaturan Admin memuat Users dan Log Aktivitas.
Revisi client tahap 1 mencabut hak hapus user Admin; Admin hanya melihat
daftar/log. Seluruh penghapusan user oleh Admin ditolak. Tambah,
ubah role/password/status akun tetap Supervisor; Supervisor tidak dapat
menghapus akun sendiri. Konfigurasi perusahaan dan tarif tetap Supervisor.

Admin dapat generate Draft tetapi penerbitan invoice hanya Supervisor.
Penyesuaian baris tagihan (tambah/ubah/hapus, tarif dan nominal) hanya
Supervisor selama invoice Draft. Ketentuan lama tentang baris manual oleh
Admin digantikan. Hak pelunasan serta diskon/PPN belum diubah pada tahap ini.

Ketentuan berikut menggantikan aturan lokasi kamar/level dan final partial pick
pada dokumen sumber lama, berdasarkan permintaan pemilik project:

- Titik lantai memakai kamar–baris–kolom (`4K-03-05`). Level cage ditentukan
  otomatis dari urutan peletakan; perpindahan hanya cage paling atas, ke lokasi
  tersedia, dengan alasan dan jejak petugas/waktu. Cage yang sedang dialokasikan
  tidak boleh dipindahkan. Peta kamar tersedia bagi Admin/Supervisor/Forklift.
- Koordinat lokasi lama tidak ditebak. Petugas memetakan posisi yang sudah
  diperiksa; barcode lama tetap dikenali. Pemindahan cage mempertahankan
  identitas aset, berat/dus dan tanggal masuk.
- Saat sisa terakhir diambil, termasuk setelah partial pick, status menjadi
  PICKED. Cage berhenti menempati titik lantai, tetapi baru OUT setelah gate-out.
- Peringatan menunggu gate-out memiliki ambang yang dapat diatur (default
  120 menit). Keberangkatan saat ini tetap dapat dikonfirmasi petugas gate;
  pencatatan tanggal/jam asli yang terlambat oleh Admin atau Supervisor dengan alasan (revisi client tahap 2). Gate hanya mengonfirmasi waktu sekarang.
- Waktu kejadian, waktu pencatatan, petugas dan alasan disimpan terpisah.
  Waktu aktual tidak boleh sebelum pick atau sesudah waktu server.
- Generate dan preview tagihan diblokir untuk pelanggan/periode yang memiliki
  pick belum dikonfirmasi keluar. Invoice lama tidak diubah otomatis ketika
  waktu keluar dicatat; jika terpengaruh, Supervisor harus meninjau dan mencatat
  hasil koreksi sebelum generate berikutnya dibuka kembali.
- [Poin 3, disetujui kemudian pada tanggal yang sama] Mode PDA untuk pengambilan
  mendukung antrean offline, jam aplikasi mengikuti server, satu tugas dikunci
  ke satu perangkat/pengguna, ID kiriman tetap saat retry, serta penyimpanan
  peta kamar dan pick list. Tugas disiapkan saat online dan tidak kedaluwarsa
  otomatis; Supervisor dapat melepas kunci dengan alasan. Sinkronisasi memeriksa
  ulang stok; konflik mempertahankan antrean. Waktu pengambilan dan penerimaan
  server disimpan terpisah. Offline untuk gate-out/putaway tetap di luar revisi.

---

## 1. Latar Belakang & Ringkasan

Pemilik menjalankan jasa titip barang beku (cold storage), mayoritas *frozen boxed meat* dalam dus @20 kg. Saat ini proses inbound, penyimpanan, outbound, dan penagihan dilakukan manual/semi-manual. Dibutuhkan aplikasi web internal untuk mengotomasi 4 proses inti:

1. **Inbound** — terima barang, timbang, susun ke cage, cetak label barcode, tentukan lokasi.
2. **Putaway & verifikasi** — driver forklift konfirmasi lokasi via scan barcode.
3. **Outbound** — FIFO otomatis, scan saat pick, scan ulang di gate sebelum naik truk.
4. **Invoicing** — tagihan sewa (per palet/bulan atau per kg/hari), plus dokumen cetak.

**Prinsip desain:** sederhana, framework siap pakai, tanpa aplikasi mobile native, tanpa integrasi hardware. Semua scan dari browser Android memakai barcode scanner **mode HID** (terbaca seperti keyboard) — tidak perlu SDK/driver.

---

## 2. Tujuan Produk (Goals)

- Menggantikan pencatatan manual dengan stock **real-time** per lokasi/customer/SKU/lot.
- Menjamin urutan **FIFO** saat outbound, termasuk saat pengambilan tidak genap satu cage (*partial pick*).
- Mengeliminasi kesalahan pengambilan barang lewat validasi scan barcode (hijau/merah).
- Mengotomasi perhitungan invoice yang sebelumnya rawan human error, khususnya siklus 30 hari non-kalender dan billing per kg untuk partial pick.
- Menghasilkan dokumen cetak (Tanda Terima, Surat Jalan, Invoice, Laporan) sesuai format yang sudah dipakai sekarang.

**Non-goal (secara eksplisit di luar scope v1):** modul impor/ekspor logistik, customer portal, integrasi timbangan digital, integrasi e-Faktur/pajak/akuntansi, aplikasi mobile native, multi-gudang, monitoring suhu/IoT, payroll/HR/absensi, mode offline.

---

## 3. Ruang Lingkup

### 3.1 Masuk Scope v1
- Master data: customer, produk/SKU, jenis palet, lokasi rak, tarif, user.
- Inbound: order, penimbangan, auto-deduct tare palet, cetak label barcode cage.
- Saran lokasi penyimpanan + konfirmasi putaway via scan.
- Stock real-time per lokasi / per customer / per SKU / per lot.
- Outbound: order, FIFO otomatis, pick list, scan pick, scan gate-out.
- Cetak: Tanda Terima, Surat Jalan, Laporan Inbound, Laporan Outbound, Laporan Stock by Location.
- Invoicing: per palet per periode 30 hari, per kg per hari, per kg per periode.
- Dashboard ringkasan.
- Log aktivitas (siapa input/scan apa, kapan).

### 3.2 Tidak Masuk Scope v1
Modul impor/ekspor & logistik · customer portal/login pemilik barang · integrasi timbangan digital (berat input manual) · integrasi e-Faktur/pajak/akuntansi · aplikasi mobile native · multi-gudang (v1 satu gudang) · monitoring suhu/IoT · payroll/HR/absensi.

> Apa pun di luar daftar "masuk scope" = *change request* terpisah, dikuotasi ulang.

---

## 4. User & Role

| Role | Akses |
|---|---|
| **Admin** | Semua fitur kecuali setting user & tarif |
| **Supervisor / Owner** | Semua fitur, termasuk tarif, invoice, hapus data |
| **Forklift Driver** | Hanya layar scan putaway & scan pick (mobile view) |
| **Gate / Security** | Hanya layar scan gate-out |

- Login: username + password.
- Kapasitas: maksimal ±15 user.

---

## 5. Requirement Fungsional

### 5.1 Master Data
| Entitas | Field Kunci |
|---|---|
| Customer | kode, nama, alamat, NPWP, PIC, telepon, skema tarif default |
| Produk/SKU | kode produk, deskripsi, brand, tipe potongan, berat/dus, UOM, customer pemilik |
| Jenis Palet/Cage | nama, berat tare (kg) — minimal 2 jenis, dipakai auto-deduct saat timbang |
| Lokasi | kode lokasi, chamber, baris, level, kapasitas (default 1 cage/lokasi), status; **bisa import CSV** |
| Tarif (Rate Card) | per customer (opsional per SKU): metode tagih, tarif Rp, minimum charge, biaya handling in/out |

### 5.2 Inbound (Barang Masuk)
1. Admin buat Inbound Order (customer, supplier, tanggal, no. container/lot, no. ASN, estimasi jumlah).
2. Barang dibongkar → disusun ke cage. Per cage, di layar Penimbangan: pilih SKU, jumlah dus, jenis palet (→ auto-deduct tare), input berat kotor (→ sistem hitung berat bersih = gross − tare), lot number, expiry date, status stock (Normal/Hold/Damaged).
3. Sistem generate **Cage ID unik + barcode Code128**, siap cetak label.
4. Sistem sarankan lokasi kosong (aturan: terdekat; jika bisa, kelompokkan per customer + SKU).
5. Cetak Tanda Terima + Laporan Inbound.

### 5.3 Putaway & Verifikasi (Scan)
1. Driver buka layar mobile: daftar cage menunggu + lokasi disarankan.
2. Driver taruh cage → scan barcode cage → scan/pilih barcode lokasi → simpan.
3. Jika lokasi aktual ≠ saran sistem, tetap boleh disimpan tapi **wajib isi alasan** (lokasi penuh/rusak/lainnya). Lokasi aktual inilah yang dipakai sistem.
4. Status cage → `STORED`, lokasi → terisi.

### 5.4 Outbound (Barang Keluar)
1. Admin buat Outbound Order (customer, tanggal, tujuan, no. kendaraan) + baris SKU + jumlah (dus/kg/ton).
2. Sistem otomatis pilih cage **FIFO** (tanggal masuk paling awal) per kombinasi customer + SKU, menghasilkan Pick List (no. cage, lokasi, jumlah dus, berat).
3. Admin boleh override satu baris (ganti cage lain) — wajib isi alasan.
4. Driver scan barcode cage saat ambil: cocok → centang hijau, status `PICKED`; salah → alarm merah, tidak bisa lanjut.
5. Di pintu keluar, admin/security scan ulang barcode cage → status `OUT`, lokasi kosong, stock berkurang. Baru boleh naik truk.
6. Cetak Surat Jalan + Laporan Outbound.

#### 5.4.1 Pengambilan Sebagian (Partial Pick) — **WAJIB ADA**
- Sistem ambil cage FIFO satu per satu sampai jumlah hampir terpenuhi; cage terakhir boleh diambil sebagian dus saja.
- Pick list menampilkan contoh: *"Cage CG-260819-0007 — ambil 12 dus dari 29 dus"*.
- Driver scan cage → sistem tampilkan jumlah yang harus diambil → driver input jumlah dus aktual.
- Cage sisa ditimbang ulang: admin input gross baru → sistem hitung net baru = gross baru − tare.
- Cage sisa **kembali ke lokasi semula**, Cage ID & barcode **sama** (tidak perlu label baru), jumlah dus & berat terupdate otomatis, **tanggal masuk tetap yang lama** (agar urutan FIFO tidak rusak).
- Cage sisa otomatis jadi **prioritas FIFO teratas** untuk order berikutnya.
- Jika semua dus terambil, cage → status `OUT`, lokasi kosong.
- Setiap partial pick tercatat di **stock movement log** (cage, jumlah dus keluar, berat keluar, tanggal, user) — dasar hitungan invoice per kg.

### 5.5 Inventory & Laporan
Semua laporan bisa difilter (tanggal, customer, produk, lokasi) dan diexport ke **Excel & PDF**.

| Laporan | Isi |
|---|---|
| Stock by Location | Product, Description, Pallet Denomination, QTY On Hand, QTY Available, Cage/Pallet Number, Location, UOM, Stock Status, Lot Number, Expiry Date, Document Date, ASN No, Berat bersih, Customer (format mengikuti laporan yang sudah dipakai sekarang) |
| Inbound | Per periode / per order |
| Outbound | Per periode / per order |
| Aging Stock | Umur simpan tiap cage (hari) — dasar billing & kontrol FIFO |
| Okupansi | Lokasi terpakai vs kosong |
| Kartu Stock / Movement Log | Riwayat tiap cage: masuk, pindah, keluar |
| Dashboard | Total cage tersimpan, total berat per customer, okupansi (%), inbound & outbound hari ini, stock mendekati expiry |

### 5.6 Invoicing

| Metode | Cara Hitung | Kapan Ditagih |
|---|---|---|
| Per palet/periode | tarif × jumlah periode (1 periode = 30 hari dari tanggal masuk cage, bukan bulan kalender), minimum 1 periode | Setiap bulan |
| Per kg/hari | berat bersih keluar × jumlah hari simpan × tarif | Saat barang keluar |
| Per kg/periode | berat bersih × jumlah periode 30 hari × tarif | Setiap bulan |

**Aturan periode 30 hari (kritikal, bukan bulan kalender):**
- Contoh: cage masuk 5 Mei → periode 1 = 5 Mei–3 Juni, periode 2 = 4 Juni–3 Juli, dst.
- Periode baru langsung tertagih penuh begitu lewat hari ke-30, **tidak diprorata**.
- Cage keluar di tengah periode → tetap ditagih 1 periode penuh, **tidak ada refund**.
- Cage partial pick: sisa dus tetap jalan periodenya dengan tanggal masuk asli.
- Wajib ada laporan "cage yang jatuh tempo periode baru bulan ini" agar admin bisa cek sebelum invoice terbit.

**Aturan per kg untuk partial pick:** setiap baris stock movement log dihitung sendiri (berat keluar × (tanggal keluar − tanggal masuk cage) × tarif). Satu cage yang keluar 3× → 3 baris tagihan dengan jumlah hari berbeda.

**Fitur invoicing:**
- Tombol **Generate Invoice Bulanan** — tarik semua stock customer di periode itu, hitung otomatis.
- Invoice per hari (kiloan) dibuat otomatis dari data outbound.
- Supervisor dapat menyesuaikan baris manual pada Draft; Admin tidak boleh mengubah tarif/nominal baris. Hak diskon mengikuti aturan Draft yang sudah ada.
- Nomor invoice otomatis, status: `Draft → Terbit → Lunas`.
- Cetak invoice PDF A4 dengan kop perusahaan.
- Laporan piutang sederhana (invoice belum lunas per customer).

### 5.7 Dokumen Cetak

| Dokumen | Kapan | Catatan |
|---|---|---|
| Label Cage (barcode) | Saat inbound | Ukuran sticker, Code128 + Cage ID + SKU + tgl masuk |
| Tanda Terima (kertas kuning) | Saat inbound | Layout mengikuti form yang dipakai sekarang |
| Surat Jalan (kertas ungu) | Saat outbound | Layout mengikuti form yang dipakai sekarang |
| Invoice | Saat penagihan | PDF A4 |
| Laporan | Kapan saja | Excel + PDF |

- Developer wajib minta contoh fisik/scan form kuning & ungu sebelum mulai.
- Default yang dikerjakan = **PDF A4** (printer laser/inkjet biasa) — ini yang masuk harga.
- Jika ternyata butuh dot matrix rangkap (mis. Epson LX-310), hanya ukuran kertas & posisi kolom yang berubah — dibuat template kedua, disepakati sebagai revisi kecil maksimal 1 hari kerja, **bukan** change request mahal.
- Margin, header, nomor dokumen diatur dari halaman **setting**, tidak di-hardcode.

---

## 6. Barcode & Hardware

- Format barcode: **Code128**, isi = Cage ID. Label lokasi rak juga dicetak barcode (sekali cetak di awal).
- Scanner: mode **HID** — perangkat terbaca seperti keyboard, tidak perlu SDK/coding integrasi. Berlaku untuk semua opsi perangkat.
- Layar scan responsive, tombol besar, feedback jelas (hijau/merah + bunyi).
- Fallback tanpa scanner: input Cage ID manual (ketik) tetap harus tersedia.

### 6.1 Kendala Suhu Perangkat di Dalam Chamber
Chamber beroperasi di sekitar −18 s/d −25°C, sementara HP/tablet consumer rating operasi hanya 0–35°C. Penyebab kerusakan (urut dari paling sering):
1. **Kondensasi** — siklus keluar-masuk chamber menyebabkan uap air mengembun di dalam casing → korosi dalam 2–3 bulan.
2. **Baterai** — lithium drop drastis di bawah 0°C, bisa mati mendadak walau indikator masih 60%.
3. **Layar & touchscreen** — LCD/OLED lambat/ghosting; layar kapasitif tidak responsif dengan sarung tangan tebal.

### 6.2 Pilihan Perangkat (diputuskan pemilik, tidak mempengaruhi harga software)

| Opsi | Cara Kerja | Biaya Hardware | Konsekuensi |
|---|---|---|---|
| A. Scan di luar chamber | Perangkat menetap di ruang antara/meja pintu | Rp 0 tambahan | Konfirmasi lokasi delayed, akurasi bergantung ingatan driver |
| B. PDA rugged di forklift (**rekomendasi**) | Android rugged rating −20°C, dipasang permanen + charger 12V dari aki forklift | ± Rp 5–10 jt/unit (Chainway, Urovo, iData) | Tidak keluar-masuk chamber → tanpa siklus kondensasi; selalu dialiri listrik → baterai hangat; tombol trigger fisik → bisa dipakai bersarung tangan |
| C. Perangkat freezer-grade | Zebra/Honeywell seri freezer, ada pemanas layar & jendela scanner | Rp 15–35 jt/unit | Overkill untuk skala ini |

Aturan wajib jika pakai opsi B/C: perangkat tidak boleh keluar-masuk chamber setiap hari; jika harus dikeluarkan, diamkan ±20 menit di ruang antara atau masukkan kantong kedap.

### 6.3 Label Barcode (kritikal — sering jadi penyebab sistem gagal dipakai)
- Sticker thermal biasa lepas & tulisan hilang di suhu beku dan kena embun.
- Wajib label **freezer-grade** (adhesive suhu rendah + bahan sintetis/polypropylene), atau tag plastik gantung yang bisa dipakai ulang.
- Uji dulu: tempel 5 label, biarkan 1 minggu di chamber, cek masih menempel & terbaca scanner.
- Ini urusan pengadaan, bukan tanggung jawab developer — tapi kesalahan pemilihan label membuat seluruh fitur scan percuma.

### 6.4 Jaringan di Dalam Chamber
- Chamber = kotak logam berinsulasi + rak besi penuh → WiFi dari luar hampir pasti tidak tembus.
- Wajib pasang access point di dalam chamber (± Rp 1–2 jt, model tahan dingin atau dalam enclosure). Cek sinyal di titik terjauh sebelum go-live.
- **Mode offline TIDAK masuk scope v1** — bisa menambah Rp 4–6 jt ke biaya developer, jauh lebih mahal dari satu access point.
- Yang perlu disiapkan developer: jika koneksi putus saat scan, tampilkan pesan jelas dan cegah data tersimpan dobel saat driver menekan ulang.

---

## 7. Struktur Data (Acuan)

```
users (id, nama, username, password, role)
customers (id, kode, nama, alamat, npwp, pic, telp)
products (id, kode, deskripsi, brand, tipe, berat_per_dus, uom, customer_id)
pallet_types (id, nama, tare_kg)
locations (id, kode, chamber, baris, level, kapasitas, status)
rate_cards (id, customer_id, product_id?, metode, tarif, minimum, biaya_handling)
inbound_orders (id, no, customer_id, supplier, tanggal, container_no, asn_no, status)
cages (id, cage_id, barcode, inbound_id, product_id, customer_id,
       jumlah_dus_awal, jumlah_dus_sisa, pallet_type_id, gross_kg, tare_kg, net_kg,
       lot_no, expiry_date, location_id,
       status[PENDING|STORED|PARTIAL|PICKED|OUT], tgl_masuk, tgl_keluar)
outbound_orders (id, no, customer_id, tanggal, tujuan, no_kendaraan, status)
outbound_lines (id, outbound_id, product_id, qty_diminta, uom)
picks (id, outbound_id, cage_id, dus_rencana, dus_aktual, net_kg_keluar,
       gross_kg_sisa, net_kg_sisa, picked_by, picked_at,
       gateout_by, gateout_at, alasan_override)
stock_movements (id, cage_id, tipe[IN|OUT|ADJUST], dus, net_kg,
                 tanggal, ref_type, ref_id, user_id)   -- dasar hitungan invoice
billing_periods (id, cage_id, periode_ke, tgl_mulai, tgl_selesai,
                 tarif, invoice_id, status)             -- siklus 30 hari per cage
invoices (id, no, customer_id, periode_awal, periode_akhir, metode, subtotal, ppn, total, status)
invoice_lines (id, invoice_id, deskripsi, qty, satuan, tarif, jumlah)
activity_logs (id, user_id, aksi, tabel, record_id, waktu)
```

> **[Revisi P0 Item 1-4, 2026-09-22, disetujui user]** Skema di atas adalah spek ORIGINAL (v1.2) dan sudah tidak 100% cocok dengan kode berjalan — 4 revisi P0 mengubahnya:
> - **Item 1 & 2** (identitas cage + barcode Code128): `cages.cage_id`/`cages.barcode` **dihapus**, pindah ke tabel baru `cage_assets (id, kode, barcode, pallet_type_id, nomor_lama)`. `cages` dapat FK baru `cage_asset_id`. `pallet_types` dapat kolom `letter_prefix` (huruf jenis palet, dasar format kode `{letter_prefix}-{4 digit}`). Satu cage_asset dipakai ulang lintas banyak siklus inbound, tidak dibuat ulang tiap inbound.
> - **Item 4** (Master Pricing Type): `rate_cards.metode` (enum) **diganti** `rate_cards.pricing_type_id` (FK ke tabel baru `pricing_types (id, nama, unit, billing_basis, minimum_hari)`, admin-extensible).
> - **Item 3** (billing bulan kalender rolling): `billing_periods.periode_ke` **dihapus** (bukan lagi siklus 30 hari per cage) — `tgl_mulai`/`tgl_selesai` sekarang mencerminkan rentang bulan-penuh atau sisa-hari yang ditagih di baris itu, dihitung rolling dari `cages.tgl_masuk` (kolom cursor baru `cages.tgl_tertagih_sampai` melacak progres tagih per cage).
>
> Detail lengkap & rasional tiap perubahan ada di `RULES.md` §7 dan `docs/development/AGENTS-developer-A.md`/`docs/development/AGENTS-developer-B.md`. Kalau butuh skema PERSIS yang sedang berjalan, cek migration terbaru di `database/migrations/`, jangan andalkan blok kode di atas.

---

## 8. Daftar Layar (± 18 layar)

1. Login
2. Dashboard
3. Master Customer
4. Master Produk
5. Master Jenis Palet
6. Master Lokasi (+ import CSV)
7. Master Tarif
8. Master User
9. Inbound Order (list + form)
10. Layar Penimbangan & Buat Cage
11. Cetak Label Cage
12. Layar Scan Putaway (mobile)
13. Outbound Order (list + form)
14. Pick List + FIFO (dengan tombol override)
15. Layar Scan Pick (mobile)
16. Layar Scan Gate-Out (mobile)
17. Laporan (stock by location, inbound, outbound, aging, okupansi, movement)
18. Invoicing (list, generate, cetak)

---

## 9. Teknologi & Non-Functional Requirements

- **Stack disarankan:** Laravel 11 + Filament (admin panel siap pakai) + PostgreSQL/MySQL — pemilik sudah punya infrastruktur Laravel. Pakai library barcode & PDF yang sudah ada (jangan bikin dari nol).
- Hosting & domain disediakan pemilik — tidak dihitung di penawaran.
- Web responsive, jalan di Chrome desktop & Android.
- Backup database otomatis harian.
- Source code + database schema diserahkan penuh ke pemilik di akhir project (repo Git).
- Garansi bug fix **60 hari** setelah go-live, gratis.
- Training 1 sesi (2 jam) + panduan singkat 3–5 halaman.

---

## 10. Fase Kerja & Pembayaran

| Fase | Isi | Estimasi |
|---|---|---|
| Fase 1 | Master data, Inbound + label barcode, Putaway scan, Laporan Stock by Location | 3 minggu |
| Fase 2 | Outbound + FIFO, Scan pick, Scan gate-out, Surat Jalan, Laporan Inbound/Outbound | 3 minggu |
| Fase 3 | Invoicing, Tanda Terima, Aging, Dashboard, training & handover | 2 minggu |

**Total estimasi:** 8 minggu.

**Termin pembayaran (disarankan):** 30% di awal — 40% setelah demo Fase 2 jalan — 30% setelah go-live & training.

---

## 11. Asumsi

1. Satu cage = satu SKU + satu lot (tidak dicampur).
2. Satu lokasi = satu cage.
   - Pengambilan sebagian per dus **wajib** didukung; cage sisa balik ke lokasi semula dengan barcode & tanggal masuk yang sama.
   - Billing per palet memakai siklus 30 hari dari tanggal masuk cage, bukan bulan kalender.
3. Volume: ± 50–150 cage/hari masuk-keluar, ± 5.000 lokasi rak, ± 15 user.
4. Berat diinput manual dari display timbangan (tidak ada koneksi ke timbangan).
5. FIFO dihitung berdasarkan tanggal masuk, per kombinasi customer + SKU.
6. Satu gudang, tanpa transfer antar gudang.
7. Bahasa aplikasi: Indonesia (atau bilingual, ditentukan pemilik).

---

## 12. Pertanyaan Terbuka (Perlu Dijawab Sebelum Mulai)

> *Sudah dijawab: partial pick per dus = YA. Billing per palet = siklus 30 hari dari tanggal masuk.*

1. FIFO atau FEFO — urutan berdasarkan tanggal masuk, atau tanggal expiry terdekat?
2. Printer form kuning & ungu: dot matrix (kertas rangkap) atau printer biasa? Perlu foto contoh form terisi. Sementara developer kerjakan versi A4 dulu.
3. Biaya handling in/out (bongkar muat) — masuk invoice atau tidak?
4. PPN 11% dihitung di invoice atau invoice tanpa pajak?
5. Cage sisa dari partial pick — boleh dikonsolidasi dengan cage lain (SKU & lot sama), atau dibiarkan berdiri sendiri? (Saran: v1 dibiarkan sendiri, konsolidasi masuk fase berikutnya.)
6. Stock status selain Normal apa saja yang dipakai (Hold, Damaged, Quarantine)?
7. Jumlah lokasi rak & format kodenya — sudah ada daftar Excel-nya?
8. Apakah sistem lama masih dipakai dan perlu migrasi stock awal (opening balance)?
9. Suhu chamber berapa derajat, dan ada berapa chamber?
10. Ada ruang antara/anteroom sebelum masuk chamber? (menentukan opsi A vs B hardware)
11. Berapa lama driver di dalam chamber per sesi, dan berapa kali keluar-masuk per hari?
12. Sinyal WiFi di dalam chamber sudah ada atau belum? Perlu tes di titik rak terjauh.
13. Label barcode pakai sticker freezer-grade atau tag plastik gantung? Siapa yang pengadaan?

---

## 13. Kriteria Penerimaan (Acceptance Checklist)

Sistem dianggap selesai jika semua ini bisa didemokan:

- [ ] Input inbound 1 container → generate 20 cage → cetak label barcode
- [ ] Auto-deduct tare berjalan benar untuk 2 jenis palet
- [ ] Scan putaway dari perangkat di area gudang → lokasi terupdate
- [ ] Sinyal jaringan diuji di titik rak terjauh di dalam chamber sebelum go-live
- [ ] Label uji tetap menempel & terbaca setelah 1 minggu di chamber
- [ ] Scan ditekan dua kali karena koneksi lambat → data tidak tersimpan dobel
- [ ] Laporan Stock by Location sama isinya dengan hitungan fisik
- [ ] Buat outbound order → FIFO memilih cage tertua secara otomatis
- [ ] Order 3,5 ton → cage terakhir keluar sebagian, sisa ditimbang ulang & balik ke lokasi semula dengan barcode dan tanggal masuk yang sama
- [ ] Cage sisa muncul paling atas di FIFO order berikutnya
- [ ] Scan cage salah → sistem menolak
- [ ] Scan gate-out → stock berkurang, lokasi kosong
- [ ] Cetak Tanda Terima & Surat Jalan sesuai form
- [ ] Invoice per palet: cage masuk 5 Mei ditagih periode 5 Mei–3 Juni, dan tertagih lagi otomatis pada 4 Juni
- [ ] Invoice per kg: satu cage yang keluar 3 kali menghasilkan 3 baris dengan jumlah hari berbeda
- [ ] Export semua laporan ke Excel & PDF
- [ ] Source code diserahkan & bisa dijalankan di server pemilik

---

## 14. Risiko & Catatan Kritis

| Risiko | Mitigasi |
|---|---|
| Label barcode lepas/rusak akibat suhu beku | Wajib label freezer-grade, uji 1 minggu sebelum go-live (tanggung jawab pengadaan) |
| WiFi tidak tembus chamber | Wajib access point di dalam chamber, tes sinyal di titik terjauh |
| Perangkat scan rusak akibat kondensasi/baterai | Rekomendasi opsi B (PDA rugged menetap di forklift) |
| Data dobel akibat scan berulang saat koneksi lambat | Idempotency handling di layar scan (bagian dari scope developer) |
| Kesalahan asumsi bentuk form Tanda Terima/Surat Jalan | Developer wajib minta contoh fisik/scan sebelum mulai desain layout |
| Scope creep dari fitur di luar daftar "masuk scope" | Ditegaskan sebagai change request terpisah, dikuotasi ulang |

## Revisi akses PDA tahap 4–5 — 19 Oktober 2026

Supervisor dapat mengatur PIN personal 6 digit pada akun Forklift. Mode PDA
menampilkan nama operator. Login PIN memakai username, akun aktif, hash PIN,
pembatasan percobaan dan sesi shift yang sama; password tetap menjadi alternatif.
Pergantian operator harus online dan menunggu antrean tersinkron serta seluruh
tugas operator sebelumnya selesai/dilaporkan. Kiriman tidak berpindah akun.

Operator dapat menyimpan Lapor Kendala secara offline dengan alasan dan
pernyataan barang belum diambil. Setelah sinkron, laporan terlihat di Pick List
(Admin/Supervisor), termasuk cage, pelapor dan waktu. Laporan tidak mengubah
stok; tugas ditahan sampai Ganti Cage atau Selesaikan Kendala dengan catatan.
Forklift tidak diberi hak override FIFO. Retry memakai ID yang sama agar laporan
hanya tercatat sekali. Data laporan bertahan ketika pick yang selesai ditangani
kemudian dihapus saat regenerasi.

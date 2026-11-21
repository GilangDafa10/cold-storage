# Pembagian Kerja — Tim 2 Developer

Acuan: *Spesifikasi Sistem Cold Storage WMS v1.2* + `docs/product/prd.md` + `docs/product/system-flow.md`

---

## 1. Prinsip Pembagian

- Dipecah **per domain modul** (bukan backend-vs-frontend), supaya masing-masing orang pegang penuh 1 alur dari DB → logic → UI → cetak. Ini mengurangi bolak-balik komunikasi karena satu orang paham konteks bisnisnya secara utuh.
- **Fase 0 (pondasi) dikerjakan berdua**, karena semua modul bergantung padanya: struktur project Laravel+Filament, auth & role, skema DB inti, komponen scan barcode (HID) yang dipakai di 3 layar berbeda.
- Split mengikuti garis ketergantungan data: **Developer A** pegang sisi "barang & lokasi" (Inbound → Putaway → Stock), **Developer B** pegang sisi "keluar & uang" (Outbound → Invoicing) plus Laporan/Dashboard yang menarik data dari kerja A.
- Setiap fase (dari `docs/product/prd.md` bagian 10) tetap jadi checkpoint demo bersama — bukan dikerjakan sendiri-sendiri lalu digabung di akhir.

---

## 2. Fase 0 — Pondasi Bersama (sebelum Fase 1, ±2–3 hari)

Dikerjakan berdua, karena jadi fondasi kedua developer:

- [ ] Setup project Laravel 11 + Filament + DB (PostgreSQL/MySQL)
- [ ] Struktur tabel inti sesuai `docs/product/prd.md` bagian 7 (users, customers, products, pallet_types, locations, rate_cards, cages)
- [ ] Auth + role (Admin, Supervisor, Forklift Driver, Gate/Security) + middleware akses per layar
- [ ] Komponen scan barcode HID reusable (input capture + validasi + feedback hijau/merah/bunyi) — dipakai ulang di Putaway, Pick, Gate-Out
- [ ] State machine status cage (`PENDING → STORED → PARTIAL/PICKED → OUT`) sebagai satu source of truth
- [ ] Sepakati konvensi kode: penamaan Cage ID, format Code128, layout PDF dasar (A4)

---

## 3. Pembagian Modul per Orang

### Developer A — "Barang Masuk & Lokasi"
| Layar (dari daftar 18 layar) | Modul |
|---|---|
| 3. Master Customer | Master Data (bagian barang) |
| 4. Master Produk | Master Data |
| 5. Master Jenis Palet | Master Data |
| 6. Master Lokasi (+ import CSV) | Master Data |
| 9. Inbound Order (list + form) | Inbound |
| 10. Layar Penimbangan & Buat Cage | Inbound |
| 11. Cetak Label Cage | Inbound |
| 12. Layar Scan Putaway (mobile) | Putaway |

**Tanggung jawab logic kunci:**
- Auto-deduct tare palet saat penimbangan
- Generate Cage ID + barcode Code128
- Algoritma saran lokasi kosong (terdekat, kelompokkan per customer+SKU)
- Cetak Tanda Terima + Laporan Inbound
- Validasi alasan wajib saat lokasi putaway ≠ saran sistem

### Developer B — "Barang Keluar & Uang"
| Layar (dari daftar 18 layar) | Modul |
|---|---|
| 7. Master Tarif | Master Data (bagian tarif) |
| 8. Master User | Master Data |
| 13. Outbound Order (list + form) | Outbound |
| 14. Pick List + FIFO (dengan tombol override) | Outbound |
| 15. Layar Scan Pick (mobile) | Outbound |
| 16. Layar Scan Gate-Out (mobile) | Outbound |
| 18. Invoicing (list, generate, cetak) | Invoicing |

**Tanggung jawab logic kunci:**
- Algoritma FIFO per kombinasi customer + SKU
- **Partial pick**: timbang ulang cage sisa, kembalikan ke lokasi semula dengan Cage ID/barcode/tanggal masuk yang **tetap**, prioritas FIFO teratas untuk cage sisa
- Stock movement log per baris keluar (dasar invoice per kg)
- Perhitungan periode 30 hari non-kalender + generate invoice bulanan
- Cetak Surat Jalan + Invoice PDF

### Bersama (Layar 1, 2, 17)
| Layar | Kenapa dikerjakan bersama |
|---|---|
| 1. Login | Bagian dari Fase 0 |
| 2. Dashboard | Menarik data dari kedua sisi (okupansi, inbound/outbound hari ini, expiry) — dikerjakan setelah modul masing-masing selesai, ringan |
| 17. Laporan | Stock by Location & Aging (dari data A) + Laporan Outbound & Movement (dari data B) — dipecah lagi per sub-laporan sesuai sumber datanya, atau salah satu pegang seluruh modul Laporan di akhir Fase 2 sebagai "cleanup task" |

---

## 4. Pemetaan ke 3 Fase Kerja (dari PRD)

| Fase | Developer A | Developer B |
|---|---|---|
| **Fase 1** (3 minggu) | Master data (Customer, Produk, Palet, Lokasi) → Inbound lengkap → Cetak Label → Scan Putaway → Laporan Stock by Location | Master data (Tarif, User) → bantu setup rate card & role → mulai kerangka Outbound Order (form only, karena FIFO baru bisa jalan setelah ada stock dari A) |
| **Fase 2** (3 minggu) | Support/bugfix Inbound-Putaway dari hasil demo Fase 1 → mulai bantu Laporan Inbound/Outbound | FIFO + Partial Pick + Scan Pick + Scan Gate-Out + Surat Jalan + Laporan Outbound |
| **Fase 3** (2 minggu) | Laporan Aging + Dashboard (bagian okupansi & stock) | Invoicing lengkap (generate, cetak, piutang) + Tanda Terima |
| Keduanya | Training bareng, dokumentasi, UAT terhadap Checklist Penerimaan (`docs/product/prd.md` bagian 13) |

> Catatan: di Fase 1, Developer B tidak menganggur — form Outbound Order & Master Tarif tidak butuh data stock nyata untuk dikerjakan, baru FIFO-nya yang perlu menunggu ada cage `STORED` dari Fase 1 A. Susun urutan task B: Master Tarif/User dulu → kerangka Outbound Order/Pick List UI → baru sambungkan ke FIFO begitu Inbound-Putaway A jalan (biasanya minggu ke-2–3 Fase 1).

---

## 5. Dependency Antar Fitur A & B (Siapa Nunggu Siapa)

### 5.1 Diagram Alur Ketergantungan

```mermaid
flowchart TD
    subgraph DEV_A["Developer A — Barang Masuk & Lokasi"]
        A1[Master Data: Customer, Produk,<br/>Jenis Palet, Lokasi]
        A2[Inbound Order + Penimbangan]
        A3[Generate Cage ID + Barcode]
        A4[Scan Putaway]
        A5[Cage status STORED]
    end

    subgraph DEV_B["Developer B — Barang Keluar & Uang"]
        B1[Master Data: Tarif, User]
        B2[Form Outbound Order<br/>UI saja]
        B3[FIFO otomatis]
        B4[Pick List]
        B5[Scan Pick]
        B6[Scan Gate-Out]
        B7[Partial Pick + timbang ulang]
        B8[stock_movements]
        B9[Invoicing per palet & per kg]
    end

    A1 --> A2 --> A3 --> A4 --> A5
    A5 -.->|wajib nunggu ada cage STORED| B3
    A3 -.->|barcode sudah ada| B5
    B3 --> B4 --> B5 --> B6
    B6 --> B7
    B7 --> B8
    A5 -.->|butuh tgl_masuk cage valid| B9
    B8 --> B9
    B1 -.->|independen, bisa dari hari 1| B2
    B2 -.->|logic-nya nunggu B3| B3
```

### 5.2 Yang B **Tidak Bisa Mulai** Sebelum A Selesai

| Fitur B | Nunggu apa dari A | Kenapa |
|---|---|---|
| FIFO otomatis | Inbound + Putaway sudah menghasilkan cage `STORED` | FIFO memilih dari cage nyata (tanggal masuk, lokasi, SKU); tanpa itu tidak ada yang bisa dipilih |
| Pick List | Sama seperti FIFO | Pick list ditarik dari hasil FIFO |
| Scan Pick | Cage sudah punya barcode Code128 dari Inbound | Barcode digenerate saat inbound, bukan saat outbound |
| Scan Gate-Out | Scan Pick sudah jalan (status `PICKED`) | Urutan status: `STORED → PICKED → OUT` |
| Partial pick (timbang ulang) | Struktur tabel `cages` dari A sudah fix (net_kg, location_id, tare) | B menulis ulang field yang sama, harus tahu skemanya |
| Invoicing per palet (siklus 30 hari) | Cage `STORED` dengan `tgl_masuk` valid | Periode dihitung dari tanggal masuk cage, data milik A |
| Invoicing per kg | Stock movement log terisi (proses outbound B sendiri) | Ini dependency internal B, bukan ke A |

### 5.3 Yang **Tidak Saling Tunggu** (Bisa Paralel Penuh)

- Master Data: Customer/Produk/Palet/Lokasi (A) vs Tarif/User (B) — beda tabel, tidak saling sentuh.
- Form/UI Outbound Order (B) — input customer, tujuan, no. kendaraan, baris SKU+jumlah bisa dibangun duluan; yang nunggu A cuma **logic FIFO-nya**, bukan tampilannya.
- Cetak Label Cage & Tanda Terima (A) vs Cetak Surat Jalan & Invoice (B) — beda dokumen, cukup sepakat 1 base template PDF di Fase 0.

### 5.4 Yang Justru **A Menunggu B** (kebalikannya)

- Laporan Aging Stock & Kartu Stock/Movement (dipegang A) baru bisa diuji lengkap setelah B mulai menulis `stock_movements` tipe `OUT`. Kalau A kerjakan laporan ini di awal Fase 1, ujinya baru bisa pakai data `IN` — perlu testing ulang begitu B jalan di Fase 2.

### 5.5 Implikasi ke Timeline

- **Minggu 1–2 Fase 1:** B kerja hal yang independen dulu — Master Tarif, Master User, dan form UI Outbound Order (tanpa logic FIFO).
- **Minggu 2–3 Fase 1:** begitu A sudah punya cage `STORED` pertama (dari demo internal, bukan nunggu Fase 1 selesai total), B mulai sambungkan FIFO ke data nyata.
- **Fase 2:** urutan kerja B mengikuti urutan status cage — FIFO → Pick List → Scan Pick → Scan Gate-Out → Partial Pick, tidak bisa dibalik urutannya karena masing-masing bergantung pada status hasil langkah sebelumnya.
- **Fase 3:** Invoicing B baru bisa diuji dengan data penuh setelah ada cage yang benar-benar melewati siklus 30 hari — kalau perlu, pakai data dummy dengan tanggal masuk mundur untuk testing lebih awal, jangan tunggu data real 30 hari berjalan.

---

## 6. Titik Integrasi yang Wajib Disinkronkan

Ini bagian rawan bug kalau dikerjakan terpisah tanpa koordinasi — sepakati kontraknya di awal, sebelum masing-masing mulai coding modulnya:

1. **Struktur tabel `cages`** — status enum, field yang dipakai kedua sisi (net_kg, location_id, tgl_masuk). Jangan diubah sepihak.
2. **Komponen scan barcode** — satu implementasi dipakai di 3 layar (Putaway oleh A, Pick & Gate-Out oleh B). Dibuat sekali di Fase 0, jangan duplikat.
3. **`stock_movements`** — A menulis saat inbound (tipe `IN`), B menulis saat outbound/partial (tipe `OUT`). Format baris harus konsisten karena jadi dasar Invoicing (B) dan Kartu Stock (laporan bersama).
4. **Cage sisa partial pick** — tanggung jawab B secara fungsi, tapi field lokasi & barcode yang dipakai adalah struktur data buatan A (dari Inbound). Pastikan A tahu field ini tidak boleh berubah/reset saat partial pick terjadi.
5. **Layout PDF/print** — sepakati satu base template (margin, header, kop) di Fase 0 supaya Label Cage (A), Tanda Terima (A), Surat Jalan (B), dan Invoice (B) konsisten.

---

## 7. Non-Coding Task (dibagi rata, bukan per modul)

| Task | PIC |
|---|---|
| Minta contoh fisik/scan form kuning & ungu ke pemilik | Siapa yang lebih dulu available |
| Uji label freezer-grade 1 minggu di chamber | Koordinasi dengan pemilik (bukan tanggung jawab dev, tapi perlu ada yang follow up) |
| Uji sinyal WiFi titik terjauh chamber | Bergiliran / berdua saat kunjungan lokasi |
| Demo tiap akhir fase ke pemilik | Berdua, masing-masing presentasikan modulnya |
| UAT terhadap Acceptance Checklist | Berdua, saling uji modul rekan (cross-check) |
| Dokumentasi & panduan 3–5 halaman | Dibagi per modul, digabung 1 orang di akhir |

---

## 8. Kenapa Split Ini (Bukan Alternatif Lain)

- **Bukan split backend/frontend** — karena modul di sini kecil-kecil (18 layar) dan saling terhubung erat lewat state cage; split layer malah bikin dua orang selalu nunggu satu sama lain di tiap fitur.
- **Bukan split per fase (A kerja Fase 1, B kerja Fase 2)** — karena Fase 2 (Outbound) butuh Fase 1 (Inbound) selesai duluan, jadi B akan menganggur 3 minggu pertama. Split per modul memungkinkan B mulai kerja paralel dari minggu 1 (master data + kerangka UI Outbound) walau logic intinya baru nyambung belakangan.
- **A vs B dipisah di titik "barang masuk ke gudang" vs "barang keluar + uang"** — ini pemisahan tanggung jawab paling natural karena keduanya adalah dua "separuh siklus hidup cage" yang jelas batasnya di status `STORED`.

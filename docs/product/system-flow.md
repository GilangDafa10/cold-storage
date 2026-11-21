# System Flow — WMS Cold Storage v1.2

Sumber: *Spesifikasi Sistem Cold Storage WMS v1.2* (19 Agustus 2026)

---

## 1. Peta Alur Besar (High-Level)

```mermaid
flowchart LR
    A[Inbound<br/>Terima Barang] --> B[Putaway & Verifikasi<br/>Scan Lokasi]
    B --> C[Stock Real-time<br/>per Lokasi/Customer/SKU/Lot]
    C --> D[Outbound<br/>FIFO + Partial Pick]
    D --> E[Invoicing<br/>per Palet / per Kg]
    C --> F[Laporan & Dashboard]
    D --> F
    E --> F
```

Empat modul inti: **Inbound → Putaway → Outbound → Invoicing**, dengan Stock & Laporan sebagai lapisan yang selalu diperbarui di setiap tahap.

---

## 2. Alur Inbound (Barang Masuk)

```mermaid
flowchart TD
    A1[Admin buat Inbound Order<br/>customer, supplier, tanggal, container/lot, ASN] --> A2[Barang dibongkar,<br/>disusun ke cage]
    A2 --> A3[Layar Penimbangan per cage:<br/>pilih SKU, jumlah dus, jenis palet]
    A3 --> A4[Input berat kotor gross]
    A4 --> A5[Sistem auto-deduct tare<br/>net = gross - tare]
    A5 --> A6[Input lot number, expiry date,<br/>status stock Normal/Hold/Damaged]
    A6 --> A7[Sistem generate Cage ID unik<br/>+ barcode Code128]
    A7 --> A8[Cetak Label Cage]
    A8 --> A9[Sistem sarankan lokasi kosong<br/>terdekat, kelompokkan per customer+SKU]
    A9 --> A10[Cetak Tanda Terima<br/>+ Laporan Inbound]
    A10 --> B1[Lanjut ke Putaway]
```

---

## 3. Alur Putaway & Verifikasi (Scan)

```mermaid
flowchart TD
    B1[Driver buka layar mobile:<br/>daftar cage menunggu + lokasi disarankan] --> B2[Driver taruh cage di lokasi]
    B2 --> B3[Scan barcode cage]
    B3 --> B4[Scan/pilih barcode lokasi]
    B4 --> B5{Lokasi = saran sistem?}
    B5 -->|Ya| B6[Simpan]
    B5 -->|Tidak| B7[Wajib isi alasan:<br/>lokasi penuh / rusak / lainnya]
    B7 --> B6
    B6 --> B8[Status cage → STORED<br/>Lokasi → terisi]
    B8 --> C1[Stock real-time terupdate]
```

---

## 4. Alur Outbound (Barang Keluar) — termasuk Partial Pick

```mermaid
flowchart TD
    C1[Admin buat Outbound Order:<br/>customer, tujuan, no. kendaraan] --> C2[Tambah baris: SKU + jumlah<br/>dus/kg/ton]
    C2 --> C3[Sistem pilih cage FIFO<br/>tanggal masuk paling awal, per customer+SKU]
    C3 --> C4[Generate Pick List:<br/>no. cage, lokasi, jumlah dus, berat]
    C4 --> C5{Admin override cage?}
    C5 -->|Ya| C6[Wajib isi alasan]
    C5 -->|Tidak| C7[Driver buka Pick List mobile]
    C6 --> C7
    C7 --> C8[Driver ambil cage → scan barcode]
    C8 --> C9{Barcode cocok?}
    C9 -->|Salah| C10[Alarm merah, tidak bisa lanjut]
    C9 -->|Benar| C11[Centang hijau, status PICKED]
    C11 --> C12{Cage penuh atau sebagian?}
    C12 -->|Penuh, semua dus terambil| C13[Status cage → OUT<br/>Lokasi kosong]
    C12 -->|Sebagian - Partial Pick| C14[Driver input jumlah dus aktual diambil]
    C14 --> C15[Cage sisa ditimbang ulang:<br/>gross baru → net baru = gross baru - tare]
    C15 --> C16[Cage sisa kembali ke lokasi semula<br/>Cage ID & barcode sama, tanggal masuk TETAP lama]
    C16 --> C17[Cage sisa jadi prioritas FIFO<br/>teratas untuk order berikutnya]
    C17 --> C18[Tercatat di stock movement log:<br/>cage, dus keluar, berat keluar, tanggal, user]
    C13 --> C19
    C18 --> C19[Di pintu keluar: security/admin<br/>scan ulang barcode cage]
    C19 --> C20{Barcode cocok?}
    C20 -->|Salah| C10
    C20 -->|Benar| C21[Status → OUT, lokasi kosong,<br/>stock berkurang]
    C21 --> C22[Cetak Surat Jalan<br/>+ Laporan Outbound]
    C22 --> D1[Data masuk ke Invoicing]
```

**Catatan kritikal partial pick:** tanggal masuk cage sisa TIDAK berubah — ini menjaga urutan FIFO dan menjadi dasar perhitungan hari simpan untuk billing per kg.

---

## 5. Alur Invoicing

```mermaid
flowchart TD
    D1[Stock movement log<br/>+ billing_periods per cage] --> D2{Metode tagih customer?}
    D2 -->|Per Palet/Periode 30 hari| D3[Hitung periode 30 hari<br/>dari tanggal masuk cage<br/>bukan bulan kalender]
    D2 -->|Per Kg/Hari| D4[Saat barang keluar:<br/>berat keluar x hari simpan x tarif]
    D2 -->|Per Kg/Periode| D5[Setiap bulan:<br/>berat bersih x jumlah periode 30 hari x tarif]
    D3 --> D6{Cage keluar di tengah periode?}
    D6 -->|Ya| D7[Tetap tertagih 1 periode penuh<br/>tidak ada refund]
    D6 -->|Tidak, lewat hari ke-30| D8[Periode baru tertagih penuh<br/>tidak diprorata]
    D4 --> D9{Partial pick berkali-kali?}
    D9 -->|Ya| D10[Tiap baris movement dihitung sendiri:<br/>1 cage keluar 3x = 3 baris tagihan<br/>dengan jumlah hari berbeda]
    D7 --> D11[Admin klik Generate Invoice Bulanan]
    D8 --> D11
    D10 --> D11
    D5 --> D11
    D11 --> D12[Sistem tarik semua stock customer<br/>di periode itu, hitung otomatis]
    D12 --> D13[Supervisor menyesuaikan baris manual Draft<br/>Admin tidak mengubah tarif atau nominal baris]
    D13 --> D14[Nomor invoice otomatis<br/>Status: Draft → Terbit → Lunas]
    D14 --> D15[Cetak Invoice PDF A4<br/>dengan kop perusahaan]
    D15 --> D16[Laporan Piutang<br/>invoice belum lunas per customer]
```

---

## 6. Alur Data Barcode & Scanner (Lintas Modul)

```mermaid
flowchart LR
    S1[Scanner mode HID<br/>terbaca seperti keyboard] --> S2[Ketik otomatis ke<br/>kolom input aktif]
    S2 --> S3{Kolom sesuai konteks?}
    S3 -->|Scan Putaway| S4[Validasi cage + lokasi]
    S3 -->|Scan Pick| S5[Validasi cage vs pick list]
    S3 -->|Scan Gate-Out| S6[Validasi cage vs order outbound]
    S4 --> S7{Cocok?}
    S5 --> S7
    S6 --> S7
    S7 -->|Ya| S8[Feedback hijau + bunyi]
    S7 -->|Tidak| S9[Feedback merah + bunyi, blok proses]
    S1 -.->|fallback jika scanner tidak ada| S10[Input manual Cage ID]
```

**Penanganan koneksi putus:** jika scan double-tap karena jaringan lambat, sistem harus mencegah data tersimpan dobel (idempotency check di layar scan).

---

## 7. Status Lifecycle Cage

```mermaid
stateDiagram-v2
    [*] --> PENDING: Inbound selesai ditimbang
    PENDING --> STORED: Putaway scan berhasil
    STORED --> PARTIAL: Sebagian dus diambil
    PARTIAL --> PARTIAL: Diambil lagi sebagian, siklus berulang
    STORED --> PICKED: Semua dus diambil, siap gate-out
    PARTIAL --> PICKED: Sisa dus terakhir habis, menunggu gate-out
    PICKED --> OUT: Scan gate-out berhasil
    OUT --> [*]
```

---

Revisi 19 Oktober 2026: titik lantai memakai kamar–baris–kolom; posisi tumpukan
berasal dari urutan peletakan. Cage PICKED sudah meninggalkan tumpukan, tetapi
tanggal keluar untuk billing tetap menunggu gate-out. Waktu keluar aktual dan
waktu pencatatan dipisahkan. Tagihan pelanggan yang masih punya pick belum
gate-out atau tinjauan invoice tertunda diblokir.

## 8. Ringkasan Role vs Layar Akses

| Role | Layar yang bisa diakses |
|---|---|
| Supervisor/Owner | Semua layar (termasuk tarif, invoice, hapus data) |
| Admin | Semua layar kecuali setting user & tarif |
| Forklift Driver | Layar Scan Putaway (mobile), Layar Scan Pick (mobile) |
| Gate/Security | Layar Scan Gate-Out (mobile) |

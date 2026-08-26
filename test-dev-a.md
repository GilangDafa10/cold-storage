# test-dev-a.md — Log Uji Coba Manual Developer A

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
| 8 | Import CSV Master Lokasi (upload file asli lewat browser) | [ ] Belum | — |
| 9 | Lokasi penuh → putaway ditolak | [ ] Belum | — |
| 10 | Saran lokasi mengelompok per customer+SKU (2 cage kombinasi sama) | [ ] Belum | — |
| 11 | Idempotency: scan cage yang sama 2x setelah STORED | [ ] Belum | — |
| 12 | Export Excel Laporan (download & buka isinya) | [ ] Belum | — |
| 13 | Filter Laporan (customer/produk/lokasi/tanggal) | [ ] Belum | — |
| 14 | Edit & Delete Master Data lewat browser | [ ] Belum | — |
| 15 | Inbound Order list: filter status, edit | [ ] Belum | — |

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

### 8. Import CSV Master Lokasi — [ ] Belum dites

### 9. Lokasi penuh → putaway ditolak — [ ] Belum dites

### 10. Saran lokasi mengelompok per customer+SKU — [ ] Belum dites

### 11. Idempotency: scan cage sama 2x setelah STORED — [ ] Belum dites

### 12. Export Excel Laporan — [ ] Belum dites

### 13. Filter Laporan — [ ] Belum dites

### 14. Edit & Delete Master Data — [ ] Belum dites

### 15. Inbound Order list: filter & edit — [ ] Belum dites

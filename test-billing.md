# Skrip Uji Manual Billing (Paket Billing v2, C10)

> Untuk diuji lewat browser di `https://intern.getcore.id/cold-storage`, login sebagai Supervisor.
> Nomor butir §18 spek v1.8 (no. 19–32) **tidak ada di repo** — skrip ini disusun dari perilaku yang
> diimplementasikan (aturan di `RULES.md` §7). Cocokkan tiap skenario dengan nomor butir §18 Anda,
> lalu centang. Angka uji banding penuh **Rp 4.404.000 (§18 no. 18) tidak terverifikasi** (sheet lama
> tidak tersedia); pengganti terbatasnya = fixture spek 9.3a, sudah otomatis di
> `tests/Feature/FixtureEmasSpekTest.php` (Rp 1.088.000 / Rp 1.208.000 — lulus).

Beri awalan `TEST` pada data yang Anda buat. Hari uji menentukan skenario mana yang bisa dijalankan:
**A–D bisa sekarang**, **E–H baru bisa setelah bulan tagihan berakhir** (mis. September baru bisa
di-generate mulai 1 Oktober 2026).

---

## A. Pratinjau Tagihan (kapan saja, tidak menyimpan apa pun)
- [ ] **Invoice → tab "Pratinjau Tagihan"**: tampil semua customer ber-tarif untuk bulan berjalan, tiap kartu punya status
      dan total perkiraan. Bulan berjalan berstatus **"Bulan belum berakhir"**.
- [ ] Ubah **Bulan Tagihan** ke bulan lalu dan filter **Pelanggan**: daftar menyesuaikan.
- [ ] Buka rincian baris (klik "N baris · subtotal …"): tiap baris punya deskripsi, qty, satuan, tarif, jumlah.
- [ ] Setelah dilihat, **Daftar Invoice tidak bertambah** (pratinjau tidak menyimpan).
- [ ] **Daftar Invoice → "Pratinjau Tagihan"** (tombol di atas tabel): panel hasil muncul di atas tabel, ada tombol **Tutup**.

## B. Penjaga Generate (KB8 dan R9)
- [ ] **Generate Invoice Bulanan** untuk **bulan berjalan** → notifikasi **"Generate ditolak — belum berakhir"**, tidak ada invoice baru.
- [ ] **Generate Semua Customer** untuk bulan berjalan → ringkasan "0 invoice dibuat, N ditolak".
- [ ] (Bila ada customer yang bulan sebelumnya belum di-generate) generate bulan berikutnya → ditolak dengan pesan yang
      **menyebut bulan yang harus di-generate lebih dulu**.

## C. Pricing type per cage (Penimbangan)
- [ ] **Master Data → Customer**: field **Pricing Type Default (Storage)** hanya menampilkan tipe yang sudah punya tarif customer itu.
- [ ] **Penimbangan**: pilih Inbound Order → kolom **Pricing Type** terisi otomatis dari default customer; bisa diganti per cage.
- [ ] Customer dengan **dua** tipe storage tanpa default: kolom wajib diisi; tidak bisa disimpan kosong.
- [ ] Cage tanpa tipe pada customer bertipe ganda (data lama): muncul **peringatan "belum punya pricing type"** di Pratinjau,
      dan cage itu tidak ditagih.

## D. Biaya transaksi (Inbound, Outbound, Plug In, Overtime)
- [ ] **Master Data → Jenis Tarif**: ada Inbound - Pallet, Outbound - Pallet, Plug In - Hour, Overtime - Hour (basis Transaksi, pemicu terisi).
- [ ] **Master Tarif**: buat tarif Plug In (mis. Rp 20.000/jam) dan Overtime (mis. Rp 50.000/jam) untuk customer uji. Tidak ada lagi kolom "Biaya Handling".
- [ ] **Inbound Order / Outbound Order**: isi **Plug In (jam)** `2,5` → Pratinjau menampilkan baris Plug In = **2,5 × tarif**.
- [ ] Isi jam `0` → tidak ada baris. Tarif **0** pada tarif yang ada → baris tetap muncul dengan Rp 0.
- [ ] Jam terisi tetapi **tarif belum dibuat** → peringatan "belum punya tarif".
- [ ] **Inbound**: satu baris per cage pada Inbound Order (mis. 3 cage = 3 baris).
- [ ] **Outbound**: pick berkali-kali pada cage yang sama dalam satu Outbound Order = **1 baris**; dua cage berbeda = 2 baris.

## E. Generate bulan yang sudah berakhir (mulai 1 Oktober 2026 untuk September)
- [ ] **Generate Semua Customer** untuk bulan yang berakhir → satu invoice **per customer** dengan **Referensi Tagihan** `{KODE}-{YYYYMM}`,
      **Tanggal Terbit = hari terakhir bulan** (Feb 28/29, Apr 30, Sep 30, …), **Jatuh Tempo = Tanggal Terbit**.
- [ ] Invoice memuat sewa **dan** biaya transaksi dalam **satu** invoice (metode "Tagihan Bulanan").
- [ ] **Generate ulang** bulan yang sama → "Tidak ada tagihan baru"; jumlah baris dan total **tidak berubah** (tidak ada tagihan dobel).
- [ ] Buka invoice → tab **Baris Tagihan**: kolom Cage terisi (tautan ke cage) untuk baris otomatis; baris manual "—".
- [ ] **Export Excel** di tab Baris Tagihan: 14 kolom (Tanggal, Referensi, Pallet No, Tipe, Lokasi, UOM, KG, Code, Pricing Type, Basis, Hari, Qty, Tarif, Jumlah).
- [ ] **Cetak PDF**: memuat Referensi Tagihan, tanggal terbit, dan lembar "Lembar N / …" sesuai Pengaturan.
- [ ] **Export e-Faktur** (setelah invoice Terbit): kolom Tanggal = tanggal terbit (akhir bulan), bukan tanggal generate.

## F. Aturan hitung (cocokkan dengan spek §9)
- [ ] **Basis Day**: cage tersimpan penuh sebulan → 1 baris "Simpan … × 30 hari" (September).
- [ ] Cage yang **gate-out** kurang dari 10 hari setelah masuk (dalam bulan tagihan) → baris keluar dihitung **10 hari** (minimum), bukan hari aktual.
- [ ] Cage yang keluar dua kali (partial) → **dua baris keluar** terpisah + baris simpan untuk kg yang tersisa.
- [ ] Cage yang sudah **di-pick tetapi belum gate-out** → masih dihitung tersimpan; baris keluar baru muncul setelah gate-out (tanggal keluar = tanggal gate-out).
- [ ] **Basis Month**: cage masuk 10 Mei, keluar 15 Juni (bila ada data): 1 bulan penuh + 6 hari sisa (tarif ÷ 30, tanpa minimum).

## G. Penguncian dan status
- [ ] Invoice **Draft**: tambah / ubah / hapus baris manual dan diskon berhasil; total dihitung ulang.
- [ ] Ubah status **Draft → Terbit**: baris, diskon, dan toggle PPN otomatis **terkunci** (tombol hilang, keterangan "baris terkunci").
- [ ] Login **Admin**: opsi status pada invoice Lunas hanya "Lunas" (tidak bisa mundur ke Draft).
- [ ] Login **Supervisor**: bisa membuka kembali Lunas → Draft.
- [ ] Draft → Lunas langsung (melompat) **tidak** ditawarkan.
- [ ] **Log Aktivitas** mencatat "Ubah Status Invoice".

## H. Item terlambat dan bulan berikutnya (KB7 / R10)
- [ ] Setelah invoice bulan M berstatus **Terbit**, buat Inbound Order **bertanggal bulan M** (tanggal bisa diisi manual) dengan cage.
- [ ] Generate bulan M lagi → **tidak mengubah** invoice Terbit; muncul peringatan bahwa tagihan baru masuk bulan berikutnya.
- [ ] Setelah bulan M+1 berakhir, generate M+1 → invoice M+1 memuat baris Inbound tadi **bertanggal bulan M**.
- [ ] Invoice bulan M yang Terbit **tidak berubah sama sekali** (jumlah baris dan total sama).

## Catatan hasil uji
Tulis nomor butir §18 yang sesuai di samping tiap skenario, dan catat yang gagal beserta pesannya
(nomor skenario, mis. "F baris 2", pesan yang muncul, tangkapan layar bila perlu).

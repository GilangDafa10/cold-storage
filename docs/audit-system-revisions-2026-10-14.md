# Revisi sistem audit 14 Oktober 2026

## Perubahan lokal

- Laporan Inbound (layar, Excel, PDF), Tanda Terima, serta berat masuk dashboard
  memakai movement IN per siklus cage. Fallback data tanpa IN: saldo net_kg +
  seluruh OUT tercatat. Data saldo stok tetap menggunakan net_kg saat ini.
- Tanda Terima menggunakan berat awal dan berat kotor awal (net awal + tare).
- Preview/generate mempertahankan aturan gate-out, minimum 10 hari bawaan,
  perhitungan per bulan dan ledger. Preview memberi peringatan ketika ada OUT
  yang sudah ditagih dengan rumus lama.
- Override memvalidasi role, customer/SKU, status Normal, stok tersedia setelah
  reservasi, dan pick yang belum terkonfirmasi. Qty rencana tidak diturunkan
  diam-diam. Manual expired/lintas kelompok tetap diizinkan dengan alasan dan
  log sesuai keputusan sebelumnya.
- Hitungan dan daftar stok expired terpisah sudah tersedia pada dashboard.
- Rangkap serta label lembar Tanda Terima dan Surat Jalan sudah aktif. Format
  badan dokumen yang ada dipertahankan; footer total Tanda Terima diselaraskan.

## Koreksi interpretasi temuan billing

Angka 30 kg x 15 hari = Rp67.500 belum cukup untuk menyimpulkan engine salah.
Jika 220 kg sudah ditagih melalui invoice lama, anti-dobel-tagih secara sengaja
menampilkan hanya tagihan simpan untuk 30 kg yang belum tercatat. Status
invoice serta ledger perlu diperiksa bersama movement dan gate-out.

Regresi lokal menggunakan masuk 250 kg pada 16 September 2026, pick 220 kg pada
23 September, sisa 30 kg, tarif Rp150/kg/hari:

| Kondisi | Perhitungan September |
| --- | --- |
| Belum gate-out, belum ditagih lama | 250 x 15 x 150 = Rp562.500 |
| Gate-out 25 September | 220 x 10 x 150 + 30 x 15 x 150 = Rp397.500 |
| Gate-out 2 Oktober | 250 x 15 x 150 = Rp562.500 |
| 220 kg sudah ditagih rumus lama | Preview pending 30 x 15 x 150 = Rp67.500; invoice lama tidak berubah |

Contoh Rp298.500 di audit memakai cut-off pick dan pengurangan sejak tanggal
keluar. Itu berbeda dari aturan final proyek: gate-out, hari inklusif,
minimum hari per baris keluar. Rumus bisnis tidak diganti berdasarkan contoh itu.

## Pemeriksaan di server setelah deployment

Jalankan dari folder aplikasi yang dilayani PM2. Command berikut read-only:

```sh
php artisan cold-storage:audit-billing A-0002 --month=2026-09 --json
```

Jika aset telah digunakan dalam beberapa siklus isi, command meminta
`--cycle=ID`. Jangan memilih siklus terbaru otomatis; gunakan siklus yang
dimaksud pada audit September. Hasil memuat movement IN/OUT, tanggal pick/gate,
tanggal keluar billing, penanda legacy, nomor/status invoice terkait, hasil
kalkulator sebelum penyaringan ledger, dan baris preview pending per siklus.

`calculated_lines_before_ledger` hanya bulan yang diminta. Preview pending
dapat memuat tunggakan bulan sebelumnya dan peringatan blokir urutan bulan.
Command tidak mengubah stok atau invoice. Command ini belum dijalankan terhadap
data A-0002 production pada pekerjaan lokal ini.

## Rekonsiliasi data lama di server

Pratinjau status inbound dan metadata FIFO kosong:

```sh
php artisan cold-storage:reconcile-legacy
```

Pratinjau juga kandidat Code kosong:

```sh
php artisan cold-storage:reconcile-legacy --codes
```

Setelah hasil pratinjau diperiksa, penerapan status/FIFO:

```sh
php artisan cold-storage:reconcile-legacy --apply
```

Jika Code lama ingin direkonstruksi memakai format aktif, lokasi tersimpan,
tanggal masuk, identitas aset dan qty awal:

```sh
php artisan cold-storage:reconcile-legacy --apply --codes
```

- Default selalu dry-run. --apply diperlukan untuk menyimpan.
- Order kosong tetap pada statusnya; order dengan PENDING menjadi Proses;
  seluruh cage yang sudah lewat PENDING menjadi Selesai.
- Snapshot FIFO asli dipertahankan. Mode snapshot/key lama yang valid dipakai
  terlebih dulu. Kalau mode asli tidak tersedia, gunakan pengaturan saat
  rekonsiliasi dan jelaskan sumber rekonstruksi pada alasan rekomendasi.
- Tidak mengarang bahwa pick lama dipilih karena paling atas. Alasan asli
  yang tidak tersedia ditandai secara eksplisit. Alasan override tersimpan
  tetap dapat ditelusuri.
- Code yang sudah terisi tidak ditimpa. Cage PENDING atau tanpa lokasi/aset
  lengkap dilewati. Code hasil rekonstruksi tidak mengubah barcode/kode aset.
- Tidak mengubah cage pilihan, qty pick, berat, tanggal, movement, invoice,
  atau placed_at. Penerapan tercatat dengan aksi maintenance.reconcile_*.
- Aman dijalankan ulang: record yang sudah lengkap tidak diubah lagi.
- Data production tidak direkonsiliasi otomatis saat deploy. Backup database
  operasional mengikuti prosedur server yang sudah berlaku.

## UI setelah tahap sistem

- Tiga tab inbound muat di mobile 320/390 px, label dipersingkat pada mobile,
  tab aktif memiliki garis penanda, dan navigasi tetap ada pada create/edit order.
- Hasil Penimbangan menampilkan dus awal, gross awal, tare, net masuk, status,
  dan ringkasan total kontainer. Lokasi/lot/dus sisa tersedia lewat pilihan kolom.
- Pick list mobile memakai kartu per pick dengan qty, SKU, lokasi, kelompok,
  alasan, expiry, berat dan action Ganti Cage yang memakai action tabel yang sama.
- Scanner memakai placeholder singkat, instruksi terpisah, label terhubung ke
  input, dan tombol kamera/galeri berarea sentuh minimal 44 px.
- Kode cage, SKU dan lokasi pada antrean scan pick tetap satu baris.
- Sidebar membungkus label panjang. Kolom aksi tetap sticky di desktop tetapi
  tidak lagi menutupi kolom data pada mobile.
- Laporan Inbound dan Stock by Location memprioritaskan identitas/berat/qty;
  detail tambahan dapat dipilih melalui tombol Kolom tanpa mengurangi ekspor.
- Rincian penimbangan/invoice dimuat langsung, sehingga tidak bergantung pada
  trigger lazy-loading saat scroll. Invoice menampilkan qty, hari/periode, tarif
  dan tautan cage sumber.
- Placeholder Code membedakan data belum tersedia dari cage menunggu peletakan.
  Label jenis tarif/stock/lot/expiry pada inbound dan detail cage diseragamkan.

Verifikasi lokal: suite sistem 194 test lulus + 1 regresi chart histori lulus;
suite UI terkait 128 test lulus; pengecekan lanjutan setelah penyesuaian 82 test
lulus, serta 21 test pick/inbound setelah penyatuan lookup peringatan expiry.
Angka antar-suite memiliki overlap, bukan total test unik. PDF rangkap
dirender dan diperiksa seluruh lembar. Browser QA memakai database SQLite lokal
terpisah, desktop 1440x900 serta mobile 390x844 dan 320 px. Tidak mengubah data
production maupun file .env pengguna.
Pemeriksaan mekanis impeccable tidak menemukan pelanggaran pada target UI
yang diubah; pola visual Filament/navy-biru yang ada tetap dipertahankan.

## Pekerjaan operasional yang masih perlu dilakukan

Deployment oleh bot server, audit read-only A-0002, dan penerapan rekonsiliasi
data lama belum dilakukan pada production. Identitas perusahaan dan tarif
Plug In/Overtime harus diisi dengan data bisnis nyata dari pemilik; tidak
dibuatkan angka/identitas asumsi. Uji scanner fisik dan kesesuaian form kertas
tetap memerlukan perangkat/referensi operasional.

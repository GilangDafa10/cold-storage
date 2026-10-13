# Desain Epic 3 — FIFO dengan Toleransi

Tanggal: 13 Oktober 2026
Status: Disetujui untuk perencanaan implementasi

## Tujuan

Mengubah rekomendasi pengambilan cage agar tetap mengikuti urutan umur stok tanpa memaksa driver membongkar tumpukan untuk mengambil cage paling lama secara individual.

Cage dibagi menjadi kelompok umur. Seluruh cage dalam kelompok yang sama dianggap setara umurnya, sehingga sistem boleh mendahulukan cage yang paling mudah diambil. Sistem tidak boleh merekomendasikan kelompok yang lebih baru selama kelompok yang lebih lama masih memiliki stok eligible.

## Ruang lingkup

Epic ini mencakup:

- pengaturan metode pengambilan default pada Customer;
- override opsional pada Produk/SKU;
- empat mode FIFO toleransi dan satu mode FEFO yang dipertahankan;
- pencatatan waktu peletakan cage;
- pembentukan serta pengurutan kelompok stok;
- snapshot kelompok pada Pick;
- penampilan nama kelompok di Pick List;
- migrasi data pengaturan lama;
- pengujian aturan pengambilan.

Epic ini tidak membuat Master Product Type baru. Override ditempatkan langsung pada Master Produk sesuai keputusan desain.

## Mode pengambilan

Enum pengaturan yang saat ini hanya berisi `fifo` dan `fefo` diperluas menjadi:

| Nilai internal | Label pengguna | Dasar kelompok atau urutan |
|---|---|---|
| `strict` | Ketat — Tanggal Masuk | Satu tanggal masuk menjadi satu kelompok |
| `inbound_order` | Per Inbound Order | Satu Inbound Order menjadi satu kelompok |
| `calendar_week` | Per Minggu Kalender | Senin sampai Minggu pada minggu dan tahun yang sama |
| `calendar_month` | Per Bulan Kalender | Bulan dan tahun yang sama |
| `fefo` | FEFO — Expiry Terdekat | Expiry terdekat seperti perilaku lama |

Default baru adalah `calendar_week`.

## Pengaturan Customer dan Produk

### Customer

Master Customer menyimpan aturan default. Field wajib diisi dan default-nya **Per Minggu Kalender**.

### Produk

Master Produk mendapat field override dengan pilihan mode yang sama. Field ini opsional dan boleh kosong.

Aturan efektif untuk satu kombinasi Customer dan Produk:

1. jika Produk memiliki override, gunakan pengaturan Produk;
2. jika Produk kosong, gunakan pengaturan Customer;
3. jika data tidak memiliki keduanya, gunakan `calendar_week` sebagai fallback defensif.

Contoh: Customer A memakai Mingguan. Produk daging milik Customer A dapat memakai Ketat, sementara seafood tetap kosong dan mengikuti Mingguan dari Customer A.

## Migrasi data lama

Migrasi harus menjaga sistem tetap dapat membaca seluruh record lama:

- `customers.fifo_mode = fifo` diubah menjadi `calendar_week`;
- `customers.fifo_mode = fefo` tetap `fefo`;
- default kolom Customer diubah dari `fifo` menjadi `calendar_week`;
- `products.fifo_mode` ditambahkan sebagai nullable;
- `cages.placed_at` ditambahkan sebagai nullable timestamp;
- cage lama yang sudah melewati status PENDING mendapat pendekatan `placed_at` dari `created_at`;
- cage PENDING lama tetap `placed_at = null` sampai peletakannya dikonfirmasi;
- Pick mendapat kolom snapshot mode, key kelompok, dan label kelompok.

Migrasi tidak mengubah status cage, tanggal masuk, expiry, lokasi, maupun riwayat movement.

## Waktu peletakan dan prioritas tumpukan

Saat Konfirmasi Peletakan berhasil, `cages.placed_at` diisi dengan waktu server dalam transaksi yang sama dengan perubahan status dan lokasi.

Aturan operasional yang digunakan adalah **terakhir diletakkan dianggap paling atas**. Di dalam kelompok umur yang sama, cage dengan `placed_at` paling baru direkomendasikan terlebih dahulu.

`placed_at` adalah prioritas, bukan syarat eligibility. Cage tanpa nilai `placed_at` tetap dapat dipakai sebagai fallback agar data lama tidak terkunci.

Tidak ada input posisi manual dan tidak ada model tumpukan terpisah pada Epic ini.

## Pembentukan kelompok FIFO

Kelompok dibentuk per kombinasi Customer dan Produk.

### Ketat

Key kelompok berasal dari tanggal `tgl_masuk` dalam zona waktu aplikasi. Cage dengan tanggal yang sama dianggap setara.

Contoh label: `13 Oktober 2026`.

### Per Inbound Order

Key kelompok berasal dari `inbound_id`. Urutan antarkelompok mengikuti tanggal order atau tanggal masuk tertua, kemudian ID order sebagai pemecah seri.

Contoh label: `IN-261013-0001`.

### Per Minggu Kalender

Minggu dimulai Senin pukul 00.00 dan berakhir Minggu pukul 23.59 dalam zona waktu aplikasi. Kelompok tidak dihitung sebagai tujuh hari mundur dari cage tertentu.

Key menyimpan tahun minggu ISO dan nomor minggu agar pergantian tahun tidak mencampur kelompok.

Contoh label: `Minggu 42, 12–18 Oktober 2026`.

Jika rentang minggu melewati bulan atau tahun, label menampilkan bulan atau tahun pada kedua sisi seperlunya agar tidak ambigu.

### Per Bulan Kalender

Key kelompok berasal dari tahun dan bulan `tgl_masuk`.

Contoh label: `Oktober 2026`.

### FEFO

FEFO dipertahankan sebagai mode khusus. Cage diurutkan berdasarkan expiry terdekat. Expiry yang sama diperlakukan sebagai kelompok setara dan dapat memakai prioritas `placed_at`.

Contoh label: `FEFO — Expiry 20 Oktober 2026` atau `FEFO — Tanpa Expiry`.

## Eligibility stok

Aturan eligibility lama tetap berlaku:

- customer dan produk harus sesuai;
- status cage harus STORED atau PARTIAL;
- jumlah dus sisa harus lebih dari nol;
- cage yang sudah expired tidak dipilih otomatis;
- cage expired hanya dapat digunakan melalui override manual dengan alasan;
- cage yang sudah teralokasi atau diproses mengikuti perlindungan yang sudah ada pada Pick List.

Perubahan Epic ini hanya menentukan urutan cage yang sudah eligible.

## Urutan rekomendasi

Untuk mode FIFO toleransi, urutannya adalah:

1. kelompok umur paling lama;
2. `placed_at` paling baru di dalam kelompok;
3. status PARTIAL sebagai pemecah seri;
4. ID cage sebagai pemecah seri deterministik.

Cage PARTIAL dari kelompok yang lebih baru tidak boleh melompati kelompok lama.

Jika kebutuhan Outbound melebihi stok kelompok pertama, generator menghabiskan alokasi kelompok tersebut lalu melanjutkan ke kelompok berikutnya. Dengan demikian kelompok baru hanya dipakai setelah kapasitas eligible kelompok lama sudah dialokasikan habis.

Untuk FEFO:

1. expiry terdekat;
2. `placed_at` paling baru untuk expiry yang sama;
3. PARTIAL sebagai pemecah seri;
4. ID cage.

## Modul aturan kelompok

Logika penentuan mode efektif, key kelompok, label kelompok, dan urutan kelompok ditempatkan pada modul/service khusus. `FifoService` menggunakan modul tersebut untuk mengambil urutan cage.

Modul harus dapat menjawab tanpa efek samping:

- mode efektif untuk Customer dan Produk;
- key kelompok sebuah cage;
- label kelompok sebuah cage;
- nilai urutan kelompok;
- urutan cage di dalam kelompok.

Pemisahan ini mencegah format label di Pick List berbeda dari aturan yang dipakai saat generate.

## Snapshot pada Pick

Saat Pick dibuat otomatis, sistem menyimpan:

- mode efektif;
- key kelompok;
- label kelompok yang dapat dibaca pengguna.

Snapshot diperlukan agar histori rekomendasi tetap dapat dijelaskan walaupun pengaturan Customer atau Produk berubah setelah Pick List dibuat.

Generate ulang:

- Pick yang belum dikonfirmasi boleh dihapus dan dibuat ulang dengan snapshot terbaru;
- Pick yang sudah dikonfirmasi tidak diubah;
- override manual memperbarui snapshot agar sesuai cage pengganti, tetapi alasan override tetap wajib disimpan.

## Tampilan Pick List

Tabel Pick List mendapat kolom **Kelompok FIFO**. Nilainya menggunakan snapshot, misalnya:

- `Minggu 42, 12–18 Oktober 2026`;
- `IN-261013-0001`;
- `Oktober 2026`;
- `FEFO — Expiry 20 Oktober 2026`.

Pilihan cage pada aksi override juga menampilkan kelompoknya. Ini membantu admin memahami apakah penggantian akan melompati kelompok yang direkomendasikan.

Istilah `Pick List` sebagai nama dokumen tetap dipertahankan.

## Error dan kondisi tepi

- Produk tanpa override dan Customer tanpa nilai valid memakai Mingguan.
- Inbound Order yang sudah terhapus atau nomor order tidak tersedia memakai label fallback yang stabil berdasarkan ID.
- Cage tanpa `tgl_masuk` ditempatkan setelah kelompok bertanggal dan diberi label `Tanggal Masuk Tidak Tersedia`; kondisi ini hanya fallback defensif.
- Cage FEFO tanpa expiry ditempatkan setelah seluruh cage yang memiliki expiry.
- Cage dengan `placed_at = null` ditempatkan setelah cage yang memiliki waktu peletakan dalam kelompok yang sama.
- Perhitungan minggu memakai zona waktu aplikasi `Asia/Jakarta`.
- Pergantian tahun memakai ISO week-year, bukan hanya tahun kalender dari tanggal cage.

## Otorisasi dan audit

Pengaturan Customer dan Produk tetap mengikuti akses Master Data yang sudah ada. Epic ini tidak mengubah role.

Snapshot kelompok dan alasan override menyediakan jejak mengapa cage tertentu direkomendasikan atau diganti. Kode activity log operasional tidak berubah.

## Pengujian

### Pengaturan

- Customer baru default Mingguan;
- Customer dapat memilih kelima mode;
- Produk dapat kosong atau memilih override;
- Produk kosong mengikuti Customer;
- Produk terisi mengalahkan Customer;
- migrasi `fifo` lama menghasilkan Mingguan dan `fefo` tetap FEFO.

### Kelompok

- Ketat memisahkan tanggal berbeda;
- Inbound Order memisahkan order berbeda;
- Mingguan mengelompokkan Senin sampai Minggu;
- Minggu Minggu–Senin terpisah;
- minggu lintas bulan dan tahun menghasilkan key serta label yang benar;
- Bulanan memisahkan bulan dan tahun;
- FEFO mempertahankan urutan expiry;
- label kelompok sesuai mode.

### Prioritas

- kelompok lebih lama selalu lebih dahulu;
- `placed_at` terbaru lebih dahulu dalam kelompok;
- PARTIAL tidak melompati kelompok lama;
- PARTIAL hanya menjadi pemecah seri setelah kelompok dan posisi;
- kebutuhan besar dapat menghabiskan kelompok lama lalu melanjutkan ke kelompok baru;
- cage expired tetap tidak terpilih otomatis;
- cage tanpa expiry tetap mengikuti aturan lama pada mode non-FEFO.

### Pick List

- Pick otomatis menyimpan snapshot kelompok;
- kolom Kelompok FIFO menampilkan snapshot;
- generate ulang hanya mengganti Pick yang belum dikonfirmasi;
- override memperbarui snapshot dan tetap mewajibkan alasan;
- shortage tetap dihitung benar;
- route dan akses Pick List tidak berubah.

### Konfirmasi Peletakan

- peletakan berhasil mengisi `placed_at`;
- transaksi gagal tidak meninggalkan `placed_at` sebagian;
- data lama tanpa `placed_at` tetap dapat dialokasikan.

## Di luar cakupan Epic 3

- Master Product Type baru;
- input manual posisi tumpukan;
- pelacakan perpindahan cage antarlokasi;
- sensor atau integrasi perangkat rak;
- perubahan lifecycle cage;
- perubahan barcode;
- perubahan billing;
- penghapusan FEFO;
- perubahan role pengguna.

## Kriteria penerimaan

Epic 3 selesai bila admin dapat menentukan aturan default per Customer dan override opsional per Produk, sistem hanya mengalokasikan kelompok umur tertua yang masih tersedia, cage yang terakhir diletakkan diprioritaskan di dalam kelompok, nama kelompok terlihat pada Pick List, minggu selalu dihitung Senin–Minggu, dan seluruh perilaku expiry serta override manual lama tetap berfungsi.

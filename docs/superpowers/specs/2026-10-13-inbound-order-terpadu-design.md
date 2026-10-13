# Desain Epic 1 — Inbound Order Terpadu

Tanggal: 13 Oktober 2026
Status: Menunggu persetujuan implementasi

## Tujuan

Menyatukan pekerjaan admin saat menerima satu kontainer. Admin membuat atau membuka Inbound Order, melihat data order, menimbang cage, dan memantau cage yang sudah dibuat tanpa berpindah ke menu Penimbangan.

Perubahan ini hanya menyatukan pekerjaan back office. Konfirmasi Peletakan tetap menjadi layar mandiri untuk Forklift Driver dan tidak masuk ke halaman Inbound Order.

## Alur pengguna

1. Admin membuka daftar Inbound Order.
2. Admin membuat order baru atau membuka order yang sudah ada.
3. Setelah membuat order, sistem langsung membuka halaman edit order tersebut.
4. Bagian atas halaman menampilkan form data order.
5. Bagian bawah menampilkan tabel cage milik order.
6. Admin menekan **Tambah Cage**.
7. Form penimbangan terbuka sebagai panel samping (slide-over).
8. Setelah penyimpanan berhasil, panel ditutup, tabel cage diperbarui, dan admin tetap berada pada order yang sama.

## Susunan halaman

### Bagian data order

Menggunakan form Inbound Order yang sudah ada, termasuk:

- nomor order;
- pelanggan;
- supplier;
- tanggal;
- nomor kontainer;
- ASN;
- estimasi jumlah;
- plug-in;
- overtime;
- status.

Nomor order tetap dibuat otomatis. Perubahan aturan status otomatis berdasarkan cage tidak diubah.

### Bagian cage

Relation manager Cage yang sekarang read-only tetap menjadi sumber tabel. Tabel sekurang-kurangnya menampilkan:

- Cage ID;
- produk/SKU;
- lot number;
- jumlah dus;
- berat bersih;
- status lifecycle;
- aksi detail;
- aksi cetak ulang label.

Header tabel mendapat aksi **Tambah Cage**. Aksi memakai modal slide-over Filament agar form panjang tetap nyaman tanpa meninggalkan halaman.

## Form Tambah Cage

Form mempertahankan seluruh field dan perilaku Penimbangan saat ini, kecuali pemilih Inbound Order dihapus karena order berasal dari halaman induk.

Field:

- Produk/SKU;
- Pricing Type storage;
- Jumlah Dus;
- Scan/Ketik Kode Cage;
- Tare;
- Alasan ubah tare;
- Berat Kotor;
- preview Berat Bersih;
- Lot Number;
- Expiry Date;
- Status Stock.

Aturan form:

- produk hanya berasal dari pelanggan Inbound Order;
- pricing type hanya berasal dari tipe storage yang memiliki tarif untuk pelanggan;
- pricing type default mengikuti pelanggan;
- Cage Asset harus terdaftar, tersedia, dan tidak berstatus Rusak/Perbaikan;
- tare default mengikuti jenis palet Cage Asset;
- perubahan tare wajib memiliki alasan minimal lima karakter;
- berat kotor harus lebih besar dari tare;
- berat bersih dihitung otomatis;
- satu cage hanya berisi satu SKU dan satu lot.

## Pemisahan logika bisnis

Logika penyimpanan cage dipindahkan dari komponen halaman `Penimbangan` ke service/action aplikasi, sementara definisi komponen form ditempatkan pada kelas pendukung yang dapat dipakai dari relation manager.

Service pembuatan cage menerima:

- Inbound Order yang sudah di-resolve server;
- data form yang sudah divalidasi;
- user yang sedang login.

Service bertanggung jawab atas:

1. Validasi ulang hubungan produk dan pelanggan.
2. Validasi pricing type.
3. Resolve serta lock Cage Asset.
4. Validasi kondisi dan ketersediaan Cage Asset.
5. Hitung tare efektif dan berat bersih.
6. Membuat Cage berstatus `PENDING`.
7. Membuat Stock Movement `IN`.
8. Menulis activity log `inbound.buat_cage`.
9. Menjalankan `InboundOrder::syncStatusFromCages()`.

Seluruh perubahan database dijalankan dalam satu transaksi. Bila satu langkah gagal, tidak boleh ada Cage, Stock Movement, atau activity log yang tersimpan sebagian.

## Keamanan konteks order

Form tidak menerima `inbound_id` dari input browser. Relation manager mengambil owner record yang sedang dibuka dan menyerahkannya langsung ke service. Dengan demikian pengguna tidak dapat memindahkan cage ke order lain dengan memanipulasi payload form.

Validasi sisi server tetap wajib walaupun pilihan pada UI sudah difilter.

## Perilaku setelah penyimpanan

Jika berhasil:

- tampilkan notifikasi sukses dengan Cage ID;
- tutup slide-over;
- refresh tabel cage;
- kosongkan state form;
- tetap berada di halaman Inbound Order.

Jika gagal karena aturan bisnis:

- slide-over tetap terbuka;
- tampilkan pesan pada field atau notifikasi yang relevan;
- pertahankan input yang tidak bermasalah;
- jangan menyimpan data sebagian.

## Perubahan navigasi

- `Penimbangan & Buat Cage` tidak lagi terdaftar di sidebar.
- `Inbound Order`, `Konfirmasi Peletakan`, dan `Daftar Cage` tetap berada di grup Inbound.
- Route lama halaman Penimbangan tetap tersedia sebagai redirect menuju daftar Inbound Order, sehingga bookmark lama tidak menghasilkan 404.
- Redirect slug lama berbahasa Indonesia tetap berakhir di daftar Inbound Order.

## Redirect pembuatan order

Halaman Create Inbound Order mengarahkan pengguna ke halaman edit order yang baru dibuat. Halaman edit adalah workspace operasional karena relation manager cage membutuhkan owner record yang sudah tersimpan.

## Daftar Cage global

Daftar Cage tetap read-only dan tidak mendapat aksi create. Halaman ini berfungsi untuk pencarian lintas order, monitoring status, detail cage, riwayat movement, dan cetak ulang label.

## Otorisasi

- Hanya role back office yang dapat membuka Inbound Order dan menambah cage.
- Forklift Driver dan Gate/Security tidak mendapat akses ke form penimbangan.
- Aturan akses Konfirmasi Peletakan tidak berubah.

## Kompatibilitas

Perubahan tidak mengubah:

- struktur lifecycle Cage;
- identitas permanen Cage Asset;
- format nomor Inbound Order;
- aturan pricing dan billing;
- alur Konfirmasi Peletakan;
- pencetakan tanda terima;
- pencetakan ulang label Cage Asset.

## Pengujian

### Service pembuatan cage

- berhasil membuat Cage, Stock Movement, dan activity log secara atomik;
- menolak produk dari pelanggan lain;
- menolak pricing type yang tidak valid;
- menolak Cage Asset tidak ditemukan, tidak tersedia, Rusak, atau Perbaikan;
- mencegah dua proses memakai Cage Asset yang sama;
- menghitung tare default, override tare, dan berat bersih dengan benar;
- mensyaratkan alasan saat tare diubah;
- menyinkronkan status Inbound Order.

### UI Inbound Order

- aksi Tambah Cage tersedia pada halaman edit;
- pemilih Inbound Order tidak ada pada form;
- produk dan pricing type mengikuti owner order;
- penyimpanan sukses memperbarui tabel;
- error validasi mempertahankan slide-over;
- pembuatan order mengarah ke halaman edit order.

### Navigasi dan akses

- menu Penimbangan hilang dari sidebar;
- URL Penimbangan lama redirect ke daftar Inbound Order;
- Daftar Cage tetap tidak mempunyai aksi create;
- Forklift Driver tidak dapat menggunakan aksi Tambah Cage;
- Konfirmasi Peletakan tetap tersedia bagi Forklift Driver.

### Regresi

Test lama yang memanggil komponen `Penimbangan` dipindahkan untuk menguji service dan aksi relation manager. Test activity log, tare manual, Cage Asset, pricing type, status order, stock movement, serta role access harus tetap lulus.

## Di luar cakupan Epic 1

- perubahan istilah Scan Putaway/Pick/Gate-Out;
- toleransi FIFO;
- posisi cage dalam tumpukan;
- perubahan Pick List;
- Master Product Type baru;
- perubahan struktur billing.

## Kriteria penerimaan akhir

Epic 1 dianggap selesai bila admin dapat membuat satu Inbound Order, langsung masuk ke halaman order tersebut, menambahkan beberapa cage melalui slide-over, melihat setiap cage muncul di tabel tanpa berpindah halaman, dan seluruh efek bisnis Penimbangan lama tetap tercatat dengan benar.

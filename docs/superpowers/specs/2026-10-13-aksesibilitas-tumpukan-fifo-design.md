# Desain Penyelesaian FIFO — Aksesibilitas Tumpukan dan Audit

Tanggal: 13 Oktober 2026
Status: Disetujui untuk implementasi

## Tujuan

Melengkapi implementasi FIFO toleransi agar sistem tidak merekomendasikan cage yang secara fisik berada di bawah cage lain, memberikan penjelasan ketika kelompok tertua terhalang, dan mencatat alasan rekomendasi maupun override secara konsisten.

## Batasan model fisik

Satu lokasi diperlakukan sebagai satu tumpukan. Di antara seluruh cage aktif pada lokasi yang sama, cage dengan `placed_at` paling baru dianggap berada paling atas dan dapat diakses. Cage aktif lainnya dianggap terhalang.

Model ini tidak menambahkan nomor slot, nomor tumpukan, koordinat gudang, atau input posisi manual. Konsekuensinya, lokasi berkapasitas beberapa cage tetap dianggap satu tumpukan, bukan beberapa tumpukan berdampingan.

Status aktif untuk perhitungan tumpukan adalah seluruh status selain `OUT`. Cage `PENDING` normalnya belum memiliki lokasi dan tidak memengaruhi tumpukan.

## Modul aksesibilitas

Logika posisi ditempatkan pada service khusus yang dapat menjawab tanpa efek samping:

- cage teratas untuk sebuah lokasi;
- apakah sebuah cage dapat diakses;
- cage yang menghalangi sebuah cage;
- urutan kemudahan lokasi;
- ringkasan alasan aksesibilitas untuk Pick List.

Service menggunakan `placed_at` terbaru sebagai urutan utama dan ID cage terbaru sebagai pemecah seri deterministik. Cage tanpa `placed_at` berada di bawah cage yang memiliki waktu peletakan. Jika semua cage aktif di lokasi tidak memiliki `placed_at`, ID terbaru dianggap paling atas sebagai fallback data lama.

## Penentuan kelompok tertua

Kelompok tetap dibentuk oleh aturan efektif Customer dan Produk yang sudah disetujui:

- Ketat berdasarkan tanggal masuk;
- Per Inbound Order;
- Per Minggu Kalender Senin–Minggu;
- Per Bulan Kalender;
- FEFO berdasarkan tanggal expiry.

Untuk setiap kombinasi Customer dan Produk, sistem menentukan kelompok tertua dari seluruh cage eligible, termasuk cage yang sedang terhalang. Dengan demikian kelompok yang terhalang tidak dianggap habis.

## Pemilihan cage

Urutan proses generate untuk setiap baris Outbound adalah:

1. kumpulkan cage eligible berdasarkan aturan stok lama;
2. tentukan kelompok tertua yang masih memiliki stok;
3. dari kelompok tersebut, ambil hanya cage yang berada paling atas di lokasinya;
4. urutkan cage yang dapat diakses berdasarkan urutan alami lokasi, lalu `placed_at` terbaru, status PARTIAL, dan ID;
5. alokasikan kebutuhan dari cage yang dapat diakses;
6. selama kelompok tersebut masih memiliki stok yang belum teralokasi, jangan beralih ke kelompok berikutnya;
7. setelah stok eligible kelompok lama benar-benar habis dialokasikan, lanjut ke kelompok berikutnya.

Cage PARTIAL dari kelompok baru tidak dapat melompati kelompok lama. Dalam kelompok yang sama, PARTIAL hanya menjadi pemecah seri setelah aksesibilitas, lokasi, dan `placed_at`.

## Kelompok lama terhalang

Jika kelompok tertua masih mempunyai stok tetapi tidak memiliki cage yang dapat diakses:

- generate berhenti untuk baris tersebut;
- sistem tidak mengambil cage dari kelompok yang lebih baru;
- kekurangan tetap dihitung sebagai `shortage_dus`;
- Outbound Line menyimpan peringatan yang menjelaskan nama kelompok dan jumlah stok yang terhalang;
- Pick List menampilkan peringatan tersebut setelah generate dan setelah halaman dimuat ulang.

Jika sebagian cage kelompok lama dapat diakses tetapi kebutuhan belum terpenuhi karena sisa kelompok tersebut terhalang, generate mengalokasikan cage yang dapat diakses lalu berhenti pada kelompok itu. Sistem tetap tidak melompati sisa kelompok lama.

Peringatan lama dibersihkan dan dihitung ulang setiap kali Pick List digenerate ulang.

## Urutan kemudahan lokasi

Karena data lokasi tidak memiliki jarak atau koordinat fisik, kemudahan lokasi menggunakan urutan alami yang sudah dipakai aplikasi: kamar, baris, lalu level. Urutan ini hanya berlaku di antara cage yang sama-sama berada paling atas dalam kelompok yang sama.

## Alasan rekomendasi

Pick mendapat snapshot alasan rekomendasi yang dapat dibaca pengguna. Contoh:

`Kelompok tertua; cage paling atas di lokasi 4K-L1.`

Snapshot alasan tidak berubah ketika master atau susunan cage berubah setelah Pick dibuat. Pick List menampilkan alasan tersebut bersama snapshot nama kelompok.

## Override dan activity log

Override Cage tetap membutuhkan alasan manual. Saat override berhasil:

- cage dan jumlah rencana diperbarui;
- snapshot mode, key, dan label kelompok mengikuti cage pengganti;
- alasan rekomendasi ditandai sebagai override manual;
- alasan override pengguna tetap disimpan;
- activity log `outbound.override_cage` ditulis untuk record Pick yang diubah.

Label activity log yang terlihat pengguna adalah `Override Cage Pick List`.

Update Pick dan activity log dilakukan dalam satu transaksi. Jika salah satunya gagal, keduanya dibatalkan.

## Perubahan data

Migrasi baru menambahkan:

- `outbound_lines.fifo_warning`, nullable text;
- `picks.fifo_selection_reason`, nullable text.

Migrasi dibuat terpisah dari migrasi FIFO sebelumnya agar tetap aman jika migrasi sebelumnya sudah pernah dijalankan pada lingkungan lokal.

Data lama dibiarkan null. Pick baru dan hasil generate ulang mendapat snapshot alasan terbaru.

## Tampilan Pick List

Pick List menambahkan:

- kolom `Alasan Rekomendasi` pada setiap Pick;
- panel peringatan baris Outbound yang kelompok tertuanya terhalang;
- nama kelompok dan alasan aksesibilitas pada pilihan Override Cage.

Peringatan harus menjelaskan bahwa kelompok yang lebih baru sengaja tidak dipilih, sehingga admin mengetahui perlunya relokasi fisik atau override resmi.

## Kondisi tepi

- Cage tanpa lokasi dianggap tidak dapat diakses untuk rekomendasi otomatis.
- Cage tanpa `placed_at` masih dapat menjadi teratas bila tidak ada cage dengan `placed_at` pada lokasi tersebut.
- Cage expired tetap tidak eligible untuk auto-pick dan tidak memblokir kelompok.
- Cage tanpa expiry pada mode FEFO tetap berada setelah kelompok yang mempunyai expiry.
- Lokasi berstatus blocked tidak mengubah posisi cage yang sudah ada; cage teratasnya tetap dihitung agar stok lama tidak diam-diam dianggap habis. Kondisi lokasi dapat ditampilkan dalam alasan/peringatan.
- Generate ulang tidak mengubah Pick yang sudah dikonfirmasi.
- Override manual tetap dapat memilih cage expired sesuai perilaku lama, dengan penandaan dan alasan wajib.

## Pengujian

Pengujian wajib mencakup:

- cage lama di bawah cage baru pada lokasi yang sama;
- cage kelompok lama lain yang dapat diakses pada lokasi berbeda;
- seluruh kelompok lama terhalang;
- sebagian kelompok lama dapat diakses dan sisanya terhalang;
- kelompok berikutnya baru dipakai setelah kelompok lama habis;
- urutan alami lokasi sebagai pemecah seri;
- fallback cage tanpa `placed_at`;
- batas minggu ISO pada pergantian tahun;
- alasan rekomendasi tersimpan dan terlihat;
- peringatan terhalang tetap terlihat setelah reload;
- override memperbarui snapshot dan menulis activity log;
- regresi Konfirmasi Peletakan, Pengambilan, Keluar Gudang, partial pick, expiry/FEFO, stock movement, dan billing.

## Di luar cakupan

- beberapa tumpukan dalam satu lokasi;
- input nomor slot/tumpukan oleh driver;
- relokasi cage antarlokasi;
- sensor posisi atau koordinat gudang;
- algoritma jarak fisik;
- perubahan lifecycle cage, billing, atau barcode.

## Kriteria penerimaan

Pekerjaan selesai bila generator hanya memilih cage paling atas dari kelompok tertua, tidak pernah melompati kelompok lama yang terhalang, menampilkan peringatan yang persisten, menyimpan alasan rekomendasi, mencatat override di activity log, dan seluruh pengujian batas tumpukan serta kalender lulus tanpa merusak alur operasional lama.

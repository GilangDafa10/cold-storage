# Hasil revisi F01 sampai F05

Tanggal: 15 Oktober 2026. F01 sampai F05 selesai diimplementasikan dan diuji di lokal, memakai pilihan B yang disetujui pengguna: stok kedaluwarsa dilarang untuk pengambilan dan keluar gudang, tanpa pengecualian Admin atau Supervisor. Belum ada commit, push, atau deploy dari sesi ini.

## Perubahan per temuan

| Temuan | Hasil implementasi lokal | Status verifikasi |
| --- | --- | --- |
| F01 | Pengambilan penuh dan parsial memeriksa expiry terkini sebelum saldo, pick, movement, atau status berubah. Gate-out memeriksa kembali expiry sebelum mengizinkan keluar. Alokasi lama tidak mendapat pengecualian. | Test terarah dan browser berhasil |
| F02 | Kandidat Ganti Cage tidak menawarkan expired. Payload ID expired dan alasan persetujuan ditolak di server untuk Admin serta Supervisor. Override yang belum expired tetap membutuhkan alasan. | Test terarah dan modal browser berhasil |
| F03 | Antrean dan form scan menampilkan expiry serta kondisi stok. Tombol konfirmasi cage tidak layak dinonaktifkan, dengan pesan larangan dan tombol batal/pindai ulang. | Test terarah, desktop, dan mobile berhasil |
| F04 | Laporan memisahkan saldo fisik tercatat, reservasi, saldo bebas reservasi, syarat dasar auto-pick, kondisi, dan status expiry. Excel serta PDF memakai perhitungan yang sama. | Test kesamaan angka, job ekspor, preload query, dan tampilan PDF berhasil |
| F05 | Notifikasi generator menyebut SKU dan jumlah yang kekurangan, serta penyebab expired, Hold/Damaged, reservasi, hambatan tumpukan/lokasi, atau kelompok lebih baru tertahan. Penyebab tidak dihitung ganda. | Test diagnostik dan notifikasi browser berhasil |

## Aturan yang berlaku

Expired berarti tanggal kedaluwarsa lebih kecil daripada tanggal hari ini dalam zona waktu aplikasi. Expiry hari ini masih berlaku sampai tanggal berganti. Tanggal kosong ditampilkan sebagai tidak tercatat, bukan bukti mutu barang.

Saldo bebas reservasi tidak sama dengan saldo layak auto-pick. Cage Hold, Damaged, expired, atau PICKED tidak menjadi kandidat otomatis hanya karena memiliki saldo. Jumlah syarat dasar auto-pick belum menjamin akses tumpukan maupun giliran kelompok FIFO; aturan perencana tetap menentukan alokasi akhir.

Saldo fisik tercatat adalah saldo sistem setelah pengambilan. Angka ini tidak diubah menjadi sensus barang yang masih menunggu gate-out. Formula penimbangan, billing, identitas cage, tanggal masuk, reservasi antarorder, urutan kelompok FIFO/FEFO, dan hak akses role tidak diubah.

## Verifikasi lokal

- 90 test terarah lulus dengan 579 assertion pada putaran sebelum penyesuaian akhir tampilan.
- 53 test pemulihan scan, terminologi, kebijakan expired, dan diagnostik lulus dengan 450 assertion setelah perbaikan regresi.
- 11 test JavaScript pemulihan sesi lulus; build aset berhasil.
- Pemeriksaan format PHP dan `git diff --check` berhasil. Detektor UI tidak memberikan temuan.
- Test MySQL memakai instance loopback sementara dan schema baru, bukan database operasional. Empat skenario tambahan mengubah expiry saat proses stok lain menunggu transaksi: pengambilan, override, gate-out, dan generate.
- Suite penuh selesai dengan exit code 0: 1.076 kasus, terdiri dari 1.072 PASS dan 4 warning. Tidak ada kegagalan, error, atau skip; 5.262 assertion. Durasi runner 356,78 detik.
- Sebanyak 18 test konkurensi MySQL benar-benar dijalankan dan lulus dengan 406 assertion, termasuk empat skenario expiry baru dengan 97 assertion. Tidak dihitung sebagai PASS dari test SQLite atau skenario yang dilewati.

Log final adalah `output/f01-f05-2026-10-15/full-suite-verified.txt` dan `full-suite-verified.xml`. Log putaran awal tetap disimpan sebagai riwayat perbaikan, bukan hasil akhir. Dua kegagalan scan Hold/Damaged diperbaiki dengan mempertahankan pemulihan F06; satu test terminologi diperbarui untuk judul antrean gate-out yang tidak menyebut cage expired sebagai siap keluar.

Pemeriksaan terpisah dengan PHPUnit langsung untuk `LocalDevelopmentServerTest` juga lulus, 16 test dan 44 assertion, tanpa warning pada pengulangan tersebut. Empat warning suite penuh tetap dilaporkan, bukan dihapus dari perhitungan hasil.

Instance MySQL uji membutuhkan dua index pendukung FK untuk melewati keterbatasan migration lama pada fresh schema. Index tersebut hanya ditambahkan oleh helper pada database disposable; file migration dan database operasional tidak diubah. Hasil ini tidak menyatakan bahwa dua keterbatasan fresh migration lama sudah diperbaiki.

Accessor `qty_available` yang lama tetap tidak berubah. Key tersebut masih didukung exporter untuk job yang telah mengantre sebelum revisi, tetapi dinonaktifkan secara default dan diberi label yang menjelaskan belum menyaring expiry. Ekspor baru memakai kolom terpisah dengan definisi yang jelas.

## Pemeriksaan browser dan PDF

Browser memakai database SQLite dummy tersendiri, akun QA sekali pakai, dan autentikasi serta CSRF aplikasi normal. Pemeriksaan mencakup scan expired, tombol konfirmasi disabled, pembatalan, kandidat override, penolakan gate-out, kolom laporan desktop, serta notifikasi shortage dari generator nyata. Layar pengambilan diperiksa pada viewport desktop 1280 dan mobile 390 piksel.

Snapshot sebelum dan sesudah percobaan UI menunjukkan tabel cage, pick, stock movement, outbound order, dan log aktivitas tetap sama. Generate pada order dummy tidak membuat alokasi karena stoknya tidak memenuhi syarat. Snapshot ini tidak mencakup sesi login atau timestamp baris outbound.

PDF dummy A4 landscape dirender dan diperiksa secara visual. Informasi utama berada pada tabel 12 kolom; metadata deskripsi, isi palet, code, UOM, lot, tanggal dokumen, dan ASN dipertahankan pada baris detail. Tidak ada perubahan template kop bersama.

Bukti lokal disimpan di `output/f01-f05-2026-10-15/`, termasuk log test, hasil build, screenshot, PDF dummy, dan snapshot. Folder tersebut berisi artefak QA yang diabaikan Git, bukan data produksi.

Setelah verifikasi, akun QA telah logout, tab browser ditutup, server QA dan instance MySQL sementara dihentikan. Database MySQL disposable, file SQLite dummy, serta cache view QA dihapus setelah identitas dan lokasi target dipastikan. Log, helper fixture, screenshot, PDF dummy, serta snapshot dipertahankan untuk bukti dan reproduksi. Server lokal pengguna di port 8000 tidak dihentikan.

## Panduan uji UI pada lingkungan uji

Gunakan data dummy, bukan transaksi operasional. Halaman lokal normal berada di `http://localhost:8000/cold-storage/admin`.

1. Pada Inbound, buat cage dummy dengan kondisi Normal dan expiry kemarin. Selesaikan peletakannya ke lokasi uji. Misalnya saldo 10 dus tanpa reservasi.
2. Buka Laporan, tab Stock by Location. Periksa saldo fisik 10, direservasi 0, bebas reservasi 10, syarat dasar auto-pick 0, kondisi Normal, dan status Kedaluwarsa. Ekspor Excel/PDF dan bandingkan angka yang sama.
3. Buat outbound dummy untuk customer dan SKU tersebut, lalu Generate Pick List. Cage expired tidak dipilih. Pesan kekurangan harus menyebut jumlah stok bebas yang kedaluwarsa, bukan menganggap semuanya sudah direservasi.
4. Ulangi pada cage dummy Hold dan Damaged untuk memastikan penyebab kondisi stok berbeda dari expiry. Tambahkan order uji lain yang memesan stok Normal untuk memeriksa penyebab reservasi.
5. Buka Ganti Cage pada pick dummy yang belum dikonfirmasi. Cage expired tidak muncul sebagai pilihan. Jangan mencoba memanipulasi payload pada data produksi; penolakan ID langsung ditutup oleh test otomatis.
6. Untuk alokasi lama yang berubah menjadi expired serta expiry yang berubah antara pick dan gate-out, gunakan fixture pengujian otomatis atau siapkan database QA terisolasi. Daftar Cage saat ini hanya memiliki halaman daftar dan detail, bukan form edit expiry; tidak ada tutorial mengubah transaksi operasional melalui SQL.
7. Pada fixture legacy, buka Konfirmasi Pengambilan dan pindai cage expired. Expiry serta larangan terlihat, Konfirmasi Jumlah nonaktif, dan Batal dan pindai ulang berfungsi. Pada fixture yang sudah dipick lalu expired, pindai di Konfirmasi Keluar Gudang: harus ditolak tanpa membatalkan movement sebelumnya.

## Hal yang tidak dilakukan otomatis

Revisi tidak menghapus atau membatalkan transaksi historis yang sudah dikonfirmasi, termasuk transaksi audit di server. Pick pending expired tetap tercatat sampai admin meninjau, mengganti cage yang memenuhi syarat, atau generate ulang. Cage yang terlanjur diambil dan kemudian expired tidak boleh dilanjutkan gate-out; perlu penanganan administratif/fisik tersendiri yang menjaga histori.

Deployment dan smoke test server harus dilakukan setelah commit yang berisi seluruh kode baru tersedia. Tidak ada migrasi baru untuk F01 sampai F05. Hasil lokal tidak menggantikan verifikasi versi deploy atau koreksi data historis.

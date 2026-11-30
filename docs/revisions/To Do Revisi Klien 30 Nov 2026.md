# Revisi Klien WMS Cold Storage

**30 November 2026**

## Ringkasan

Kak Ryan menyampaikan dua permintaan dari Kent. Di Inbound, Admin perlu bisa menimbang dan mencetak label cage berikutnya untuk barang yang sama. Di Outbound, Kent meminta tab **Outbound Cepat** agar Forklift Kamar bisa langsung membawa cage turun untuk dipindai Admin.

## Progres revisi

`████████████░░░░░░░░░░░░░░░░░░` **38,5% selesai (5 dari 13 poin)**

5 poin Inbound selesai · 8 poin Outbound Cepat terbuka

## Arti status

- ✅ **Selesai.** Target revisi sudah terpenuhi.
- 🟡 **Terbuka.** Revisi masih perlu dikerjakan.
- 🔍 **Perlu diperiksa.** Temuan perlu dicek, direproduksi, atau diuji ulang.
- ⚠️ **Menunggu pengujian.** Uji masih menunggu klien atau perangkat yang diperlukan.
- ⏳ **Menunggu tindak lanjut.** Poin masih menunggu data, keputusan, atau tindakan pendukung.

## Daftar revisi

| No. | Temuan | Target revisi | Status | Hasil uji |
| ---: | --- | --- | --- | ---: |
| 1 | **Inbound · Pilihan setelah cetak.** Admin menerima beberapa cage dari satu truk. | Setelah **Simpan & Cetak** berhasil, tampilkan pertanyaan **“Cage berikutnya barang sama?”** dengan pilihan **Lanjut** dan **Barang lain**. | ✅ | Chrome memverifikasi data cage, SKU, lot, dan jumlah dari tiga penerimaan di QA. Lanjut, Barang lain, dan tutup berfungsi. Validasi gagal dan cetak ulang tidak membuka popup. [Desktop](../../reports/2026-11-30-poin-1-popup-inbound/desktop.png) · [Ponsel](../../reports/2026-11-30-poin-1-popup-inbound/ponsel.png) |
| 2 | **Inbound · Data barang yang sama.** | Saat Admin memilih **Lanjut**, pertahankan customer, SKU, lot, kedaluwarsa, jumlah dus, kondisi stok, dan jenis tarif. Jumlah dus tetap bisa diubah untuk cage berikutnya. | ✅ | Chrome pascarilis memverifikasi ketujuh isian di QA. P00901 tetap 12 dus/100 kg, P00902 tersimpan 8 dus/80 kg, dan draf berikutnya menampilkan 8 dus. Dua penyimpanan menghasilkan dua mutasi masuk dan dua permintaan cetak. [Form setelah cage pertama](../../reports/2026-11-30-poin-2-inbound-lanjut/lanjut-12-dus.png) · [Form setelah cage kedua](../../reports/2026-11-30-poin-2-inbound-lanjut/lanjut-8-dus.png) · [Hasil uji Chrome](../../reports/2026-11-30-poin-2-inbound-lanjut/hasil.json) |
| 3 | **Inbound · Persiapan cage berikutnya.** | Kosongkan hanya barcode cage, berat kotor, dan tare. Arahkan kursor ke **Barcode cage** dan hitung ulang lokasi tujuan untuk cage berikutnya. | ✅ | Chrome QA memverifikasi ketiga kolom kosong dan barcode langsung siap dipindai. Saat 5-A01 diblokir selama popup terbuka, **Lanjut** menyarankan 5-B01. Tare manual tetap kosong setelah scan. Tare otomatis baru terisi 42 kg setelah scan P00903. [Sesudah Lanjut](../../reports/2026-11-30-poin-3-persiapan-cage/01-lanjut-fokus-barcode.png) · [Sesudah scan](../../reports/2026-11-30-poin-3-persiapan-cage/02-scan-baru-tare-42.png) |
| 4 | **Inbound · Timbang dan cetak per cage.** Tagihan dan timbang sisa membutuhkan berat asli setiap cage. | Admin bisa memindai barcode cage berikutnya, mengetik berat hasil timbang, lalu menekan **Enter** untuk menyimpan cage dan langsung mencetak labelnya. | ✅ | Chrome memverifikasi berat bersih 105,75 kg dengan tare otomatis dan 128,5 kg dengan tare manual. Enter pertama saat tare kosong memindahkan kursor ke tare. Enter berulang selama simpan menghasilkan satu cage, satu mutasi masuk, dan satu permintaan cetak per cage. [Tare otomatis](../../reports/2026-11-30-poin-4-enter-timbang/tersimpan-auto.png) · [Isi tare manual](../../reports/2026-11-30-poin-4-enter-timbang/manual-isi-tare.png) · [Hasil manual](../../reports/2026-11-30-poin-4-enter-timbang/tersimpan-manual.png) · [Hasil uji Chrome](../../reports/2026-11-30-poin-4-enter-timbang/hasil.json) |
| 5 | **Inbound · Ganti barang pada truk yang sama.** | Saat Admin memilih **Barang lain**, pertahankan data truk dan kosongkan SKU beserta detail barang agar Admin bisa menerima barang berikutnya. | ✅ | Chrome QA memverifikasi data truk tetap terisi, detail barang dan lokasi kosong, kondisi kembali ke Normal, dan tarif kembali ke default customer. Tes form memverifikasi tarif tunggal otomatis terpilih dan beberapa tarif tanpa default menghasilkan kolom kosong. Admin langsung mengetik **CUMI** di pencarian SKU. Setelah memilih **CUMI-KG**, tujuan menjadi 5-B01 dan fokus pindah ke Barcode cage. Kedua SKU tersimpan dalam satu order dengan dua mutasi masuk. [Sesudah Barang lain](../../reports/2026-11-30-poin-5-barang-lain/01-barang-lain-sku-kosong.png) · [Pencarian SKU](../../reports/2026-11-30-poin-5-barang-lain/02-pencarian-sku.png) |
| 6 | **Outbound Cepat · Ambil dulu, scan di bawah.** Forklift Kamar membawa cage turun tanpa scan di kamar. Hanya Admin di bawah yang memindai cage. | Tambahkan tab **Outbound Cepat** di menu Outbound, di samping **Proses** dan **Daftar Transaksi**. Forklift Kamar dapat menjalankan alur ini tanpa menu atau scan baru di HP. Mode order yang sekarang tetap tersedia. | 🟡 | Belum diuji. |
| 7 | **Outbound Cepat · Scan dan notifikasi.** | Selama tab aktif, arahkan semua scan ke **Outbound Cepat**. Cegah pop-up, notifikasi, dan pengalihan dari alur lain, termasuk **Menunggu timbang**, **SKU belum lengkap**, dan scan yang biasanya membuka jendela timbang. | 🟡 | Belum diuji. |
| 8 | **Outbound Cepat · Data cage hasil scan.** | Setelah scan, langsung tampilkan customer, SKU, lot, lokasi asal, serta sisa dus atau kg pada cage. | 🟡 | Belum diuji. |
| 9 | **Outbound Cepat · Jumlah pengambilan dan data pengiriman.** | Admin memilih **Cage utuh** atau **Sebagian**. Untuk sebagian, Admin mengisi jumlah yang diambil dalam dus atau kg sesuai satuan SKU. Sediakan isian plat truk, tujuan, nomor PO atau surat jalan customer (opsional), serta plug-in dan lembur. | 🟡 | Belum diuji. |
| 10 | **Outbound Cepat · Pengambilan cage utuh.** | Saat Admin menekan **Simpan**, catat stok keluar, kosongkan petak asal secara otomatis di peta, dan cetak surat jalan ber-QR. **Konfirmasi ke Kent.** Jika masih ada cage lain di petak asal, apakah peta menampilkan sisa tumpukan dan baru menandai petak kosong setelah cage terakhir keluar? | 🟡 | Belum diuji. |
| 11 | **Outbound Cepat · Pengambilan sebagian.** | Tampilkan isian berat sisa langsung di tab yang sama. Setelah timbang, tampilkan aksi **Dus sudah naik truk**. Masukkan cage berisi sisa barang ke antrean **Peletakan** seperti biasa. | 🟡 | Belum diuji. |
| 12 | **Outbound Cepat · Beberapa cage untuk satu truk.** | Setelah cage pertama, tampilkan **Tambah cage lain ke order ini**. Beberapa cage untuk satu truk harus tercantum dalam satu order dan satu surat jalan ber-QR. **Konfirmasi ke Kent.** Jika Admin menambah cage setelah cage pertama disimpan, apakah surat jalan yang sama dicetak ulang setelah penambahan, atau cukup dicetak sekali setelah semua cage masuk? | 🟡 | Belum diuji. |
| 13 | **Outbound Cepat · Catatan FIFO untuk Supervisor.** | Jika cage yang keluar mendahului cage yang lebih tua, catat kejadian itu untuk laporan Supervisor. Pencatatan berjalan di belakang layar tanpa pop-up untuk Admin. | 🟡 | Belum diuji. |

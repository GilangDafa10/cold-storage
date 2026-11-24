# Revisi Klien WMS Cold Storage

**24 November 2026**

## Ringkasan

Masukan Kak Ryan mencakup penataan cage dan FIFO, satuan barang, timbang sebagian, konfirmasi muat, serta printer label.

## Progres revisi

`███████████████████████░░░░░░░` **76,5% selesai (13 dari 17 poin)**

1 terbuka · 1 perlu diperiksa · 1 menunggu keputusan printer · 1 menunggu uji cetak

## Arti status

- ✅ **Selesai.** Target revisi sudah terpenuhi.
- 🟡 **Terbuka.** Revisi masih perlu dikerjakan.
- 🔍 **Perlu diperiksa.** Temuan perlu dicek, direproduksi, atau diuji ulang.
- ⚠️ **Menunggu pengujian.** Uji masih menunggu klien atau perangkat yang diperlukan.
- ⏳ **Menunggu tindak lanjut.** Poin masih menunggu data, keputusan, atau tindakan pendukung.

## Daftar revisi

| No. | Temuan | Target revisi | Status | Hasil uji |
| ---: | --- | --- | --- | ---: |
| 1 | **Tinggi tumpukan maksimal.** Ryan melaporkan kapasitas petak masih bercampur antara 10 dan 3. | Tambahkan pengaturan **Tinggi tumpukan maksimal** dengan nilai awal 8. Kapasitas setiap petak mengikuti nilai pengaturan ini. | ✅ | **205/205 petak produksi berkapasitas 8.** Penempatan cage ke-9 ditolak. Form sebaris tanpa garis terbawah lulus uji Chrome pada 1440, 390, dan 320 px. Simpan dan muat ulang nilai 8 → 7 → 8 lulus di QA. [Laporan dan screenshot](../../reports/2026-11-24-tinggi-tumpukan/laporan.md) |
| 2 | **Isi satu lajur.** Ryan memberi contoh petak A01 dan A02 sebagai satu lajur. | Satu lajur hanya boleh berisi barang dari satu pelanggan, satu SKU, dan satu kelompok FIFO. Selisih tanggal masuk paling awal dan paling akhir dalam kelompok maksimal 7 hari. | ✅ | **Lulus setelah deploy.** Server menerima selisih 7 hari dan menolak 8 hari, pelanggan berbeda, serta SKU berbeda. Chrome lulus 2/2 pada pasangan petak dengan data QA. [Laporan dan screenshot](../../reports/2026-11-24-poin-2-lajur/laporan.md) · Tampilan Pindah Lokasi konsep 1 lulus uji desktop dan HP. [Hasil uji tampilan](../../reports/2026-11-24-pindah-lokasi-ringkas/laporan.md) |
| 3 | **Urutan pengisian dan pengambilan lajur.** | Saat peletakan, isi petak belakang lebih dulu. Saat pengambilan, ambil dari petak depan lebih dulu. | ✅ | Chrome pascadeploy lulus pada pasangan QA 5-A01/5-A02. Depan dapat diisi sesudah belakang penuh. Belakang dapat diambil sesudah depan kosong. Master produksi belum memiliki pasangan lengkap. [Hasil uji dan screenshot](../../reports/2026-11-24-poin-3-urutan-lajur/uji-fisik/hasil.md) |
| 4 | **Kiriman SKU yang sama di luar kelompok FIFO.** Barang baru dapat menutup akses ke barang lama. | Arahkan kiriman ke lajur baru jika tanggal masuknya membuat rentang tanggal di lajur lama melebihi 7 hari. | ✅ | Tepat 7 hari, lajur lama masih boleh dipakai. Pada 8 hari, Inbound mengarahkan kiriman dan label ke lajur lain. Draft lama ikut diperbarui. [Hasil uji dan screenshot](../../reports/2026-11-24-poin-4-lajur/laporan.md) |
| 5 | **Pengaman FIFO untuk cage yang lama tertimbun.** | Periksa apakah batas umur tertimbun tersedia di Pengaturan dengan nilai awal 30 hari. Setelah batas terlampaui, cage tertua wajib diambil meskipun tumpukan harus dibongkar. | ✅ | **30 hari** di Pengaturan. Tepat 30 hari urutan biasa berlaku. Pada 31 hari cage tertua dipilih dan PDA meminta bongkar. Simulasi baca-saja di produksi mengonfirmasi batas ini. [Laporan dan screenshot](../../reports/2026-11-24-poin-5-fifo/laporan.md) |
| 6 | **Prioritas kedaluwarsa.** | Periksa apakah cage dengan tanggal kedaluwarsa paling dekat didahulukan saat tanggal kedaluwarsa diisi. | ✅ | Lima rencana pengambilan produksi mendahulukan tanggal terdekat. Pada uji Chrome, Admin dan PDA memilih P06003 yang kedaluwarsa 28 November. [Laporan dan screenshot](../../reports/2026-11-25-poin-6-kedaluwarsa/laporan.md) |
| 7 | **Peringatan untuk Supervisor.** | Periksa apakah peringatan “cage tertimbun lama” muncul di Home Supervisor saat batas umur tertimbun terlampaui. | ✅ | Tepat 30 hari belum ada peringatan. Pada hari ke-31, Home Supervisor menampilkan cage, lokasi, dan lama tertimbun. Peringatan hilang setelah penghalang dipindahkan. [Laporan dan screenshot](../../reports/2026-11-24-poin-7-home-fifo/laporan.md) |
| 8 | **Satuan outbound.** | Satuan keluar mengikuti satuan SKU dan terkunci. SKU yang masuk per dus juga keluar per dus. Pilihan kg hanya tersedia untuk SKU yang ditandai di master. | ✅ | Satuan terkunci sesuai SKU. Chrome pascadeploy menyimpan satu order QA berisi **6,5 kg dan 3 dus**. Server menolak satuan yang berbeda dari master. [Hasil uji dan screenshot](../../reports/2026-11-25-poin-8-satuan-outbound/laporan.md) · [Uji gabungan inbound–outbound](../../reports/2026-11-25-poin-8-9-satuan/laporan.md) |
| 9 | **Jumlah dus saat inbound.** | Wajibkan pengisian jumlah dus pada penerimaan SKU yang bersatuan dus. | ✅ | Chrome pascadeploy menolak SKU dus dengan jumlah kosong atau 0. Penerimaan 10 dus dan penerimaan 100 kg tanpa dus berhasil. Order berikutnya menyimpan 3 dus dan 6,5 kg sesuai master. [Laporan dan screenshot](../../reports/2026-11-25-poin-8-9-satuan/laporan.md) |
| 10 | **QR nomor order di surat jalan.** Saat ambil sebagian, Forklift Dock masih harus mengetik nomor order untuk konfirmasi muat. | Cantumkan QR berisi nomor order pada surat jalan agar Forklift Dock dapat memindainya saat konfirmasi muat. | ✅ | QR terbaca pada kedua salinan. Dalam uji PDA setelah deploy, Dock memindai surat jalan dan mengonfirmasi muat 8 dus tanpa mengetik. [Laporan dan screenshot](../../reports/2026-11-25-poin-10-qr-surat-jalan/laporan.md) |
| 11 | **Nomor order di halaman Admin.** | Saat Admin membuka **Konfirmasi muat** dari halaman order, kolom nomor order otomatis terisi dengan nomor order tersebut. | ✅ | Di Proses dan Daftar Transaksi, nomor order yang dipilih otomatis terisi. Dua order QA berhasil dikonfirmasi tanpa mengetik. Cage utuh tetap memerlukan scan. [Hasil uji dan screenshot](../../reports/2026-11-25-poin-11-nomor-order/laporan.md) |
| 12 | **Akses timbang lewat scan cage.** Saat ini Admin harus membuka Daftar Transaksi → ikon pensil → Proses tugas untuk menemukan tombol timbang. | Saat Admin memindai cage berstatus **Menunggu timbang Admin**, langsung buka jendela **Timbang sisa cage** dengan cage dan jumlah dus sudah terisi. Scan ini juga berlaku dari halaman Inbound. | 🟡 | — |
| 13 | **Daftar cage yang menunggu timbang.** | Tampilkan daftar **Menunggu timbang** di bagian atas halaman **Outbound > Proses** hanya jika ada cage yang menunggu. Sediakan tombol **Timbang** pada setiap baris untuk membuka jendela timbang cage tersebut. | ✅ | Uji setelah deploy lulus. Admin menimbang 3 dus dan 8 dus dari baris masing-masing. Daftar hilang saat habis dan muncul kembali saat cage baru siap. [Laporan dan screenshot](../../reports/2026-11-25-poin-13-menunggu-timbang/laporan.md) |
| 14 | **Konfirmasi muat setelah timbang sebagian.** | Setelah Admin menekan **Kirim** pada jendela timbang, tampilkan tombol **Dus sudah naik truk** di jendela yang sama. Gunakan nomor order terkait agar Admin bisa mengonfirmasi muat tanpa mengetik nomor order. | ✅ | Dari jendela timbang, **Dus sudah naik truk** mencatat muat untuk order yang sesuai. **Nanti** membiarkan muat menunggu. [Hasil uji dan screenshot](../../reports/2026-11-25-poin-14-konfirmasi-muat/laporan.md) |
| 15 | **Status dan lokasi pada detail cage P00255.** Menurut Ryan, detail masih menampilkan **Tersimpan** dengan lokasi “belum tersedia” meski cage sudah diambil dan berada di transit. | Periksa status dan lokasi yang tampil pada tahap ini. Detail cage perlu mencerminkan kondisi aktual. Ryan mengusulkan label **Di transit** atau **Menunggu timbang**. | 🔍 | — |
| 16 | **Pilihan printer label timbangan.** Kak Ryan meminta rekomendasi sebelum membeli. | TE200 USB untuk satu komputer timbangan. TE210 jika perlu akses langsung lewat LAN. Keduanya bisa memakai profil cetak Chrome tanpa dialog. [Panduan cetak](../windows-label-printing.md) | ⏳ | PDF WMS berisi dua label 100 × 150 mm per cage. Barcode keduanya terbaca pada uji digital 203 dpi. Menunggu pilihan Kak Ryan. [Hasil uji dan screenshot](../../reports/2026-11-25-poin-16-printer/laporan.md) |
| 17 | **Uji cetak label fisik.** Unit belum dibeli. Ryan akan mengabari saat printer tersedia. | Setelah unit tersedia, uji **Simpan & Cetak** dari komputer Admin timbangan dengan label **Yupo 100 × 150 mm** dan **ribbon full resin 110 mm**. Pastikan tercetak **2 label per cage** tanpa dialog. | ⚠️ | Uji aplikasi sebelumnya memverifikasi ukuran dan dua salinan. Uji fisik menunggu unit. |

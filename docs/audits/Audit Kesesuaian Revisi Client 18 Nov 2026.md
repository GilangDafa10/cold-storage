# Audit kesesuaian revisi client 18 November 2026

## Tindak lanjut perbaikan — 20 November 2026

Audit di bawah merekam kondisi **sebelum perbaikan**. Setelah persetujuan pengguna, statusnya menjadi:

| Temuan | Status sekarang |
|---|---|
| F01 — dasar toleransi berat partial | Diperbaiki: memakai berat bersih sisa, bawaan 10%, dapat diatur, alasan di luar toleransi. |
| F03 — impor aset client | Diperbaiki: kode aset dipertahankan, kode/nama jenis palet, tare, pemilik dan catatan didukung; format lama dan proteksi aset aktif tetap berlaku. |
| F04 — kelengkapan penagihan | Email, termin, flag PPh, tarif informasi dan kode Coretax tersedia. Invoice **baru** menyimpan snapshot; termin kosong mengikuti bawaan 0 hari. PPh ditampilkan pada PDF/rincian/popup sebagai informasi dari subtotal setelah diskon sebelum PPN, tanpa mengurangi total, sesuai keputusan pengguna. Kode Coretax adalah kolom ekspor opsional; belum mengklaim format upload resmi. |
| F06 — metadata dan pengaturan | Field master dilengkapi; batas SKU menjadi pengaturan yang dipakai dashboard, inbound dan model; toleransi partial dapat diatur. Masa simpan master tidak otomatis mengubah kedaluwarsa penerimaan. |
| F07 — pemicu jadwal server | Aktif satu kali di akun layanan, jadwal WIB tetap; worker impor memuat kode baru. Empat izin baca file lama yang menghalangi akun layanan turut diperbaiki. |
| F02 — rumus sewa bulan kalender | **Ditunda atas jawaban pengguna**, menunggu client. Rumus live dipertahankan. |
| F05 — tarif bertanggal | **Ditunda atas jawaban pengguna**, menunggu aturan pemilihan tanggal dari client. |
| D01–D06 — data operasional final | **Menunggu data final Kent**, sesuai jawaban pengguna. Tidak mengubah data gudang dengan data contoh. |

130 tes PHP unik terkait lulus dalam kelompok pemeriksaan; 148 template Blade lolos pemeriksaan sintaks. Perubahan diuji terpisah, dicadangkan, lalu dipasang atomik. Semua kolom lama di 15 tabel live identik sebelum/sesudah pemasangan; health/login/PDA tetap normal. Jadwal terpasang dan pemicunya berjalan, tetapi eksekusi bisnis pada jadwal mendatang belum terjadi pada saat verifikasi. Tidak membuat transaksi uji di produksi, tidak commit/push. Bukti dan backup privat: `/tmp/coldstorage-client-fixes-20261120`.

Tanggal pemeriksaan: **20 November 2026**. Snapshot database: **21.11 WIB**. Objek: aplikasi yang dilayani dari `/home/coldstorage`, dibandingkan dengan seluruh lima berkas dalam `docs/revisions/18 Nov 26`.

**Kesimpulan: sebagian besar fitur inti Addendum 1–2 dan klarifikasi bongkar muat sudah tersedia serta lulus pengujian terkait, tetapi project belum dapat dinyatakan sepenuhnya sesuai dengan paket client.** Ada perbedaan aturan berat sisa dan sewa palet, ketidakcocokan impor aset, beberapa field master yang belum tersedia, serta konfigurasi/data live yang belum siap menjadi master operasional final.

Laporan ini membedakan kemampuan aplikasi, isi data live, dan pembuktian dengan perangkat fisik. Kelulusan tes aplikasi tidak otomatis berarti semua kebutuhan client sudah tercakup.

## Dokumen dan aturan pembanding

| Acuan | Isi dan kedudukan |
|---|---|
| [Addendum 1](../revisions/18%20Nov%2026/Addendum_1_Brief_WMS_Kent.pdf) | Bertanggal 10 November 2026, 7 halaman: rekomendasi lokasi, FIFO kelompok, pengembalian sisa, kontainer/lot, kecepatan pelanggan, pemilik aset, sundries. |
| [Addendum 2](../revisions/18%20Nov%2026/Addendum_2_Brief_WMS_Kent.pdf) | Bertanggal 11 November 2026, 4 halaman. Menggantikan ketentuan lama tentang barcode label, cetak ulang partial, tare individual, dan format aset. |
| [Klarifikasi add on WMS](../revisions/18%20Nov%2026/add%20on%20WMS.pdf) | Rak ditunda; tidak perlu ST-RAK sekarang; BM-KG dari neto, sekali menurut perjanjian; tarif inbound/outbound per palet nol. Tanggal tidak tercantum pada isi PDF. |
| [Master Data WMS Kent](../revisions/18%20Nov%2026/Master_Data_WMS_Kent.xlsx) | Versi 11 November, 13 sheet. Memuat 966 petak lantai; banyak sheet lain merupakan templat atau contoh, bukan master final yang sudah disetujui. |
| [Contoh label P00251](../revisions/18%20Nov%2026/label-inbound-P00251.pdf) | Dua halaman label identik, nomor penerimaan R00000705, kode aset P00251, lokasi 5-B01. |

Addendum 2 mengungguli Addendum 1 pada poin yang bertentangan. Klarifikasi khusus shelving dan BM dipakai untuk kedua topik tersebut. MNP adalah gudang pembanding menurut Addendum 2; tidak diperlakukan sebagai customer Kent yang wajib didaftarkan.

Brief awal 15 halaman yang disebut addendum tidak berada dalam folder ini. PDF `Review 18 Nov.pdf` di folder induk adalah revisi UI 20 halaman yang berbeda. Karena itu laporan ini mengaudit paket lima berkas yang diminta, bukan menyatakan seluruh brief awal atau semua revisi UI sudah memenuhi acceptance.

Nilai Excel dibaca bersama format sel: **0,12 = 12%; 0,02 = 2%; 0,1 = 10%**, bukan 0,1%. Baris abu-abu adalah contoh dan kolom kuning perlu konfirmasi client. Angka tare 125,5/17 kg dan tarif contoh tidak dianggap wajib untuk seluruh aset/customer.

## Temuan yang perlu ditindaklanjuti

Prioritas **P1** berarti perlu diselesaikan atau disepakati sebelum penerimaan operasional/billing. **P2** berarti kelengkapan fungsi/setup yang perlu ditutup sesuai jadwal implementasi. Tidak ada perbaikan aplikasi atau perubahan data produksi dalam audit ini.

### F01 P1 Pemeriksaan partial memakai dasar berat yang berbeda

**Client:** sheet Pengaturan, baris 10: toleransi 10% untuk kewajaran **berat sisa**, terhadap proporsi dus.

**Aplikasi:** [AdminDockService.php](/home/coldstorage/app/Services/AdminDockService.php:36) menghitung deviasi terhadap **berat keluar**, dengan batas tetap `.10`. Pengaturan `inbound_weight_tolerance_percent` digunakan untuk inbound, bukan parameter partial ini.

Dua percobaan melalui service aktual, dengan database uji terpisah:

| Stok awal | Pengambilan | Sisa menurut proporsi | Sisa hasil timbang | Deviasi sisa | Hasil aplikasi tanpa alasan |
|---|---|---|---|---|---|
| 10 dus, 100 kg neto | 9 dus | 1 dus, 10 kg | 12 kg | **20%** | **Diterima**; deviasi berat keluar hanya sekitar 2,22%. |
| 10 dus, 100 kg neto | 1 dus | 9 dus, 90 kg | 86 kg | **4,44%** | **Ditolak sampai alasan diisi**; deviasi berat keluar 40%. |

Dampaknya, peringatan bisa terlewat pada sisa yang menyimpang besar, atau muncul untuk sisa yang masih dalam toleransi client. Berat aktual tetap disimpan; masalahnya adalah dasar pengecekan kewajaran. Selaraskan rumus dan pengaturannya dengan definisi client, lalu uji kedua arah kasus di atas.

### F02 P1 Sewa per palet belum menggunakan definisi bulan kalender dalam Excel

**Client:** sheet Jenis_Tarif, baris 2, ST-PLT: “Bulanan, dihitung per bulan kalender.”

**Aplikasi:** [BillingCalculator.php](/home/coldstorage/app/Services/Billing/BillingCalculator.php:127) dan [BillingPeriodCalculator.php](/home/coldstorage/app/Services/BillingPeriodCalculator.php:89) memakai bulan yang berawal dari tanggal masuk, kemudian sisa hari dengan tarif bulanan dibagi 30. Jadwal pembuatan invoice memang bulanan kalender, tetapi itu berbeda dari rumus sewa.

Probe dengan **tarif ilustrasi Rp300.000 per palet per bulan**, masuk 15 November, masih disimpan sampai Desember:

| Bulan invoice | Hasil mesin sekarang |
|---|---|
| November | 16 hari × Rp10.000 = Rp160.000. |
| Desember, setelah November ditagih | 31 hari × Rp10.000 = **Rp310.000**, bukan satu baris satu bulan Rp300.000. |

Ini perbedaan terhadap rumusan Excel, bukan kesimpulan bahwa semua invoice yang sudah terbit salah. Aturan rolling juga tercatat sebagai keputusan terdahulu di RULES/PROGRESS. Perlu keputusan eksplisit client untuk ST-PLT: satu bulan kalender, prorata bulan pertama/terakhir, dan penyebut prorata. Jangan menerapkan perubahan retrospektif ke invoice terbit tanpa rekonsiliasi.

### F03 P1 Jalur impor Cage Asset belum cocok dengan sheet client

[Importer aset](/home/coldstorage/app/Filament/Imports/CageAssetImporter.php:38) menerima Nomor Lama, **nama** Jenis Palet, dan Kondisi. Sheet client membawa Kode aset, **kode** jenis palet, Tare individual, Pemilik cage, dan Catatan.

Probe membuktikan:

- `CG-STD` tidak dapat dicocokkan dengan jenis palet bernama “Cage besi standar” melalui importer saat ini.
- Setelah nama palet disesuaikan dan Kode aset dipetakan ke Nomor Lama, input ilustrasi `C00999` dibuat menjadi **C00001**, sementara C00999 hanya disimpan sebagai `nomor_lama`.
- Tare individual **125,5 kg tidak terbawa**, menjadi kosong. Pemilik dan catatan juga tidak tersedia dalam daftar kolom importer.
- [Pencarian barcode](/home/coldstorage/app/Services/CageLookupService.php:29) membaca `kode`/`barcode`, bukan `nomor_lama`. Menyimpan kode pelat sebagai Nomor Lama saja tidak menjadikannya barcode yang bisa dipindai.

Form pengelolaan tare dan pemilik sudah ada; kekurangan ini khusus jalur impor. Perlu pemetaan impor yang mempertahankan identitas fisik existing serta mengikutkan tare/pemilik. Jangan langsung mengimpor sheet aset client lewat pola lama atau mengganti nomor pelat massal.

### F04 P2 Beberapa field penagihan dalam master client belum tersedia

| Permintaan Excel | Kondisi aplikasi |
|---|---|
| Pelanggan F: Email tagihan | Tidak ada field khusus di skema/model/form pelanggan. PIC dan telepon tersedia. |
| Pelanggan H: Termin hari; Pengaturan baris 16: termin bawaan | Tidak ada termin pelanggan/default. [Generate invoice](/home/coldstorage/app/Services/InvoiceGenerationService.php:838) menetapkan jatuh tempo sama dengan tanggal terbit; tanggal bisa dikoreksi pada invoice, tetapi bukan otomatis dari termin pelanggan. |
| Pelanggan I: potong PPh 23; Pengaturan baris 7: informasi 2% | Flag pelanggan, pengaturan, dan informasi PPh 23 pada invoice belum ditemukan di implementasi saat ini. |
| Pengaturan baris 6: kode faktur Coretax 04 | Tidak ada field kode tersebut. [Export e-Faktur](/home/coldstorage/app/Filament/Exports/EFakturInvoiceExporter.php:42) berisi NPWP, DPP, PPN, nomor invoice dan tanggal, sehingga keberadaan export belum membuktikan pemenuhan kebutuhan kode 04. |

PPN 12% dan faktor DPP 11/12 **sudah tersedia dan sesuai angka pada workbook**. Audit ini membandingkan implementasi dengan dokumen client; bukan verifikasi regulasi perpajakan atau uji upload ke Coretax.

### F05 P2 Tarif belum mempunyai tanggal mulai berlaku

Sheet Tarif D meminta “Berlaku mulai”, contoh 1 Desember 2026. [RateCard](/home/coldstorage/app/Models/RateCard.php:25), skema live dan form tarif tidak menyimpan tanggal efektif atau versi tarif berdasarkan tanggal.

Tarif yang dipilih mesin berasal dari nilai rate card yang ada saat perhitungan. Akibatnya tarif masa depan tidak dapat disiapkan sebagai jadwal efektif melalui field ini. Baris invoice yang sudah tersimpan mempunyai snapshot, tetapi itu tidak menggantikan kebutuhan tarif bertanggal untuk tagihan yang belum dibuat. Perlu aturan pemilihan tarif berdasarkan tanggal transaksi/periode sebelum fitur ini ditambahkan.

### F06 P2 Metadata master dan beberapa pengaturan belum lengkap

- **Produk H, Masa simpan (hari):** belum ada field pada [Product](/home/coldstorage/app/Models/Product.php:49). Tanggal kedaluwarsa per penerimaan tersedia, tetapi durasi master produk tidak tersimpan.
- **Jenis_Palet:** kode CG-STD/PL-PLS, dimensi, dan catatan dari sheet tidak mempunyai field khusus. Jumlah aset terdaftar bisa dihitung dari Cage Asset, tetapi bukan input jumlah fisik hasil opname seperti kolom workbook.
- **Cage_Asset, Catatan:** belum mempunyai field khusus.
- **Batas melengkapi SKU:** pengingat/status 24 jam sudah tersedia, namun [batas 24 jam](/home/coldstorage/app/Models/Cage.php:128) ditulis tetap dalam kode, belum menjadi pengaturan yang bisa diubah. Nilai awalnya cocok dengan workbook.

Kapasitas awal lantai 10 tersedia pada form lokasi, minimum tarif harian 10 tersedia per Jenis Tarif, dan prefix nomor invoice tersedia. Tidak semua perbedaan struktur master otomatis membutuhkan layar baru; konfirmasikan field mana yang harus disimpan, bukan hanya menjadi catatan persiapan client.

### F07 P2 Jadwal otomatis ada dalam kode tetapi pemicunya belum ditemukan di server ini

[Definisi jadwal](/home/coldstorage/routes/console.php:24) menyarankan kecepatan pelanggan setiap tanggal 1 pukul 01.00 WIB; pengingat SKU harian pukul 08.00 WIB juga terdaftar. Tes pembuatan saran, persetujuan Supervisor, dan definisi jadwal lulus.

Pada host yang melayani aplikasi saat audit, tidak ditemukan pemicu WMS `schedule:run`/`schedule:work` di crontab root, cron sistem, konfigurasi systemd yang diperiksa, maupun proses yang berjalan. Timer `coldstorage` yang ditemukan hanya perpanjangan sertifikat. Layanan `scj-worker` adalah project `/home/scj`, bukan bukti scheduler project ini. Log scheduler/kecepatan/SKU yang diharapkan juga tidak ditemukan.

Statusnya **belum terbukti berjalan otomatis di live**; pemicu dari mesin eksternal belum diperiksa. Catatan PROGRESS lama yang menyebut cron terpasang tidak cukup untuk menyatakan host saat ini sudah menjalankannya. Pastikan pemicu aktual sebelum menjanjikan pengingat/saran otomatis. Perhitungan kecepatan memang boleh fase berikutnya menurut Addendum 1; klasifikasi manual tetap perlu disiapkan sekarang.

## Kesiapan data dan konfigurasi live

Data berikut adalah hasil baca-saja database aktif, bukan data test. Riwayat project menyebut penggunaan data showcase; angka-angka ini menunjukkan pekerjaan persiapan produksi yang tersisa, bukan instruksi menghapus atau menimpa data sekarang.

### D01 Daftar lokasi belum sama dengan workbook

| Nomor kamar menurut denah Excel | Petak lantai Excel | Petak lantai live |
|---|---:|---:|
| 1 | 186 | 79 |
| 2 | 250 | 42 |
| 4 | 94 | 32 |
| 5 | 250 | 46 |
| 6 | 186 | 2 |
| 7 | Tidak tercantum | 2 |
| 8 | Tidak tercantum | 2 |
| **Total** | **966** | **205** |

Dengan asumsi sementara nomor kamar Excel = nomor live dan normalisasi `1-A1` menjadi `1-A01`: **201 kode cocok, 765 kode Excel belum ada, 4 kode live di luar daftar Excel**. Dari 201 kode yang sama, **120 berbeda pada setidaknya satu atribut lajur/kedalaman/kapasitas**. Contoh 1-E01: kapasitas Excel 10, live 3. Kapasitas boleh disesuaikan menurut client, sehingga perbedaan kapasitas sendiri bukan otomatis bug.

**Uji kemampuan impor:** semua **966/966 baris** diproses berhasil oleh LocationImporter dalam database kosong terpisah, tanpa kegagalan. Ini uji data setelah pemetaan kolom dan pembentukan nilai kode hasil formula, bukan klaim upload XLSX lengkap berhasil dari browser.

Workbook sendiri meminta konfirmasi nomor kamar sebelum impor. Pemetaan fisik, arah akses CS-4, kapasitas, dan stok existing harus disepakati sebelum memperlakukan selisih ini sebagai daftar petak yang boleh langsung ditambahkan/dipindahkan.

### D02 Prioritas ukuran kamar belum aktif sesuai addendum

`large_lot_min_cages` di live **kosong**. [Pemilihan ukuran kamar](/home/coldstorage/app/Services/LocationSuggestionService.php:50) hanya bekerja bila ambang dan perkiraan jumlah cage tersedia; akibatnya prioritas “lot besar ke kamar besar” belum aktif.

Aturan kamar eksplisit saat snapshot hanya untuk kamar 6, 7, 8. Kamar 6 diberi ukuran **large**, sedangkan CS-6 pada workbook **Sedang** jika nomor keduanya memang sama. Kamar 1/2/4/5 belum mempunyai aturan ukuran/zona eksplisit. Proteksi kategori/halal dan pemisahan babi sudah ada dalam kode dan tes; konfigurasi final gudang tetap belum terbukti sesuai denah client.

### D03 Kecepatan dan mode FIFO pelanggan belum seragam dengan aturan baru

Dari **24 pelanggan**, **18 belum mempunyai kelas kecepatan keluar**; 6 sudah terisi. Artinya saran dekat/jauh pintu berdasarkan kelas belum berlaku bagi mayoritas master yang terdaftar.

Mode pelanggan: 6 `arrival_window`, 14 `strict`, masing-masing 1 `fefo`, `calendar_week`, `inbound_order`, dan `calendar_month`. Produk juga bisa meng-override mode. Mesin kelompok kedatangan 7 hari sudah bekerja, tetapi **tidak otomatis berlaku bagi semua pelanggan existing**. Tentukan mana konfigurasi showcase/pengecualian yang disetujui, dan mana yang harus mengikuti aturan terbaru; jangan mengganti massal tanpa persetujuan operasional.

### D04 Tarif BM dan sundries perlu dilengkapi dengan harga final

- Hanya **2 dari 24 pelanggan** mempunyai rate card dengan pemicu BM/handling.
- **16 tarif inbound dan 15 tarif outbound semuanya nol**, sesuai klarifikasi.
- Sundries sudah mempunyai **8 rate card pada 8 pelanggan**; daftar/harga final dari Kent tetap perlu dikonfirmasi karena workbook menyatakan menyusul.
- Bila BM belum memiliki satu tarif yang cocok, [mesin billing](/home/coldstorage/app/Services/InvoiceGenerationService.php:776) memberi peringatan dan melewati baris BM; bukan menebak nominal.

Angka cakupan ini tidak membuktikan semua 22 pelanggan yang belum punya BM sedang membutuhkan tagihan. Namun sebelum operasional final, setiap perjanjian yang memakai BM harus mempunyai tarif yang sesuai produk/customer.

### D05 Identitas aset sudah didukung tetapi persiapan master belum selesai

Ada **451 aset**, hanya **1 mempunyai tare individual**. Fallback ke tare Jenis Palet memang sesuai addendum; 450 tare individual kosong bukan otomatis kesalahan. Pengukuran fisik tetap diperlukan untuk aset yang akan memakai tare khusus.

Dari **8 Jenis Palet**, hanya **2 sudah memiliki prefix baru P**, dan **6 belum dikonfigurasi prefix C/P**, termasuk jenis bernama Cage Besi. Generator menolak jenis yang belum dikonfigurasi. Aset lama tetap dapat dipakai; pembuatan aset baru dengan jenis tersebut perlu pengisian prefix oleh petugas yang berwenang.

### D06 Data akun belum dibuktikan sebagai daftar final client

Ada 9 akun, 8 aktif. **4 akun aktif memakai email/nama akun yang cocok pola contoh/demo/test**. Ini indikator untuk ditinjau, bukan bukti tunggal bahwa keempat akun boleh dihapus. Sheet Pengguna meminta akun demo dihapus sebelum go-live. Verifikasi daftar operator nyata dan pertahankan akses Supervisor yang diperlukan sebelum penertiban akun.

## Matriks Addendum 1

Status **Sesuai** di tabel ini berarti implementasi yang disebut telah ditelusuri dan diuji, dengan batas kesiapan live yang ditulis pada kolom hasil.

| Acuan | Permintaan | Hasil |
|---|---|---|
| §1 | Perkiraan jumlah cage per SKU per kedatangan; ambang awal 3; override Admin per SKU | **Sesuai dalam implementasi.** InboundStoragePlanService dan 14 tes terkait lulus; bukan dihitung dari total truk. |
| §1, add on §1 | Selama rak belum tersedia/ditunda, otomatis lantai | **Sesuai dan aktif.** `rack_storage_enabled=false` di konfigurasi live, tidak ada lokasi rak pada snapshot. |
| §2 | Kelompok customer + SKU + kedatangan dalam 7 hari; kelompok tertua dahulu | **Sesuai dalam mesin.** 13 tes FifoArrivalWindow lulus. Penerapan master existing masih sebagian, lihat D03. |
| §2 | Cage terjangkau/paling atas dahulu; bongkar menjadi jalan terakhir | **Sesuai.** Kasus tumpukan, akses depan dan fallback kelompok tertua tercakup tes FIFO/BlockLaneWorkflow. |
| §2 | Supervisor boleh mengambil kelompok lebih baru dengan pengendalian | **Sesuai pada pengujian terkait.** Admin dibatasi terhadap kelompok lebih baru; snapshot kelompok dipertahankan. |
| §2 | Sisa partial: tumpukan asal, lajur customer/SKU sama, lalu petak kosong | **Sesuai.** 12 tes ReturnLocationPriority lulus, termasuk fallback, reservasi dan tujuan yang sudah dikunci PDA. |
| §3 | Kontainer sekali per truk, validasi checksum, bisa dinonaktifkan Supervisor | **Sesuai.** 11 tes transport lulus; live validasi aktif. |
| §3 | Lot: kontainer → surat jalan → plat dan tanggal; manual tetap boleh | **Sesuai.** Prioritas, lintas tengah malam, dan ketahanan header antarcage diuji. Lot tidak menjadi dasar perhitungan tarif pada jalur billing yang diperiksa. |
| §4 | Prioritas zona, ukuran lot, kecepatan, blok pelanggan | **Sebagian di live.** Mesin dan 15 tes prioritas lulus, tetapi konfigurasi D02/D03 belum lengkap. |
| §4 | Manual Cepat/Sedang/Lambat oleh Supervisor | **Fungsi sesuai; data belum lengkap.** 18 pelanggan belum terisi. |
| §4 | Saran bulanan dari 90 hari, persetujuan Supervisor, tidak berubah sendiri | **Fungsi sesuai; otomatisasi live belum terbukti.** 12 tes lulus; lihat F07. Fitur ini boleh fase berikutnya. |
| §5, dikoreksi A2 | Pemilik aset default Kent; aset customer dibatasi pada customer tersebut | **Sesuai pada model/form.** 17 tes ownership lulus. MNP tidak wajib dijadikan customer. Impor belum lengkap, lihat F03. |
| §5, dikoreksi A2 | Palet tanpa tag punya identitas, dicetak dua lembar | **Sesuai.** Format baru P + 5 angka mengikuti Addendum 2; 15 tes untagged dan tes format lulus. |
| §6 | Sundries pilih item tetap per order, otomatis ke invoice bulanan | **Sesuai.** 15 tes lulus: snapshot tarif, pembatalan, pencegahan dobel dan kedua alur order. Harga final tetap input client. |
| §6 | Webcam foto setiap cage | **Opsional/fase berikutnya.** Belum ditemukan alur capture otomatis di timbangan; tidak dihitung sebagai kegagalan fitur wajib sekarang. |
| §7 | Lokasi berupa rekomendasi yang boleh diubah; format blok baru | **Sesuai dalam implementasi.** Kode seperti 5-B17 didukung; nomor 1–9 ditampilkan dengan padding, misalnya 5-B01. Alias impor tanpa padding dipertahankan. Peta fisik tetap memerlukan D01. |

## Matriks Addendum 2 dan klarifikasi billing

| Acuan | Permintaan | Hasil |
|---|---|---|
| A2 §1 | Satu nomor penerimaan unik tiap siklus isi | **Sesuai.** 14 tes StockReceiptIdentity lulus; live 413 siklus mempunyai 413 nomor unik, tidak ada yang kosong. |
| A2 §1 | Barcode nomor penerimaan, kode aset tetap teks besar | **Sesuai.** Controller mengodekan `labelBarcode()`, layout dan contoh PDF cocok pada struktur ini. |
| A2 §1 | Scan pelat dan label membuka stok sama; label lama tidak membuka siklus baru | **Sesuai pada tes lintas alur.** Putaway, pick, move, loading dan timbang Admin tercakup. |
| A2 §1 | Label stok OUT menampilkan tanggal keluar | **Sesuai.** Pesan “Stok ini sudah keluar pada …” diuji; tanggal berasal dari gate-out atau tanggal keluar yang tersedia. |
| A2 §1 | Label memuat tare, karton, kode dan nama produk | **Sesuai.** Terlihat pada PDF acuan dan template; 10 tes thermal label lulus. |
| A2 §2 | Partial memicu cetak, identitas tetap, nomor revisi bertambah | **Sesuai pada aplikasi.** 10 tes PartialLabelReprint lulus; live ada 22 siklus dengan revisi label >1. Keberhasilan cetak kertas belum diuji. |
| A2 §2 | QTY besar untuk tulis tangan, cetak ulang manual tetap ada | **Sesuai.** Kotak QTY, reprint/download, dan penanganan kegagalan cetak tersedia. |
| A2 §3 | Tare individual mendahului tare Jenis Palet; hanya Supervisor mengubah dan tercatat | **Sesuai pada model/form.** 11 tes lulus, termasuk tare nol, fallback, audit dan konflik edit. Impor tertinggal, F03. |
| A2 §3 | Aset baru C/P + 5 angka; nomor aset existing tetap | **Sesuai pada generator dan aset yang sudah terdaftar.** 10 tes format lulus. Pengimporan pelat existing masih perlu F03; prefix master D05. |
| A2 §4 | Fokus scan setelah simpan, scan sama diabaikan, cage berbeda tidak menimpa draft | **Sesuai pada kode/tes.** 11 tes backend presentation scan dan pengujian JavaScript lulus. |
| A2 §4 | Scan gagal dikosongkan; dua komputer mempunyai konteks masing-masing | **Sesuai pada pengujian aplikasi.** Sesi form dan guard terpisah diuji; scanner fisik dua timbangan belum diuji. |
| A2 §5 | Berat diketik; kewajaran berat wajib | **Inbound sesuai.** 7 tes kewajaran inbound lulus. Partial mempunyai perbedaan dasar pemeriksaan, F01. |
| A2 §5 | Palet plastik tersedia; gambar rak menunggu vendor | **Sesuai dengan penundaan.** Jenis plastik tersedia; kapasitas posisi rak 250–350 tidak diperlakukan sebagai jumlah final yang wajib dibuat. |
| Add on §1 | Rak ditunda; belum perlu ST-RAK; kelak memakai tarif storage palet | **Sesuai untuk tahap sekarang.** Fitur rak nonaktif dan ST-RAK tidak wajib. Perbedaan rumus storage palet tetap F02. |
| Add on §2 | BM-KG memakai neto, ditagih sekali sesuai perjanjian | **Sesuai dalam mesin.** 12 tes HandlingBilling lulus: invoice pertama atau keluar aktual, partial, retry, histori lama. Tarif live belum lengkap, D04. |
| Add on §2 | Default per pelanggan invoice pertama, boleh override inbound | **Sesuai.** Default/snapshot/override dan penguncian setelah ditagih diuji. Live 23 pelanggan first_invoice, 1 on_exit. |
| Add on §2 | Inbound/outbound per palet nol | **Sesuai.** Model memaksa nol; semua 31 rate card terkait pada snapshot bernilai nol. |

## Pemeriksaan 13 sheet master client

| Sheet | Kesesuaian dan pekerjaan tersisa |
|---|---|
| Panduan | Urutan persiapan tersedia sebagai arahan client. Aplikasi belum mempunyai satu importer seluruh workbook. Hanya LocationImporter dan CageAssetImporter yang ditemukan. |
| Pengaturan | Angka FIFO 7, ambang lantai 3, riwayat 90, validasi kontainer aktif, peringatan keluar 120, PPN 12 dan DPP 11/12 cocok. PPh/Coretax/termin belum lengkap; batas SKU tetap 24; toleransi partial F01. |
| Kamar | Aturan zona/ukuran ada; belum sama dengan daftar ukuran/nomor final client, lihat D02. Luas/pintu/status dari sheet belum merupakan master kamar lengkap di aplikasi. |
| Lokasi_Lantai | Seluruh 966 baris dapat diproses dengan pemetaan; data live berbeda. Kolom jenis blok/arah akses harus divalidasi terhadap denah, tidak cukup membandingkan kode saja. |
| Lokasi_Rak | Templat; ditunda sesuai klarifikasi. Tidak perlu mengisi kapasitas atau beban vendor berdasarkan tebakan. |
| Jenis_Palet | Nama/tare/prefix ada; kode master, dimensi, catatan dan jumlah fisik input belum lengkap. Data kosong pada contoh menunggu Kent. |
| Cage_Asset | Tare/pemilik/kondisi tersedia pada aplikasi; importer belum kompatibel. Catatan belum ada. |
| Pelanggan | Identitas, kontak, default storage, kelas kecepatan dan perjanjian BM tersedia. Email tagihan, termin dan potong PPh belum tersedia. |
| Produk | SKU unik per pelanggan, produk sementara, berat/dus, kategori dan halal tersedia. Masa simpan hari belum tersedia. |
| Jenis_Tarif | Storage palet/kg harian/kg bulanan, BM, plug-in, overtime, sundries tersedia. ST-RAK ditunda. ST-PLT perlu penyelarasan rumus F02. Kode business ST-PLT/BM-KG tidak semuanya memiliki field kode tersendiri. |
| Tarif | Customer, produk opsional, jenis dan nominal ada. Tanggal mulai berlaku belum ada; harga client masih menunggu. |
| Pengguna | Role, status, zona Forklift dan pengaturan PIN/password ada. Daftar operator final dan penertiban akun contoh belum terbukti. |
| Saldo_Awal | Model mendukung identitas, tanggal masuk, lot, berat/dus dan lokasi/level. Belum ditemukan importer khusus sheet saldo awal; belum ada saldo final client untuk direkonsiliasi. Seeder showcase bukan bukti impor saldo client. |

## Penilaian contoh label P00251

PDF memiliki dua salinan ukuran sekitar **100 × 150 mm**. Isi yang diperiksa: lokasi 5-B01, nomor penerimaan R00000705, kode aset P00251, KRP-084, nama produk, lot, tanggal masuk/kedaluwarsa, 40 dus, neto 400 kg, tare 20 kg, dan kotak paraf. Struktur ini sesuai perubahan Addendum 2.

Ada tanggal yang perlu diperhatikan: masuk **20 November 2026**, kedaluwarsa **19 November 2026**. Snapshot live untuk R00000705 memang menyimpan tanggal tersebut dan status kualitas **Hold**, bukan Normal. Jadi PDF mencerminkan data yang tersimpan, bukan bukti bahwa aplikasi mengubah tanggal cetak. Pastikan data contoh ini memang sengaja expired sebelum digunakan untuk demonstrasi client. Template label saat ini tidak menambahkan penanda Hold pada contoh ini; paket dokumen yang diperiksa tidak secara eksplisit mewajibkan penanda tersebut.

Cetak otomatis menggunakan proses cetak browser. Kode dapat menyiapkan label dan memanggil print, tetapi tidak dapat membuktikan kertas sudah keluar. Silent printing, scanner HID/presentasi, pengaturan printer thermal dan dua komputer timbangan masih membutuhkan uji perangkat client.

## Bukti pengujian dan batas kesimpulan

- **292 tes backend, 1.983 assertions, seluruhnya lulus**, pada 24 berkas pengujian yang relevan dengan addendum/master/billing.
- **4 berkas pengujian JavaScript lulus**: presentation scan, inbound label print, identitas scan PDA, dan kode lokasi.
- Probe tambahan: seluruh 966 lokasi berhasil diimpor ke database uji; ketidakcocokan impor aset terulang; dua kasus partial pada F01 terulang; angka prorata sewa palet F02 diperoleh dari mesin billing aktual.
- Tes dan probe memakai **SQLite dalam memori**, konfigurasi/cache/view terpisah dari konfigurasi produksi. Ini bukan uji konkurensi PostgreSQL atau transaksi operasional sungguhan.
- Pembacaan database produksi memakai transaksi **REPEATABLE READ, READ ONLY**, kemudian rollback. Tidak mengubah transaksi, master, konfigurasi, akun atau jadwal live.
- Health, halaman login dan worker PDA merespons HTTP 200; tamu yang membuka admin diarahkan ke login. **27 aset publik identik byte dengan file lokal**.
- **1.038 file sumber/aset runtime** dalam snapshot sebelum audit tetap identik setelah pemeriksaan. Perubahan repository audit ini hanya laporan dan catatan PROGRESS; pekerjaan cleanup sebelumnya tetap dipertahankan.
- Tidak menjalankan seluruh suite project, perjalanan browser terautentikasi lengkap, scanner/printer fisik atau uji upload Coretax. Kelulusan 292 tes berlaku untuk pilihan pengujian ini, bukan sertifikasi seluruh project bebas masalah.

Bukti teknis berada di `/tmp/coldstorage-revision-audit-20261120/`: hasil JUnit, log tes, ekstraksi sumber, snapshot baca-saja, perbandingan lokasi, hasil probe dan pemeriksaan aset. Folder tersebut merupakan bukti lokal audit, bukan paket untuk diunggah ke client.

## Urutan penyelesaian yang disarankan

1. Sepakati dan perbaiki dasar toleransi **berat sisa**; tutup kasus 20% lolos tanpa alasan.
2. Putuskan rumus **ST-PLT bulan kalender** dengan contoh angka, lalu selaraskan implementasi tanpa mengubah invoice lama otomatis.
3. Siapkan **impor master aset** yang mempertahankan kode pelat dan memuat tare/pemilik, serta rencana impor saldo awal.
4. Lengkapi kebutuhan billing yang disepakati: termin, email tagihan, PPh/Coretax dan tanggal efektif tarif.
5. Finalisasi nomor kamar, daftar lokasi, zona/ukuran, ambang lot besar, kelas pelanggan, FIFO, prefix aset dan rate card sesuai data Kent. Data showcase jangan langsung diperlakukan sebagai master produksi.
6. Pastikan pemicu jadwal dan lakukan acceptance menggunakan scanner, dua timbangan, printer thermal, partial/reprint dan contoh invoice client.

**Status penerimaan yang disarankan: fitur inti addendum sebagian besar terverifikasi; kesesuaian lengkap dan kesiapan operasional final masih bersyarat pada temuan di atas.**

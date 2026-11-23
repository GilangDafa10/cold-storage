# PROGRESS.md — Status Pengerjaan WMS Cold Storage

## Antrean sinkronisasi ringkas dan border tombol kembali — 23 November 2026

- Saat antrean kosong, tampilkan satu pesan Tidak ada hasil tertunda dan aksi Lihat tugas. Sembunyikan ringkasan berulang, paragraf bantuan dan pembungkus tombol sinkronisasi; hapus kalimat tambahan pada kartu kosong. Ringkasan, bantuan dan tombol sinkronisasi kembali terlihat saat antrean berisi. Tombol kembali pada heading halaman PDA memakai border 1px token muted dan hover hijau lembut.
- Browser 320/390/768px memakai UI hasil build dan render workspace aktual dengan data fixture: kosong → berisi → offline → gagal → sinkronisasi → kosong, navigasi Lihat tugas/kembali, border/target 44px serta layout tanpa overflow/error JS lulus; screenshot ditinjau. Build/diff check lulus; tanpa transaksi server.
- Deploy hanya CSS dan JS UI terkait, dengan empat aset PDA baru. Rilis PDA lain masuk saat persiapan; baseline diselaraskan dan diverifikasi identik aset aktif sebelum deploy. CSS existing/entry lain dipertahankan; JS selain UI hanya berganti referensi aset. CSS/JS publik byte-identik dan worker memakai versi baru. Bukti `/tmp/pda-queue-clean-20261123`. Tanpa perubahan data, commit atau push.

## Implementasi antrean Peletakan Kartu padat — 23 November 2026

- Menerapkan pilihan konsep pertama dengan CSS khusus `#putaway-tasks`: tombol Lanjutkan/Siapkan di samping tujuan, metadata pelanggan/jumlah serta SKU/jenis tugas sejajar, kartu 156/164px pada fixture 390px (184px dengan alasan tugas operator lain). Tugas saya berpermukaan mint; tujuan belum ada memakai teks kecil yang membungkus. Tombol minimum 44px, status/alasan nonaktif dan pengembalian sisa tetap terlihat. Tautan peta pada daftar dilepas dari tampilan sesuai konsep; tombol peta pada form tugas aktif tetap.
- 18 tes Peletakan existing lulus. Browser fixture dengan render dan modul build asli pada 320/390/480/1280px memeriksa tanpa overflow/tumpang tindih navigasi, Lanjutkan tanpa claim baru, Siapkan melalui claim, status operator lain/offline/terhalang, teks panjang/kg/sisa dan keadaan kosong. Ukuran/warna form Peletakan aktif identik sebelum/sesudah CSS; screenshot akhir ditinjau. Tidak menjalankan transaksi/data produksi atau perangkat fisik.
- Deploy atomik satu CSS sumber dan empat aset PDA terkait. Pembaruan fokus input batch lain selesai saat verifikasi; kandidat diselaraskan ke versi aktif terbaru. Seluruh CSS aktif identik di luar sisipan selector antrean dan JS hanya berganti referensi aset. Entry lain/aset lama dipertahankan; CSS publik byte-identik, login/worker HTTP200 dan worker memuat aset baru. Bukti/backup `/tmp/pda-putaway-queue-20261123`. Tanpa perubahan Blade/logika/data, commit atau push.

## Fokus input PDA tanpa lingkar kuning — 23 November 2026

- Mengganti outline kuning bersama PDA dengan fokus keyboard tipis; input teks/angka, textarea dan select memakai perubahan warna border existing tanpa outline atau box-shadow luar. Pencarian peta juga tanpa bayangan fokus. Tombol scanner memakai fokus inset hijau/putih sesuai permukaannya. Outline kuning pada workspace PDA lama ikut diganti; warna status/peringatan tetap.
- Browser 320/390px memeriksa 30 kombinasi kolom/viewport dari render Forklift, scanner manual dan workspace lama: tanpa outline/bayangan luar, dimensi tidak berubah saat fokus, mengetik/select dan fokus keyboard tombol tetap berfungsi. Screenshot ditinjau. Kandidat/deployed Blade lulus lint, render terkait dan build/diff check lulus.
- Deploy atomik CSS PDA dan style workspace lama, dengan empat aset PDA terkait. Baseline aset aktif identik; CSS selain aturan fokus tidak berubah, JS hanya referensi aset. CSS publik byte-identik, login HTTP200 dan worker memuat versi baru. Backup/bukti `/tmp/pda-focus-20261123`. Tanpa perubahan data, commit atau push.

## Konsep antrean tugas Peletakan compact — 23 November 2026

- Berdasarkan screenshot pengguna, menyiapkan tiga mockup antrean Peletakan di percakapan: Kartu padat (aksi di samping tujuan), Baris kerja (informasi dalam baris tanpa kartu), Buka seperlunya (satu rincian terbuka). Memakai gaya tombol yang disetujui, mengurangi ruang kosong dan menghindari garis pemisah berlebihan. Tujuan yang belum disiapkan tetap dinyatakan belum ditentukan; contoh tugas operator lain menampilkan aksi nonaktif.
- Browser pratinjau 736/320px: ketiga konsep tanpa overflow/tumpang tindih navigasi, tombol Lanjutkan/Siapkan simulasi dan rincian lipat/Escape berfungsi; screenshot ditinjau. Memakai contoh tampilan, bukan data/transaksi live. Menunggu pilihan pengguna; tidak mengubah/deploy aplikasi pada batch konsep ini.

## Penyamaan ukuran tombol scanner PDA — 23 November 2026

- Flash dan Pilih dari galeri memakai dua baris grid sama tinggi: minimum 64px (56px pada landscape pendek), lebar penuh, padding sama, font utama 16px/24px weight 500. Kedua tombol tetap setinggi tombol dengan isi terbanyak; status Flash tidak membuat ukuran berbeda.
- Pemeriksaan browser lima viewport memastikan tinggi/lebar identik, termasuk Flash Tak tersedia, serta interaksi existing tetap lulus; screenshot ditinjau. Build/diff check lulus. Deploy hanya CSS scanner dan referensi aset PDA terkait; baseline aktif/entry lain dipertahankan. CSS publik identik dan worker memakai aset baru. Bukti `/tmp/pda-scanner-equal-20261123`. Tanpa perubahan data, commit atau push.

## Warna tombol tiga titik Peletakan — 23 November 2026

- Tombol opsi tiga titik memakai hijau tua `--pd-green` dan ikon putih, sama dengan SELESAI. Pemeriksaan browser 320/390px memastikan warna identik RGB(7,84,62)/putih, tinggi tetap 48px dan hover berjalan. Build/diff check lulus; hasil CSS hanya mengubah warna yang diminta dan JS hanya referensi aset. Deploy CSS sumber dan aset PDA terkait secara atomik; entry lain/aset lama dipertahankan. Bukti `/tmp/pda-more-green-20261123`. Tanpa perubahan data, commit atau push.

## Revisi ukuran header dan tombol scanner PDA — 23 November 2026

- Membesarkan judul header scanner menjadi 24px mengikuti judul halaman PDA, subjudul 14px, tinggi header 96px serta ujung bawah membulat 22px. Panel bawah dinaikkan melalui tombol Flash/Galeri yang ditumpuk penuh (minimum 54px), judul panel 22px, petunjuk 14px, teks tombol 16px dan status Flash 12px. Landscape memakai jarak lebih padat dengan target tombol minimum 48px.
- CSS khusus scanner saja; Blade dan fungsi kamera tidak diubah. Build, diff check dan browser lima viewport (320/390/480/1024px serta 640×360) lulus untuk layout, header rounded, tombol vertikal, Flash/Galeri, pesan kegagalan, kembali/Escape; screenshot ditinjau. Kamera memakai simulasi.
- Deploy satu file CSS sumber dan empat aset PDA terkait secara atomik. Rilis peletakan masuk saat persiapan: baseline diselaraskan ke versi aktif, lalu diverifikasi byte-identik; CSS di luar scanner tetap sama dan JS hanya berganti referensi aset. CSS publik identik, login HTTP200 dan worker memuat aset baru. Bukti/backup `/tmp/pda-scanner-size-20261123`. Tanpa perubahan data, commit atau push.

## Implementasi Peletakan PDA compact — 23 November 2026

- Menerapkan mockup Kartu ringkas terakhir pada form tugas Peletakan aktif: ringkasan cage/tujuan/pelanggan/SKU/jumlah dalam kartu 163px pada fixture, tanpa garis pemisah; peta, scan opsional dan antrean memakai tombol berpermukaan. SELESAI 48px bersebelahan dengan tombol tiga titik untuk lokasi alternatif dan pembatalan. Tautan lokasi alternatif luar disembunyikan selama form aktif; opsi di dalam menu mempertahankan guard form/koneksi yang sudah berlaku. Daftar tugas dan halaman pemilihan lokasi online tidak dirombak.
- Logika event offline, validasi identitas/claim/dependensi, penyimpanan tahan retry, antrean tugas berikutnya dan konfirmasi pembatalan tetap. Scan salah otomatis membuka input yang terlipat agar koreksi tetap terlihat. Tambah pemeriksaan toggle scan/menu/Escape pada suite existing; 18 tes terkait lulus. Browser fixture dengan modul build asli memeriksa 320/390/480/1280px: tanpa overflow/garis pembungkus, target minimum 44px, menu dapat digulir di atas navigasi, peta/kembali, nama panjang/pengembalian/kg, claim berubah, gagal simpan/retry, batal dialog/konfirmasi dan simpan offline lulus. Screenshot final ditinjau. Kamera fisik dan transaksi produksi tidak dijalankan.
- Deploy atomik hanya JS Peletakan, tambahan CSS scoped dan tes terkait; empat aset PDA baru/manifest diterbitkan, aset lama dan entry lain dipertahankan. Batch scanner terpisah selesai saat verifikasi; kandidat diselaraskan ke prefix CSS terbaru yang additive, baseline ulang byte-identik PDA aktif, lalu browser kandidat final lulus. CSS/JS publik byte-identik kandidat, login/worker HTTP200 dan worker memuat versi/aset baru. Backup/bukti `/tmp/pda-putaway-compact-deploy-20261123`. Tanpa perubahan Blade/data, commit atau push.

## Scanner PDA: Kontrol bawah + header Panel ringkas — 23 November 2026

- Menerapkan pilihan pengguna pada scanner kamera tile bersama: header hijau compact dengan panah kembali, judul cage/lokasi dan subjudul Barcode & QR; kamera luas dengan bingkai 246×174px yang menyesuaikan ruang; panel bawah membulat berisi petunjuk, feedback dan tombol Flash di sebelah Pilih dari galeri. Flash menampilkan Mati/Nyala atau nonaktif Tak tersedia. Memakai token bersama dan selector khusus; fungsi kamera, decoder, galeri serta pengiriman scan tetap.
- Kandidat Blade lulus kompilasi/lint dan render cage/lokasi. Browser memakai Alpine produksi dan kamera simulasi pada 320/390/480/1024px serta landscape 640×360: layout/target tombol, Flash nyala/mati/tidak tersedia/gagal, pemilih galeri/status sibuk, izin kamera ditolak, kembali/Escape dan pelepasan stream lulus tanpa error JS. Screenshot ditinjau; tes lifecycle scanner existing lulus. Kamera/flash perangkat fisik tidak diuji.
- Deploy atomik hanya partial scanner dan tambahan CSS scoped (4.159 byte hasil kompilasi), beserta empat aset PDA baru dan entry manifest terkait. Baseline PDA identik aset aktif; perubahan JS hanya referensi aset. Aset/entry modul lain dipertahankan. CSS/JS publik byte-identik kandidat, login HTTP200, worker memuat aset baru; render Blade terpasang sama dengan kandidat. Backup/bukti `/tmp/pda-scanner-deploy-20261123`. Tanpa perubahan data, commit atau push.

## Konsep Peletakan PDA compact — 23 November 2026

- Revisi pilihan pengguna: fokus ke Kartu ringkas, hilangkan garis pemisah horizontal, ubah peta/scan/antrean menjadi tombol berpermukaan jelas. Opsi pilih lokasi lain dan pembatalan disimpan di tombol tiga titik di samping SELESAI. Tinggi pratinjau 390px turun menjadi 541px termasuk header/navigasi, aksi sentuh tetap minimum 44px. Pemeriksaan 736/320px, buka/tutup scan/menu/peta serta tampilan terang/gelap lulus; tetap hanya mockup, belum implementasi/deploy.
- Menyiapkan tiga mockup di percakapan berdasarkan screenshot pengguna: Kartu ringkas, Tujuan utama dan Tanpa kartu. Mengurangi jarak/tinggi ringkasan dan tombol, memadatkan metadata serta mempertahankan cage, tujuan, pelanggan, SKU, jumlah, status, peta, scan opsional dan aksi pendukung. SELESAI tetap menjadi aksi utama dengan tinggi 52px; tidak ada aksi bawah yang tertutup navigasi pada pratinjau.
- Browser pratinjau 736/320px lulus untuk ketiga konsep: tanpa overflow horizontal/error JS, buka/tutup scan, peta dan SELESAI simulasi. Screenshot ketiganya ditinjau. Menunggu pilihan pengguna; belum mengubah/deploy aplikasi atau data pada batch konsep ini.

## Konsep tampilan scanner PDA — 23 November 2026

- Meninjau screenshot scanner: header/judul panjang, bingkai dan petunjuk berjauhan, serta area kontrol bawah terasa berat ketika flash tidak tersedia. Menyiapkan tiga mockup di percakapan: Fokus penuh, Panel ringkas, dan Kontrol bawah; masing-masing berbeda susunan kamera/petunjuk/aksi, memakai konteks Kent dan ilustrasi kamera yang jelas berlabel pratinjau.
- Revisi pengguna: tombol Flash selalu terlihat di sebelah Pilih dari galeri pada ketiga mockup, dengan label Mati/Nyala dan simulasi klik; perangkat tanpa dukungan tetap menampilkan tombol nonaktif bertuliskan Tak tersedia. Pratinjau mendukung tutup/buka, respons Galeri, dan pilihan bentuk bingkai/dukungan flash. Browser 736/320px memeriksa layout dan klik Flash nyala/mati pada ketiga konsep. Tidak menggunakan kamera atau menguji pembacaan barcode sungguhan.
- Menunggu pilihan pengguna; tidak mengubah/deploy aplikasi pada batch konsep ini.

## Implementasi profil PDA compact — 23 November 2026

- Menerapkan mockup yang disetujui: popup 280px (tinggi 183px pada identitas contoh), inisial/nama/username, zona operator dan perangkat dalam satu baris ringkas, Pengaturan dan Logout terpisah dengan target minimum 44px. Panah mengikuti pusat ikon profil saat buka, scroll, resize dan perubahan visual viewport. Isi panjang dapat bergulir di dalam panel tanpa memotong panah. Warna/spacing memakai token bersama, selector khusus profil.
- Menjaga pengaman form aktif, callback Logout, status sibuk, pergantian profil/notifikasi, klik luar, Escape, pemulihan fokus dan siklus Tab. Render kandidat memakai user fixture tanpa menyimpan akun/data; browser memakai modul hasil build asli dengan callback pengujian, bukan transaksi produksi. Empat viewport 320/390/480/1280px lulus: nama panjang, Kamar/Dock, offline, sibuk, navigasi dan penutupan; selisih posisi panah 0px, tanpa overflow/error JS. Screenshot final ditinjau. 17 tes terkait lulus; 148 Blade existing dan kandidat/deployed Blade lulus kompilasi/lint; build dan diff check lulus.
- Deploy tiga file sumber batch profil secara atomik dan empat aset PDA baru; entry manifest lain/aset lama dipertahankan. Batch notifikasi terpisah selesai deploy selama persiapan, sehingga baseline diselaraskan ke versi aktif tersebut dan diverifikasi byte-identik sebelum menambahkan profil. Tidak menghapus/menimpa perubahan aktif itu atau membawa perubahan modul lain. CSS/JS publik byte-identik kandidat, login/worker HTTP200, worker memakai versi baru. Backup/bukti: `/tmp/pda-profile-deploy-20261123`. Tanpa perubahan data, commit atau push.

## Konsep popup profil PDA — 23 November 2026

- Revisi arahan pengguna: mockup difokuskan menjadi popup Ringkas selebar 280px dengan panah menunjuk ikon profil. Identitas dan perangkat dipadatkan, aksi tetap terpisah dengan target 44px; ikon profil, X, klik luar dan Escape menutup popup. Perubahan masih hanya mockup, belum implementasi/deploy aplikasi.
- Membandingkan screenshot pengguna dengan struktur profil aktif; masalah utama adalah panel terlalu besar, hierarki identitas berulang, metadata menyerupai tabel dan aksi Pengaturan/Logout yang kurang terpisah.
- Menyiapkan tiga mockup interaktif di percakapan: Ringkas, Panel bawah dan Menyatu header. Identitas contoh mengikuti screenshot; nama/username dipadatkan, peran memakai zona Kamar, perangkat menjadi informasi sekunder, Logout dipisahkan. Browser pratinjau 736/320px memeriksa batas panel dan interaksi buka/tutup/Pengaturan/kembali; ketiga screenshot ditinjau.
- Menunggu pilihan pengguna. Tidak mengubah atau deploy tampilan aplikasi pada batch konsep ini.

## Tombol PDA tanpa kotak pembungkus — 23 November 2026

- Menghilangkan latar, border dan bayangan pembungkus bersama `pd-action-bar` pada tujuh kelompok aksi: tinjau/konfirmasi muat, simpan pengambilan, simpan laporan kendala, sinkronisasi, peletakan online/offline dan pindah lokasi. Ukuran tombol, jarak serta perilaku sticky tetap. Tombol konfirmasi dialog yang ditempatkan di luar workspace juga direset border bawaannya; border tombol sekunder dan penanda fokus keyboard tetap.
- Validasi: reproduksi enam pembungkus statis berborder sebelum perbaikan; sesudahnya tujuh pembungkus termasuk hasil modul peletakan asli transparan/tanpa border. Browser memeriksa 10 panel fixture dari render workspace, potongan aksi online asli dan modul offline pada 320/390/480/1280px, tanpa overflow/error JS. Hover/nonaktif, fokus keyboard, dialog normal/batal dan Escape lulus; screenshot laporan/dialog ditinjau. Render memakai user uji tanpa menyimpan akun/data, bukan transaksi produksi atau perangkat PDA fisik. 17 tes JavaScript peletakan/dialog lulus, build dan diff check lulus.
- Deploy hanya empat aset PDA baru (CSS dan tiga JS referensi aset), dengan manifest diganti atomik. CSS hasil build tepat dua perubahan yang dimaksud; isi JS hanya berubah referensi nama aset. Entry non-PDA dan aset lama dipertahankan, termasuk perubahan modul lain yang sudah aktif. CSS publik byte-identik kandidat, login dan worker HTTP200; worker memuat versi/aset baru. Bukti/backup: `/tmp/pda-seamless-20261123`. Tanpa perubahan Blade, data, commit atau push.

## Pengenalan bagian PDA — 23 November 2026

- Membaca aturan dan riwayat PDA serta menelusuri rute, controller, dan struktur workspace Forklift: pengambilan/pemuatan, peletakan, pindah lokasi, peta, antrean sinkronisasi, dan operator/perangkat. Mengidentifikasi modul JavaScript, tampilan, dan tes terkait sebagai acuan revisi berikutnya.
- Pemeriksaan sumber saja sambil menunggu rincian perbaikan pengguna; belum menjalankan tes atau verifikasi browser. Tidak mengubah aplikasi/data, build/deploy, commit atau push.

## Perbaikan audit revisi client 18 Nov — 20 November 2026

- F01: toleransi timbang partial dihitung dari perkiraan **berat bersih sisa**, dapat diatur (bawaan 10%); alasan wajib di luar toleransi. Pemeriksaan stok, tare, identitas, gate-out dan label tetap berlaku. Estimasi UI dan log mencatat dasar sisa yang sama.
- F03: impor aset menerima kode fisik client, jenis palet berdasarkan kode/nama, tare individual, pemilik Kent/pelanggan dan catatan; format Nomor Lama tetap didukung. Impor per baris transaksional, izin akun diperiksa, tare hanya Supervisor, dan aset berisi tetap terlindungi. Kode existing tidak diganti.
- F04/F06: tambah email tagihan/termin/flag PPh pelanggan, kode jenis palet/tarif, dimensi/jumlah fisik/catatan palet, catatan aset, masa simpan SKU; pengaturan batas SKU dan toleransi partial terhubung ke perilaku UI. Invoice baru menyimpan snapshot termin, email, flag/tarif PPh dan kode Coretax. Termin pelanggan kosong mengikuti bawaan 0 hari; 0 eksplisit tidak diganti bawaan. Informasi PPh = tarif × subtotal setelah diskon sebelum PPN, dibulatkan rupiah, **tidak mengurangi total** sesuai jawaban pengguna. Kode Coretax tersedia sebagai kolom ekspor opsional; invoice lama tidak diisi ulang otomatis.
- Keputusan pengguna: **F02 rumus bulan kalender dan F05 tarif bertanggal ditunda sampai konfirmasi client**. D01–D06/data kamar, lokasi, kelas pelanggan, tarif, aset dan akun menunggu data final Kent; tidak diisi/ditimpa dengan contoh workbook. Masa simpan master menjadi referensi, tidak menebak tanggal kedaluwarsa penerimaan.
- F07: cron WMS dipasang satu kali di akun coldstorage-web; pemicu per menit, jadwal WIB tetap: draft bulanan tanggal 1 00.10, pengingat SKU 08.00 harian, saran kecepatan tanggal 1 01.00. Tidak menjalankan ulang tugas historis atau menerbitkan invoice. Empat file sumber lama ternyata tidak dapat dibaca akun aplikasi; izin baca khusus akun layanan diperbaiki. Worker PM2 antrean dimuat ulang secara graceful dan PID baru terverifikasi.
- Validasi: **130 tes PHP unik terkait lulus** melalui kelompok pengujian, termasuk impor, form master, partial, SKU, invoice, pajak, izin, dan tugas bulanan; kegagalan persiapan awal diperbaiki dan kasus terkait dijalankan kembali. Sintaks PHP dan 148 template Blade lulus. Kandidat diuji pada SQLite terpisah tanpa konfigurasi/database produksi. Migrasi tambahan selesai 88ms; 34 file dipasang atomik dan cocok hash kandidat. Sidik semua kolom lama di **15 tabel live identik** sebelum/sesudah (stok, invoice, master, tarif). Health/login/admin redirect/PDA worker HTTP200; scheduler berulang normal tanpa tugas jatuh tempo dan tanpa duplikasi cron. Backup privat dan bukti: /tmp/coldstorage-client-fixes-20261120. Tanpa commit/push.

## Perbaikan LA-A01–LA-A07 dan deploy batch Log Aktivitas — 20 November 2026

- Menutup tujuh temuan audit: aksi akun popup/halaman dan ganti password memakai UserAccountService dengan policy Supervisor dan transaksi bersama log; hapus diri tetap ditolak. Snapshot target aman dipertahankan setelah akun dihapus. Password/PIN/hash tidak disalin ke metadata; hanya flag perubahannya. Kegagalan penulisan audit membatalkan tambah/ubah/hapus akun.
- Nama/role pelaku dan filter role memakai snapshot saat kejadian, termasuk akun dihapus; log lama tetap memakai fallback relasi. Pencarian nama ikut snapshot. Resolver pelanggan/Sundries menampilkan identitas pelanggan serta nomor order/layanan. Kolom Rincian Perubahan menampilkan alasan dan nilai sebelum/sesudah melalui daftar field aman, termasuk penanda perubahan kredensial lama; bukan seluruh JSON. Jam memakai zona konfigurasi dan format T, sehingga WIB/WITA/WIT/UTC mengikuti konfigurasi.
- Feedback baca khusus Log Aktivitas menangani koneksi putus/500/502/503/504, menahan hasil lama dan menyediakan Coba lagi untuk permintaan baca yang sama. Tidak mengulang otomatis atau mengulang aksi tulis. Skenario browser memakai runtime Livewire asli dengan respons fixture gagal/berhasil; enam kombinasi desktop/ponsel, masing-masing retry berhasil, tanpa overflow/errorJS. Snapshot layar ditinjau.
- 84 tes PHP terkait lulus melalui kelompok pemeriksaan yang diperlukan (akun/izin, log, periode, widget, koreksi tanggal dan GuardedDelete), termasuk regresi baru. Dua suite JS terkait lulus. Sintaks 10 PHP kandidat, Pint, kompilasi CSS/JS, lint Blade yang diubah dan render terkait lulus. PostgreSQL READ ONLY memeriksa2346log,2346label dan1048baris rincian; semua55referensi pelanggan/Sundries terselesaikan. Setelah deploy render/filter Admin (14 hasil) kembali lulus tanpa mengubah jumlah log.
- Deploy atomik14file sumber batch ini. CSS menambah812byte di atas399949byte aset aktif identik; JS mempertahankan aset aktif kecuali perluasan guard error yang terverifikasi dan modul feedback baru. Manifest hanya mengganti admin.css dan session-recovery.js ke `admin-activity-fixes-78a57f46f091.css` / `session-recovery-activity-fixes-7e783f506b62.js`; entrylain tetap. Health/login/kedua aset HTTP200 dan byte publik identik kandidat. Backup/bukti `/tmp/activity-fixes/`. Tanpa migration, perubahan akun/data bisnis produksi, commit atau push.
- Batas riwayat:982log lama tanpa snapshot pelaku tidak ditulis ulang; nama/role asli sebelum snapshot tersedia tidak dapat direkonstruksi dari kode saja. Label fallback tetap jelas dan seluruh baris dipertahankan.

## Audit fungsi dan hardcoding Log Aktivitas — 20 November 2026

- Audit menu dan pencatatannya menemukan tujuh hal: LA-A01 aksi akun UI belum menulis log, A02 filter role melewatkan akun dihapus, A03 nama/role historis mengikuti akun saat ini, A04 resolver belum mencakup pelanggan/Sundries (55 log aktif), A05 alasan/sebelum-sesudah metadata tidak tersedia di tampilan, A06 filter gagal HTTP503 mempertahankan hasil lama tanpa pesan, A07 literal WIB tidak mengikuti perubahan zona konfigurasi. Enam P2 dan satu P3 bersyarat; rincian/bukti/usulan di Checklist Audit.md. Tidak memperbaiki temuan pada task audit ini.
- 44 tes regresi terkait/249 assertions dan 12 probe/pemeriksaan tambahan/75 assertions lulus, termasuk reproduksi celah. Akses HTTP/Livewire, pencarian, opsi aksi dinamis, periode/leap-year, Reset, pagination, escaping dan fallback sumber terhapus diperiksa. Browser halaman lengkap/data uji pada1440/768/390/320px tanpa overflow/errorJS; respons503 simulasi membuktikan A06, termasuk memakai aset aktif terbaru. Popup frontend dan style sebelumnya tetap memiliki bukti batch pemolesan; tidak mengklaim sesi produksi atau seluruh kondisi perangkat/konkurensi.
- PostgreSQL REPEATABLE READ/READ ONLY:2346 log,15 sumber,42 aksi; tidak ada waktu/aksi/tabel kosong. Ada130 log Sistem,982 log lama tanpa snapshot pelaku,0 perbedaan nama/role snapshot dengan akun aktif saat pemeriksaan. Angka/identitas/waktu/daftar aksi berasal dari database; label/enum/preset/allowlist adalah mapping yang disengaja, dengan kekurangan spesifik di atas. Tiga kode internal demo/maintenance memakai fallback label asli.
- Audit hanya menambah dokumentasi Checklist/PROGRESS. Tidak mengubah aplikasi/data, build/deploy, commit atau push. Probe generator dipindahkan ke `/tmp/ActivityLogAuditProbeTest.php`; bukti `/tmp/activity-audit-{live,browser}.json`, screenshot503 dan log probe.

## Audit Invoicing berdasarkan Checklist Audit — 20 November 2026

- Memeriksa 14 aspek pada tiga tab, popup, baris, proses bulanan, PDF/ekspor dan role. Hasil rinci ditambahkan terpisah di Checklist Audit.md; checklist Home tidak diubah. Sembilan temuan: INV-A01 penerbitan individual melewati blokir; A02 hapus invoice/baris sewa bulanan meninggalkan kursor; A03 nomor COUNT+1 bentrok setelah hapus; A04 form usang menimpa diskon; A05 diskon/PPN manual menerima total negatif; A06 badge global berbeda dari filter (perlu keputusan); A07 tautan Pratinjau ke Buat kehilangan konteks; A08 request baca503 tanpa pesan; A09 style tabel popup bulanan masih inline.
- Regresi 221 tes / 1.429 assertions: 220 lulus, satu tes lama mengharapkan URL cage sedangkan aksi sekarang membuka drawer. Probe ID drawer benar lulus. Sebanyak 12 eksekusi probe sementara / 114 assertions dan satu tes JS session-recovery lulus. Browser 40 kombinasi delapan tampilan × lima lebar + 16 kombinasi pointer / 160 tombol tanpa overflow atau error JS; dua request503 Daftar Invoice gagal tanpa pesan. Pemeriksaan memakai data uji/SQLite, bukan sesi produksi; batas SPA/zoom/perangkat/konkurensi dicatat dalam laporan.
- PostgreSQL REPEATABLE READ / READ ONLY: 65 invoice (22 Draft / 22 Terbit / 21 Lunas), 827 baris; tidak ada nominal negatif, selisih subtotal-total setelah pembulatan, ledger ganda, header bulan invalid atau periode orphan. Ada 11 pending gate-out + satu review aktif; preparations kosong. Profil preview satu → 20 pelanggan memakai 20 → 96 query (~12,54 → 96,16ms lokal), tanpa tulis; bukan benchmark beban produksi. CSS aktif publik HTTP200 dan byte-identik.
- Audit saja: hanya dokumentasi Checklist/PROGRESS; tidak memperbaiki kode/data, build/deploy, commit atau push. Bukti /tmp/invoicing-audit-*; probe dari generator dipindah ke /tmp/InvoicingAuditProbeTest.php.

## Selaraskan style Log Aktivitas dan deploy khusus batch — 20 November 2026

- Menyelaraskan halaman Log Aktivitas dengan Style Format: teks pelaku/keterangan/referensi/koreksi rata kiri, Data Terkait JetBrains Mono13/20w600, input/periode radius11px, tombol teks radius18px, Reset44px termasuk ponsel, label tanggal customw500, subjudul14/20 dengan gap4px dan jarak bagian24px. Panel tabel18px/border1px/tokenpanel; toolbar12x16px. Header/waktu/role/ID tetap center dan badge role mempertahankan pola khususnya.
- Hanya menambahkan57baris CSS yang seluruh selectornya dibatasi `body.kent-activity-screen` ke `pages/cage-activity.css`; memakai komponen dan token yang tersedia. Tidak mengubah PHP/Blade, filter, akses atau data. Sebelas tes LogAktivitas lulus (111assertions). Browser mengukur5lebar1440/1024/768/390/320px,6kombinasi keadaan kosong/teks panjang, dan4kombinasi popup desktop/ponsel/sentuh: tidak ada overflow halaman/errorJS; font/radius/border/alignment/spacing, hover/fokus, validasi tanggal, Escape dan tombol menunggu diperiksa. Popup memakai Alpine/Filament asli dengan respons Livewire simulasi; alur backend filter diperiksa oleh tes tersebut. Render data aktif memakai transaksi PostgreSQL READ ONLY, bukan sesi browser pengguna produksi.
- Pembandingan baseline/kandidat pada markup dengan class empat menu lain tidak menemukan perubahan style terukur. Deploy hanya deltaCSS2203byte di atas387787byte CSSaktif yang dipertahankan identik; kandidat disesuaikan lagi ke aset aktif terbaru sebelum deploy. Manifest hanya mengganti entryadmin.css ke `admin-activity-style-34f490ad17be.css`, entrylain tetap. Sumber diganti atomik setelah pemeriksaan bahwa isinya belum berubah; seluruh isi sebelum batch dipertahankan.
- Health/login/CSS HTTP200; login memuat aset baru dan byte CSS yang disajikan identik kandidat. Backup `/tmp/activity-style-fix-before/`; bukti `/tmp/activity-style-fix-{metrics,interactions,states,deployed}.json` serta screenshot desktop/ponsel. Kompilasi CSS dan diffcheck lulus. Tanpa build/deploy perubahan lain, migration, commit atau push.

## Perbandingan style Log Aktivitas dengan Style Format — 20 November 2026

- Pemeriksaan saja: render halaman dari aplikasi/database dalam transaksi PostgreSQL READ ONLY, kemudian ukur di browser pada 1440/1024/768/390/320px. CSS `admin-invoice-style-c160a7861890.css` cocok byte dengan aset yang disajikan dan dimuat login. Sampel render tanpa shell navigasi penuh tidak mengalami overflow halaman; bukan pengujian seluruh interaksi Livewire atau keadaan kosong.
- Sesuai: judul desktop Outfit32/40w600, isi tabel Inter13/20, warna panel/header/badge, header center, hover baris #E2ECE7, fokus tombol periode hijau2px offset3px dan dropdown radius18px. Kontrol filter 40px desktop/44px ponsel, tetapi Reset masih40px pada ponsel akibat cascade selector. Font referensi Data Terkait masih Inter; kode tabel/aksi sudah JetBrains Mono.
- Perbedaan untuk pemolesan: isi deskriptif seluruh kolom masih center dari KentTable, input/pemilih periode radius12px dibanding token11px, label tanggal custom weight400 dibanding500, subjudul halaman14/22 dan jarak8px dibanding pola14/20 dengan gap4px, serta gap judul-ke-tabel28px desktop dibanding acuan antarbagian24px. Panel tabel radius22px tanpa border; penyamaan ke18px/border1px relevan bila dipilih mengikuti pola kartu utama. Token22px tetap diizinkan dokumen untuk komponen lain; badge role11/16 pill tidak otomatis wajib mengikuti badge status Home12/18 radius7px.
- Popup tanggal diukur melalui penampilan DOM lokal; belum menguji buka/tutup/submit sebenarnya. Bukti `/tmp/activity-style-metrics.json` dan `/tmp/activity-style-{1440,390}.png`. Hanya mencatat hasil, tanpa perubahan aplikasi/data, build/deploy, commit atau push.

## Selaraskan style Invoicing dan deploy — 20 November 2026

- Menindaklanjuti perbandingan yang disetujui pemilik: isi tabel Inter13/20; nominal/qty/kg/hari rata kanan, deskripsi/layanan/referensi kiri, header dan status tetap center. KentTable menerapkan penyesuaian hanya pada tabel Invoicing, mempertahankan ikon fungsional dan aturan modul lain.
- Kartu/panel18px/border1px/tokenpanel, header rincian12x16px dengan Outfit22/30w500 dan subjudulInter14/20; angka Pratinjau/total Rincian Outfit28/32w500. Gap ringkasan16px/antarbagian24px; sambungan tab tetap0px. Input/filter/kalender11px, tombol teks18px, tombol header44px/Inter14/20 termasuk ponsel. Tombol ikon8px/36pxdesktop/44pxsentuh dan paletmint dipertahankan. Kartu peringatan luas memakai token warning panel. Acuan Style Format ditambah penerapan Invoicing.
- Kandidat lulus22tes tabel/popup Invoice dan Laporan (1128assertions), render fixture1tes/9assertions dengan baris pratinjau dari mesin billing asli. Browser30kombinasi3tab/popup/teks panjang+nominal besar/kosong ×1440/1024/768/390/320px, ditambah16kombinasitombol/pointer (156tombol), tanpaoverflowhalaman/errorJS. Font/line-height/radius/border/spacing/alignment, hover/fokus/nonaktif, targetsentuh dan seamtab0px diperiksa; screenshotdesktop/ponsel ditinjau. Pemeriksaan memakai render/datauji, bukan sesi produksi atau pengujian transaksi. PHP lint/Pint/kompilasiCSS/diffcheck lulus.
- Deploy hanya perubahan KentTable batch ini dan overlayCSS5724byte di atas prefixCSSlive380075byte yang byte-identik. Manifest hanya menggantiadmin.css→admin-invoice-style-c160a7861890.css, entrylain tetap. Health/login/CSSpublikHTTP200, login memuat asetbaru dan bytepublik cocok kandidat. Backup/bukti:/tmp/invoice-style-match-before/ dan /tmp/invoice-style-match-*. Tanpa perubahanBlade/data/migration, commit atau push.

## Pemahaman menu Log Aktivitas untuk pemolesan — 20 November 2026

- Menelusuri halaman `LogAktivitas`, toolbar filter, `ActivityLogDisplay`, model/logger, pengaturan bersama `KentTable`, CSS serta tes terkait. Akses baca Admin/Supervisor; urutan waktu terbaru; rincian langsung dalam sembilan kolom, tanpa drawer/aksi baris. Toolbar berisi pencarian, role, periode, jenis aktivitas dan Reset; filter pengguna masih terdaftar di backend tetapi toolbar native disembunyikan.
- Periode 7 hari/1 bulan/90 hari/1 tahun dan custom mencakup kedua tanggal batas. Pencarian memakai nama pengguna pada relasi, kode aksi dan tabel sumber; label aktivitas Indonesia serta identitas dokumen/cage bukan sasaran pencarian. Metadata hanya ditampilkan khusus untuk override cage; koreksi tanggal membaca catatan koreksinya. Pelaku sistem/akun dihapus/tidak tercatat memiliki fallback berbeda.
- Acuan pemolesan: Filament, token bersama dan `Style Format.md`; CSS halaman berada di `pages/cage-activity.css` dengan cascade admin/shared. `KentTable` menonaktifkan sorting header, seleksi massal dan pemilih kolom; jangan menyimpulkan perilaku aktif hanya dari deklarasi halaman atau riwayat drawer lama.
- Pemeriksaan sumber/dokumentasi dan pembacaan tes saja; belum verifikasi browser atau menjalankan tes. Hanya menambahkan catatan ini, tanpa perubahan aplikasi/data, build/deploy, commit atau push.

## Perbandingan style Invoicing dengan Style Format — 20 November 2026

- Pemeriksaan saja pada tiga tab dan popup Ubah memakai render aplikasi/data uji yang tersedia serta CSS aktif admin-tab-seams-b7e507a8eb44.css. Login/CSS publik HTTP200, byte CSS publik identik aset yang diukur. Browser 20 kombinasi 1440/1024/768/390/320px tanpa overflow halaman/error JS; bukan sesi login produksi atau pengujian interaksi penuh.
- Sesuai: warna canvas/panel/brand dan header tabel center, judul halaman desktop Outfit32/40w600, font/label form popup Inter12/18w500 dan kontrol40px radius11px, ikon fungsional dan tombol mint sesuai arahan terbaru pemilik. Isi tabel masih Inter13/18 dibanding acuan13/20; nominal Daftar dan qty/kg/tarif/jumlah Rincian banyak center akibat KentTable, begitu pula nominal/jumlah Pratinjau; deskripsi Rincian sudah kiri, layanan/catatan lain masih center.
- Ringkasan Pratinjau Inter26/34w600 (24px ponsel), total Rincian Inter30/38w600: belum mengikuti keluarga Outfit untuk angka ringkasan. Judul Komponen tagihan baru Outfit16/22w500 dan subjudulInter12/18; header16x18px. Kartu ringkasan radius16px/gap12px (10px ponsel), tabel utama radius22px tanpa border, panel Pratinjau campuran0/22/18 tanpa border, komponen detail radius18px tanpa border; belum seragam dengan acuan kartu utama18px/border1px/header12x16px/gap16px.
- Input filter/pencarian/kalender radius12px dan selector perusahaan/invoice10px, dibanding token11px. Tombol teks radius8px hasil batch mint sebelumnya dibanding umum18px; warna mint mengikuti arahan terakhir, sementara penyamaan radius semua jenis tombol belum tercatat sebagai standar khusus di Style Format. Header Rincian pada ponsel masih tinggi40px/font12px dibanding tombol umum44px/font14px. Jarak kelompok Invoice20px/Rincian22px; penentuan antarbagian utama24px perlu menyesuaikan fungsi kelompok, bukan menyamakan semua gap.
- Ukuran ringkasan Home40px, komposisi30:70, tinggi header Forklift30px dan badge Home7px tidak otomatis wajib untuk Invoicing. Hanya mencatat hasil perbandingan; tanpa perubahan aplikasi, build/deploy, data, commit atau push. Bukti /tmp/invoice-style-metrics.json dan /tmp/invoice-style-*.png.

## Ikon dan tombol mint Invoicing — 20 November 2026

- Menghentikan penimpaan ikon/warna generik KentTable pada tabel Invoicing: rincian memakai list, cetak printer, ubah pensil, detail cage kubus dan hapus tempat sampah. Tombol aksi ketiga tab, header, toolbar dan footer popup memakai token mint Kent (selected/brand), radius 8px, hover/fokus/nonaktif konsisten; tombol ikon 36px desktop dan 44px layar sempit/sentuh. Perubahan warna dibatasi pada halaman Invoicing.
- Dua regresi pada tes tabel mereproduksi class warna generik dan ikon cage yang tertimpa mata sebelum perbaikan. Kandidat lulus 8 tes tabel/popup Invoice (176 assertions), 14 tes Laporan (938 assertions), serta render 3 tab/popup (6 assertions). Browser memeriksa 16 kombinasi render aplikasi/data uji, desktop 1440px dan ponsel 390/320px serta sentuh 390px: 152 tombol sesuai warna/ukuran, tanpa overflow halaman/error JS; hover/fokus diperiksa desktop. Screenshot ditinjau. Bukan sesi pengguna produksi atau pengujian transaksi. PHP lint, Pint kandidat, kompilasi CSS dan diff check lulus.
- Deploy hanya delta KentTable dan tambahan CSS batch ini: prefix CSS live 374854 byte dipertahankan identik, manifest hanya mengganti entry admin.css ke admin-invoicing-722689d7f17b.css. Health/login/CSS publik HTTP 200, login memuat aset baru dan byte CSS publik cocok kandidat. Backup/bukti: /tmp/invoice-actions-before/ dan /tmp/invoice-actions-*. Tidak mengubah data/Blade/migration, tidak commit/push.

## Pemahaman menu Invoicing untuk pemolesan — 20 November 2026

- Menelusuri sumber dan riwayat relevan untuk tiga tab: Daftar Invoice (filter/status, Draft Bulanan, Terbitkan Draft, e-Faktur, Buat/Ubah), Pratinjau Tagihan (baris baru yang belum tertagih, kendala dan invoice existing), serta Rincian Tagihan (selector perusahaan/invoice, tabel baris, manual, cetak/ekspor).
- Memetakan izin Admin/Supervisor, transisi Draft→Terbit→Lunas, penguncian nominal, mesin tarif harian/bulanan/transaksi termasuk handling dan Sundries, anti-dobel, serta jadwal penyiapan Draft tanggal 1 pukul 00.10 WIB yang terdaftar di kode. Keaktifan scheduler server tidak diperiksa.
- Acuan pemolesan: komponen Filament, token bersama, Style Format.md, invoice.css dan cascade admin; tabel invoicing mempertahankan kolom pertama saat scroll, pemilih kolom, popup Ubah terpusat dan rincian pratinjau di bawah tabel. Catatan lama tentang drawer tidak otomatis menggambarkan UI aktif.
- Pemeriksaan sumber/dokumentasi saja, belum verifikasi visual browser atau menjalankan tes. Hanya menambahkan catatan ini; tanpa perubahan aplikasi/data, build/deploy, commit atau push.

> **Cara pakai file ini (wajib untuk semua AI Agent):**
> - Sebelum mulai task, cek dulu di sini apakah itemnya sudah `[x]` atau masih `[ ]`.
> - Kalau kamu **baru selesai** mengerjakan satu item (sudah jalan & sudah dites, bukan cuma di-generate kerangkanya) → **update file ini**, ubah `[ ]` jadi `[x]`, dan tambahkan catatan singkat (tanggal + apa yang sebenarnya sudah jalan) di kolom Catatan.
> - Jangan centang kalau baru sebagian (generate model tanpa isi logic, atau resource tanpa validasi bisnis) — pakai status `[~]` (sedang jalan/partial) dan jelaskan di Catatan sisa apa yang belum.
> - Update file ini **di commit yang sama** dengan kode yang menyelesaikan item tsb, supaya progress selalu sinkron dengan kode aktual — jangan percaya centang lama begitu saja, cek kode/DB sungguhan kalau ragu.
> - List dipisah per pemilik modul sesuai `pembagian-tugas.md` §3: **Developer A**, **Developer B**, **Bersama**. Jangan kerjakan item milik developer lain tanpa konfirmasi user (lihat `CLAUDE.md` §2).

Legenda: `[x]` selesai & teruji · `[~]` sedang jalan / partial · `[ ]` belum mulai

## Paket commit revisi Forklift — 20 November 2026

- Atas permintaan pengguna, paket ini hanya mencakup revisi Forklift aktif:
  banner tunggal, jarak filter/aksi, hover, lonceng bernomor dengan daftar
  scroll dan header tetap, serta dialog petunjuk peletakan beranimasi.
- origin/main sama dengan HEAD setelah fetch sebelum commit. Build,
  pengujian terkait dan pemeriksaan browser sudah lulus pada tiap revisi;
  diff check akhir lulus. Catatan belum commit/push di bawah bersifat
  historis saat masing-masing task selesai.
- Stash ef0900233cf08e5e28ec46bfc69f45b2dfed22b9 tidak diterapkan atau
  dimasukkan ke commit; dokumen lama yang belum terlacak juga dikecualikan.

## Pop-up petunjuk Peletakan — 20 November 2026

- [x] Tanda X teks diganti SVG Heroicons agar tepat di tengah latar tombol.
  Build/diff check lulus; browser mobile mengonfirmasi pusat ikon sama
  dengan pusat tombol (selisih X/Y 0px) dan fungsi tutup tetap berjalan.
- Pemeriksaan keluhan loading/layar hilang: login publik HTTP 200 (~0,33s
  first byte); browser login tanpa error JS/aset gagal. Shell Forklift
  Kamar hasil render aktual dengan aset server tampil ~0,84s; setelah
  animasi/penutupan dialog, header, navigasi dan Peletakan tetap terlihat.
  API pada uji shell diintersep tanpa perubahan akun/perangkat/transaksi;
  pengguna kemudian mengonfirmasi halaman sudah bisa dibuka normal.
  Tidak ada perubahan kode untuk keluhan loading tersebut.
- [x] Animasi masuk fade, zoom ringan dan geser naik selama 240ms,
  dengan backdrop memudar masuk. Preferensi reduced motion dihormati.
  Build/diff check dan browser komponen mobile lulus untuk mode animasi
  biasa/reduced motion; dialog tetap terlihat dan bisa ditutup.
- [x] Teks petunjuk statis di Peletakan dipindahkan ke dialog Petunjuk
  peletakan saat menu dibuka, termasuk tujuan #putaway. Dialog ditutup
  otomatis setelah 6 detik atau melalui X/Escape, lalu fokus dikembalikan.
  Pembukaan yang ditolak karena form aktif tidak menampilkan dialog;
  kembali ke daftar setelah menyimpan tidak memunculkan petunjuk ulang.
- Validasi: build/diff check dan 14 tes JavaScript peletakan lulus.
  Browser komponen 320/390px memakai modul dialog dan fungsi navigasi asli
  memeriksa klik menu, satu dialog, X/Escape, penutupan otomatis, pemulihan
  fokus, penjagaan form aktif serta ukuran dialog. Belum commit/push.

## Lonceng dan banner Forklift — 20 November 2026

- [x] Judul dan X panel lonceng tetap diam; hanya daftar notifikasi yang
  digulir, dengan scrollbar tersembunyi. Build/diff check lulus; browser
  komponen 320/390px mengonfirmasi daftar bergulir 180px sementara posisi
  header/panel tetap, dan scrollbar none.
- [x] Titik lonceng diganti angka sesuai jumlah entri notifikasi yang masih
  tampil (informasi belum dibaca dan tindakan tertunda); angka hilang saat
  kosong dan diperbarui setelah dibaca/diselesaikan.
- [x] Banner bawah memakai padding 12px/16px setelah permintaan penambahan
  ruang; teks dan X tetap rata atas. Build dan diff check lulus.
  Banner koneksi tetap ringkas dan rata atas. Badge Tugas saya berbentuk
  pill, termasuk pada ringkasan peletakan yang sedang aktif.
- [x] Card peringatan transit di Peletakan online/offline dihapus beserta
  pembaru tampilannya. Perhitungan peringatan dan waktu pada lonceng tetap
  berjalan; antrean serta alur peletakan dipertahankan.
- Validasi: 27 tes JavaScript feedback/peletakan, satu tes render workspace
  (9 assertions), build dan diff check lulus. Browser komponen 320/390px
  memakai fungsi pembaru notifikasi serta modul notifikasi/feedback asli:
  jumlah 2 → 1 setelah dibaca, tersembunyi saat nol, padding/rata atas,
  badge pill dan penutupan banner sesuai. Belum commit/push.

## Perapian aksi Forklift — 20 November 2026

- [x] Pencarian peta menyembunyikan tombol hapus bawaan browser agar
  hanya tombol X aplikasi yang tampil. Underline pilihan lokasi online
  dihapus; tombol antrean berikutnya dan pembatalan dalam bagian scan
  opsional diberi jarak 12px. Border bawaan tombol merah dialog dihapus.
- [x] Hover seluruh tombol Forklift dan tombol dialog menyesuaikan warna
  asal dengan brightness, hanya pada pointer yang mendukung hover dan
  tombol aktif; tombol disabled tidak mendapat efek hover. Fokus keyboard
  tetap terlihat.
- Validasi: build dan diff check lulus. Browser komponen memakai CSS dan
  modul dialog asli pada 390/1280px memeriksa jarak, underline, hover aktif
  dan disabled, border merah serta penutupan dialog. Screenshot search
  saat fokus menunjukkan satu X. Belum commit/push.

## Jarak tombol pilihan lokasi online — 20 November 2026

- [x] Tombol Pilih lokasi lain (online) pada Peletakan diberi margin atas
  dan bawah 12px (token space-3), agar terpisah dari card tugas maupun
  tombol terakhir pada form peletakan. Validasi sumber, build dan diff
  check lulus. Belum commit/push.

## Jarak ikon dropdown Forklift — 20 November 2026

- [x] Semua dropdown satu pilihan pada workspace Forklift memakai ikon
  panah berjarak 16px dari tepi kanan, seimbang dengan padding teks kiri.
  Ruang teks kanan disediakan agar nilai panjang tidak menimpa ikon.
- Validasi: build dan diff check lulus; browser komponen dengan CSS asli
  pada 320/390px memeriksa dropdown peta, form online dan kondisi disabled:
  posisi ikon/padding sesuai, pilihan berfungsi dan tanpa overflow.
  Belum commit/push.

## Jarak label filter peta Forklift — 20 November 2026

- [x] Kelompok filter diberi jarak atas 16px (token space-4) dari field
  Kamar sesuai permintaan lanjutan. Validasi: build dan diff check lulus.
- [x] Label Tampilan lokasi, Blok dan Lajur pada peta Forklift memakai
  jarak 4px (token space-1) dari field. Margin atas select yang sebelumnya
  menambah jarak dihapus; ukuran field dan susunan filter dipertahankan.
- Validasi: build dan diff check lulus; browser komponen dengan template
  dan CSS asli pada 390/320px mengonfirmasi gap 4px, margin select 0 dan
  tanpa overflow. Belum commit/push.

## Perbaikan pesan scanner bawaan pada Pindah lokasi — 20 November 2026

- [x] Temuan pengguna benar: paragraf pesan bawaan barcode-scan-input
  tidak memakai role alert, sehingga tidak tercakup penyembunyian pesan
  form sebelumnya. Pemanggilan scanner pada Pindah lokasi dan Peletakan
  online kini tidak merender pesan inline; event scan-fed-back tetap
  meneruskan pesan ke banner. Status/validasi scanner dipertahankan.
- Validasi: dua tes Livewire dengan kode NO-SUCH-CAGE-UI pada template
  aktual Move/Putaway lulus (10 assertions): scan berstatus error, cage
  tidak terpilih, event banner membawa pesan, dan pesan tidak tercetak
  pada isi halaman. Pint, diff check dan cache Blade lulus. Tidak mengubah
  data transaksi. Belum commit/push.

## Banner tunggal untuk error menu Forklift online — 20 November 2026

- [x] Peletakan online dan Pindah lokasi memakai banner bersama untuk
  error scan, peringatan lokasi dan validasi form. Pesan sumber dalam
  form disembunyikan secara visual; pembaca error tetap mengambilnya
  untuk banner tanpa mengubah aturan validasi/penyimpanan. Seluruh pesan
  berbeda digabung dalam satu banner dan duplikat teks dibuang.
- Error awal saat halaman dimuat langsung diteruskan ke banner; setelah
  isian diperbaiki, banner dibersihkan. Pesan pada panel tersembunyi tetap
  diabaikan. Perubahan tidak memulihkan stash sebelumnya.
- Validasi: 13 tes feedback/notifikasi PDA, sintaks JavaScript, build dan
  diff check lulus. Browser komponen terisolasi memakai CSS/modul asli
  menguji Peletakan/Pindah lokasi pada 390/1366px: hanya satu alert terlihat,
  beberapa error tetap terbaca dalam banner dan hilang setelah koreksi,
  tanpa error JS. Bukti /tmp/kent-online-banner-check.json. Tidak mengubah
  transaksi database. Belum commit/push.

## Satu pesan error pada scanner Forklift — 20 November 2026

- [x] Pesan error di bawah input barcode dihapus. Feedback pada layar
  pengambilan/pemuatan hanya memakai banner/toast yang sudah tersedia,
  termasuk ketika barcode berbeda dari tugas. Pemeriksaan barcode tetap
  memblokir proses yang tidak cocok.
- Validasi: 12 tes feedback/notifikasi PDA lulus, sintaks JavaScript,
  build frontend, kompilasi Blade dan diff check lulus. Stash revisi
  sebelumnya tidak dipulihkan. Belum commit/push.

## Paket commit revisi UI 19 November 2026

- Atas permintaan pengguna, seluruh revisi UI sejak pagi dipaketkan bersama
  dependensi drawer/proses Outbound, pengujian terkait, serta konfigurasi
  runtime modal yang sudah diterapkan pengguna. Dokumen lama yang belum
  terlacak tidak termasuk paket. Catatan “belum commit/push” pada rincian
  historis di bawah menunjukkan kondisi saat masing-masing task selesai.
- Pemeriksaan akhir: origin/main sama dengan HEAD sebelum commit; lint
  28 file PHP, sintaks konfigurasi Node dan diff check lulus. Build, tes
  terkait dan verifikasi browser per perubahan tercatat pada bagian berikut.

## Preview label tanpa scrollbar dan loading unduhan — 19 November 2026

- [x] Scrollbar iframe label disembunyikan tanpa mematikan scroll; ukuran
  drawer disesuaikan tanpa ruang scrollbar cadangan. Perubahan hanya pada
  preview browser, tidak pada hasil PDF cetak.
- [x] Download memiliki hover dengan token selected. Saat PDF diambil,
  ikon diganti loading-indicator Filament dan klik ganda dicegah; ikon
  dipulihkan setelah selesai/gagal. Kesalahan unduhan ditampilkan di preview.
  Berlaku juga pada footer Cetak Label Cage yang memakai preview bersama.
- Validasi: tes legacy/thermal lulus (42 assertions), lint, cache Blade,
  build dan diff check lulus. Browser 1366/390px memastikan scrollbar none
  tetapi scrollTop dapat berubah, hover berubah warna, spinner saat request
  ditahan, hanya satu request saat klik ganda, PDF valid dengan nama asli,
  serta pemulihan setelah HTTP 500 simulasi. Tidak ada error JS atau perubahan
  data. Bukti /tmp/kent-label-download-loading.json. Belum commit/push.

## Drawer label, unduhan PDF dan pusat login — 19 November 2026

- [x] Drawer Label mengikuti lebar kertas dari konfigurasi cetak, dengan
  padding dan ruang scrollbar. Header/footer tetap; hanya preview bergulir.
  Preview diperkecil mengikuti lebar layar kecil tanpa mengubah hasil PDF.
- [x] Download label memakai tautan native tanpa wire:navigate melalui prop
  spa-mode=false. Berlaku pada preview Data Inbound dan Cetak Label Cage.
- [x] Kelompok judul/form login desktop berada di tengah panel kanan dengan
  grid seimbang; padding simetris termasuk breakpoint pendek/tablet. Kartu
  login mobile berada di tengah layar; komposisi gambar/form tetap 60:40.
- Validasi: tes label legacy/thermal lulus (1 test, 42 assertions), lint,
  Pint, cache Blade, build dan diff check lulus. Browser desktop 1366/1920px
  dan mobile 390px berhasil mengunduh PDF valid tanpa meninggalkan tabel;
  drawer tidak memiliki scroll form tambahan dan footer tetap terlihat.
  Tidak ada error JS. Bukti /tmp/kent-label-login-fixed.json; pengecekan
  pusat login lanjutan di /tmp/kent-login-center-check.mjs. Tidak mengubah
  data bisnis; belum commit/push.

## Tiga perapian UI Home dan Invoice — 19 November 2026

- [x] Kanban Home pada layar <640px memakai satu kolom dan tinggi sesuai
  isi, tanpa baris kosong cadangan; desktop tetap empat kolom. Kode cage/
  invoice tidak lagi terdesak oleh kartu mobile yang sempit.
- [x] Kolom nomor invoice diperlebar dan mengikuti lebar isi agar nomor
  terbaca utuh; horizontal scroll tabel tetap tersedia. Tombol Home
  “Lihat grafik” memakai warna primary Filament yang sudah tersedia.
- Validasi: build aset, PHP lint, cache Blade dan diff check lulus. Browser
  Home/Invoice pada 1366px, 390px dan 360px menunjukkan nomor utuh, tombol
  hijau, kanban mobile satu kolom, tanpa overflow halaman/error JS. Bukti
  /tmp/kent-ui-polish-20261119/three-fixes.json. Tidak mengubah transaksi
  atau alur bisnis; belum commit/push.

## Inspeksi lanjutan UI — 19 November 2026

- Pemeriksaan baca-saja enam halaman back-office desktop (1366px) dan lima
  halaman mobile (390px): tidak ditemukan overflow horizontal halaman atau
  error JavaScript pada sampel ini. Grafik Overview tampil setelah komponen
  lazy masuk viewport; donut tetap persegi pada kedua ukuran.
- Kandidat revisi: nomor invoice terpotong di tabel; kanban Home mobile
  menyisakan ruang kosong tinggi dan memecah kode referensi; tombol header
  Home “Lihat grafik” masih putih, berbeda dari palet aksi Review 18 Nov.
  Form Inbound/Outbound pada sampel kosong sudah tersusun sesuai breakpoint.
  Belum mengubah kode aplikasi atau data. Bukti inspeksi di
  /tmp/kent-ui-polish-20261119; bukan verifikasi seluruh role/interaksi.

## Poin 15: indikator loading submit, status dan periode — 19 November 2026

- [x] Seluruh celah yang ditemukan pada verifikasi poin 15 ditutup: Simpan
  & Cetak Inbound memakai target save sehingga ikon menjadi spinner native.
  Tab status Inbound/Outbound dan tab resource (termasuk Invoice) memiliki
  satu spinner kelompok serta penguncian seluruh pilihan selama request.
  Periode Laporan/Overview memakai target properti reportPeriod/filters.period
  dengan indikator dan penguncian serupa. Tidak menambah teks loading.
- [x] Spinner tab tetap terlihat pada mobile melalui sticky/end-0 dengan
  utility Filament yang tersedia dan token canvas. Indikator tidak dipicu
  oleh request aksi lain. Setelah respons, spinner hilang dan pilihan aktif
  kembali. Hanya template berubah; tidak mengubah logika simpan/filter.
- Validasi: enam tes simpan/status/laporan (126 assertions), delapan skenario
  desktop dan tiga mobile lulus. Browser memastikan spinner, disabled semua
  pilihan terkait, pemulihan enabled dan indikator berada dalam viewport
  390px, tanpa error JS. Penundaan/respons simulasi hanya untuk mengamati
  loading; transaksi server tidak diubah. Utilitas CSS terverifikasi tersedia;
  tidak perlu build aset. Cache Blade dan diff check lulus. Bukti:
  /tmp/kent-ui-browser-results/point15-loading-fixed.json dan loading-mobile.
  Belum commit/push. Cakupan mengikuti celah verifikasi sebelumnya; bukan
  klaim pengujian seluruh perangkat/jaringan maupun Forklift fisik.

## Verifikasi poin 15 Review WMS — 19 November 2026

- [x] Pemeriksaan browser pada 28 rute UI Master/Home/transaksi/Invoice/
  delapan Laporan/Pengaturan/peta. Sampel pembukaan form Master 461–1542ms,
  Edit Outbound 1587ms, preview Label 2080ms pada loopback; bukan SLA atau
  pengukuran jaringan pengguna. Lima tes submit/validasi SQLite lulus
  (53 assertions); browser memblokir SQL tulis dan tidak mengubah transaksi.
- Temuan awal, sudah diperbaiki pada catatan implementasi di atas:
  Simpan & Cetak Inbound terkunci tanpa spinner;
  tab status Inbound/Outbound terkunci tanpa indikator; tab status Invoice
  dan periode Laporan/Overview tetap dapat diklik tanpa indikator tunggu baru.
  Dibuktikan melalui request ditahan/respons simulasi, terpisah dari timing
  klik normal. Simpan Outbound dan submit form User menampilkan spinner serta
  disabled dengan benar. Perbaikan aplikasi belum dilakukan pada task verifikasi.
- Harness awal untuk ekspor CSV langsung, metadata upload Pengaturan dan
  selector tab Invoice diperbaiki/diulang; bukan kegagalan aplikasi.
  Bukti /tmp/kent-ui-browser-results/point15-summary.json dan loading-final.
  Browser Forklift/perangkat fisik tidak termasuk cakupan runtime ini.
  Diff check lulus; belum commit/push.

## Koreksi Inbound: warna disabled dipertahankan — 19 November 2026

- [x] Disabled mempertahankan warna latar/teks asli tombol, dengan opacity
  60% dan cursor not-allowed. Hover aktif tetap; disabled tidak berubah
  warna saat hover. Build, pemeriksaan CSS terkompilasi dan diff lulus;
  hanya aset CSS admin diperbarui. Belum commit/push.

## Koreksi Inbound: hover dan cursor disabled — 19 November 2026

- [x] Tombol aktif pada baris Koreksi memiliki hover sesuai warna fungsi;
  hijau menjadi lebih muda, tombol Kembali memakai token selected.
  Tombol disabled memakai cursor not-allowed, pointer-events auto agar
  cursor terlihat, dan tampilan muted yang tetap saat hover. Atribut
  disabled native tetap mencegah klik. CSS dibatasi pada baris Koreksi.
- Build dan diff check lulus; CSS admin saja diterbitkan. Browser hanya-baca
  memverifikasi hover Ubah/Kembali, cursor dan warna tetap pada Lepaskan
  kunci/Hapus yang disabled, serta tanpa error JS. Bukti:
  /tmp/kent-ui-browser-results/correction-hover.json. Belum commit/push.

## Koreksi Inbound: semua aksi memakai teks — 19 November 2026

- [x] Ubah dan Hapus Cage kini tombol teks native Filament tanpa ikon dan
  tooltip, mengikuti Lepaskan kunci peletakan. Class ikon berlebar tetap
  dilepas. Tombol navigasi menjadi Kembali ke Daftar tanpa ikon; tujuan
  seluruh transaksi tetap. Hak akses dan konfirmasi tidak berubah.
- Validasi: tes render/alur Koreksi terkait, sintaks PHP dan kompilasi Blade
  lulus. Tidak mengubah CSS atau memerlukan build aset. Belum commit/push.

## Koreksi Inbound: teks untuk pelepasan kunci — 19 November 2026

- [x] Sesuai koreksi pengguna, Lepaskan kunci peletakan memakai tombol teks
  native Filament tanpa ikon kunci dan tanpa tooltip. Class ikon berlebar
  tetap dilepas agar tombol mengikuti panjang teks. Guard/service tetap.
- Validasi sintaks PHP dan satu tes render/alur Koreksi lulus; tidak perlu
  perubahan CSS/build. Belum commit/push.

## Koreksi Inbound: tombol dan navigasi kembali — 19 November 2026

- [x] Diselesaikan setelah penundaan pengguna: Ubah, Lepaskan kunci peletakan
  dan Hapus memakai ikon native Filament dengan tooltip/label aksesibel.
  Pola aksi bersama diperluas ke baris Koreksi; warna fungsi, hover, loading
  dan disabled memakai token yang sama dengan tabel. Guard/service tetap.
- [x] Data siklus ini diganti Kembali ke Daftar Transaksi dengan ikon panah
  kiri dan tujuan InboundData tanpa parameter cage/order. Tautan data siklus
  dari konteks lain tetap tersedia untuk penelusuran satu siklus.
- Validasi: lima tes koreksi/hapus (156 assertions), Pint, build CSS admin
  dan kompilasi Blade lulus. Enam pemeriksaan Chromium desktop/mobile lulus:
  ikon edit membuka drawer, kembali menampilkan banyak transaksi, tanpa
  overflow horizontal dan tanpa error JS/HTTP. Browser menggunakan wrapper
  hanya-baca; tidak mengubah transaksi. Bukti /tmp/kent-ui-browser-results/
  correction-actions.json serta PNG. Belum commit/push.

## Proses Outbound dalam drawer Daftar Transaksi — 19 November 2026

- [x] Poin 11 Review WMS: ikon pensil tetap membuka Edit drawer; tombol
  Proses tugas beralih dalam drawer yang sama ke ringkasan, Tugas Forklift
  dan Surat Jalan. Edit order kembali ke form tanpa kehilangan isian yang
  belum disimpan. Menutup drawer mempertahankan pencarian/filter tabel.
  Pembuatan order baru dan panel tugas pada tab Proses tetap tersedia.
- [x] Aksi tugas memakai trait bersama dengan OutboundWork: timbang sebagian,
  label sisa, konfirmasi muat, penanganan kendala dan pelepasan kunci PDA
  tetap melalui service/validasi existing. Aksi bertingkat kembali ke drawer
  tugas; pick dibatasi pada order aktif. Mode proses tidak menerima submit
  form edit tersembunyi. Tombol footer memiliki key DOM berbeda agar state
  loading Alpine tidak terbawa saat berganti mode.
- Validasi: 78 tes dispatch/label/admin/edit guard (470 assertions) dan satu
  tes tabel/query (59 assertions) lulus pada SQLite terisolasi. Lima tes
  alih-mode/simpan/timbang/pembatasan diulang setelah perubahan key dan lulus.
  Sembilan pemeriksaan Chromium desktop 1440×1000 dan mobile 390×844 lulus,
  tanpa error JS/HTTP; drawer mobile gap 8px dan tanpa overflow horizontal.
  Browser memakai wrapper hanya-baca; transaksi server tidak diubah.
  Bukti: /tmp/kent-ui-browser-results/outbound-process.json serta PNG desktop
  dan mobile. Pint, diff check dan kompilasi Blade lulus. Belum commit/push.

## Verifikasi UI dengan Chromium terpisah — 19 November 2026

- [x] Atas permintaan pengguna, Chromium 159 headless disiapkan di /tmp
  memakai playwright-core dan library sementara yang sudah tersedia.
  Server uji hanya bind loopback, memakai identitas Supervisor existing
  tanpa mengubah password; SQL tulis/action simpan-hapus diblokir, sesi di
  /tmp, middleware pencatatan kehadiran dilewati hanya pada wrapper uji.
  Alur login asli tidak termasuk pengujian ini. Kode aplikasi tidak diubah.
- [x] 25 pemeriksaan browser selesai/lulus: warna/spinner per tombol dan
  baris untuk Edit Pelanggan, Tinjau Saran, Edit Outbound, Label Inbound dan
  Detail Cage Invoice. Tombol lain mempertahankan warna/opacity/status.
  Drawer Outbound pada viewport 1440×1000 dan 390×844 serta Label desktop
  memiliki gap 16/8px, rounded dan header/footer tetap saat isi discroll.
- Klik normal masing-masing tiga sampel: tambah pelanggan 1211–1580ms,
  tinjauan pelanggan 1029–1169ms, Edit Outbound 2027–2271ms. Termasuk proses
  browser di server lokal, tidak mewakili jaringan/perangkat pengguna.
  Pengamatan spinner memakai penundaan request khusus, terpisah dari
  pengukuran waktu normal tersebut. Edit Outbound tetap paling lambat.
- Percobaan harness awal diperbaiki untuk pemuatan aset, action lazy-load,
  selector dan waktu capture Label; skenario yang tersisa dijalankan ulang.
  Hasil/screenshot: /tmp/kent-ui-browser-results/summary.json dan PNG dalam
  direktori yang sama. Server uji sudah dihentikan; runtime browser tetap
  di /tmp/kent-ui-browser-runtime, dengan LD_LIBRARY_PATH ke
  /tmp/kent-hover-browser/libs/usr/lib/x86_64-linux-gnu. Belum commit/push.

## Tombol tabel mempertahankan warna saat loading — 19 November 2026

- [x] Aksi native KentTable memakai target lengkap action + parameter baris;
  request baris lain tidak lagi memakai target handler umum. Class loading
  bersama mempertahankan warna fungsi dan opacity sambil menonaktifkan klik
  ganda. Disabled permanen tetap memakai gaya nonaktif.
- [x] Pola yang sama diterapkan pada aksi Invoice, ikon Label/Edit pada tabel
  Inbound/Outbound, dan rincian pratinjau tagihan. Spinner tetap native dan
  memiliki target yang sama dengan tombol/baris yang diklik.
- Validasi: 10 tes terkait lulus (179 assertions), termasuk target unik dua
  customer, target spinner Outbound/Invoice dan keadaan tabel setelah detail
  ditutup. Render centang pelanggan server diverifikasi baca-saja. Pint,
  build, cache Blade dan diff lulus; CSS publik HTTP 200 identik hasil build.
  Aset lama dipertahankan; belum verifikasi visual browser langsung. Tidak
  mengubah transaksi; belum commit/push.

## Optimasi pembukaan drawer Edit Outbound — 19 November 2026

- [x] Resolver order pada OutboundData memakai ulang record per ID baris
  selama satu action/request. Kondisi disabled/helper form Outbound berbagi
  satu pemeriksaan confirmed picks dalam schema request tersebut. Tidak
  memakai cache lintas-request; service simpan dan guard model tetap segar.
- Profil baca-saja: 14 lookup proyeksi + 14 lookup order + 22 pemeriksaan
  confirmed picks berkurang menjadi masing-masing satu; total 58 → 11 query
  (turun 81%). Tiga sampel pembukaan CLI Livewire setelah perubahan:
  1241/963/1393ms, dibanding 1085/1678/1610ms sebelumnya. Waktu SQL sesudah
  22–55ms. Angka ini tidak mencakup jaringan/render browser pengguna.
- Validasi: 28 tes guard/edit/navigasi lulus (175 assertions), termasuk
  anggaran lookup, pergantian order, refresh field terkunci setelah konfirmasi
  operator dan penolakan perubahan dari form usang. Sintaks PHP, Pint dan
  diff check lulus. PHP saja, tanpa build/restart; tidak mengubah transaksi
  server. Belum commit/push.

## Verifikasi poin UI yang masih sebagian — 19 November 2026

- Lima tes terarah modal tambah pelanggan/cache opsi, tinjauan kecepatan
  termasuk saran usang, edit Outbound dan Detail Cage Invoice lulus
  (92 assertions), memakai SQLite in-memory.
- Pengukuran baca-saja pembukaan modal Livewire pada data server, masing-
  masing tiga kali: tambah pelanggan 550–622ms/18 query; centang tinjauan
  pelanggan 296–356ms/10 query; Edit Outbound 1085–1678ms/58 query.
  Edit Outbound paling berat pada sampel ini. Ini pengukuran CLI request
  Livewire, bukan waktu klik/browser atau bukti seluruh tombol sudah cepat.
- Spinner pelanggan/centang mempunyai target action pada SVG; tidak ada
  wire:target kosong pada tombol tersebut (Livewire menginferensi handler).
  Edit Outbound mempunyai target klik lengkap; tes Invoice memastikan ikon
  tidak berubah bersama setelah Detail Cage dibuka.
- Poin 11: edit terisi melalui drawer tanpa redirect/filter hilang sudah
  lolos; tombol Proses tugas tetap berupa tautan menuju tab Proses.
  Poin 6/15/19 tetap sebagian sampai latensi browser dikonfirmasi; tidak
  tersedia browser otomatis pada lingkungan ini. Tidak mengubah kode
  aplikasi/data transaksi; belum commit/push.

## Semua drawer mengambang mengikuti viewport — 19 November 2026

- [x] Sesuai klarifikasi pengguna, seluruh drawer memakai container rata
  kanan, gap atas/bawah/kanan 16px desktop atau 8px mobile dan sudut rounded
  dari token bersama. Tinggi viewport dikurangi gap; header/footer tetap,
  hanya isi yang discroll. Lebar khusus tiap drawer tetap dipertahankan.
  Override layar penuh pada Detail Cage/peta dihapus; ketentuan ini
  menggantikan geometri tanpa margin pada catatan poin 9/16 sebelumnya.
- Validasi: build Vite dan diff check lulus. CSS admin/peta publik HTTP 200
  dan identik hasil build; aset lama dipertahankan. Belum verifikasi visual
  browser langsung. Tidak mengubah transaksi; belum commit/push.

## Koreksi UI drawer kanan dan klik ikon — 19 November 2026

- [x] Poin 9/16: container drawer detail memakai flex rata kanan,
  menggantikan grid modal yang memusatkan window saat margin dihapus.
  Tinggi tetap 100dvh, isi flex/min-height 0 dan scroll internal; header/
  footer tidak ikut menyusut. Berlaku pada Detail Cage peta dan drawer
  bersama yang dibuka dari Invoice.
- [x] Poin 11: memperbaiki atribut klik ikon pensil Outbound. Direktif
  @js di atribut komponen sebelumnya tersisa literal pada HTML browser;
  ID baris kini dirender lengkap dan dapat menjalankan mountAction.
- [x] Ikon Invoice memiliki target loading spesifik action/baris,
  termasuk hapus kustom. Target kosong sebelumnya menonaktifkan semua
  ikon pada setiap request sehingga warnanya ikut memucat. Target
  di-escape satu kali; class/status ikon tetap sesudah klik Detail Cage.
- Validasi: dua tes navigasi dengan inspeksi atribut DOM hasil render
  lulus (63 assertions), 15 tes Rincian Tagihan (121 assertions) lulus.
  Build, Pint dan diff lulus; CSS admin publik 200 dan identik hasil
  build, aset lama dipertahankan. Browser visual belum tersedia untuk
  verifikasi langsung; tidak mengubah transaksi. Belum commit/push.

## Review client 18 Nov: sisa revisi UI — 19 November 2026

- [x] Poin 9/16: drawer detail record dan Detail Cage di peta setinggi
  viewport, tanpa margin mengambang; header tetap dan isi dapat discroll.
  Detail cage dari Rincian Tagihan (termasuk kartu baris) membuka drawer
  bersama di Invoice, tanpa navigasi Warehouse atau reset tabel/pilihan invoice.
- [x] Poin 10/11: Simpan Outbound membuka ringkasan order/customer/SKU,
  tujuan/kendaraan dan langkah berikutnya. Edit pada tabel Data Outbound
  membuka drawer terisi dengan form/service dan guard transaksi existing;
  filter tetap setelah tutup. Tautan Proses tugas di drawer mempertahankan
  akses menuju penanganan order pada halaman Proses yang sama seperti semula.
- [x] Poin 13/17/20: header Invoice memakai Draft Bulanan (kuning),
  Terbitkan Draft dan Ekspor e-Faktur. Ekspor rincian hijau di kiri Print.
  Gaya header memakai tiga warna hijau/kuning/cokelat melalui token bersama,
  termasuk aksi header master yang sebelumnya putih/biru.
- [x] Poin 14: action native memakai X sebagai penutup tunggal, dengan
  Cancel dipertahankan jika X sengaja dinonaktifkan. Footer dokumen tidak
  lagi menggandakan Kembali; penutup manual Gate, peta, pick list, tabel,
  konfirmasi hapus baris dan peta Forklift disesuaikan. Form yang ditutup
  tetap dibatalkan oleh mekanisme native, bukan disimpan.
- [x] Poin 18: aksi native tabel serta aksi manual Inbound/Outbound/stok/
  dokumen memakai ikon, label aksesibel dan tooltip; ukuran/warna fungsi
  disatukan melalui pola CSS/token bersama, dengan target sentuh 44px.
- [~] Poin 15/19: spinner native dipertahankan, CSS yang menyembunyikan
  spinner baris tagihan dihapus; hapus baris kustom menampilkan spinner
  saat menunggu. Perbaikan runtime/cache sebelumnya tetap berlaku. Waktu
  modal pada browser pengguna masih perlu konfirmasi; tidak diklaim selesai
  hanya berdasarkan render server atau pengujian otomatis.
- Awalnya ditunda sesuai pengguna: penataan baris tombol Koreksi dan
  penggantian tujuan/label Data siklus ini. Sudah diselesaikan pada catatan
  Koreksi Inbound 19 November di bagian atas setelah pengguna melanjutkan.
- Validasi: 44 tes Outbound/Rincian/RecordDrawer (307 assertions), 54 tes
  kompatibilitas modal/master/dokumen/guard edit (344 assertions), lima tes
  navigasi/ringkasan terkait (116 assertions), serta sembilan tes Node peta
  lulus. Render server dicek baca-saja dengan pelindung SQL; CSS publik 200
  dan identik hasil build. Pint, sintaks JS, cache Blade, build/diff lulus.
  Graph admin/peta/PDA diterbitkan atomik; aset lama dipertahankan untuk
  cache offline. Belum uji visual browser; belum commit/push.

## Inbound: data lengkap pada halaman Koreksi — 19 November 2026

- [x] Form Koreksi memuat customer, SKU, cage/palet, berat kotor/tare/netto,
  jumlah dus awal, tarif, lot, kedaluwarsa, kondisi dan lokasi sebagai referensi
  baca-saja. Barcode memakai identitas penerimaan yang sudah ada; berat/dus
  awal tetap tampil sesudah pengambilan sebagian. Palet tanpa tag tetap
  menampilkan kode yang sudah terbit. Lokasi historis tetap terlihat meski
  kini diblokir, tanpa kontrol pemilihan tujuan baru.
- [x] Koreksi tetap melalui drawer Ubah dan memperbarui form/preview setelah
  disimpan. Submit penerimaan baru ditolak pada mode Koreksi, draft penerimaan
  lain dipertahankan, dan tombol Penerimaan baru mengosongkan data cage.
- Validasi: tujuh tes terkait lulus (181 assertions), termasuk guard submit,
  stok tetap, refresh koreksi, identitas palet dan alur penerimaan baru/peletakan.
  Render satu cage server diverifikasi baca-saja dengan pelindung SQL; form
  terisi/terkunci dan barcode tersedia. Pint, cache Blade dan diff lulus.
  Belum uji visual browser; belum commit/push. Tanpa perubahan CSS/aset.

## Inbound: Koreksi dan preview Label memakai drawer — 19 November 2026

- [x] Sesuai preferensi terbaru pengguna, hanya Koreksi di Proses dan preview
  Label di Data Inbound memakai drawer kanan, menggantikan popup pada catatan
  sebelumnya. Header/footer sticky dan area isi mengikuti gaya drawer bersama.
  Form terisi otomatis, alasan/guard koreksi, Print/Download dan filter tabel
  dipertahankan; modal/form/detail lain tidak diubah. Tanpa CSS/aset baru.
- Validasi: dua tes terkait lulus (51 assertions), lint PHP dan diff lulus.
  Belum uji visual browser dan belum commit/push.

## Review client 18 Nov: Koreksi dan preview Label Inbound — 19 November 2026

- [x] Poin 7: Koreksi pada baris Inbound selesai mengarah ke tab Proses
  dengan action Filament yang otomatis membuka form koreksi terisi, tanpa
  klik Ubah kedua kali. Form popup memakai action/service yang sama untuk
  lot, expiry, kondisi stok dan alasan wajib; guard/revision/audit dipertahankan.
  Lanjut untuk penerimaan belum selesai tetap mengikuti alur sebelumnya.
- [x] Poin 8: Label di Data Inbound membuka modal berisi iframe preview,
  tombol Print dan Download, dengan satu penutup X. Endpoint label thermal
  maupun label aset lama dipakai sesuai jenis transaksi sebelumnya. Filter
  tabel tetap setelah modal ditutup. View preview bersama menerima URL iframe
  sebagai alternatif srcdoc; pemanggil lama tetap kompatibel. Tanpa CSS baru.
- Validasi: tiga tes navigasi/koreksi/preview-download (61 assertions) dan
  satu tes preview CageResource lama (12 assertions) lulus. Mencakup data awal,
  alasan wajib, stok tetap, dua format label/PDF dan filter setelah tutup.
  Modal dari database server diverifikasi baca-saja memuat cage yang tepat.
  Pint, lint, diff dan cache Blade lulus. Belum uji cetak fisik/browser dan
  belum commit/push.

## Inbound: konsistensi tombol tambah dan SKU sementara — 19 November 2026

- [x] + Customer dan + SKU memakai class bersama `wms-intake-create-master`:
  bentuk bulat, background hijau, ikon terang dan hover yang sama, melalui
  token existing. SKU belum diketahui menggunakan tombol Filament, background
  panel dan border seperti tombol + SKU sebelumnya; teks tetap hijau tanpa
  underline atau perubahan warna saat hover. Fungsi/otorisasi tetap.
- Validasi: lint PHP, diff, build dan render baca-saja dengan field customer/
  produk terisi lulus; dua tombol + mempunyai class sama dan SKU sementara
  berupa button aktif. Graph aset terkait diterbitkan, CSS publik HTTP 200
  sesuai hasil build, aset lama dipertahankan. Belum uji visual browser dan
  belum commit/push.

## Review client 18 Nov: keterangan dan pemilihan lokasi Inbound — 19 November 2026

- [x] Poin 4: helper BM-KG, perkiraan cage, palet tanpa tag, tare dan jumlah
  dus dipersingkat hanya pada form Inbound. Informasi penting tentang waktu
  pembuatan kode, dua label, satu perkiraan per SKU/kedatangan, lantai bawaan
  serta stok berbasis kg tetap ada; aturan validasi tidak diubah.
- [x] Poin 5: petak dikelompokkan menjadi section Filament yang dapat dibuka
  dan ditutup per blok/rak (juga kelompok baris-kolom lama), tertutup awal.
  Heading memuat jumlah petak dan kode terpilih; grid/status kapasitas tetap.
  Dropdown Ubah lokasi tujuan, Format dan Kamar dipertahankan; key accordion
  dibedakan per format/kamar/kelompok. Menggunakan komponen Filament dan grid/
  gap-3 yang sudah tersedia pada tema, tanpa CSS/JS atau build aset baru.
- Validasi: lima tes InboundWork terkait selector, draft, petak dan level rak
  lulus (77 assertions). Render baca-saja Kamar 2 memastikan sembilan blok
  tertutup awal serta dropdown utama tetap ada. Lint, diff dan cache Blade
  lulus. Belum uji visual browser dan belum commit/push.

## Koreksi cakupan card Tugas Forklift — 19 November 2026

- [x] Card kini mencakup tugas belum selesai meskipun belum diambil:
  peletakan PENDING, pengembalian sisa PARTIAL, serta pengambilan/pemuatan
  outbound Proses yang belum keluar. Tugas terkendala diprioritaskan, lalu
  dikunci operator, kemudian yang paling lama menunggu; maksimal lima baris
  gabungan. Ringkasan total/kunci mencakup inbound dan outbound, identitas
  baris dibedakan agar ID cage dan pick yang sama tidak berbenturan.
- [x] Jenis pekerjaan, status Belum diambil/Dikunci/Kendala, customer/SKU
  dan operator ditampilkan. Panah kanan atas menyediakan tujuan Peletakan &
  pengembalian serta Pengambilan & pemuatan menggunakan dropdown Filament.
  Tugas selesai hilang dari daftar; kasus kendala dock yang sudah ditimbang
  tetap tercakup. Tidak mengubah kunci, scan, stok atau transaksi.
- Validasi: empat tes ringkasan (30 assertions) dan 12 AttentionWidget
  (56 assertions) lulus; batas gabungan, prioritas, kunci peletakan, tugas
  selesai/draft dan pembacaan tanpa perubahan stok tercakup. Render baca-saja
  database server menampilkan empat tugas nyata: satu Peletakan, satu
  Pengambilan dan dua Pemuatan. Tidak perlu data contoh baru. Pint, diff dan
  kompilasi/cache Blade lulus; belum commit/push.

## Review client 18 Nov: batas daftar Home — 19 November 2026

- [x] Poin 2: Tugas Forklift tetap maksimal lima baris; panah native
  Filament di kanan atas membuka daftar Outbound pada tab Proses. Setiap
  baris tetap membuka order terkait. Data server saat diperiksa: nol tugas
  terkendala/dikunci; pengguna memilih mengisi contoh sendiri melalui UI.
- [x] Poin 3: Stok Expired, Hold/Damaged, Mendekati Expiry dan Invoice
  Belum Lunas menampilkan maksimal lima card terbaru (sebelumnya dua).
  Total kategori dan tautan View More tetap mengikuti seluruh data.
- Validasi: 12 tes AttentionWidget lulus (56 assertions), termasuk enam/tujuh
  data untuk batas lima dan total sebenarnya. Lint PHP, diff dan kompilasi
  Blade lulus. Tanpa CSS baru atau penambahan data server; belum commit/push.

## Review client 18 Nov: judul halaman dan urutan Laporan — 19 November 2026

- [x] Poin 1: breadcrumb dinonaktifkan melalui konfigurasi panel Filament.
  Breadcrumb manual pada header bersama dan Home dihapus, sehingga judul
  halaman tidak lagi didahului Home/menu/nama halaman. Subjudul dan aksi
  halaman dipertahankan.
- [x] Poin 12: Overview menjadi tab pertama sebelum Stock by Location pada
  komponen tab Laporan bersama. URL dan status tab aktif tetap sama.
- Validasi: satu tes layout yang relevan lulus (7 assertions), hasil render
  delapan tab dan status aktif Overview diperiksa; breadcrumb panel nonaktif
  dan tidak ada pemanggilan breadcrumb tersisa pada view aplikasi. Lint PHP,
  diff dan kompilasi/cache Blade lulus. Tanpa perubahan CSS/data transaksi;
  belum commit/push.

## Koreksi loading dan pemeriksaan runtime modal — 19 November 2026

- [x] Sesuai koreksi pengguna, teks/indikator terpisah Memproses formulir
  dan Memproses tindakan pelanggan dihapus; spinner bawaan tombol tetap.
  Pola CSS tambahannya dihapus dan aset terkait diterbitkan. Menggantikan
  catatan indikator teks pada bagian sebelumnya. Blade dikompilasi ulang.
- [~] Pengguna mengonfirmasi spinner langsung tampil, tetapi modal lambat.
  Runtime aktif intern masih satu proses `php artisan serve` pada 8020;
  konfigurasi PHP CLI default mematikan OPcache. Empat GET login paralel
  pada runtime aktif terukur 179/322/449/577 ms (total 583 ms), menunjukkan
  permintaan berurutan; ini belum membuktikan seluruh jeda browser client.
  Browser lokal tidak tersedia, tidak memasang dependensi baru.
- [x] Konfigurasi `deploy/pm2/coldstorage-intern.config.cjs` siap untuk
  proses web yang sama: empat worker PHP dengan OPcache dan validasi
  timestamp, prefix/document root tetap, tanpa mengganti nginx/queue.
  Diuji pada port loopback terpisah: seluruh GET HTTP 200, empat permintaan
  total 458 ms; proses uji dihentikan. Sintaks Node, build/diff lulus.
- [x] Runtime diterapkan oleh pengguna melalui daftar ulang hanya proses
  PM2 cold-storage milik faisal (ID baru 9). Restart sebelumnya mempertahankan
  direktori/router lama dan menimbulkan HTTP 500. Wrapper
  `deploy/php/intern-router.php` menetapkan public/ pada setiap request dan
  mengembalikan hasil router Laravel, termasuk false untuk aset. Terverifikasi
  proses aktif memakai wrapper baru, empat worker dan argumen OPcache.
  Login lokal/publik HTTP 200 dengan form login; CSS admin dan JS Inbound
  publik HTTP 200 serta isinya identik file hasil build. Lint/diff lulus;
  proses uji sementara dihentikan. Sesi gilang tidak memiliki akses sudo
  faisal tanpa password; pengguna telah mengonfirmasi menjalankan pm2 save.
- [~] Waktu pembukaan modal pada browser pengguna masih perlu diuji ulang;
  pemulihan HTTP tidak membuktikan perbaikan latensi modal end-to-end.
  Belum commit/push.

## Review client 18 Nov: respons tombol pelanggan — 19 November 2026

- [x] Tambah pelanggan Inbound: pengambilan customer dan tarif storage
  dipakai ulang selama satu request pembuatan schema Filament. ID kosong
  tidak di-query; cache dibedakan per customer dan diperbarui pada request
  berikutnya. Field tarif helper bersama memakai koleksi yang sama.
  Tombol + pelanggan hijau dengan token bersama; pembukaan/penyimpanan
  form memberi indikator proses tanpa delay.
- [x] Tombol centang pada screenshot dipastikan Tinjau saran kecepatan
  keluar di Master Pelanggan. Modal menggunakan saran tersimpan, bukan
  menghitung seluruh riwayat ulang. Pembukaan/penyimpanan aksi pelanggan
  kini memberi indikator proses langsung. Keputusan Supervisor, penolakan
  saran usang dan hak akses tetap melalui validasi server yang sama.
- Pengukuran baca-saja pada server: skenario membuka modal tambah pelanggan
  turun 81 → 15 query, sekitar 818 → 350 ms; angka ini pengukuran CLI
  Livewire, bukan waktu browser/jaringan. Modal centang sekitar 426–609 ms;
  kelambatan end-to-end pada browser client belum direproduksi.
- Validasi: 42 tes InboundWork/CustomerOutboundSpeedReview/MasterCreationPermission
  lulus (382 assertions), ditambah satu tes regresi cache (12 assertions)
  untuk anggaran query, pergantian customer serta perubahan tarif antar request.
  Pint, lint PHP, diff dan build lulus; pola loading berbasis token dipakai
  ulang karena utility tambahan tidak tersedia di CSS panel. Aset terkait
  diterbitkan dan cache Blade diperbarui. Tidak menambah data server;
  belum uji visual browser dan belum commit/push.

## Forklift: klasifikasi notifikasi — 18 November 2026

- [x] Toast sementara: sukses 4 detik/error 6 detik, dapat ditutup;
  validasi formulir dan antrean tetap dipertahankan. Feedback scan online
  memakai pesan operasional dari server, getar hanya untuk error.
- [x] Informasi tugas pengambilan/pemuatan/peletakan/pengembalian sisa
  masuk lonceng. Klik informasi membuka daftar dan menandai dibaca;
  membuka/menutup lonceng saja tidak menghapusnya. Status baca tersimpan
  per operator pada browser/PDA, tetap sesudah refresh dan terpisah akun.
- [x] Peringatan transit, tugas terkendala/dependensi peletakan dan hasil
  belum dikonfirmasi/gagal sinkron tetap tampil sampai kondisi selesai.
  Perubahan kunci tugas aktif tersimpan sampai Perbarui & konfirmasi
  berhasil mengambil snapshot terbaru; tidak melepas kunci/menghapus hasil.
- [x] Banner offline/sesi habis/konflik PDA bertahan selama kondisi aktif,
  termasuk pada Home. Transit memakai batas Supervisor dan jam server;
  pekerjaan fisik yang sudah diantrekan tidak diminta diletakkan ulang.
- Validasi: 53 tes Node feedback/notifikasi/putaway/offline/identitas scan
  dan 25 tes PdaOffline (217 assertions) lulus. Sintaks/diff/build lulus;
  lima entry/tujuh file aset PDA diterbitkan, entry lain/aset lama dijaga.
  Tidak mengubah data transaksi. Belum uji visual HP; belum commit/push.

## Forklift: kembalikan tampilan scanner — 18 November 2026

- [x] Sesuai permintaan terbaru, tampilan scan Pengambilan/Pemuatan dan
  form online Peletakan/Pindah Lokasi kembali mengutamakan tile kamera,
  dengan galeri dan input manual seperti sebelumnya. Menggantikan catatan
  HID-first di bawah; revisi kartu tugas, peta, antrean sinkronisasi,
  area tombol konfirmasi dan modal Ganti PDA tetap dipertahankan.
- Validasi: 25 tes PdaOffline lulus (217 assertions), sintaks JS, build
  dan diff lulus. Aset PDA diterbitkan dan cache Blade dibersihkan;
  aset lama dipertahankan. Belum uji visual HP; belum commit/push.

## Forklift: antrean sinkronisasi, scanner dan tindakan — 18 November 2026

- [x] Antrean pengiriman dinamai Antrean sinkronisasi; kartu membedakan
  Tersimpan di perangkat/Sedang dikirim/Perlu perhatian. Ringkasan, tombol
  retry dan pesan kosong menjelaskan hasil yang belum diterima server.
  Urutan, penyimpanan antrean dan pemeriksaan konfirmasi tidak diubah.
- [x] Input HID/ketik tampil pertama dan mendapat fokus pada Pengambilan;
  kamera/galeri tetap tersedia di Cara scan lainnya. Label scan sebagian
  Dock menyebut order. Form online Peletakan/Pindah Lokasi menggunakan
  mode HID bawaan komponen shared, dengan kamera/galeri sebagai cadangan.
- [x] Tombol konfirmasi memakai area tindakan bersama di bagian bawah
  formulir, sticky di atas navigasi pada viewport tinggi dan mengalir biasa
  pada viewport pendek/keyboard. Ukuran besar SELESAI dipertahankan.
  Konfirmasi Ganti PDA menggunakan modal aplikasi bersama pembatalan
  peletakan: Escape/Kembali membatalkan, fokus kembali, pelepasan perangkat
  tetap melewati pemeriksaan tugas/antrean dan validasi server yang sama.
- Validasi: 40 tes Node putaway/offline/identitas scan lulus; 41 tes backend
  PdaOffline/BarcodeScanInputComponent lulus (300 assertions). Build,
  sintaks JS/diff lulus; empat entry/enam file aset PDA diterbitkan dan
  cache Blade diperbarui, entry lain/aset lama dipertahankan. Tidak mengubah
  data transaksi. Belum uji visual HP/scanner fisik; belum commit/push.

## Forklift: denah blok dan akses peta dari tugas — 18 November 2026

- [x] Snapshot peta menyertakan koordinat blok/lajur/kedalaman, posisi rak
  existing dan alias kode lama. Peta membedakan Denah blok, Lokasi lama
  serta Posisi rak existing; pilihan blok/lajur dan label kedalaman mengikuti
  metadata tersimpan, tidak menebak dari kode. Snapshot lama tetap terbaca.
- [x] Kartu tugas dan ringkasan aktif memiliki Lihat di peta; lokasi langsung
  dipilih pada kamar/tampilan/halaman yang benar. Kembali ke tugas menjaga
  formulir, posisi scroll dan kunci yang ada; peta tetap baca-saja/offline.
- [x] Form Pindah Lokasi PDA memakai Kamar → Blok → Lajur → Kedalaman pada
  denah baru, pilihan Baris/Kolom tetap untuk lokasi lama. Pilihan antar
  lajur tidak dapat disisipkan; validasi FloorLocationService tetap dipakai.
  Pemilihan tujuan Peletakan mendapat filter blok/lajur dan arti kedalaman;
  filter dibersihkan saat ganti kamar atau tugas. Tidak memindahkan stok server.
- Validasi: 46 tes Node terkait peta/kartu/putaway/offline lulus; PdaOffline
  25 tes / 208 assertions lulus termasuk perpindahan petak belakang tanpa
  mengubah saldo, penolakan lajur lain dan reset filter. Build, Pint,
  sintaks/diff lulus. Empat entry/enam file aset PDA diterbitkan dan cache
  Blade diperbarui; entry lain/aset lama dipertahankan. Belum verifikasi
  browser/HP langsung; belum commit/push.

## Forklift: kartu tugas, keterbacaan dan status — 18 November 2026

- [x] Kartu Pengambilan/Peletakan dan ringkasan tugas aktif memakai pola
  bersama: kode cage, lokasi (level jika tersedia), customer/SKU, jumlah,
  lalu aksi. Nama customer ditambahkan pada snapshot pick biasa dan zona;
  alamat, NPWP dan kontak tetap tidak dikirim. Snapshot lama tetap terbaca.
- [x] Kode/lokasi ditonjolkan, isi utama 16 px, keterangan 14 px, badge
  12 px; padding kartu dirapikan. Komponen kartu JS berulang memakai token
  bersama dari tokens.css, tanpa memasukkan Tailwind/preflight admin.
- [x] Status konsisten Tersedia/Tugas saya/Dipegang nama/Terkendala.
  Tombol nonaktif memiliki alasan terlihat dan aria-describedby; status
  mengikuti proses/koneksi tanpa hover. Alur claim, scan dan sinkronisasi
  dipertahankan; header/navigasi/peta tidak dirombak pada kelompok ini.
- Validasi: 37 tes Node terkait kartu/putaway/offline lulus; 33 tes backend
  PdaOffline/ZonedForklift lulus (225 assertions), termasuk kontrak nama
  customer tanpa detail kontak. Build, sintaks JS/PHP dan diff lulus.
  Empat entry/enam file aset PDA diterbitkan tanpa menghapus aset lama
  atau mengubah entry lain; cache Blade diperbarui. Tampilan HP belum
  diperiksa langsung karena browser tidak tersedia. Belum commit/push.

## Prioritas hasil cross-check: konfigurasi kamar dan A-0005 — 18 November 2026

- [x] Konfigurasi server diselaraskan dengan nomor denah client: Kamar 1/6
  medium, 2/5 large, 4 medium (kelompok sedang/kecil yang tersedia).
  Aturan 5/6 ditambahkan; zona/category existing dipertahankan, zona 5/6
  belum diklasifikasi karena client belum menetapkan. Tidak mengasumsikan
  nomor kamar fisik, zona halal baru atau batas kiriman besar final; nilai
  showcase 10 cage dan kebijakan rak ditunda dipertahankan.
- [x] A-0005 direkonsiliasi sebagai data showcase: lokasi kosong menjadi
  lantai baru 1-A02, posisi tumpukan 1. Ini penetapan lokasi saat koreksi,
  bukan rekonstruksi peletakan historis yang tidak tercatat. Validasi zona,
  customer/SKU, akses lajur, kapasitas, beban dan kunci PDA dipakai sebelum
  simpan. Status STORED, 72 kg/12 dus dan tanggal masuk 17 September tetap.
  placed_at mengikuti waktu koreksi, nilai lama disimpan di audit cage.update.
- Validasi: LocationPriority/FloorLocationWorkflow/ReturnLocationPriority
  lulus 58 tes / 453 assertions di SQLite memory. Dry-run PostgreSQL rollback,
  penerapan atomik, backup sebelum perubahan dan audit tersedia privat di
  /tmp/kent-four-doc-review-20261118. Fingerprint stock_movements, picks,
  invoice/lines, billing_periods, order, cage_assets dan locations identik;
  pemeriksaan ulang tidak mengoreksi ulang A-0005. B-0004 tetap transit.
  Perubahan berupa konfigurasi/data server, tanpa kode fitur baru atau
  commit/push. Periksa UI Pengaturan → Operasional dan Daftar Cage/Peta.

## Cross-check empat dokumen client — 18 November 2026 sore

- Dibaca ulang PDF asli Brief_Mba_Anisa_WMS_Kent (1) (15 hlm), Addendum 1
  (7 hlm), Addendum 2 (4 hlm), Alur Kerja (3 hlm), lalu dibandingkan kode,
  bukti pengujian terdahulu dan konfigurasi/database server secara baca-saja.
  Klarifikasi terbaru tetap berlaku: offline hanya Forklift; rak ditunda;
  BM-KG net sekali sesuai perjanjian dan tarif palet nol. Webcam/ambil berat
  otomatis opsional; Gate QR belum diputuskan. Tidak mengubah kode/data bisnis.
- Terverifikasi 966 petak lantai client + 79 lantai lama + 4 rak existing,
  penerimaan rak nonaktif. Konfigurasi prioritas kamar BELUM sepenuhnya
  selaras denah baru: Kamar 1 berukuran large padahal CS-1 medium pada PDF;
  Kamar 5/6 belum ada room_storage_rules. Batas lot besar server 10 cage
  merupakan konfigurasi showcase, belum dibuktikan sebagai keputusan client.
  Logika prioritas tersedia, tetapi konfigurasi lokasi ini tetap sebagian.
- Data lama A-0005 masih STORED, net 72 kg, location_id null, tanpa transit,
  return atau pick aktif: perlu rekonsiliasi terpisah, tidak dikoreksi sendiri.
  B-0004/net 144 kg tanpa lokasi mempunyai in_transit_at dan room_prepared_at
  untuk outbound aktif; tidak ditandai sebagai stok tanpa lokasi bermasalah.
- Silent print/perangkat PDA/scanner/printer, target 30 detik, pemeriksaan
  fisik gudang dan uji impor Coretax belum dibuktikan di perangkat/lingkungan
  client. Pemetaan kamar fisik/master production tetap disiapkan client
  saat deployment karena proyek showcase. Full suite belum dijalankan ulang
  setelah triase 321 tes; 18 uji konkurensi MySQL masih memerlukan lingkungan
  khusus. Laporan disampaikan di chat; tidak ada commit/push pada audit ini.

## Activity Home: konektor lintas baris dan panah — 18 November 2026

- [x] Garis Activity kini berlanjut dari ujung baris lewat gutter kanan dan
  sela antarbaris ke titik pertama baris berikutnya. Panah menandai arah
  pergerakan, dengan keterangan Terbaru ke terlama. Konektor SVG mengikuti
  posisi titik saat resize, polling dan perubahan tinggi detail; urutan
  data tetap sama dan mobile mempertahankan susunan vertikal.
- Validasi: build/diff lulus; pemeriksaan Node untuk geometri lintas baris,
  arah panah dan redraw lulus; render Home server HTTP 200. Pemeriksaan
  browser visual belum tersedia. Belum commit/push.

## Activity Home: garis urutan waktu — 18 November 2026

- [x] Titik aktivitas dihubungkan garis horizontal di atas keterangannya,
  mengikuti 2/4/8 kolom dan berhenti pada ujung setiap baris. Pada mobile
  tetap memakai garis vertikal yang sudah ada. Memakai token warna/jarak
  proyek; data dan urutan aktivitas tidak berubah. Validasi build CSS/diff;
  belum commit/push.

## Home Admin/SPV: susunan penuh dan Activity horizontal — 18 November 2026

- [x] Area perhatian memenuhi lebar halaman: Tugas Forklift di atas kanban,
  disusul Activity penuh di bawah. Pembagian 3:1 dan pembatas tinggi Activity
  lama dihapus. Delapan aktivitas tetap tersedia, tersusun ke samping
  (8 kolom layar lebar, 4 desktop sedang, 2 tablet, 1 mobile), tanpa scroll
  internal; polling, detail aktivitas dan tautan Lihat lainnya dipertahankan.
- Validasi: build/CSS terkompilasi/diff lulus; Home Admin dan Supervisor
  server HTTP 200, DOM memastikan urutan Forklift → kanban → Activity.
  Browser visual belum tersedia. Belum commit/push.

## Master Data: scroll isi modal dan info lewat klik — 18 November 2026

- [x] Modal pada halaman Master Data dibatasi tinggi viewport, container luar
  tidak menggulir; hanya fi-modal-content yang scroll. Header/footer tidak
  menyusut dan tetap di luar area scroll; body memakai x-trap.noscroll
  bawaan Filament. Layout tetap memakai wrapper dan token yang sudah ada.
- [x] Ikon i di dalam modal membuka/menutup informasi lewat klik, tidak
  lewat hover/fokus otomatis. Escape, klik luar dan akses keyboard tetap
  tersedia; perilaku hover ikon di luar modal dipertahankan.
- Validasi: build/CSS terkompilasi/diff lulus; tes tujuh modal tambah
  MasterDataPopupTest lulus (56 assertions), pemeriksaan event Alpine
  dengan Node lulus. Cache Blade server diperbarui; browser visual belum
  tersedia. Tidak mengubah data/form bisnis; belum commit/push.

## Rincian Tagihan: tampilan belum memilih invoice — 18 November 2026

- [x] Pesan awal memakai empty state bawaan Filament: ikon dokumen,
  judul sesuai kondisi dan petunjuk pilihan. Ditempatkan di tengah area
  bawah dropdown secara horizontal/vertikal, mengikuti tinggi viewport,
  dengan warna token proyek. Logika pemilihan/tagihan tetap sama.
- Validasi: build CSS/diff lulus, utility Filament tersedia; render server
  HTTP 200 dan DOM memastikan ikon, judul serta petunjuk tersedia.
  Belum commit/push; tampilan browser belum diverifikasi.

## Rincian Tagihan: selector dua kolom — 18 November 2026

- [x] Perusahaan dan Nomor invoice kini dua kolom sama lebar, memenuhi
  lebar konten tanpa batas 920 px. Layar mobile tetap satu kolom. Memakai
  selector komponen yang sudah ada; pemeriksaan build/diff dan render
  halaman server, tanpa mengubah logika tagihan. Belum commit/push.

## Hover Tambah perkiraan SKU — 18 November 2026

- [x] Tombol tambah repeater memakai hover hijau muda yang sama dengan
  tombol cetak tabel melalui token `--wms-selected` dan aturan CSS bersama.
  Tetap komponen Filament, tanpa utility/class custom tambahan. Validasi
  build CSS dan diff; belum commit/push.

## Penyesuaian kolom form Inbound — 18 November 2026

- [x] Lainnya — data truk: Supplier dan Nomor ASN berdampingan dalam satu
  baris. Card 3: lot/kedaluwarsa pada baris pertama, kondisi stok/jenis tarif
  pada baris kedua, masing-masing dua kolom. Memakai grid Filament yang
  tersedia; tetap satu kolom pada layar sempit. Validasi sintaks dan render
  halaman Inbound server; belum commit/push.

## Koreksi UI Activity dan ringkasan lokasi — 18 November 2026

- [x] Activity desktop tidak lagi memakai scrollbar: entri utuh ditampilkan
  sesuai tinggi tersedia dan dihitung ulang saat resize/pembaruan aktivitas.
  Link Lihat lainnya tetap tersedia. Pada layout bertumpuk daftar tetap natural.
- [x] Deskripsi perkiraan SKU dikembalikan lengkap, satu baris bila ruang
  mencukupi; layar/form sempit tetap membungkus teks agar tidak terpotong.
  Card lokasi kini satu baris utama: kode dan arti lokasi terpilih di kiri,
  kapasitas serta Pakai saran berdampingan di kanan. Bagian saran duplikat
  di bawah dihapus; dropdown Ubah lokasi tujuan dan validasi tetap tersedia.
- Validasi: build Vite, sintaks PHP/diff, perhitungan Activity melalui Node
  serta 3 tes Inbound terkait (40 assertions) lulus. Pemeriksaan browser visual
  masih belum tersedia. Belum commit/push.

## Revisi UI Home dan proses Inbound/Outbound — 18 November 2026

- [x] Activity Home Admin/SPV memuat 8 aktivitas terbaru dan mengikuti tinggi
  panel sebelahnya pada desktop; daftar dapat digulir bila melebihi ruangnya.
  Preview Inbound/Outbound sticky pada desktop, dibatasi tinggi viewport;
  pada layar satu kolom tetap mengikuti alur halaman.
- [x] Deskripsi perkiraan SKU diringkas satu baris, tombol hapus item sejajar
  input, dan baris pertama detail barang memakai tiga kolom Filament
  (lot, kedaluwarsa, kondisi stok), tetap responsif pada ruang sempit.
  Tujuan pada label dan saran otomatis kini satu card; dropdown Ubah lokasi
  tujuan beserta state dan aksi pemilihan tetap dipertahankan.
- Validasi: build Vite dan pemeriksaan CSS terkompilasi/tema Filament lulus;
  29 tes unik ActivityTimelineWidget/InboundWork lulus. Satu tes yang sempat
  terkena cache Blade saat view:clear diulang di direktori view uji dan lulus.
  Home Admin/SPV, Inbound dan Outbound server HTTP 200; struktur DOM
  memastikan saran berada di card tujuan dan dropdown masih tersedia.
  Browser visual belum diverifikasi karena browser tidak tersedia di server.
  Tidak mengubah transaksi/database, belum commit/push.

## Impor aditif lokasi lantai client — 18 November 2026

- [x] Sheet Lokasi_Lantai dari Master_Data_WMS_Kent (1).xlsx final diimpor
  melalui LocationImporter: 960 petak ditambahkan, 6 petak 1-B01–1-B06
  dipertahankan dengan kapasitas existing 3 cage. Total petak blok client 966:
  Kamar 1=186, 2=250, 4=94, 5=250, 6=186, mengikuti nomor denah pada file.
  Tidak mengimpor rak atau sheet master lain. Nomor denah belum diklaim
  sebagai pemetaan nomor kamar fisik gudang yang telah dikonfirmasi client.
- Total server menjadi 1.049 lokasi: 966 lantai blok, 79 lantai lama dan
  4 rak existing. Kode client tanpa padding tetap dikenali melalui alias;
  6 alias ditambahkan pada petak existing tanpa menimpa pengaturan lainnya.
- Verifikasi transaksi atomik: seluruh lokasi lama tetap sama selain alias
  tersebut; fingerprint tabel bisnis, stok, order dan transaksi tetap sama.
  Seluruh 966 kode client dapat diresolusi; pemeriksaan ulang akan menambah
  0 baris. Backup lokasi awal, fingerprint dan hasil tersimpan privat di
  `/tmp/kent-floor-import-20261118/`; catatan Filament import ID 1 selesai.
- Pemeriksaan server: Master Lokasi, Inbound dan Peta HTTP 200. Data tujuan
  Inbound memuat 966 petak blok dan 0 rak; peta memuat 1.049 lokasi. Satu
  sampel pemrosesan data Inbound 255,25 ms, peta 392,70 ms, JSON peta 404.779
  byte; tabel lokasi beserta indeks 466.944 byte. Ini pengukuran server,
  bukan uji FPS/perangkat browser. Tidak ada commit/push.

## Koreksi prefix palet plastik — 18 November 2026

- [x] Master Pallet Plastik Food Grade (ID 2) diperbaiki dari prefix C ke P
  untuk aset baru. Nama, tare 15 kg dan letter_prefix lama dipertahankan.
  Pemeriksaan sebelum/sesudah memastikan 23 aset beserta kode/barcode dan
  31 siklus stok terkait persis sama. Tidak membuat aset atau transaksi baru.
- Validasi: AssetCodeFormatTest 10 tes / 65 assertions lulus, termasuk
  perubahan prefix tanpa penomoran ulang tag existing. Seeder sudah memakai
  P untuk jenis plastik. Backup sebelum koreksi tersimpan privat di
  `/tmp/kent-plastic-pallet-prefix-20261118-before.json`. Belum commit/push.

## Konfirmasi ulang client: shelving ditunda — 18 November 2026

- Pemeriksaan kapasitas sebelum rencana tambah lantai: 89 record lokasi,
  tabel beserta indeks 163.840 byte; query lokasi + hitungan isi/reservasi
  terukur 31,11 ms pada satu sampel. Ini belum benchmark 966 lokasi.
  Disk server saat pemeriksaan 98% terpakai, sisa sekitar 922 MB;
  penambahan master lokasi relatif kecil tetapi ruang operasional server
  perlu dirapikan. Renderer 3D sudah memakai InstancedMesh untuk petak/cage.

- Pemeriksaan master server sesudah penundaan: 6 customer, 14 produk,
  3 jenis palet, 85 lokasi lantai (79 lama + 6 blok), 4 rak existing,
  8 jenis tarif dan 24 rate card. File client masih dominan templat/contoh
  kecuali 966 petak lantai; belum diimpor lengkap. Pada pemeriksaan awal,
  Pallet Plastik Food Grade memakai prefix C; koreksi ke P selesai sesuai
  catatan di atas tanpa mengganti kode aset/transaksi lama.

- [x] Operasional rak untuk transaksi baru dinonaktifkan secara bawaan melalui
  `WMS_RACK_STORAGE_ENABLED=false`. Inbound menyembunyikan pilihan lantai/rak,
  menampilkan tujuan lantai dan menormalisasi perkiraan ke lantai. Rekomendasi,
  daftar tujuan dan validasi server menolak penerimaan/perpindahan baru ke rak.
  Fitur konfigurasi dan histori rak tetap tersimpan untuk penggunaan mendatang.
- [x] Stok rak lama tetap dapat dibaca, diambil dan dipindahkan ke lantai.
  Tugas PDA yang sudah disiapkan sebelum penundaan dapat disinkronkan pada
  tujuan awal tanpa duplikasi; tugas online yang belum disiapkan diarahkan
  ke lantai sebelum dikunci. Billing/BM tidak diubah.
- Validasi implementasi: 163 tes unik / 1.169 assertions terkait Inbound,
  lokasi, putaway/offline dan BM lulus; Pint/lint/diff check lulus. Cache
  konfigurasi dan Blade server diperbarui. Pemeriksaan baca-saja: 4 record
  rak tetap normal, tetapi 0 menerima stok baru; tiga stok tetap P00002
  (200 kg, 3-A01-1), P00003 (200 kg, 3-A01-2), P00001 (10 kg, 3-A02-1).
  Tidak mengubah data stok/transaksi; belum commit/push.

- Client menunda operasional lokasi rak dan meminta fokus lantai. Ketentuan
  storage rak kelak tetap Storage per palet, tanpa ST-RAK; aturan BM-KG,
  berat net, dua waktu penagihan dan override per penerimaan tidak berubah.
- Cross-check kode dan 25 tes HandlingBilling/InboundStoragePlan lulus
  (154 assertions), termasuk fallback lantai ketika rak operasional tidak ada.
  Pemeriksaan server baca-saja menemukan 4 posisi rak masih aktif dan 3
  siklus stok aktif di rak. Jadi penundaan rak belum diterapkan pada konfigurasi
  showcase pada saat cross-check awal; penyesuaian selesai pada catatan di atas.

## Triase regresi audit — 18 November 2026

- [x] Reproduksi 21 kelas tes terdampak: 240 kasus, 51 gagal/error.
  Sebanyak 36 kasus berasal dari fixture/ekspektasi lama (identitas penerimaan
  unik, lot, sesi PDA, format lokasi, periode laporan, URL/teks terbaru dan
  wrapper CSS semantik); validasi aplikasi dan batas ekspor tetap dipertahankan.
- [x] Empat belas kasus seeder terhalang konfigurasi kode aset kosong.
  DemoSeeder, RoomMapDemoSeeder dan ShowcaseSeeder kini mengisi prefix C/P
  untuk aset contoh baru; seeder hanya diuji di SQLite, tidak dijalankan
  pada database server.
- [x] Satu bug alur online dikoreksi: pengembalian sisa cage menghitung dan
  menyimpan tujuan pengganti sebelum membuat kunci/snapshot PDA, sehingga
  lokasi terblokir tidak membeku sebagai tujuan lama. Kunci yang sudah ada
  tetap mempertahankan tujuan; tes memeriksa penempatan, saldo dan fingerprint.
- Validasi: gabungan 321 tes unik / 3.854 assertions pada kelompok terdampak
  dan putaway/offline/device lulus (51 kasus awal semuanya lulus). Pint dan
  diff check lulus. Seluruh suite belum dijalankan ulang; 18 tes konkurensi
  MySQL dari audit sebelumnya tetap memerlukan lingkungan MySQL.
  Tidak ada mutasi data transaksi server, commit atau push.

## Dropdown Jenis Tarif langsung menampilkan opsi — 17 November 2026

- [x] Select relationship Jenis Tarif pada form Tarif memakai preload Filament
  sehingga opsi muncul saat dibuka tanpa mengetik; pencarian tetap tersedia.
- Validasi: tes form tarif memeriksa opsi awal BM-KG dan Storage - Pallet
  tanpa pencarian. Tidak commit/push.

## Keputusan client: storage rak dan bongkar muat — 17 November 2026

- E2E rak: setelah pengguna mengatur izin customer slot kosong 3-A02-1,
  P00001/IN-261117-0004 ditempatkan di rak tersebut, status STORED/net 10 kg.
  Pemeriksaan server menunjukkan Storage - Pallet Rp250.000 tetap dipakai,
  prorata 17–30 November (14 hari) Rp116.666,67, BM Rp1.000 terpisah,
  tanpa tambahan ST-RAK. Pada 18 November 2026 pengguna mengonfirmasi
  pratinjau UI menampilkan nominal sesuai (dibulatkan Rp116.667);
  tes peletakan dan pratinjau billing rak lulus. Tidak membuat invoice November.

- E2E manual perjanjian khusus: pengguna mengonfirmasi pratinjau
  IN-261117-0004/P00001 menampilkan BM Rp1.000 (net 10 kg × Rp100).
  Inbound menyimpan first_invoice sementara Customer tetap on_exit;
  pilihan khusus penerimaan tidak mengubah pengaturan Customer.

- E2E manual pengguna: IN-261117-0002/B-0007 (100 kg, invoice pertama)
  menampilkan BM Rp10.000 pada pratinjau UI. IN-261117-0003/C00001
  (100 kg, saat keluar) belum memunculkan BM sebelum keluar; melalui
  OUT-261117-0001 diambil 25 kg, gross sisa 90 kg/tare 15 kg/net 75 kg,
  muat dikonfirmasi dan sisa kembali ke 1-B06. Return/transit sudah kosong,
  status PARTIAL dan tanggal masuk tetap 17 November. Pemeriksaan server
  menunjukkan satu baris BM 25 × Rp100 = Rp2.500, baris palet Rp0.
  Pengguna mengonfirmasi pratinjau UI pengeluaran sebagian menampilkan
  Rp2.500. Generate ulang invoice November belum diuji manual karena
  bulan berjalan; pengujian otomatis anti-duplikasi sudah lulus.

- [x] Rak mengikuti Storage per palet beserta mekanisme periode yang tersedia;
  ST-RAK/penagihan khusus posisi rak tidak diperlukan saat ini. Jenis storage
  baru tetap dapat ditambahkan melalui master selama memakai rumus yang tersedia.
- [x] BM-KG memakai trigger handling, satuan KG dan berat bersih muatan.
  Customer memilih invoice pertama setelah masuk (default) atau saat keluar.
  Pilihan disalin ke Inbound Order dan dapat diganti sebelum ada tagihan BM;
  perubahan customer tidak mengubah penerimaan lama. Edit di Data Inbound,
  halaman edit, dan penyimpanan invoice memakai lock customer yang sama.
- [x] Mode pertama memakai berat awal movement IN; mode keluar memakai tiap
  movement OUT yang sudah dikonfirmasi, dengan tanggal keluar sebenarnya.
  Pengeluaran sebagian lintas bulan tertagih sesuai kg keluar. Ledger tetap
  per cage/kejadian dan tidak bergantung jenis/harga tarif sehingga retry atau
  perubahan tarif tidak menduplikasi. Penanda sewa dan baris per palet terpisah.
- [x] Tarif Inbound/Outbound per palet tetap tersedia dengan nilai 0, termasuk
  guard pada model/form dan seeder. BM-KG tanpa tarif memberi peringatan;
  harga client tidak diasumsikan. Tagihan handling lama bernilai positif
  dilewati dengan peringatan peninjauan, bukan ditagih ulang otomatis.
- Validasi: 99 tes billing/Inbound/akses (653 assertions) lulus; setelah
  integrasi drawer, 18 tes BM/drawer (108 assertions) lulus. Pint/diff check
  lulus dan Inbound server merender HTTP 200. Migrasi server diterapkan:
  10 rate card per palet menjadi 0; enam invoice dan 48 baris invoice
  diverifikasi persis sama dengan salinan sebelum migrasi. Tarif BM per
  customer perlu diisi di Master Tarif. Tidak commit/push.

## Alignment form master lokasi — 17 November 2026

- [x] Area label disamakan tingginya pada section Lokasi penyimpanan agar
  input dengan/tanpa ikon info sejajar. Placeholder nomor petak mendapat
  tinggi area kontrol yang sama; ikon dan susunan field dipertahankan.
- Validasi: lint PHP, build Vite dan diff check lulus. CSS admin diperbarui;
  perubahan dibatasi pada form lokasi. Tidak commit/push.

## Kesiapan master lokasi dan simulasi impor client — 17 November 2026

- [x] Tambah lokasi memakai format blok secara bawaan; edit lokasi lama
  tetap mempertahankan format/koordinatnya. Generate Massal menyediakan
  petak per blok/rentang nomor, rak per kolom/level (Supervisor), dan opsi
  lama secara eksplisit. Pengulangan melewati koordinat sama tanpa menimpa
  kapasitas/isi; benturan koordinat dibatalkan atomik. Rak tanpa batas beban
  vendor dibuat blocked dengan kapasitas satu palet per posisi.
- [x] Importer CSV mendukung metadata rak, hak Supervisor, batas beban,
  kapasitas satu palet, istilah Lantai/Rak dan Dapat/Tidak Dapat Digunakan,
  serta tebakan nama kolom sesuai Excel client. Koordinat existing terkunci.
  Kode lantai client tanpa nol (1-A1) dinormalisasi menjadi 1-A01 dan
  disimpan sebagai alias barcode bila belum ada alias; benturan ditolak.
- [x] Master_Data_WMS_Kent (1).xlsx terakhir diperiksa: 966 petak lantai,
  kamar 1/2/4/5/6 berjumlah 186/250/94/250/186. Tiga baris contoh rak
  tanpa batas beban tidak dimasukkan. Header/catatan sheet perlu dikeluarkan
  saat ekspor CSV; tidak menambahkan dependency pembaca XLSX ke aplikasi.
- Validasi: LocationImporter/RackLocationConfiguration/BlockLaneWorkflow
  41 tes dan 229 assertions lulus. Simulasi importer dengan seluruh 966
  baris asli serta retry dijalankan pada SQLite preview lalu di-rollback:
  jumlah sesuai, retry menambah nol, seluruh kode client dapat di-resolve.
  Pint/diff check dan render server diperiksa. Tidak mengimpor data ke server.
- Pemeriksaan server baca-saja: enam petak contoh 1-B01–1-B06 bertemu kode
  client, kapasitas contoh 3 vs file client 10. Masih ada 79 lokasi lama,
  15 cage STORED/PARTIAL di lokasi lama dan satu PENDING dengan tujuan lama.
  Transisi data belum dilaksanakan; pemetaan tujuan tidak diasumsikan dari
  kemiripan nomor. Nomor kamar versi gudang dan denah rak vendor masih
  belum terisi pada sumber client. Tidak commit/push.

## Pemulihan error 500 Inbound — 17 November 2026

- [x] Log server menunjukkan errno 28 (disk penuh) saat Laravel menulis
  cache Blade. Binary Chromium sementara milik pemeriksaan AI dibersihkan,
  lalu cache view dihapus dan dibangun ulang; ruang tersedia kembali ±456 MB.
- Validasi: request HTTP kernel aplikasi dengan data server dan konteks
  Supervisor baca-saja/sesi array menghasilkan 200, form Inbound, kedua
  pilihan format dan petak 1-B01 ter-render. Tidak mengubah transaksi/akun.
  Pengujian SQLite sebelumnya tidak membuktikan ketersediaan disk server.

## Lokasi baru pada alur Inbound — 17 November 2026

- [x] Pemilih tujuan memisahkan Denah baru dan Lokasi lama. Lantai ditampilkan
  per blok/lajur dengan petak depan-belakang dan kode lengkap; rak per kode
  rak, kolom serta level menurun. Level berbeda pada kolom rak yang sama
  tidak saling menimpa. Keterangan saran mengikuti struktur lokasi aktual.
- [x] Rekomendasi Inbound mendahulukan kandidat blok/rak yang memenuhi aturan;
  lokasi lama menjadi fallback ketika kandidat baru tidak tersedia. Pemanggil
  service lain tetap memakai perilaku sebelumnya. Draft/pilihan lokasi lama
  dipertahankan sampai pengguna menggantinya. Format mengikuti tujuan terpilih.
- [x] Pilihan manual memeriksa akses lajur/customer/SKU dan batas beban rak
  melalui service yang tersedia. Simpan tetap memakai reservation/validasi
  atomik yang ada; kode lokasi yang sama diteruskan ke label dan Forklift.
- Validasi: InboundWork/InboundStoragePlan 38 tes, 340 assertions lulus,
  termasuk rekomendasi/fallback, draft lama, petak belakang tertutup, berat rak,
  label dan peletakan Forklift. Browser 1366/390 px lulus untuk petak blok,
  level rak, pemisahan format, panel tetap terbuka dan tanpa overflow/error JS.
  Pint/diff check/cache Blade lulus. Memakai style/komponen yang tersedia,
  tanpa rebuild CSS, impor master atau perubahan data server. Belum commit/push.

## Dropdown tujuan Inbound tetap terbuka — 17 November 2026

- [x] Details Ubah lokasi tujuan memakai key tetap dan wire:ignore.self
  agar status buka browser dipertahankan saat pergantian kamar; isi petak
  dan pilihan kamar tetap diperbarui Livewire. Hanya satu baris Blade diubah.
- Validasi: bug direproduksi di browser preview sebelum perbaikan, lalu
  pemeriksaan ulang memastikan Kamar 1 → 2 tetap terbuka, isi berubah,
  posisi panel/scroll tetap dan tanpa error JS. Cache Blade/diff check lulus.
  Tidak mengubah data server atau membangun ulang aset. Belum commit/push.

## Contoh isi Kamar 1 — 17 November 2026

- [x] Setelah persetujuan jumlah/data dari pemilik, enam petak Denah baru
  1-B01–1-B06 ditambahkan dengan kapasitas contoh tiga cage per petak.
  Isi berurutan 1/2/3/2/0/0 cage, sehingga terlihat tumpukan, penuh dan kosong.
  Kapasitas ini untuk showcase, bukan keputusan kapasitas gudang client.
- [x] IN-261117-0001 menerima delapan cage C00004–C00011, SKU SRN/Sirloin
  PT GILANG PERKASA, masing-masing 10 dus/200 kg; total 80 dus/1.600 kg.
  Referensi SHOWCASE-PETA-K1-20261117. Menggunakan master/tarif yang ada,
  service inbound dan putaway; petak belakang diisi lebih dahulu.
- Validasi: transaksi atomik memeriksa tambahan tepat delapan cage/movement
  IN dan 1.600 kg serta status order selesai; lokasi/stok lama dipertahankan.
  Tidak mengimpor seluruh master client atau mengubah aturan/stylesheet.

## Penyederhanaan tampilan rak — 17 November 2026

- [x] Card Skema posisi rak beserta partial yang tidak terpakai dihapus.
  Informasi satu palet per posisi dan batas beban ditampilkan pada panel
  Detail Lokasi untuk posisi rak, termasuk posisi kosong; disembunyikan
  saat memilih lokasi lantai atau mengosongkan pilihan. Memakai style lama.
- Validasi: ClientRackShowcaseTest 5 tes/85 assertions, empat kasus tampilan
  batas beban/reset, syntax JS, build dan diff check lulus. Data operasional
  tidak berubah. Bundle peta/cache Blade diperbarui; belum commit/push.

## Tombol kembali peta 3D — 17 November 2026

- [x] Tampilan satu kamar kini menampilkan tombol Lihat Semua Kamar.
  Saat fokus pada lokasi/cage atau baris, tombol tetap kembali ke kamar
  terlebih dahulu. Perubahan hanya kondisi tampil tombol yang sudah ada.
- Validasi: syntax JavaScript dan lima kasus visibilitas/label (semua kamar,
  satu kamar, detail lokasi, detail baris dan mode 2D) lulus. Build lulus;
  hanya bundle peta dan dependensinya diperbarui. Belum commit/push.

## Aturan styling UI berikutnya — 17 November 2026

- [x] RULES.md §0.1 mencatat prioritas Filament/utility Tailwind, penggunaan
  token bersama, batas class custom dan kewajiban memastikan utility tersedia
  pada stylesheet halaman. AGENTS.md/CLAUDE.md merujuk aturan yang sama.
- Validasi: diff dokumentasi diperiksa; tidak mengubah CSS/kode aplikasi atau
  melakukan refactor massal. Belum commit/push.

## Commit revisi UI — 17 November 2026

- Seluruh revisi UI terbaru (Home, login, modal PDA, Inbound/Outbound dan
  Overview) beserta aturan fokus AI disimpan ke commit lokal sesuai permintaan.
  Validasi mengikuti catatan masing-masing revisi di bawah; diff check lulus.
  Temuan interaksi tooltip yang berstatus sebagian tetap tercatat dan belum
  diperbaiki. Tidak push; folder dokumen lokal lama tidak dimasukkan.

## Isi card Status Cage Overview — 17 November 2026

- [x] Penyesuaian terakhir: area donut dan keterangan memakai rasio 1:1 pada
  layar >=640 px, menggantikan 3:1. Donut dipusatkan, maksimal 240 px dan
  tetap persegi saat ruang menyempit; mobile sempit tetap vertikal. Browser
  1280/390 px memastikan rasio, ukuran render sesuai canvas dan tanpa
  overflow/error JS. Build lulus; aset CSS admin diperbarui.
- [x] Donut di kiri dan keterangan satu kolom di kanan, rata tengah vertikal;
  jumlah tetap rata kanan. Pada layar <640 px keterangan berada di bawah.
  Perubahan hanya CSS Overview; layout dua kolom luar tetap.
- Validasi: build/diff check serta browser 1366/390 px lulus untuk posisi,
  satu kolom keterangan, proporsi donut dan tanpa overflow/error JavaScript.
  Aset CSS admin diperbarui. Belum commit/push.

## Dua kolom status Overview — 17 November 2026

- [x] Desktop >=1280 px memakai Status Cage di kiri, Okupansi dan Status
  Invoice bertumpuk di kanan. Tinggi card kiri sejajar dengan gabungan kanan;
  layar kecil tetap vertikal. Perubahan hanya CSS Overview.
- Validasi: build dan diff check lulus; browser desktop 1366 px/mobile 390 px
  memastikan susunan, tinggi sejajar, donut tetap bulat, tanpa overflow/error JS.
  Hanya aset CSS admin diperbarui. Belum commit/push.

## Proporsi donut Overview — 17 November 2026

- [x] Canvas Status Cage memakai wadah render persegi tersendiri agar ukuran
  internal Chart.js sama dengan tampilannya, bukan dipaksa melalui CSS.
  Legend tetap terpisah dan susunan tiga card tidak berubah.
- Validasi: build dan syntax JavaScript lulus. Browser uji yang sudah tersedia
  memeriksa desktop 1366 px/mobile 390 px dengan angka grafik simulasi:
  render internal dan canvas sama-sama 180 × 180 px, tanpa overflow/error JS.
  Aset CSS admin dan grafik diperbarui; data operasional tidak diubah.

## Aturan fokus revisi untuk AI — 17 November 2026

- [x] RULES.md §0 menetapkan cakupan sesuai permintaan, pemeriksaan sebanding
  dengan dampak, larangan memperluas revisi kecil dan commit/push hanya atas
  permintaan pengguna. AGENTS.md menjadi pintu masuk AI repository dan
  CLAUDE.md merujuk aturan yang sama.
- Validasi: tautan lokal dan diff dokumentasi diperiksa; tidak mengubah kode aplikasi.

## Susunan card Overview Laporan — 17 November 2026

- [x] Enam card ringkasan dalam satu baris pada desktop >=1440 px;
  tiga kolom >=1024 px, dua >=640 px, dan satu pada mobile lebih sempit.
  Tinggi ringkasan mengikuti baris yang sama; perubahan hanya di Overview.
- [x] Status Cage, Okupansi Kapasitas dan Status Invoice sejajar dalam tiga
  kolom >=1280 px, dengan lebar/tinggi sama. Layar kecil menyusunnya vertikal.
  Donut 180 px dan legend dua kolom membuat card lebih ringkas; elemen bantu
  warna Chart.js tidak memakan ruang layout. Data dan sorot legend tetap sama.
- Validasi: DashboardComposition/HomeReportsRevision 14 tes lulus (86
  assertions); 14 suite frontend lulus. Chromium pada aplikasi asli dengan
  SQLite/akun uji terpisah memverifikasi 1920/1366/768/390 px: susunan
  6/3/2/1 kolom, tiga card sejajar/setara pada desktop, tanpa overflow atau
  error JavaScript. Screenshot dan ukuran ada di /tmp/kent-overview-cards-tests.
  Pint, build, cache Blade, diff check serta checksum aset server lulus.
  Database operasional tidak diubah. Belum commit/push.

## Tab Overview Laporan — 16 November 2026

- [x] Tab Grafik dan judul halamannya berganti menjadi Overview. Pemilihan
  periode memakai tombol/pill wms-report-periods yang sama dengan tab laporan
  lain, termasuk status aktif dan aria-pressed. Opsi serta state filters.period
  tetap dipakai widget; URL dan perhitungan grafik tidak berubah.
- [x] Penyesuaian dari screenshot: periode dipindahkan ke header laporan yang
  sama, di kanan judul pada desktop dan di atas tab. Header Overview tetap
  terlihat meski styling dashboard menyembunyikan header Home. Tab lain tetap
  memakai state periode dan tombol ekspornya sendiri.
- Validasi: lima tes tampilan/pergantian periode/akses lulus (36 assertions),
  Pint, build CSS admin, cache Blade dan diff check lulus. Belum commit/push.

## Revisi UI kelompok D dan A — 16 November 2026

- [x] Home memakai empat kolom ringkasan setara pada desktop (dua di tablet,
  satu pada layar sangat kecil), dengan tinggi card mengikuti baris yang sama.
  Aturan lama tiga/enam kolom disesuaikan. Activity berada di samping area
  perhatian pada layar desktop lebar; tetap di bawahnya pada layar kecil.
- [~] Komponen ikon informasi bersama menampilkan tooltip saat hover dan
  fokus keyboard. Pointer dapat berpindah ke panel; Escape menutupnya.
  Ketukan pada perangkat sentuh tetap didukung dan panel mengikuti viewport.
  Verifikasi Chromium headless pada Blade/CSS asli dan Alpine 3.15.12:
  11 dari 12 pemeriksaan lulus, tanpa error JavaScript. Bug terkonfirmasi:
  sesudah ikon difokuskan/diklik, klik pada teks tooltip memicu focusout
  dan menutup panel meski pointer masih di dalamnya. Belum diperbaiki.
  Tooltip bertahan saat tombol masih fokus adalah perilaku keyboard,
  bukan bukti bug hover. Bukti /tmp/kent-hover-browser/results.json.
- [x] Form login ditengahkan secara horizontal dalam panel kanan melalui
  gutter simetris di setiap breakpoint, mempertahankan gambar 60% di kiri.
  Login gagal dan field wajib kosong menggunakan toast Filament; pesan error
  inline disembunyikan, validasi serta autentikasi/password/PIN tetap berlaku.
  Penolakan karena akun terikat PDA juga mengirim toast yang sama.
- [x] Kembali ke login saat sesi Forklift habis menjadi tombol hijau berukuran
  sentuh, menuju login umum. Mekanisme simpan/sinkron antrean tetap utuh.
- Validasi: LoginUsername, ColdStorageLoginRedirect, PdaDeviceBinding dan
  HomeReportsRevision: 43 tes lulus (334 assertions). Empat belas suite frontend
  lulus; Pint, build Vite, cache Blade dan diff check lulus. Delapan aset graph
  admin/login/PDA diterbitkan; aset utama HTTP 200 dan checksum cocok, login
  umum HTTP 200. Pemeriksaan visual serta hover langsung di desktop/mobile
  masih perlu dilakukan di browser. Belum commit/push.

## Revisi UI kelompok C — 16 November 2026

- [x] Tombol Simpan Outbound selebar area preview, dengan ikon/teks rata
  tengah dan sudut mengikuti tombol Surat Jalan di bawahnya. Selector kini
  sesuai struktur halaman, termasuk ketika kelas screen berada pada body.
- [x] Card lokasi tujuan Inbound menonjolkan tujuan pada label, kode besar,
  ikon lokasi dan kapasitas tersisa. Saran otomatis berada di bagian tersendiri;
  pilihan petak tetap dapat dibuka lewat Ubah lokasi tujuan dengan chevron.
  Pemilihan lokasi, validasi dan aturan rekomendasi tidak diubah.
- [x] Section tersembunyi Filament di Inbound/Outbound memakai transisi
  tinggi/opacity singkat; native details memakai interpolasi ukuran jika
  didukung browser. Dropdown tetap dapat melampaui section setelah animasi;
  prefers-reduced-motion menonaktifkan transisi.
- Validasi: InboundWorkTest dan OutboundDispatchTest 44 tes lulus (345
  assertions), 14 suite frontend lulus; build Vite, cache Blade dan diff check
  lulus. Empat aset graph admin/Inbound diterbitkan, entry lain dipertahankan;
  aset utama HTTP 200 dan checksum cocok. Tampilan/gerakan desktop/mobile
  masih perlu diperiksa langsung di browser. Belum commit/push.

## Revisi UI kelompok B — 16 November 2026

- [x] Modal konfirmasi standar, termasuk hapus, menggunakan kolom tunggal
  dan penempatan tengah horizontal/vertikal pada desktop serta mobile.
  Drawer dan modal layar penuh tetap memakai tata letaknya sendiri.
- [x] Pembatalan persiapan peletakan Forklift memakai modal aplikasi
  dengan tombol Kembali/Batalkan peletakan, menggantikan window.confirm.
  Pembatalan pada form lokasi online juga memakai modal yang sama.
  Fokus awal pada Kembali; Escape membatalkan dan fokus dikembalikan.
  Antrean dan koneksi diperiksa kembali sesudah konfirmasi sebelum API
  pembatalan dipanggil; hasil tersimpan tidak dilepas melalui tombol ini.
- Validasi: 56 tes backend (451 assertions), 14 suite frontend, termasuk
  pembatalan/konfirmasi, Escape, pengembalian fokus dan hasil yang masuk
  antrean ketika modal terbuka. Build Vite, cache Blade dan diff check lulus.
  Tujuh aset graph admin/PDA diterbitkan dengan entry lain tetap dipertahankan.
  Posisi visual desktop/mobile masih perlu diperiksa langsung di browser.
  Belum commit/push; kelompok UI lain belum dikerjakan pada perubahan ini.

## Audit dokumen dan regresi menyeluruh — 16 November 2026

- Audit menggunakan Brief 15 halaman, Addendum 1–2 dan Alur Kerja 14 November,
  termasuk keputusan offline hanya Forklift dan penundaan impor master client.
  Tidak memperbaiki kode aplikasi atau mengubah transaksi/database server.
- Seluruh 1.921 kasus backend dijalankan di SQLite :memory:: 1.849 lulus,
  27 failure, 27 error, 18 skipped; 12.661 assertions, 2 warnings, 9 risky.
  Lima failure port loopback lulus pada uji ulang suite LocalDevelopmentServer
  di luar sandbox (16 tes / 44 assertions). Sisa 49 kasus masih perlu triase
  dan penyesuaian; jangan menyebut full suite sudah lulus. Semua 18 skipped
  membutuhkan instance MySQL khusus untuk pengujian konkurensi nyata.
- Empat belas suite frontend lulus. OperationalAcceptance, ZonedForklift,
  InboundTransportRevision, InboundStoragePlan, FifoArrivalWindow, LocationPriority,
  MonthlyInvoice, PdaDeviceBinding, PdaOffline dan PdaPutawayOffline lulus.
  Probe timbang dengan identitas lot/truk valid membuktikan normal diterima,
  outlier ditolak atomik, dan alasan menyimpan berat aktual beserta audit petugas.
- Kegagalan terkonfirmasi meliputi fixture ekspor menggandakan receipt_number,
  fixture timbang tanpa identitas lot/truk, ekspektasi URL/label lama dan seeder
  demo/showcase lama yang belum memakai asset_code_prefix C/P. Ada pula kasus
  filter laporan, peletakan online dan pemeriksaan CSS yang perlu ditinjau.
- Audit PostgreSQL read-only: 35 siklus, 55 mutasi, 6 invoice/48 baris; kg masuk
  dikurangi keluar sesuai saldo, tanpa stok negatif, aset aktif ganda, reservasi
  berlebih, ledger ganda, kelebihan kapasitas atau selisih total invoice menurut
  aturan pembulatan aplikasi. A-0005 / IN-260926-0009 masih STORED tanpa lokasi,
  72 kg / 12 dus, sejak 26 September. Tidak dikoreksi pada sesi audit.
- Server masih memuat 79 lokasi lantai lama dan 4 rak contoh; 966 petak baru
  belum diimpor sesuai instruksi sebelumnya. Cron schedule:run terpasang.
  Audit ini bukan pengulangan E2E browser desktop/mobile, printer/scanner/PDA
  fisik, uji impor Coretax atau bukti SLA operasional 30 detik.
- Bukti mentah sesi disimpan di /tmp/kent-audit-20261116 (junit.xml,
  backend.log, frontend.log, results-summary.json dan live-audit.json).

## Sampel kecil rak dari master client — 16 November 2026

- [x] Atas persetujuan pengguna, disiapkan PT Contoh Pangan (CUST-001),
  RUMP-20 dan Palet plastik (untuk rak) dari baris contoh abu-abu pada
  Master_Data_WMS_Kent (1).xlsx. Tiga posisi Lokasi_Rak dipakai dan ditambah
  3-A02-2 mengikuti pola yang sama: empat posisi, kapasitas satu palet.
  Beban 500 kg adalah asumsi showcase, bukan data vendor. Tare jenis 17 kg
  mengikuti contoh palet plastik di Cage_Asset; tidak mengimpor tarif/pajak.
- [x] P00001 lama tetap utuh. Dua aset baru P00002/P00003 diterima melalui
  service penerimaan dan peletakan: IN-261116-0001, R00000057/R00000058,
  masing-masing 10 dus / 200 kg net di 3-A01-1 dan 3-A01-2. Dua posisi
  kolom 02 tetap kosong. Lot/referensi SHOWCASE-RAK-20261116 menandai sampel.
- [x] Seeder ClientRackShowcaseSeeder bersifat opt-in, atomik dan menolak
  benturan master; pengulangan tidak mengatur ulang stok yang sudah dipakai
  pengujian. Tidak dipanggil otomatis oleh DatabaseSeeder. Log mencatat
  proses sistem, tanpa login sebagai operator/Supervisor.
- [x] Ditemukan koordinat lantai lama menganggap dua level pada kolom rak
  sebagai lokasi yang sama. Normalisasi rak kini mengosongkan baris lantai;
  identitas tetap memakai rack_code/rack_column/rack_level dengan indeks unik
  yang sudah ada. Tidak perlu migrasi atau mengubah lokasi lama.
- [x] Warehouse → Peta Kamar menampilkan Skema posisi rak per kamar/rak,
  kolom dan level, isi customer/SKU/palet serta tombol detail lokasi. Ini
  skema posisi terpisah. Detail rak memakai level rak, tidak menyebut palet
  di level atas sebagai berada di lantai.
- [x] Perbaikan peta utama: memilih Kamar 3 otomatis menampilkan posisi rak.
  Empat lokasi rak tampil langsung pada 2D/3D; level atas terpisah secara
  vertikal di 3D dan menjadi baris atas pada 2D. Tiang/ambalan skematis,
  palet, petak kosong, pencarian, sorotan serta rincian memakai koordinat
  rack_code/rack_column/rack_level. Denah blok dan lokasi lama tetap tersedia.
  Ukuran/jarak rak bersifat skematis, bukan klaim gambar vendor.
- [x] Dropdown disederhanakan menjadi Denah baru (bawaan) dan Lokasi lama.
  Denah baru menentukan blok/rak per kamar pada peta besar maupun detail,
  sehingga empat posisi rak CS-3 tampil bersama denah blok kamar lainnya.
  Pilihan 2D/3D tersedia untuk kedua format. Format terpilih dipertahankan
  saat berganti kamar; pencarian/deep-link memilih format sesuai lokasi.
  Tidak memigrasi, menghapus atau mengubah koordinat/stok lokasi lama.
- Validasi: ClientRackShowcaseTest (5), RackLocationConfigurationTest (9)
  dan BlockRoomMapTest (4) lulus. Uji preview rollback PostgreSQL dan
  penerapan memeriksa seluruh baris lama pada 15 tabel bisnis tetap identik.
  Tambahan tepat 1 customer/SKU/jenis palet/order, 2 aset/siklus/movement IN,
  dan 4 lokasi; tarif/invoice/pick/pengaturan tidak berubah. Manifest serta
  checksum disimpan privat di data-backups/client-rack-showcase-20261116.
  Perbaikan peta utama: 9 tes backend (108 assertions), 14 suite frontend
  dan smoke test scene Three.js lulus (empat target lokasi, dua palet,
  ketinggian level dan sorotan). Build Vite berhasil; hanya tujuh aset dalam
  graph room-map serta entry manifest terkait diperbarui. Entry lain utuh.
  Uji scene 3D dan SVG 2D memastikan peta besar memuat blok dan empat rak
  sekaligus, detail rak memuat empat slot, dan format lama hanya memuat
  koordinat lama; referensi 966 petak lantai tetap sesuai brief.
  Pint, diff check dan cache Blade lulus.

## Penjelasan kondisi aset dan stok Hold — 16 November 2026

- [x] Master Cage Asset memakai label `Kondisi Aset (Cage / Palet)` pada
  form serta `Kondisi Aset` pada kolom/filter. Keterangan menjelaskan
  Rusak/Perbaikan memblokir inbound baru; menahan isi cage menggunakan
  Kondisi Stok Hold di Inbound Kerja. Pernyataan lama bahwa isi cage
  Rusak/Perbaikan "tetap aman" dihapus agar tidak menyesatkan.
- [x] Form penerimaan serta koreksi memakai `Kondisi Stok (Barang)`,
  pilihan `Hold — Ditahan` / `Damaged — Barang rusak`, dan keterangan
  keduanya memblokir alokasi outbound. Nilai data, aturan kelayakan,
  hak akses serta audit tetap mengikuti implementasi yang sudah ada.
- Validasi: KondisiCageAssetTest, CageAssetResourceTest,
  CageManagementTest dan AdminRevisionTest, 36 tes / 247 assertions
  lulus; Pint/diff check lulus. Cache Blade diperbarui, tanpa migrasi,
  perubahan data atau build frontend. Pengguna mengonfirmasi E2E sudah
  selesai dan benar.

## Alur kerja terbaru: dua label dan batas SKU 24 jam — 16 November 2026

- [x] Pengaturan server dan default instalasi baru menjadi 2 label thermal
  per cage untuk dua sisi, termasuk cetak ulang. Pilihan Supervisor 1/2
  tetap tersedia; palet tanpa tag tetap wajib 2 label. Migrasi terarah
  `2026_11_16_102955_set_two_inbound_labels_as_default` sudah diterapkan.
  Pemeriksaan database memastikan nilai efektif 2 dan seluruh pengaturan
  lain identik; tidak mengubah stok, transaksi atau master client.
- [x] Inbound Kerja dan Home menampilkan umur penerimaan, waktu penerimaan
  WIB dan penanda merah `Lewat 24 jam` bagi SKU sementara. Umur dihitung
  dari created_at penerimaan, bukan tanggal stok yang dapat dikoreksi.
  Cage tertua didahulukan dan ringkasan menghitung seluruh cage terlambat,
  termasuk yang tidak masuk lima baris Home. Peringatan diperbarui tiap
  menit; polling Inbound mempertahankan isian form. Setelah SKU dilengkapi
  atau stok tidak lagi aktif, item tidak masuk daftar. Tidak menambah Hold
  otomatis atau mengubah jadwal pengingat harian yang sudah ada.
- Validasi: seluruh 32 tes dalam SkuCompletionDeadlineTest,
  InboundThermalLabelTest, PartialLabelReprintTest dan
  YellowRevisionCompletionTest lulus pada pengujian terkait. Mencakup batas
  tepat 24 jam, tanggal masuk mundur, polling tanpa mutasi stok, pembatasan
  role, PDF dua halaman dan migrasi yang hanya mengubah jumlah label.
  Pint, sintaks PHP, diff check dan cache Blade lulus. Tidak ada perubahan
  JS/CSS sehingga build frontend tidak diperlukan. Database live saat
  pemeriksaan tidak memiliki SKU sementara; tidak membuat contoh transaksi.
  Pemeriksaan visual pengguna masih menunggu.

## Hasil E2E dan checkpoint commit — 13 November 2026

- [x] Pengguna mengonfirmasi peringatan transit muncul, urutan antrean sesuai,
  satu akun hanya memakai satu PDA aktif, dan logout setelah tugas selesai
  memungkinkan login Darmo dari perangkat lain tanpa pelepasan Supervisor.
- [x] B-0010 di laptop tetap tersimpan di Antrean setelah refresh offline.
  Setelah online, server mencatat satu peletakan oleh Darmo ke 4-01-01
  level 4, status STORED, berat bersih 34 kg dan kunci dilepas. Pengguna
  mengonfirmasi Antrean kosong dan tugas tidak muncul lagi setelah refresh.
- [x] Pengguna mengonfirmasi error modal SKU dibersihkan dengan data formulir
  Inbound tetap terisi, pilihan Jenis Palet muncul, serta penambahan Cage
  Asset mengembalikan tabel ke halaman pertama dengan aset baru di atas.
- Tes timbang sebagian dan pengembalian sisa offline dilewati atas arahan
  pengguna karena sudah lolos sebelumnya; bukan pengujian ulang pada sesi ini.
- Checkpoint mencakup perbaikan tujuan SKU, peringatan transit, pengikatan
  PDA dan logout bersih, dropdown Jenis Palet, migrasi serta tes terkait.
  Push tidak diminta; direktori dokumentasi lama yang belum dilacak tidak
  disertakan. Pengujian laporan stok tanpa batas tujuh hari belum dikonfirmasi.

## Pilihan Jenis Palet pada Cage Asset — 13 November 2026

- [x] Dropdown Jenis Palet memuat pilihan saat form dibuka, baik pemilik
  dikosongkan (Kent) maupun dipilih. Pencarian dan aturan kelayakan jenis
  tetap tersedia.
- Validasi: AssetCodeFormatTest dan CageAssetOwnershipTest, 27 tes / 201
  assertions lulus; pemeriksaan sintaks PHP lulus. Perubahan hanya form,
  tanpa perubahan data atau migrasi. Pengguna mengonfirmasi dropdown dan
  pengembalian tabel ke halaman pertama sudah benar.

## Logout bersih otomatis melepas PDA — 13 November 2026

- [x] Penyempurnaan sesuai arahan pemilik: satu akun hanya bekerja pada satu
  PDA pada satu waktu. Logout dari PDA pemilik otomatis melepas pengikatan
  jika antrean lokal terkonfirmasi kosong dan server tidak memiliki tugas
  terkunci; operator dapat langsung login pada perangkat lain.
- [x] Jika tugas/antrean masih ada, keadaan antrean tidak dapat dibaca,
  klien lama tidak mengirim konfirmasi, atau logout berasal dari perangkat
  lain/sesi lama, logout tetap berhasil dengan pengikatan dipertahankan.
  Halaman login menjelaskan cara melanjutkan dari PDA asal. Tugas dan hasil
  offline tidak dihapus, dipindahkan, atau dikonfirmasi otomatis.
- [x] Pelepasan otomatis menggunakan lock user dan menaikkan versi pengikatan
  agar sesi lama tidak mengambil kembali PDA. Ganti PDA manual tetap tersedia.
- Validasi: PdaDeviceBinding/PdaOperatorAndIssue/RolePortal 52 tes / 434
  assertions lulus; 24 kasus JS offline dan seluruh 14 suite frontend lulus.
  Build, Pint dan diff check lulus. Aset PDA serta cache Blade diperbarui,
  aset lama dipertahankan; tidak mengubah stok/kunci transaksi live atau
  menambahkan migrasi. Pemeriksaan UI logout baru menunggu pengguna.
  Belum commit/push.

## Satu akun Forklift memakai satu PDA aktif — 13 November 2026

- [x] Sesuai instruksi pemilik, satu akun Forklift terikat ke satu ID PDA.
  Login password/PIN dari browser lain ditolak; API dan halaman online
  memeriksa PDA serta versi pengikatan pada server. Pengikatan dan operasi
  PDA diserialkan dengan lock user. Admin/Supervisor/Gate tidak diikat.
- [x] Peletakan online memakai perangkat dan kunci tugas yang sama dengan
  PDA. Membuka halaman pilihan lokasi tidak otomatis mengambil cage lain.
  Kunci offline yang sudah disiapkan tetap dipertahankan saat membuka picker.
- [x] Logout bersih otomatis melepas pengikatan sesuai penyempurnaan di atas;
  jika masih ada pekerjaan, kunci/antrean tetap dipertahankan. Ganti PDA tersedia
  pada Pengaturan operator; ditolak saat offline, form aktif, antrean lokal
  belum tersinkron, atau masih ada tugas terkunci. Supervisor juga dapat
  melepas PDA melalui Users setelah pemeriksaan. Pergantian menaikkan versi
  pengikatan agar sesi lama tidak bisa mengambil kembali secara otomatis.
- [x] Upgrade mempertahankan PDA pemegang tugas lama; konflik beberapa PDA
  lama ditolak tanpa memindahkan kunci. Darmo diikat ke HP 1012ab69 pemegang
  B-0009. Pemilik mengonfirmasi B-0010 belum diletakkan dan tidak ada hasil
  antrean di laptop/HP; kunci sesi online lamanya dilepas melalui service.
  Seluruh atribut B-0009/cage lain, ledger dan hasil peletakan diperiksa utuh;
  B-0010 tetap PENDING 34 kg. Log pemulihan mencatat pelaku sistem.
- Migrasi tambahan tiga kolom users sudah dijalankan secara terarah.
  PdaDeviceBindingTest 11 tes lulus; regresi PdaOffline/PutawayPresentation/
  PdaPutawayOffline/PdaOperatorAndIssue 58 tes lulus; ZonedForklift 10 tes
  lulus. RolePortal, PdaSession dan FloorLocationWorkflow juga lolos pada
  pemeriksaan terkait. Semua 14 suite frontend, build, Pint/diff check lulus.
  Tiga entry manifest PDA serta cache route/Blade diperbarui; aset lama tetap.
  Aset publik identik dengan build. Verifikasi UI pengguna masih menunggu.
  Belum commit/push; master data client tidak diimpor.

## Peringatan transit pada layar utama PDA — 13 November 2026

- [x] Layar utama Peletakan Forklift menampilkan peringatan setelah batas
  transit Supervisor terlewati, termasuk saat form tugas terbuka. Snapshot
  menyertakan batas dan waktu awal transit; pengembalian sisa memakai waktu
  return_pending_at, bukan waktu penerimaan awal.
- [x] Peringatan mengikuti jam server terselaraskan, diperbarui saat offline,
  dan mengabaikan hasil peletakan yang sudah tersimpan di antrean lokal.
  Data cache lama tanpa waktu/batas tidak menghasilkan peringatan keliru.
- Validasi: PdaPutawayOfflineTest 18 tes / 150 assertions, 8 kasus UI peletakan,
  seluruh 14 suite frontend, build, Pint dan diff check lulus. Snapshot live
  Darmo memuat batas 30 menit dan tiga cage terlambat. Aset publik identik
  dengan build baru; tiga entry manifest PDA dan cache Blade diperbarui,
  aset lama dipertahankan. Tidak ada perubahan transaksi, kunci atau setting.
  Pemeriksaan visual ulang oleh pengguna masih menunggu. Belum commit/push.

## Pelengkapan SKU memeriksa ulang tujuan — 13 November 2026

- [x] Pelengkapan SKU kini memvalidasi zona dan tujuan memakai klasifikasi
  produk yang dipilih. Cage PENDING diarahkan ke rekomendasi yang sesuai dalam
  transaksi yang sama; tanpa tujuan valid, SKU dan reservasi lama tetap utuh.
  Cage yang dikunci Forklift tidak diubah. Cage tersimpan tidak dipindahkan
  otomatis; pelengkapan pada lokasi yang tidak sesuai ditolak.
- [x] Jika tujuan berubah, notifikasi menampilkan tujuan baru dan tautan cetak
  ulang label. Perubahan SKU/tujuan dicatat pada log aktivitas.
- Koreksi data E2E: B-0008 (IN-261113-0002, R00000054) setelah dilengkapi
  menjadi AYM-01 masih mereservasi 4-01-02. Service memeriksa ulang lalu mengubah
  rencana ke 2-01-01, tanpa penempatan fisik atau perubahan berat/stok/ledger.
  Seluruh atribut cage lain, termasuk kunci B-0014, diperiksa tetap sama;
  validasi kamar tujuan B-0014 kini lolos. Pengguna perlu menyinkronkan ulang
  hasil peletakan yang tertunda, serta mencetak ulang label B-0008 sebelum
  peletakannya sendiri.
- Validasi: TemporarySkuDestinationTest 8 tes, AdminRevisionTest dan
  LocationPriorityTest 29 tes, PdaPutawayOfflineTest 17 tes lulus (54 tes).
  Pint dan diff check lulus. Tidak ada migrasi/build frontend, commit atau push.

## Acuan master data terbaru — 12 November 2026

- Sesuai instruksi pengguna, file master data sebelumnya digantikan oleh
  **Master_Data_WMS_Kent (1).xlsx**, versi internal 11 November 2026 sesuai
  Addendum 2, pada lampiran
  `/home/gilang/.codex/attachments/7b43fbde-7195-4287-b9e9-a1904d99b24c/Master_Data_WMS_Kent (1).xlsx`.
- File sudah dibaca tanpa impor/migrasi data: 13 sheet; Lokasi_Lantai berisi
  966 kode unik (CS-1 186, CS-2 250, CS-4 94, CS-5 250, CS-6 186).
  Nomor kamar versi gudang belum diisi. Rak dan sebagian besar master
  operasional masih templat/contoh abu-abu, sehingga belum menjadi data aktual.
- Jenis_Tarif menyebut bongkar muat per kg sudah disepakati; konfirmasi yang
  tersisa adalah apakah Inbound/Outbound per palet tetap dipakai atau diganti.
  Harga storage rak serta nama/harga Sundries tetap menunggu Kent.
- **Jangan mengimpor file ini atau mengganti data server sebelum ada instruksi
  pengguna berikutnya.**

## Notifikasi Cage Asset satuan dan urutan daftar — 12 November 2026

- [x] Tambah Cage Asset satuan melalui modal + Cage maupun halaman create
  menampilkan kode aset yang benar-benar tersimpan dan tombol Cetak Label
  permanen untuk aset tersebut. Notifikasi bertahan sampai ditutup.
- [x] Urutan bawaan daftar Cage Asset memakai ID terbaru dahulu, termasuk
  aset yang dibuat pada detik yang sama. Setelah tambah melalui modal,
  pagination kembali ke halaman pertama agar aset baru langsung terlihat.
- [x] AssetCodeFormatTest lulus: 10 tes / 65 assertions, termasuk kedua jalur
  tambah satuan, tautan label sesuai aset, urutan/pagination, dan tidak membuat
  siklus stok dari penambahan aset. Pint dan diff check lulus. Tidak mengubah
  database server, skema, atau aset frontend. Belum commit/push.

## Cakupan offline dikonfirmasi — 12 November 2026

- [x] **Pengguna menyampaikan jawaban client: alur offline hanya berlaku untuk
  role Forklift.** Klarifikasi ini menentukan cakupan kalimat “Seluruh alur tetap
  jalan saat internet server diputus” pada brief halaman 14.
- Offline Admin bukan kebutuhan revisi; hapus dari daftar pekerjaan maupun
  daftar menunggu klarifikasi. Admin, Supervisor, dan Gate tidak termasuk
  kewajiban offline. Tidak ada perubahan kode aplikasi untuk klarifikasi ini.
- Dukungan offline Forklift/PDA yang sudah dikerjakan tetap tersedia, termasuk
  antrean tugas yang dipersiapkan dan sinkronisasi hasil. Pengujian perangkat
  fisik tetap dicatat terpisah dari penyelesaian implementasi.

## Sundries dan saran kecepatan keluar — 12 November 2026

- [x] Jenis Tarif transaksi memiliki pemicu Sundries dan satuan Item/KG/Kejadian.
  Tarif tetap memakai master per pelanggan tanpa produk. Admin/Supervisor dapat
  menambah Sundries ke Inbound/Outbound yang sudah tersimpan: item, kuantitas dan
  tanggal layanan; nama/satuan/harga disimpan sebagai snapshot. Retry memakai
  token yang sama tidak membuat biaya ganda. Pembatalan hanya sebelum ditagih.
- [x] Sundries masuk pratinjau dan invoice bulanan melalui ledger unik per biaya.
  Generate ulang tidak menduplikasi tagihan; invoice Terbit/Lunas tetap utuh dan
  biaya terlambat masuk bulan berikutnya. Tinjauan bulanan memeriksa biaya baru
  sebelum menerbitkan. Riwayat Sundries mencegah perubahan customer/hapus order.
- [x] Setiap tanggal 1 pukul 01.00 WIB, saran kecepatan dihitung untuk periode
  bawaan 90 hari sampai akhir bulan sebelumnya. Pengiriman = order unik dengan
  konfirmasi keluar; frekuensi dinormalisasi per 30 hari dan lama simpan dibobot
  kg keluar. Cepat memerlukan >=4 pengiriman/bulan dan <30 hari; Lambat <1 dan
  >90 hari; selain itu Sedang. Tanpa riwayat keluar tidak ada saran kelas.
  Supervisor dapat mengatur periode dan batas di Pengaturan → Operasional.
- [x] Master Pelanggan menampilkan saran, periode/metrik dan status tinjauan.
  Supervisor dapat Hitung Saran Kecepatan serta menyetujui/menolak per pelanggan.
  Kelas aktif tidak berubah otomatis; keputusan dan perubahan dicatat. Perubahan
  manual setelah perhitungan menolak persetujuan basi, dan keputusan yang sudah
  dibuat tidak ditimpa oleh penghitungan ulang pada periode sama.
- [x] Pengujian fitur dan regresi terkait lulus (82 tes backend), termasuk
  render daftar Jenis Tarif, modal Sundries dan tinjauan Supervisor. Build dan Pint lulus.
  Tiga migrasi diterapkan dengan path eksplisit. Saran awal dihitung untuk lima
  pelanggan (empat menunggu tinjauan); tidak ada biaya contoh/master baru.
  Hash pelanggan, invoice, tarif, stok, movement dan kunci tugas lama identik.
  Tidak mengimpor master data client. Belum commit/push.

## Log, ringkasan tugas Home dan filter transaksi — 2 November 2026

- [x] Nama aksi pengguna/hapus transaksi/contoh lokasi diperjelas. Logger
  menyimpan snapshot identitas pelaku di metadata: aktivitas sistem dibedakan
  dari akun dihapus (nama tetap tampil). Log lama tanpa snapshot ditampilkan
  sebagai Pelaku tidak tercatat, tanpa menebak atau menulis ulang riwayat.
  Penamaan pelaku dipakai pada tabel Log Aktivitas dan timeline Home.
- [x] Home menampilkan ringkasan tugas Forklift terkendala/dikunci beserta
  jumlah, order/cage, alasan, nama operator dan waktu mulai kunci. Maksimal
  lima tugas, kendala didahulukan, tautan membuka order terkait dan refresh
  setiap 60 detik. Tugas selesai, order draft dan kendala selesai dikecualikan.
- [x] Form Proses Outbound dan kolom Kendaraan memberi pengingat nomor
  kendaraan kosong, tanpa menjadikannya syarat simpan. Filter Data Inbound/
  Outbound memakai Dari–Sampai secara inklusif, mendukung satu batas tanggal;
  tanggal tidak valid/terbalik menampilkan pesan dan hasil kosong. Pencarian,
  tab status, ekspor CSV dan reset mengikuti rentang yang sama.
- [x] 52 tes backend/456 assertions, 8 suite frontend, Pint dan build lulus.
  Browser preview SQLite menguji pelaku sistem/akun dihapus, tugas aktif dan
  tautan penanganan, filter/reset serta 1440/1024/768/390/320px tanpa overflow.
  Browser live memeriksa pemilihan kalender asli, tanggal tampil dan reset,
  Home, label log lama dan pengingat kendaraan. Hanya pembacaan/form belum
  disimpan; data transaksi mingguan tidak diubah. CSS dan cache Blade sudah
  diperbarui.

## Penyegaran transaksi mingguan dummy — 2 November 2026

- [x] Atas persetujuan pemilik, transaksi 27 Oktober–2 November 2026 WIB
  diganti: 2 inbound/5 outbound lama beserta relasi transaksi terkait dihapus,
  saldo siklus lama dipulihkan sebelum digunakan kembali melalui FIFO.
  Dibuat 14 inbound (dua setiap hari) dan 16 outbound baru untuk PT GILANG
  PERKASA, PT Sumber Rejeki Frozen dan CV Cahaya Segar, seluruhnya memakai
  master yang tersedia. Ada contoh kg, dus, full dan partial; 15 outbound
  selesai dan satu menunggu. Invoice, billing serta riwayat lain tetap.
- [x] Skenario diuji dalam transaksi rollback sebelum diterapkan atomik.
  Hash master dan tagihan lama identik; ledger berat/dus seimbang, satu
  siklus aktif per aset, kapasitas lokasi dan waktu transaksi valid.
  Backup database lengkap serta laporan penerapan disimpan privat di
  storage/app/private/data-backups/weekly-refresh-20261102/.
- [x] Browser Admin/Supervisor memeriksa Data Inbound/Outbound, Warehouse
  dan Home; Forklift melihat OUT-261102-0002 (A-0003, 15 kg tersedia) serta
  B-0004 menunggu peletakan dari IN-261102-0002. Saldo A-0003 30 kg, reservasi
  15 kg, bebas 15 kg. Gate menampilkan 6 pengiriman pada 3d dan 16 pada 7d,
  termasuk satu menunggu dimuat; modal detail bekerja. Tidak memproses tugas
  yang disediakan untuk pengguna. Tidak ada perubahan source aplikasi.

## Tombol Aksi Inbound dan Outbound — 30 Oktober 2026

- [x] Hover Lanjut/Koreksi dibuat hijau lebih muda dari kondisi normal dengan
  teks putih tetap terbaca; aturan hover umum tidak lagi menimpa tombol utama.
  Tombol Outbound dipusatkan pada kolom Aksi dengan gap 8px dan padding kiri/
  kanan seimbang, tanpa lebar minimum kelompok tiga tombol Inbound.
  Build dan cache Blade lulus. Browser live memverifikasi warna kedua halaman
  serta posisi tombol Outbound pada 1440/768/390px: sejajar, tepat di tengah,
  gap 8px dan tanpa overflow halaman. Aset diterapkan. Sebelum commit/push,
  origin/main diperiksa: tetap 1493582, tanpa commit baru di luar riwayat lokal.

## Pantauan Gate desktop dan mobile — 30 Oktober 2026

- [x] Desain mockup Gate yang disetujui diterapkan: desktop memakai tabel
  bergaya Data Inbound (tab tersambung, header mint, pencarian/status/tanggal,
  reset dan pemilih kolom); mobile memakai kartu satu kolom.
- [x] Pengiriman dikelompokkan per outbound. Revisi desktop: seluruh rincian
  cage/SKU/deskripsi/rencana/aktual/petugas masuk ke tabel dengan scroll
  horizontal, tanpa aksi pembuka modal; catatan bawah dan Mode pantauan
  dihapus pada desktop maupun mobile. Mobile mempertahankan kartu dan modal tengah.
  Progres menghitung cage unik; selesai memerlukan seluruh pemuatan dan
  status order selesai.
- [x] Filter tanggal outbound, refresh otomatis setiap 60 detik,
  indikator offline/gagal dan waktu pembaruan terakhir terkonfirmasi. Gate
  tetap baca-saja; status pemuatan bukan konfirmasi kendaraan melewati gerbang.
- [x] Build dan 8 suite frontend lulus; 29 tes backend terkait Gate (186
  assertions) lulus pada SQLite terpisah. Browser baca-saja memeriksa data
  server pada 320/390/768/1440 px, filter/pencarian/detail, modal terpusat,
  pemisahan transaksi lama serta pemulihan offline dan respons 503.
- [x] Diterapkan ke server tanpa migrasi, dependency baru atau perubahan data
  transaksi. Kode belum di-commit/push pada tahap penerapan ini.
- [x] Revisi rincian desktop: 20 tes backend (95 assertions), build dan 8
  suite frontend lulus. Data relasi diambil sekaligus untuk tabel detail.
- [x] Dua kartu ringkasan Menunggu dimuat/Selesai dimuat dihapus atas permintaan
  pemilik; halaman langsung menampilkan daftar pengiriman setelah judul.
- [x] Header Gate dibuat sticky di atas halaman pada desktop dan mobile.
- [x] Modal mobile dibatasi tinggi layar; hanya isi modal yang bergulir,
  sementara header dan tombol tutup tetap utuh di dalam jendela modal.
- [x] Lengkungan tab Gate aktif tidak lagi memunculkan scrollbar pada tab.
- [x] Header mobile Gate mengikuti Forklift: warna hijau, ukuran logo/teks,
  subjudul role, tombol profil 44px dan lengkungan bawah. Build dan browser
  pada 320/375/390/565/740px lulus; profil dan sticky bekerja, header desktop
  tetap 88px dengan subjudul semula.
- [x] Periode Gate default 3 hari kalender terakhir (hari ini dan dua hari
  sebelumnya, WIB); pilihan 7 hari terakhir, bulan ini, semua tanggal dan
  rentang khusus. Dropdown desktop/modal filter mobile memakai periode
  yang sama, dengan periode aktif di atas daftar. Perubahan modal diterapkan
  melalui Tampilkan pengiriman; tanggal wajib/format/urutan divalidasi.
  Reset kembali ke 3 hari terakhir dan pergantian filter mereset pagination.
- [x] Validasi periode: 23 tes backend Gate/ScanGateOut (128 assertions) pada
  SQLite terpisah, 8 suite frontend, Pint dan build lulus. Browser baca-saja
  pada 1440/768/390/320px memeriksa pilihan periode, rentang inklusif,
  validasi, hasil kosong, reset, pembatalan dan modal tanpa overflow.
- [x] Desktop memakai dropdown periode tanpa modal; preset
  langsung diterapkan dan rentang khusus menampilkan tanggal awal/akhir serta
  Terapkan periode di halaman. Mobile memakai modal khusus periode/tanggal.
  Dropdown status desktop/mobile dihapus; status dipilih melalui tab.
  Perubahan/reset periode mempertahankan status/pencarian.
  Dua belas tes Gate lulus (120 assertions), build serta
  browser 1440/768/390/320px memastikan dropdown/rentang desktop tanpa modal,
  tab status, perubahan periode dan modal mobile tetap bekerja tanpa overflow.
- [x] Toolbar Gate dirapikan setelah penghapusan dropdown status: pencarian
  mengisi sisa ruang, periode/reset/Kolom berjarak tetap 12px dan sejajar;
  layar tablet menempatkan pencarian pada baris tersendiri. Build dan browser
  1920/1810/1440/1280/1100/1024/768/390/320px memeriksa posisi, jarak nyata
  antarkontrol, tepi kanan serta ketiadaan overflow halaman.
- [x] Atas konfirmasi pemilik bahwa data ini dummy, OUT-260926-0002 (order 2,
  line 2, pick 6, mutasi OUT 16) dihapus dalam transaksi database dengan lock
  customer/cage dan pemeriksaan relasi/tagihan. Stok A-0002 dipulihkan dari
  15 dus/130kg menjadi 25 dus/250kg, gross 270kg, status STORED, lokasi tetap.
  Backup sebelum penghapusan: /tmp/cold-gate-legacy-dummy-backup-20261030-135223.json;
  penghapusan dicatat di log aktivitas. Jumlah transaksi lama kini 0.
- [x] Tombol/catatan Transaksi lama di Gate beserta CSS terkait dihapus.
  Build dan 12 tes Gate (120 assertions) lulus. Browser 1440/768/390/320px
  memastikan tombol hilang, delapan pengiriman lainnya tetap tampil,
  tab status bekerja dan halaman tidak overflow.
- [x] Tampilan Gate diringkas: teks Terhubung/waktu pembaruan, eyebrow
  OPERASIONAL / GATE & SECURITY, keterangan Waktu Indonesia Barat dan baris
  periode panjang dihapus. Switch 3d/7d/1m ditempatkan di samping pencarian;
  default 3d. 1m menghitung satu bulan kalender
  terakhir sampai hari ini (tanpa tanggal masa depan), termasuk batas akhir
  bulan. Pemilihan periode kini hanya melalui switch tersebut; dropdown lama,
  filter periode mobile, form rentang inline serta modal filter dihapus agar
  tidak ada kontrol periode duplikat.
  Build, 13 tes Gate (130 assertions) dan browser 1440/1024/768/565/390/320px
  lulus: switch/refresh bekerja, tinggi dan posisi kontrol sejajar, teks yang
  diminta hilang dan tidak ada overflow halaman.
- [x] Penyederhanaan periode diverifikasi dengan build, 13 tes Gate (128
  assertions) dan browser 1440/768/390/320px: hanya satu switch periode,
  seluruh pemilih periode lama hilang, switch/refresh bekerja dan tidak ada
  overflow. Toolbar berisi pencarian/periode/reset/Kolom di desktop dan
  pencarian/periode di mobile.
- [x] Judul Daftar pengiriman beserta jumlah/subjudul dan tombol refresh
  manual dihapus. Switch periode dipindahkan tepat ke kanan pencarian;
  refresh otomatis diubah menjadi 60 detik. Build dan 13 tes Gate (128
  assertions) lulus. Browser 1440/1024/768/390/320px memeriksa posisi/tinggi
  kontrol, pergantian periode dan ketiadaan overflow; timer Livewire terdaftar
  pada 60000ms dan callback timer berhasil memperbarui data.
- [x] Kartu Gate mobile dipadatkan: padding 12px/13px dan gap antarkartu
  8px; font kendaraan 16px, pelanggan 14px, tujuan 13px, serta order/waktu/
  status/progres 12px. Margin antarbaris dan padding footer dirapatkan.
  Build dan browser 320/390/440/565px lulus: kartu contoh turun dari 214px
  menjadi 167px pada 390–565px; pada 320px menjadi 167–189px dari 210px.
  Font lebih besar, detail tetap dapat dibuka/ditutup dan tidak ada overflow.
  Perbandingan browser desktop 1440px memastikan ukuran/style tabel tetap.
- [x] Kartu Gate mobile mengikuti mockup yang disetujui: ikon kendaraan
  tanpa garis samping, pelanggan/tujuan dua kolom dengan tujuan rata kanan,
  nomor outbound dan waktu ringkas, serta footer progres pemuatan. Border
  hover/fokus mengikuti status: hijau untuk selesai dan kuning untuk menunggu.
  Build, cache Blade dan 13 tes Gate (128 assertions) lulus. Browser live
  320/390/440/565/767px memeriksa tampilan, kedua warna border, ketiadaan
  overflow/tumpang tindih serta buka/tutup modal. Warna menunggu diverifikasi
  melalui pergantian kelas DOM sementara karena data live seluruhnya selesai;
  tidak menambahkan transaksi. Tabel desktop 768/1440px identik ukuran/style
  dengan sebelumnya. Aset diterapkan di server; belum commit/push.
- [x] Jarak tab status ke kartu Gate mobile pertama dibuat 8px, sama dengan
  jarak antarkartu. Build dan pemeriksaan browser live 320/390/440px lulus;
  stylesheet diperbarui di server.
- [x] Seluruh revisi role Gate disimpan dalam commit lokal sesuai permintaan
  pemilik; tidak di-push ke remote. Folder dokumentasi lain tidak disertakan.

## Logout langsung Forklift — 30 Oktober 2026

- [x] Revisi pemilik: Logout langsung mengakhiri sesi meski ada tugas aktif,
  antrean lokal atau form terbuka. Tombol tersedia di profil dan pengaturan
  operator. Logout server tetap memerlukan koneksi; sesi dan CSRF dirotasi.
- [x] Tugas dan kiriman tersimpan tetap milik operator asal. Snapshot pemilik
  dipertahankan untuk event lama. Logout tidak menyinkronkan/menghapus antrean;
  operator berikutnya tidak bisa mengirim kiriman milik akun lain.
- [x] Build, 32 tes backend (272 assertions), 8 suite frontend dan 7 skenario
  browser lulus. Browser membuktikan logout dengan claim/form terbuka dan antrean,
  logout akun lain saat antrean lama ada, lalu kiriman terkirim satu kali setelah
  pemilik asal login kembali. Source dan aset PDA diterapkan ke live.

## Perbaikan overall terhadap PDF 27 Oktober — 29 Oktober 2026

- [x] Tanda Terima dan PDF Laporan Inbound mempertahankan dus tidak diisi sebagai
  `—`; angka nol eksplisit dan total dus yang diketahui tetap benar. Uji mencakup
  stok tanpa dus, campuran, berdus, nol, serta order kosong.
- [x] Pencarian wajib sebelum tambah customer/SKU pada popup Master Data dan URL
  create langsung, memakai helper yang sama dengan quick-add inbound. SKU tetap
  per pemilik; duplikat, edit dan kewenangan tetap terjaga.
- [x] Antrean cetak menahan event/klik ganda selama proses, membatalkan frame
  timeout/navigasi dan menolak cetak terlambat. Retry tidak membuat intake baru.
- [~] Launcher dan panduan cetak otomatis Windows tersedia. Browser Chrome nyata
  berhasil mencetak dua label dan satu salinan lewat printer PDF virtual, tanpa
  klik konfirmasi. Barcode hasil raster 300 dpi terbaca sebagai Code128. Model
  printer belum diketahui; launcher Windows dan hasil fisik belum diuji di gudang.
- [x] Browser offline: scan saat putus koneksi, balasan server hilang sesudah commit,
  lalu retry dengan ID/waktu kejadian tetap. Tepat satu movement OUT; saldo benar.
- [x] Regresi akhir pada salinan terisolasi: 1.532 dari 1.550 tes backend lulus,
  11.732 assertions, nol failure/error; 18 kasus konkurensi membutuhkan MySQL uji
  khusus. Build Vite dan 8 suite frontend lulus. Tes lama diselaraskan dengan alur
  yang telah disetujui tanpa melonggarkan validasi produksi.
- [ ] UAT printer/scanner/Wi-Fi/timbangan fisik, toleransi operasional dan
  rekonsiliasi Excel billing tetap menunggu perangkat/data pemilik.
- [x] Source dan entry aset inbound diterapkan ke live; HTTP baca-saja lulus.
  Tujuh tes regresi (107 assertions) dari checkout terpasang lulus dengan DB
  memori/cache privat; database produksi tidak dipakai untuk transaksi uji.
- Rincian: [laporan pembuktian](docs/pdf-compliance-2026-10-29.md) dan
  [panduan cetak Windows](docs/windows-label-printing.md).

## Perlindungan form Forklift saat berpindah menu — 29 Oktober 2026

- [x] Menu bawah, profil dan pintasan notifikasi memeriksa form Peletakan/
  Pindah Lokasi yang masih terbuka sebelum berpindah. Isian tetap utuh dan
  operator diminta menyelesaikan atau membatalkan form. Pintasan notifikasi
  dari menu online kembali ke workspace yang memiliki panel tujuan.
- [x] Tombol Batalkan peletakan dan Batalkan pindah lokasi mereset form saja;
  stok, lokasi dan reservasi tidak berubah. Setelah batal atau simpan,
  navigasi kembali tersedia. Alur pengambilan dan antrean tetap berlaku.
- [x] Validasi privat: 68 tes backend (548 assertions), build Vite dan tujuh
  suite frontend lulus. Browser menguji kedua form melalui lima tombol menu,
  profil/notifikasi, preservasi alasan/lokasi, batal lalu scan ulang/simpan,
  regresi navigasi pengambilan dan lebar 320/390/768 px tanpa error JavaScript.
- [x] Diterapkan hanya pada source terkait dan dua entry aset Forklift/PDA.
  Entry aset modul lain dipertahankan; aset lama dan antrean offline tidak
  dihapus. Pengujian transaksi memakai SQLite terpisah dari produksi.

## Users khusus Supervisor — 29 Oktober 2026

- [x] Atas permintaan pemilik, hak baca Users Admin dicabut. Policy
  daftar/detail kini khusus Supervisor, sehingga navigasi/tab Users
  hilang dari Admin dan akses langsung URL maupun Livewire ditolak.
  Hak buat/ubah/hapus tetap khusus Supervisor; larangan hapus diri
  sendiri serta akses baca Log Aktivitas Admin tetap berlaku.
- [x] Sebanyak 111 tes akses role dan pengelolaan akun lulus (270
  assertions). Browser privat memastikan navigasi Users tidak ada
  pada Admin, URL daftar/tambah mendapat 403, Log Aktivitas dapat
  dibuka, serta navigasi dan daftar Users Supervisor tetap tersedia.
  Deploy hanya policy dan dokumentasi/tes; tanpa perubahan data,
  migrasi, sesi login atau aset tampilan.

## Sambungan tab status Invoice — 29 Oktober 2026

- [x] Aturan sambungan tab mengikuti pembungkus `.kent-invoice-table`
  sehingga tab aktif kembali menyatu dengan kartu tabel. Sudut kiri atas
  kartu tetap lurus saat Semua aktif dan membulat pada status lainnya.
- [x] Build Vite dan tujuh suite frontend lulus. Browser privat menguji
  Semua/Draft/Terbit/Lunas pada lebar 1440 dan 390 px: celah 0 px,
  sudut benar, font tetap 14 px, tanpa overflow atau error JavaScript.
  Deploy hanya mengganti entry CSS panel; sumber/query/data tidak berubah.

## Integrasi pembaruan Forklift dari tim — 29 Oktober 2026

- [x] Mengintegrasikan commit tim `56c89bc` ke versi live yang sudah
  disetujui. Perubahan mencakup identitas order/tujuan pengiriman pada
  tugas, pilihan alasan kendala, penyegaran tugas otomatis dan pencarian
  cage/paginasi peta mobile. Tidak ada migrasi atau dependensi baru.
- [x] Sebanyak 238 file UI backoffice dibandingkan byte demi byte dan
  tetap sama. Manifest deploy mempertahankan entry panel, laporan dan
  menu lain; hanya dependency aset Forklift/PDA diperbarui. Aset lama
  tetap tersedia dan antrean IndexedDB pengguna tidak dihapus.
- [x] Verifikasi privat: 72 tes backend (633 assertions), build Vite dan
  tujuh suite frontend lulus. Browser menguji peta/pencarian/tumpukan,
  lebar 320/390/768 px, identitas pengiriman, alasan preset/custom/reset,
  reload offline, persistensi antrean dan sinkronisasi laporan online.
  Pengujian memakai database SQLite terpisah dari produksi.

## Font header Laporan sesuai panjang judul — 29 Oktober 2026

- [x] Judul kolom kembali normal 14/20 px. Hanya judul yang tidak muat
  satu baris pada lebar kolom sebenarnya memakai 12/14 px. Ukuran diukur
  kembali setelah font selesai dimuat, resize, dan perubahan pemilih Kolom.
  Padding header, isi tabel, serta freeze kiri tetap seperti sebelumnya.
- [x] Pengukuran hanya berlaku pada tabel Laporan; Invoicing tetap 14 px.
  Observer melepas kolom yang dihapus dan menggabungkan pembaruan per frame.
  Tidak ada perubahan sumber data, query laporan atau perhitungan.
- [x] Vite dan tujuh suite frontend lulus. Browser privat menguji tujuh tab
  pada desktop/mobile, kecocokan ukuran terhadap ruang judul, kolom pendek
  normal, perubahan lebar serta Kolom, isi tetap 13 px, freeze kiri dan
  aksi kanan tetap, tanpa overflow halaman/error JavaScript. Invoicing juga
  diperiksa agar tidak mendapat ukuran kecil. Deploy hanya mengganti CSS
  panel dan entry JS dashboard/laporan yang menyertakan pengukur header.

## Ukuran header Invoicing — 29 Oktober 2026

- [x] Judul kolom pada Daftar Invoice, Pratinjau dan Rincian Tagihan
  diperbesar menjadi 14 px dengan line-height 20 px dan bobot 500.
  Padding header 10 × 12 px memberi jarak yang normal; font, padding
  dan tinggi isi tabel tetap seperti sebelumnya. Gaya Laporan tidak diubah.
- [x] Vite dan tujuh suite frontend lulus. Browser privat memeriksa ketiga
  tab pada desktop/mobile: header 14/20 px, isi 13 px, freeze kiri tetap,
  aksi kanan ikut scroll dan tidak ada overflow halaman/error JavaScript.
  Header 41–61 px sesuai jumlah baris judul. Deploy hanya entry CSS panel.

## Koreksi Ubah Invoice — 29 Oktober 2026

- [x] Ikon Kelola diganti Ubah dan membuka popup terpusat berukuran 540 px.
  Form hanya berisi identitas baca-saja, status, jatuh tempo, diskon,
  PPN otomatis/manual dan ringkasan total. Daftar dan Pratinjau memakai
  form yang sama tanpa pindah halaman; bookmark edit lama membuka popup.
- [x] Input diskon/PPN hanya mengubah pratinjau form. Batal membuang isian;
  Simpan memeriksa izin/transisi ulang di dalam transaksi dengan kunci
  invoice, memakai perhitungan model yang sudah ada, lalu menutup popup
  dan memperbarui tabel/status. Nilai terakhir tetap tersimpan ketika
  Simpan ditekan segera setelah mengetik. Tanggal periode tidak berubah.
- [x] Invoice Terbit/Lunas tetap mengunci nominal; penerbitan dan buka
  kembali tetap mengikuti role. Hapus tetap tersedia bagi Supervisor
  melalui ikon footer dengan konfirmasi dan pemeriksaan izin lama.
- [x] Validasi: 36 tes form/invoice/penguncian/pratinjau lulus, diikuti
  delapan tes aksi akhir; Vite dan tujuh suite frontend lulus. Browser
  privat menguji Admin/Supervisor pada desktop/mobile, Batal/Simpan,
  pembaruan tabel, popup dari Pratinjau dan bookmark edit lama. Deploy
  mengganti sumber terkait dan entry CSS panel saja.

## Invoicing — tabel lengkap tanpa drawer, 29 Oktober 2026

- [x] Daftar Invoice tetap satu baris per invoice. Jatuh tempo, subtotal,
  diskon, PPN dan batas tanggal transaksi langsung tampil; seluruh kolom
  default tercentang. Ikon kanan membuka Rincian Tagihan, Cetak PDF dan
  halaman Kelola Invoice. Hapus tetap melalui Kelola dengan izin lama.
- [x] Pratinjau Tagihan menampilkan nominal baru dan invoice yang sudah ada
  pada kolom terpisah. Ikon rincian membuka tabel komponen di bawah,
  dengan deskripsi, cage, periode, hari, kg, qty/satuan dan nominal.
  Seluruh catatan tetap tersedia; pemilih Kolom tersedia pada kedua tabel.
  Mengubah filter menutup rincian terpilih. Pratinjau tetap hanya membaca.
- [x] Rincian Tagihan memisahkan Layanan, Deskripsi dan Referensi serta
  melengkapi detail terstruktur/snapshot tagihan. Ikon cage membuka halaman
  detail; baris tanpa sumber cage menampilkan ikon nonaktif. Tambah/ubah/
  hapus baris Draft tetap Supervisor, dengan kalkulasi dan penguncian lama.
- [x] Tabel mengikuti Laporan: header 12/14 px, deskripsi maksimum dua baris
  dengan teks lengkap pada tooltip/fokus, Kolom default semua, serta hanya
  kolom pertama yang tampil dibekukan di kiri. Aksi kanan ikut scroll.
  Pengalihan bookmark lama dikecualikan untuk halaman Invoice dan tautan
  cage `fullPage=1`, setelah pemeriksaan izin yang sama.
- [x] Validasi: 69 tes Invoicing dan lima tes navigasi terarah lulus;
  Vite dan tujuh suite frontend lulus. Browser privat Admin/Supervisor
  menguji ketiga tab pada desktop/mobile, pemilih kolom, freeze, tooltip,
  sumber cage, navigasi Kelola dan filter tanpa drawer/overflow halaman.
  Tinggi baris 44–49 px pada fixture deskripsi panjang. Deploy hanya
  memperbarui sumber terkait dan entry CSS panel; bundle JS/PDA/peta lain
  dipertahankan. Tidak ada migrasi atau perubahan mesin penagihan.

## Header tabel Laporan — 29 Oktober 2026

- [x] Font judul kolom menjadi 12 px, line-height 14 px dan bobot 500;
  padding vertikal header 4 px. Selector dibatasi ke header tabel Laporan
  dan diperkuat agar tidak ditimpa tema bersama. Isi tabel dan freeze kiri
  mempertahankan ukuran/perilaku yang telah disetujui.
- [x] Browser privat menguji tujuh tab pada desktop/mobile (14 kombinasi):
  header Stock by Location turun dari 101 px menjadi 51 px, header tab lain
  23–51 px; font isi tetap 13 px, freeze kiri dan scroll Aksi tetap benar.
  Seluruh judul tetap ditampilkan. Build Vite dan tujuh suite frontend lulus.

## Freeze kolom Laporan — 29 Oktober 2026

- [x] Pada tujuh tab Laporan, hanya kolom paling kiri yang sedang terlihat
  yang dibekukan, termasuk judul dan isi. Kolom Aksi di kanan mengikuti
  scroll horizontal. Saat kolom pertama disembunyikan melalui Kolom,
  freeze berpindah ke kolom pertama yang masih tampil; Aksi tidak ikut
  membeku ketika seluruh kolom data disembunyikan.
- [x] Validasi browser privat: 28 kombinasi Admin/Supervisor × tujuh tab ×
  desktop/mobile memeriksa posisi kiri tetap, Aksi bergerak sebesar jarak
  scroll, pilihan kolom, tinggi baris ringkas, serta tanpa overflow halaman.
  Build Vite dan tujuh suite frontend lulus. Perubahan hanya CSS Laporan.

## Ukuran tabel Laporan — 29 Oktober 2026

- [x] Lebar kolom laporan diatur per jenis data: deskripsi 240 px,
  pelanggan 184 px, angka 112 px, tanggal 120–152 px, dan kode ringkas.
  Padding sel/aksi diperkecil dan isi disejajarkan vertikal. Gaya ini hanya
  berlaku pada tujuh tab Laporan, tanpa mengubah form atau tabel modul lain.
- [x] Teks panjang tampil maksimal dua baris. Nilai lengkap tetap berada
  dalam DOM dan tersedia melalui tooltip fokus/hover untuk teks panjang;
  nilai kode tetap tersedia melalui title. Daftar SKU/cage Inbound tampil
  ringkas dalam sel yang sama tanpa mengubah jumlah atau menghilangkan item.
  Kolom tetap default tampil semua dan pemilih Kolom/ekspor tetap berfungsi.
- [x] Validasi: 27 tes laporan/aksi/filter/performa lulus (942 assertion),
  build Vite dan tujuh suite frontend lulus. Browser privat menguji tujuh
  tab pada desktop/mobile dengan deskripsi panjang: tinggi baris maksimum
  49 px desktop / 57 px mobile; sebelumnya fixture panjang mencapai 497 px.
  Tooltip teks lengkap juga teruji lewat fokus keyboard. Manifest deploy
  hanya mengganti CSS panel dan mempertahankan seluruh bundle JavaScript.

## Koreksi detail Laporan — 29 Oktober 2026

- [x] Seluruh kolom detail pada tujuh tab Laporan langsung tampil dan
  tercentang secara default. Preferensi sesi dari tampilan ringkas lama
  direset sekali per tab; pengguna tetap dapat menyembunyikan kolom lewat
  Kolom dan pilihan setelah koreksi tetap tersimpan. Preferensi modul lain
  tidak diubah.
- [x] SKU dan Deskripsi diprioritaskan di bagian depan Stock/Aging/Outbound;
  Inbound menampilkan daftar SKU, deskripsi dan cage per order, tanpa
  menggandakan jumlah order/dus/berat. Movement Log juga memuat deskripsi,
  siklus isi, lot dan satuan. Detail Inbound melengkapi jam layanan dan
  waktu pencatatan. Outbound menyertakan metadata cage, waktu/petugas
  pengambilan dan keluar, serta alasan koreksi; saldo cage saat ini diberi
  label terpisah dari berat/dus keluar pada transaksi.
- [x] Validasi: 116 tes laporan lulus (1.608 assertion), termasuk kolom
  default benar-benar terlihat, reset preferensi lama sekali, pilihan
  pengguna berikutnya tetap tersimpan, order dengan banyak produk tetap
  dihitung sekali, dan saldo cage berbeda dari berat keluar. Browser
  privat menguji 28 kombinasi role/tab/viewport serta memastikan Deskripsi
  langsung berada dalam viewport desktop pada kelima laporan produk.
  Tidak ada perubahan asset frontend, skema database, atau proses stok.

## Laporan — tabel tanpa drawer, 29 Oktober 2026

- [x] Ketujuh tab Laporan (Stock by Location, Inbound, Outbound, Aging Stock,
  Okupansi, Movement Log, Piutang) menggunakan tabel dengan pemilih **Kolom**
  dan kolom **Aksi** paling kanan. Klik baris/cage pada laporan tidak lagi
  membuka drawer. Default kolom telah diperluas melalui koreksi detail di
  atas; pilihan menyembunyikan kolom tersimpan per halaman.
- [x] Detail scalar cage (siklus isi, status, tarif, berat/tare, tanggal,
  palet, dokumen dan level) tersedia sebagai kolom tambahan Stock/Aging.
  Rincian nominal/metode/jatuh tempo invoice tersedia di Piutang. Riwayat
  per siklus tetap melalui Movement Log; tabel tidak mencampur banyak event
  ke dalam satu saldo. Query saldo, periode, ringkasan dan ekspor tetap sama.
- [x] Ikon berlabel/tooltip membuka tanda terima, surat jalan, order sumber,
  riwayat cage, peta lokasi, referensi movement, rincian invoice dan cetak
  invoice sesuai tab. Dokumen/referensi yang belum tersedia tetap terlihat
  dengan tombol abu-abu nonaktif. Peta menerima lokasi/siklus dari tautan
  laporan tanpa membuka drawer atau mengulang pilihan saat polling.
- [x] Validasi: 113 tes laporan lulus (1.172 assertion), lalu 13 tes final
  terarah lulus (454 assertion, termasuk penolakan seluruh tab untuk
  Forklift/Gate). Build Vite dan 7 suite frontend lulus. Browser fixture
  privat menguji 28 kombinasi Admin/Supervisor × 7 tab × desktop/mobile,
  Kolom, klik baris tanpa drawer, ikon di kanan dan tautan peta. Fixture
  pelanggan Aging/Piutang disesuaikan agar unik mengikuti validasi nama
  yang sudah berlaku; validasi produksi tidak diubah.

## Pengaturan Admin — Users dan Log Aktivitas, 19 Oktober 2026

- [x] Sidebar Pengaturan Admin membuka Users, dengan tab Users dan Log
  Aktivitas. Konfigurasi perusahaan/tarif serta tambah/ubah akun tetap
  Supervisor. Akses log hanya membaca; role Forklift/Gate tetap dibatasi.
- [x] Hapus terlihat tetapi nonaktif untuk akun sendiri, Admin lain dan
  Supervisor. Admin dapat menghapus akun Forklift/Gate. Policy per-record,
  pemeriksaan sebelum aksi dan penolakan bulk tanpa batas melindungi jalur
  server. Supervisor tetap tidak dapat menghapus akun sendiri. Referensi
  transaksi yang melarang penghapusan ditangani dengan notifikasi.
- [x] Tes terarah Admin/Supervisor/hak akses 20 lulus (151 assertion). Browser
  PostgreSQL QA menguji enam alur: navigasi, tiga kategori akun terlindungi,
  penghapusan operator uji dan log aktivitas. Browser produksi memverifikasi
  menu Admin, Hapus akun sendiri nonaktif dan log dapat dibuka tanpa HTTP 5xx
  atau error JavaScript. Akun produksi tidak dihapus saat pengujian.

## Users di Pengaturan — tahap Supervisor, 19 Oktober 2026

- [x] Tombol Hapus akun sendiri tetap terlihat tetapi dinonaktifkan pada drawer
  dan halaman Ubah. Tombol akun lain tetap aktif. Tes terarah memastikan
  pemanggilan aksi hapus juga tidak menghapus akun sendiri (14 assertion).

- [x] Users dipindah dari Master Data ke Pengaturan untuk Supervisor. Tabel
  menampilkan Nama, Username, Email, Role, Status, Aktivitas Terakhir dan
  Tanggal Dibuat; klik baris tetap membuka drawer detail. Hak akses Admin
  belum diubah pada tahap ini.
- [x] Status Aktif/Nonaktif dapat dikelola dari form. Akun nonaktif ditolak
  saat login maupun mengakses panel/PDA dengan sesi lama. Supervisor tidak
  dapat menonaktifkan akun sendiri dari form. Aktivitas terakhir diperbarui
  dari akses terautentikasi, maksimal satu pembaruan per menit, tanpa mengubah
  tanggal edit profil. Nilai awal menggunakan log aktivitas yang tersedia;
  tanpa riwayat ditampilkan Belum tercatat.
- [x] Migration status/aktivitas diterapkan (total 71). Tes fitur khusus 6/46
  assertion lulus, disertai regresi UserResource, login username dan hak akses.
  Enam skenario browser PostgreSQL QA lulus: navigasi, tambah akun, nonaktif,
  penolakan login, aktivasi ulang, pembaruan aktivitas. Browser produksi
  memverifikasi navigasi, tujuh kolom dan drawer tanpa HTTP 5xx/JS error.

## PDA offline untuk pengambilan — 2026-10-19 (Bersama, revisi poin 3)

- [x] Mode PDA / Offline dibuka dari Konfirmasi Pengambilan. Pick list dan peta
  kamar tersimpan di perangkat; tugas disiapkan online dan dikunci ke satu
  perangkat/pengguna sampai selesai atau dilepas Supervisor dengan alasan.
  Generate ulang/override/scan online tidak dapat melewati kunci tugas.
- [x] Jam aplikasi memakai waktu server dan waktu berjalan monotonik, bukan jam
  Android. Waktu pengambilan dan penerimaan server disimpan terpisah. Antrean
  IndexedDB tetap ada setelah reload; kiriman ulang mengembalikan receipt yang
  sama tanpa mengurangi stok lagi. Konflik/putus koneksi mempertahankan antrean.
  Setelah reload offline, peta/pick list/antrean dapat dibaca; pencatatan baru
  perlu koneksi sebentar untuk menyelaraskan ulang jam. Offline putaway/gate-out
  tidak termasuk perubahan ini.
- [x] Pengujian terarah awal 99 tes/833 assertion; verifikasi akhir perubahan
  waktu/expiry dan pengambilan 59 tes/443 assertion, 4 suite frontend dan build
  lulus. Browser PostgreSQL QA menguji persiapan, penolakan PDA kedua, partial
  pick offline, reload, dan respons sinkronisasi yang hilang: satu movement,
  saldo 5 dari 10 dus, tanpa error JavaScript. Browser publik terautentikasi
  memverifikasi dashboard/scan/peta/Mode PDA HTTP 200 serta reload offline.
  Migration PDA diterapkan setelah backup; total migration 70. Data stok live
  tidak dipakai untuk pengujian mutasi.

## Pemulihan dashboard HTTP 500 — 2026-10-19 (Bersama)

- [x] Cache `print-settings` diperbaiki ke grup `developers`, ditambah ACL akses
  dan default untuk `faisal`. Proses PM2 aktif belum mewarisi grup developers,
  sehingga pemeriksaan CLI melalui runuser sebelumnya memberi hasil positif
  sementara request browser masih gagal. Pengujian akhir memakai browser pada
  URL publik dengan sesi Supervisor sementara: dashboard (dua kunjungan),
  scan gate-out, peta kamar, dan POST refresh Livewire seluruhnya HTTP 200 tanpa
  respons 5xx. Sesi pengujian dihapus setelah pemeriksaan; data operasional
  tidak diubah. Detail izin runtime dicatat di dokumentasi deployment lokal.


## Optimasi hasil audit performa — 2026-10-16 (Bersama)

- [x] Pratinjau Tagihan Bulan memakai snapshot baca per operasi dan eager-loading
  bersama antar customer: query 214 → 30, render diagnostik PostgreSQL production
  12,76–13,64 detik → 1,99 detik. Tidak ada cache lintas request untuk perhitungan
  finansial; setiap generate memuat ulang data dan ledger. Rincian/total/peringatan
  pratinjau Oktober semua 3 customer ber-tarif identik dengan implementasi lama
  (hash SHA-256 sama). Batas query diuji dengan 20 cage; generate sesudah preview
  lalu preview kembali membuktikan ledger dimuat ulang.
- [x] Status Cage Asset memakai EXISTS pada query tabel, sesuai definisi isi aktif
  status bukan OUT: 35 → 5 query, render 3,22 → 1,20 detik. Tes membandingkan aset
  kosong, berisi dan sudah OUT dengan lookup scan. Guard transaksi scan tetap.
- [x] Attention widget memuat cageAsset bersama relasi lain. Perbandingan periode
  dashboard dihitung dalam satu query dan status invoice dikelompokkan sekali.
  Home 50 → 38 query, render 3,40 → 2,65 detik. Sembilan widget polling 5 → 60 detik;
  preview idle 31 detik turun 7 → 1 request dan 493.485 → 11.133 byte respons.
  Notifikasi 30 detik tetap; filter periode tetap langsung memperbarui widget.
- [x] Login tidak memuat CSS field tingkat lanjut atau Echo saat broadcasting
  nonaktif. Logo WebP 128px (3,2 KB) dan latar WebP dipakai tanpa menghapus sumber
  PNG/JPEG. Browser production mobile: unduhan awal 822.956 → 562.851 byte,
  LCP 3,524 → 2,628 detik; load 5,229 → 3,819 detik. Ini 3 sampel lab per ukuran,
  bukan sertifikasi Core Web Vitals pengguna nyata; hasil desktop bervariasi.
- [x] Build/frontend (3 suite), Pint/diff-check, suite PHP 1.087 lulus / 5.181
  assertion, ditambah 30 tes terarah final / 125 assertion. Suite penuh mencatat
  4 warning dari probe port LocalDevelopmentServer yang sudah ada dan 18 skip
  integrasi konkurensi MySQL yang membutuhkan instance uji terpisah. Browser
  preview login/pencarian/polling tanpa pageerror; cache config/route/view dibangun
  ulang dan health lokal + publik HTTP 200. Angka tersimpan di
  `docs/performance/2026-10-16.json`.
- [~] Konfigurasi Nginx aset statis/kompresi/cache dan dedicated PHP-FPM pool
  tersedia di `deploy/nginx/cold-storage.conf` dan `deploy/php/cold-storage.conf`.
  Snippet Nginx lulus syntax check terisolasi. BELUM diterapkan: akun gilang tidak
  memiliki sudo noninteraktif, PHP-FPM belum terpasang, dan Nginx milik root.
  Administrator perlu memasang PHP 8.3 FPM, menaruh/validasi pool, mengganti blok
  proxy Cold Storage pada server HTTPS dengan snippet (nginx -t sebelum reload),
  menguji login/Livewire/upload/cetak, lalu menyesuaikan restart dan health check
  deploy dari PM2 ke FPM sebelum menghentikan server lama. Jangan restart layanan
  website lain. Disk host masih 88%; tidak ada penghapusan data proyek lain.


## Identitas hijau sesuai logo — 2026-10-16 (Bersama)

- [x] Atas konfirmasi user, aksen ungu diganti hijau tua `#064635` yang
  selaras logo PT Kent, dengan ink `#04392b` dan latar aktif hijau muda.
  Token warna bernama brand menggantikan token purple pada seluruh CSS
  Home, transaksi, laporan, pengaturan, master data, Cage dan aktivitas.
- [x] Warna primer Filament, fokus input, menu/tab aktif, grafik yang semula
  ungu, panel foto Login, serta tombol pemulihan sesi ikut diperbarui.
  Warna danger/warning/success/info dan seri grafik pembanding tetap.
  Layout, alur operasional, data, serta template cetak tidak diubah.
- [x] Build Vite, 3 suite frontend, 85 test PHP / 344 assertion, Pint dan
  diff check lulus. Test frontend memverifikasi kontras tombol brand/warning
  dan teks pada latar aktif minimal 4,5:1. Browser: 64 pemeriksaan di 1440px/
  390px mencakup Login, fokus, Home/grafik dan seluruh modul; token primer
  hijau serta status merah/kuning/sukses diverifikasi di setiap halaman,
  tanpa overflow/pageerror. Preview memakai SQLite terpisah.
- [x] Deployment in-place selesai: config/route/view cache dibangun ulang,
  health lokal dan URL publik HTTP 200; aset `admin-BQI_eMod.css` dan palet
  primer hijau terverifikasi dari production. PM2 tetap berjalan; perubahan
  deploy.sh yang sudah ada tetap di luar commit UI.

## Revisi khusus Log Aktivitas & Cage — 2026-10-16 (Bersama)

- [x] Log Aktivitas: konteks penelusuran/jumlah hasil seluruh filter dan
  halaman, pencarian nama pengguna/kode aksi/tabel, filter searchable,
  kondisi kosong, serta modal rincian waktu/pengguna/aksi/sumber/ID/kode asli.
  Tetap hanya Supervisor/Owner, tanpa tindakan tambah/ubah/hapus catatan.
- [x] Daftar Cage: ringkasan seluruh hasil untuk lima status dan total
  (teruji lintas pagination/filter/pencarian), konteks siklus isi versus
  identitas cage fisik, filter searchable, tabel angka rapi, kondisi kosong,
  dan tautan detail/label. Tidak menambah halaman create/edit/delete.
- [x] Detail Cage: tiga kelompok identitas/produk, saldo/penimbangan,
  lokasi/dokumen; ringkasan status menjelaskan PENDING/STORED/PARTIAL/PICKED/
  OUT tanpa mengubah state machine. Lokasi tercatat dibedakan dari okupansi
  aktual setelah keluar; jenis tarif kosong tidak lagi mengklaim pasti tidak
  ditagih (mengikuti fallback pelanggan yang sudah ada). Tare ditampilkan
  sekali dengan presisi dua desimal. Navigasi native/hook tetap dipertahankan.
- [x] Riwayat Pergerakan: judul/konteks/empty state, angka rata kanan,
  referensi/pengguna membungkus dan eager load referensi, tetap baca saja.
  Seluruh penulisan stok, log, billing, serta template PDF/cetak tetap.
- [x] Validasi: 143 test / 292 assertion lulus; pemeriksaan akhir 20 test /
  78 assertion (overlap), build Vite, 3 suite frontend, Pint, diff check.
  Browser: 28 state desktop 1440px/mobile 390px tanpa overflow/pageerror,
  termasuk lima status detail, pergerakan kosong/berisi, pencarian/filter,
  modal audit tanpa submit, kode aksi tidak dikenal, dan tautan label aset.
  Pengujian memakai SQLite terpisah; data production tidak diubah.

- [x] Deployment in-place selesai: config/route/view cache dibangun ulang,
  health lokal dan URL publik HTTP 200; aset `admin-Bh8pHvO3.css` terverifikasi
  dari production. Proses PM2 tetap berjalan. Perubahan deploy.sh yang sudah
  ada sebelum pekerjaan ini dipertahankan di luar commit UI.

## Revisi khusus Master Data — 2026-10-16 (Bersama)

- [x] Delapan master: Pelanggan, Produk, Lokasi, Cage Asset, Jenis Palet,
  Jenis Tarif, Tarif, dan User. Daftar memakai view bersama dengan seluruh
  hook/tabs native; navigasi hanya menampilkan resource yang boleh diakses,
  tab aktif terlihat otomatis pada mobile. Ringkasan menghitung seluruh
  hasil pencarian/filter, bukan hanya halaman aktif.
- [x] Daftar, tambah, dan edit (24 halaman) mendapat scope UI dan deskripsi
  yang konsisten. Tabel: judul/kondisi kosong/pencarian berlabel, angka rata
  kanan, nama panjang membungkus, tanggal Indonesia, serta kolom tambahan
  opsional. Ubah tetap terlihat; cetak/hapus dikelompokkan dalam menu dengan
  nama aksesibel. Seluruh guard/konfirmasi/aturan hapus tetap native.
- [x] Modal generate lokasi/cage dan impor CSV/nomor lama memakai ukuran,
  deskripsi, header/footer sticky yang konsisten. Semua field form, aturan
  validasi, generator kode/barcode, importer dan layanan bisnis dipertahankan.
  Penjelasan tare/password/produk opsional diperjelas; label basis periode
  ditulis Bulanan agar sesuai perhitungan yang sudah ada. PDF tidak diubah.
- [x] Verifikasi: 138 test / 337 assertion; tambahan cetak/sidebar/presentasi
  48 test / 184 assertion; setelah perapian menu, 17 test / 93 assertion
  (batch overlap). Build Vite, 3 suite frontend, Pint dan diff check lulus.
  Browser: 88 state desktop 1440px/mobile 390px tanpa overflow/pageerror,
  termasuk daftar/kosong/menu/tambah/edit/modal impor/generate; navigasi Admin
  teruji tidak menampilkan Tarif/User. Pemeriksaan transaksi tambahan (8 state):
  tambah/edit/alamat pelanggan, generate lokasi, lokasi duplikat dilewati,
  dan generate cage dengan pintasan label. Seluruh transaksi hanya SQLite
  preview terpisah, tidak memakai database production.

- [x] Deployment in-place selesai: config/route/view cache dibangun ulang,
  health lokal dan URL publik HTTP 200; aset `admin-BZBcZVEj.css` terverifikasi
  dari production. Proses PM2 tetap berjalan. Perubahan deploy.sh yang sudah
  ada sebelum pekerjaan ini dipertahankan di luar commit UI.

## Revisi khusus Pengaturan — 2026-10-15 (Bersama)

- [x] Form Pengaturan dibagi ke empat tab: Perusahaan, Cetak Dokumen,
  Penomoran, dan PPN. Seluruh 23 nama field, state path, aturan validasi,
  penyimpanan, upload logo, dan pembatasan Supervisor/Owner dipertahankan.
- [x] Tampilan mengikuti token Home: kartu konteks, tab dengan ikon dan tab
  aktif terlihat otomatis pada mobile, panel form responsif, tombol simpan
  sticky, indikator perubahan belum disimpan, dan feedback proses simpan.
  Satu tombol menyimpan semua kategori; error pada tab lain membukanya.
- [x] Alamat memakai view textarea sederhana yang dihasilkan make:view,
  tetap terhubung langsung ke Livewire. Mengatasi error pemuatan komponen
  textarea native saat tersembunyi pada tab/reload; tidak memakai autosize.
  Penjelasan margin, prefix, token Code, serta dampak tarif invoice diperjelas.
  Format PDF, rumus pajak dan snapshot invoice lama tidak diubah.
- [x] Verifikasi: 130 test / 245 assertion lulus (pengaturan, upload,
  penomoran, Code, PPN, rangkap, aset, dan akses per role); build Vite,
  3 suite frontend, Pint dan diff check lulus. Browser: 16 state desktop
  1440px/mobile 390px tanpa overflow/pageerror, termasuk simpan lintas tab,
  alamat, validasi tab tersembunyi, indikator dirty, dan reload tab aktif.
  Seluruh transaksi browser hanya memakai SQLite preview terpisah.

- [x] Deployment in-place selesai: config/route/view cache dibangun ulang,
  health lokal dan URL publik HTTP 200, aset `admin-B-RddHvf.css` terverifikasi
  dari production. Proses PM2 tetap berjalan; perubahan deploy.sh yang sudah
  ada sebelum revisi tetap di luar commit UI.

## Revisi khusus Laporan dan deployment — 2026-10-15 (Bersama)

- [x] Tujuh laporan: Stock by Location, Inbound, Outbound, Aging Stock,
  Okupansi, Movement Log, dan Piutang mengikuti token Home. Konteks data
  menjelaskan arti satu baris dan cakupan tiap laporan; jumlah hasil mencakup
  seluruh halaman dan mengikuti filter/pencarian, memakai count native tabel.
- [x] Navigasi tab dapat digeser dan otomatis memperlihatkan tab aktif di
  mobile; status aktif tersedia bagi pembaca layar. Tabel memiliki judul,
  kondisi kosong, penjajaran angka, filter dua kolom desktop/satu kolom
  mobile, pencarian pilihan pelanggan/produk/lokasi, serta modal ekspor
  dengan header/footer sticky. PDF, query bisnis, dan pembatasan akses tetap.
- [x] Okupansi membedakan jumlah lokasi hasil filter dan ringkasan GLOBAL
  seluruh lokasi aktif; lokasi blocked tetap dapat ditampilkan di tabel.
- [x] Validasi: 143 test / 515 assertion; tambahan ekspor/stok 30 test /
  263 assertion; setelah perapian tab, 26 test / 107 assertion (batch overlap).
  Build Vite, 3 suite frontend, Pint dan diff check lulus. Browser: 56 state
  desktop 1440px/mobile 390px, unduhan PDF berhasil, tanpa overflow/pageerror;
  pemeriksaan tambahan memastikan tiga tab terakhir terlihat saat aktif dan
  filter pelanggan searchable benar-benar memperbarui jumlah hasil. Seluruh
  transaksi pengujian memakai SQLite terpisah, bukan database production.
- [x] Deployment in-place Invoice + Laporan: config/route/view cache dibangun
  ulang, health lokal dan URL publik HTTP 200. Aset `admin-DqbX-UR4.css`.
  PHP melayani request dengan opcache CLI nonaktif, sehingga PM2 tidak perlu
  direstart; proses production tetap berjalan. Perubahan deploy.sh yang sudah
  ada sebelum pekerjaan ini tetap dipertahankan di luar commit UI.

## Revisi khusus Invoice — 2026-10-15 (Bersama)

- [x] Daftar invoice: ringkasan status mengikuti seluruh hasil filter/pencarian,
  modal generate tunggal/massal/pratinjau/e-Faktur, kolom ringkas, kondisi kosong.
- [x] Edit invoice: konteks pelanggan/bulan/status/total, penjelasan penguncian,
  form baris berkelompok, dan sinkronisasi total serta lock antar komponen
  tanpa menghapus tanggal jatuh tempo yang belum disimpan. Mesin billing tetap.
- [x] Pratinjau Tagihan Bulan: filter berlabel, status siap/terhalang/peringatan,
  invoice terkait, rincian tabel desktop/kartu mobile, dan total baris baru.
- [x] Verifikasi: 215 test / 1.030 assertion; batch role/lock tambahan 113 test /
  313 assertion; pemeriksaan terakhir 17 test / 220 assertion. Batch overlap.
  Build Vite, 3 suite frontend, Pint dan diff check lulus. Browser: 42 state
  utama dan 11 tambahan desktop 1440px/mobile 390px tanpa overflow/pageerror;
  transaksi hanya di SQLite preview terpisah. Aset akhir admin-CRLw5r0c.css.
- [x] Implementasi dan validasi selesai; deployment cache selesai bersama
  modul Laporan (lihat catatan di atas). Template PDF tidak diubah.

## Revisi khusus Outbound dan deployment — 2026-10-15 (Bersama)

- [x] Outbound Order: deskripsi halaman daftar/tambah/edit, aksi utama Pick
  List, menu cetak/hapus yang ringkas, kolom opsional, urutan tanggal, dan
  pintasan Pick List dari halaman edit. Form berkelompok dari revisi
  sebelumnya dipertahankan. Tidak ada perubahan guard edit atau aturan stok.
- [x] Pick List: pencarian inline berlabel dan hasil kosong, ringkasan order,
  jumlah dus serta jumlah baris menunggu/siap keluar/sudah keluar untuk
  SELURUH order (bukan hanya halaman tabel), badge tahap, peringatan FIFO,
  dan modal penggantian cage dengan header/footer sticky. Alasan rekomendasi
  tetap tersedia lewat kolom opsional dan kartu mobile. Pagination mobile
  tetap tersedia untuk banyak halaman; toolbar tabel yang tidak relevan
  disembunyikan ketika seluruh alokasi sudah terlihat dalam satu halaman.
- [x] Konfirmasi Pengambilan: indikator tiga tahap, ringkasan cage,
  disambiguasi order, kondisi Hold/expired, input jumlah dan timbang ulang,
  validasi, antrean kartu mobile/tabel desktop, serta riwayat sukses.
  Identitas pelanggan tetap tidak tampil bagi driver. Konfirmasi Keluar
  Gudang: panel verifikasi, antrean responsif dengan batas 20 yang dijelaskan,
  kondisi kosong, feedback scanner, dan riwayat sesi. Komponen scanner dan
  layanan FIFO/reservasi/partial pick/gate-out tidak diubah.
- [x] CSS khusus `pages/outbound.css` memakai token Home dan scope
  `wms-outbound-screen`; tidak menambah dependency. Test baru dari generator:
  `OutboundPresentationTest` (aksi, agregat lintas halaman/switch order,
  partial pick tanpa simpan prematur, privacy driver, dan gate-out nyata).
- [x] Verifikasi: 222 test terkait lulus / 1.130 assertion; 30 test shell/aset
  tambahan lulus / 124 assertion; setelah perapian pagination, 17 test terkait
  lulus / 82 assertion dan 4 test presentasi terakhir lulus / 27 assertion.
  Batch memiliki overlap. Build Vite, tiga suite frontend, Pint, dan
  `git diff --check` lulus.
- [x] Browser: 33 pemeriksaan state desktop 1440px/mobile 390px tanpa
  overflow atau pageerror. Termasuk menu aksi, form, pencarian kosong/hasil,
  modal override, antrean, Hold, expired, pilihan order ganda, jumlah tidak
  valid, timbang ulang/batal, partial pick sukses, antrean gate, dan gate-out
  sukses. Seluruh transaksi browser memakai SQLite preview terpisah.
  Bukti: `/tmp/cold-outbound-review/results.json` dan screenshot di foldernya.
- [x] Deploy in-place: aset dibangun, config/route/view cache production
  dibangun ulang, `/up` lulus, login publik HTTP 200. CSS publik final
  `admin-COew6LFk.css` diverifikasi berisi selector Outbound. Konfigurasi
  kritis (DB, key, URL, sesi, queue, cache) dibandingkan sebelum rebuild dan
  tidak berbeda; path runtime diperbarui ke `/home/cold-storage`.
  PM2 milik `faisal` tidak direstart karena sesi `gilang` tidak memiliki akses
  pemilik proses; PHP built-in dengan OPcache CLI nonaktif memuat source dan
  cache terbaru setiap request. Tidak ada fetch/merge, migration, commit,
  atau push yang menimpa perubahan lain. Backup source/aset sebelum revisi:
  `/tmp/cold-outbound-before`; backup cache deployment disimpan privat `/tmp`.

## Revisi UI halaman lanjutan — 2026-10-15 (Bersama)

- [x] Dikerjakan langsung di `/home/cold-storage`, sesuai izin pengguna.
  Pola terang/ungu dari commit `70d223d` diperluas ke Outbound, Invoicing,
  delapan Master Data, seluruh Laporan, Pengaturan, Log Aktivitas, dan
  Login. Layout memberi scope `wms-workspace-screen` pada halaman panel
  selain Home; CSS halaman Inbound tetap berlaku.
- [x] Sepuluh resource form dikelompokkan dalam Section responsif tanpa
  state path baru. Binding relatif produk/customer, repeater Outbound,
  validasi, penguncian invoice/order, dan izin role dipertahankan.
  Pick List, Konfirmasi Pengambilan, dan Konfirmasi Keluar Gudang memakai
  panel/tabel konsisten. Input jumlah dan timbang ulang mendapat label
  eksplisit; komponen scanner bersama tidak diubah.
- [x] Pratinjau Tagihan memakai filter dan kartu pelanggan konsisten;
  ringkasan Okupansi memakai grid responsif di CSS Vite. Login memakai
  foto gudang yang ada, kartu putih, aksen ungu, dan identitas perusahaan
  yang tetap terlihat di mobile. Form/hook autentikasi Filament tetap.
- [x] Pengujian PHP dijalankan dalam tiga batch dengan overlap:
  214 lulus / 1.013 assertion (transaksi, master, role, scanner, aset),
  31 lulus / 132 assertion (sidebar, branding, sticky actions, audit CSS),
  115 lulus / 624 assertion (laporan, presentasi, master, dashboard, aset).
  Test layout Okupansi diperbarui untuk memeriksa class dan compiled CSS,
  menggantikan ekspektasi inline style lama. Semua batch final tanpa
  failure. Database test memakai SQLite in-memory dan cache view `/tmp`.
- [x] Build Vite berhasil; tiga suite frontend lulus, termasuk lifecycle
  scanner/session recovery dan graph CSS. Pint lulus pada seluruh PHP
  yang diubah; `git diff --check` bersih. Executable dependency lokal
  kehilangan bit eksekusi saat reset izin: build dijalankan melalui Node
  dengan salinan binary esbuild executable di `/tmp`, tanpa mengubah
  dependency atau package script.
- [x] Browser Chromium: 20 halaman pada 1440px dan 390px (40 pemeriksaan)
  seluruhnya HTTP 200, tanpa overflow viewport atau pageerror JavaScript.
  Login desktop/mobile diperiksa. Interaksi Generate Pick List, scan ke
  konfirmasi jumlah, partial pick ke timbang ulang, batal timbang ulang,
  dan drawer mobile/Escape lulus menggunakan SQLite preview terpisah.
  Bukti lokal: `/tmp/cold-ui-review/results.json`, `interactions.json`,
  dan screenshot dalam direktori yang sama.
- [x] URL live `/cold-storage/login` mengembalikan HTTP 200, markup login
  baru, dan CSS `admin-Z06AiWrG.css`. Tidak ada migration, perubahan data
  production, commit, atau push pada pengerjaan ini. Perubahan deploy
  script yang sudah ada sebelum sesi dipertahankan.
## Pilihan design system berikutnya — 2026-10-15 (Bersama)

- [x] Pengguna memilih Silverline + Outfit untuk heading dan Inter untuk teks UI; kode/angka memakai JetBrains Mono. Komponen rounded, kartu dengan bayangan lembut, input/tombol semi-pill mengikuti prototipe publik.
- [x] Acuan keputusan disimpan di `DESIGN_SYSTEM.md` dan stylesheet berlingkup `.kent-ui` di `design-system/style.css`. Default prototipe mengikuti pilihan ini; pengujian DOM memverifikasi default, migrasi preferensi lama, preview alternatif, dan ekspor CSS/dokumentasi.
- [x] Penyelarasan styling aplikasi Laravel/Filament selesai pada 16 Oktober 2026; implementasi runtime memakai entry Vite panel. Rincian dan validasi tercatat pada bagian Silverline live di akhir dokumen.

## Pembaruan UI Home dan shell — 2026-10-15 (Bersama)

- [x] Redesign Home, header, sidebar sesuai video yang disetujui pengguna:
  tema terang/ungu, rail ikon 4.5rem dan sidebar 15rem, dropdown kelompok
  berlabel aksesibel, drawer mobile dengan tombol tutup/Escape/focus trap.
  Listener breakpoint dilepas saat teardown SPA. Dua belas widget dan
  delapan indikator tetap memakai sumber data/aturan periode yang sama;
  Perlu Perhatian dinaikkan sebelum analitik pendukung. Styling scanner,
  session recovery, izin role, dan proses transaksi tidak diubah.
- [x] Test terkait: 157 lulus / 496 assertion. Regresi SQLite setelah
  menghapus class dekoratif `fi-dashboard-page`: 1.057 lulus, 4 warning,
  18 skipped, 4.882 assertion, 276,07 detik; nol failure/error. Warning
  berasal dari probe port lokal `LocalDevelopmentServerTest`; 18 test
  konkurensi MySQL memang dilewati saat memakai SQLite. Ini bukan klaim
  bahwa pengujian MySQL dijalankan ulang. View test dipisahkan ke direktori
  `storage/framework/testing-views` agar tidak bertabrakan dengan server.
- [x] Build Vite berhasil. Pint pada file PHP yang diubah berhasil;
  scan `--dirty` awal terhambat ACL direktori sementara video sehingga
  formatter dijalankan dengan daftar file eksplisit.
  Regresi JavaScript scanner lifecycle, clock, dan session recovery:
  19 test lulus tanpa failure/skip. Build akhir dan Pint --test diulang
  setelah source final, keduanya berhasil.
- [x] Browser lokal: desktop 1440px, ponsel 390px, panel 650px; tidak ada
  overflow halaman, filter 7/30/7 hari reaktif, rail expand/collapse,
  dropdown Master Data, tutup drawer/Escape, Home–Inbound–Home via SPA
  berjalan. Tiga tab Inbound tetap tersedia. Console JavaScript tanpa error.
  Screenshot grafik lengkap diperiksa; tangkapan panjang diambil per bagian
  karena full-page capture browser menimbulkan artefak resize canvas.
- [x] Review visual terpisah menyatakan **ship**, tanpa perbaikan material;
  tujuh screenshot desktop/mobile/panel serta state navigasi dinyatakan
  valid. Reviewer generik menggantikan peran khusus yang tidak terpasang.
  Ringkasan verifikasi lokal: `.impeccable/review/verification.md`.
- [x] Dokumentasi desain aktual selesai: `DESIGN.md` dan
  `.impeccable/design.json` (schema v2, tujuh contoh komponen mandiri),
  divalidasi dari source final. Batas dokumentasi hanya Home/shared shell;
  bukan aturan desain ulang halaman transaksi atau login.
  Tidak ada deploy, restart server pengguna, migration, atau perubahan data
  production. Percobaan full test pertama yang tersangkut pada subprocess
  server sementara sudah dihentikan secara terarah; server port 8000 tetap.

---

## Fase 0 — Pondasi Bersama

Acuan: `pembagian-tugas.md` §2

- [x] Setup project Laravel + Filament + DB — **Catatan (2026-08-24):** Laravel 12.67.0 + Filament v3.3.54 (bukan Laravel 11 — branch itu sudah lewat masa dukungan security fix per tanggal ini, lihat commit `bd63148`). DB pakai **Neon PostgreSQL** (bukan MySQL), host **direct** bukan pooler (endpoint `-pooler` gagal untuk migration DDL, lihat catatan di `.env`).
- [x] **Bugfix retroaktif (2026-08-24, dev-a branch, ditemukan saat kerja Laporan):** Fitur import/export bawaan Filament (`ImportAction`/`ExportAction`, dipakai `LocationImporter` sejak Fase 0 & `CageExporter` di Laporan) butuh tabel `imports`, `exports`, `failed_import_rows` dari package `filament/actions`. Migrasinya **TIDAK auto-jalan** (Spatie package-tools defaultnya `runsMigrations = false`, cuma bisa lewat `vendor:publish --tag=filament-actions-migrations --force` lalu `migrate` manual). **Artinya `LocationImporter` dari Fase 0 diam-diam gagal total (`SQLSTATE... no such table: imports`) sejak awal dibuat sampai baru ketahuan sekarang** — CSV import Master Lokasi TIDAK PERNAH benar-benar jalan sebelum commit ini, walau kodenya sendiri sudah benar. Sudah di-publish & di-migrate ke Neon, ada test regresi (`LocationImporterTest::test_imports_and_failed_import_rows_tables_exist`) supaya tidak kejadian lagi diam-diam. **Developer B: kalau nanti pakai `ExportAction`/`ImportAction` di modul manapun (Invoicing export, dll), tabel ini sudah ada — tidak perlu publish ulang.**
- [x] Struktur tabel inti sesuai `prd.md` §7 — **Update (2026-08-26):** semua tabel sudah ada — `customers`, `products`, `pallet_types`, `locations`, `inbound_orders`, `cages`, `stock_movements`, **`activity_logs`** (Developer A), `rate_cards`, `outbound_orders`, `outbound_lines`, `picks`, `billing_periods`, `invoices`, `invoice_lines` (Developer B, lihat detail per layar di bawah). **Dicentang penuh (2026-08-26)** setelah dicek ulang literal lewat `Schema::hasTable()` untuk ke-15 tabel satu-satu (bukan cuma baca daftar di sini) — semuanya `OK`, tidak ada yang hilang. **Update (2026-08-26): `activity_logs` sekarang sudah dibuat** — user diminta memilih scope (infra+hook sisi A saja / infra+hook kedua sisi / tunda dulu), **memilih infra+hook sisi A saja**. Skema persis literal `prd.md` §7 (`id, user_id, aksi, tabel, record_id, waktu`, bukan ditambah-tambahi sendiri) — `App\Models\ActivityLog` (`$timestamps = false`, kolom `waktu` bukan `created_at`), ditulis lewat `App\Services\ActivityLogger::record($aksi, $tabel, $recordId)` (satu titik masuk, `user_id` otomatis dari sesi login). Di-hook ke **write-path Developer A saja**: `Penimbangan::create()` (aksi `inbound.buat_cage`) dan `ScanPutaway::finalizePutaway()` (aksi `putaway.scan`) — **keduanya di dalam `DB::transaction()` yang sama** dengan operasi utamanya, jadi atomic (log ditulis kalau dan hanya kalau operasi utamanya juga sukses, dites eksplisit untuk kasus putaway ditolak). **Write-path Developer B (Scan Pick, Scan Gate-Out, Invoicing) BELUM di-hook** — sengaja, supaya tidak menyentuh kode B tanpa koordinasi langsung (lihat komentar di `ActivityLogger`); tinggal panggil `ActivityLogger::record(...)` di titik yang relevan begitu B (atau siapa pun, dengan koordinasi) siap menambahkannya, tidak perlu ubah service ini. 3 test baru (`ActivityLogTest`) — log tertulis benar untuk kedua aksi, DAN log TIDAK tertulis kalau putaway ditolak (assert atomicity, bukan diasumsikan). **Belum ada layar/UI untuk melihat log ini** — prd.md tidak mendaftarkan "Activity Log" sebagai salah satu dari 18 layar eksplisit, jadi tabelnya ada & terisi tapi belum ada viewer, di luar scope yang diminta sesi ini (cuma "infra + hook sisi A").
- [x] Auth + role (Admin, Supervisor, Forklift Driver, Gate/Security) + middleware akses per layar — **(2026-08-26, feature-role-access branch)** Enforcement penuh sekarang jalan, matriks persis prd.md §4 / system-flow.md §8: Supervisor semua layar + hapus data; Admin semua **kecuali** Master User & Master Tarif; Forklift Driver **HANYA** Scan Putaway+Scan Pick; Gate/Security **HANYA** Scan Gate-Out. Implementasi: `App\UserRole` jadi satu-satunya sumber kebenaran matriks (`canAccessBackOffice()`, `canManageUsersAndRates()`, `canDelete()`, `canScanPutaway()`, dst) — Policy per model (`app/Policies/*`, pakai trait `AuthorizesByRole` biar tidak duplikasi) untuk Resource, `canAccess()` di tiap custom Page untuk yang bukan Resource. Proteksi defense-in-depth juga ditambahkan ke `CageLabelController`/`InvoicePrintController` (sebelumnya cuma cek `auth`, belum cek role). **Keputusan sadar**: "hapus data" cuma disebut di baris Supervisor prd.md, jadi Admin **tidak bisa hapus** record di layar manapun — kalau ini salah baca, tinggal ubah `UserRole::canDelete()`, satu tempat saja. Dites: 8 test baru (`RoleAccessTest`) lewat HTTP request sungguhan ke tiap route (bukan cuma panggil `canAccess()` langsung), plus regresi 89 test lama tetap hijau (total 97). **Bug ketemu saat testing**: `User::factory()->create()` tidak otomatis dapat nilai default DB untuk `role` di object PHP-nya (Eloquent tidak refresh dari DB setelah insert) — 47 test lama sempat gagal total begitu policy ditambahkan, diperbaiki dengan set default eksplisit di `UserFactory` (+ state helper `->admin()`/`->supervisor()`/`->forkliftDriver()`/`->gateSecurity()` untuk test baru). **Risiko produksi yang wajib ditindaklanjuti**: akun admin awal (`cold@getcore.id`) punya `role=admin` (default kolom) — begitu perubahan ini live, akun itu KE-LOCK OUT dari Master User/Tarif dan tidak bisa naikkan role sendiri lewat UI (Master User ikut terkunci untuknya). Harus di-update manual ke `supervisor` lewat `tinker` sesaat setelah deploy, **jangan lupa** kalau reset DB/re-seed admin lagi nanti.
- [x] Komponen scan barcode HID reusable (dipakai di Putaway, Pick, Gate-Out) — **Dibuat (2026-08-24, dev-a branch):** `resources/views/components/barcode-scan-input.blade.php`, dipakai via `<x-barcode-scan-input label="..." :status="$scanStatus" :message="$scanMessage" />`. Sengaja **Blade partial biasa, bukan Livewire component tersendiri** (`$wire` di dalamnya mengacu ke Livewire component pemanggil — hindari nested-component & round-trip ganda). **Kontrak wajib**: Livewire component pemanggil (Scan Putaway/Pick/Gate-Out) harus punya method publik `scan(string $value): void`, dan dispatch event `scan-fed-back` (status: success/error) setelah selesai proses — komponen ini yang urus refocus input + bunyi feedback. Ada guard idempotency sisi klien (tolak value sama dalam <1.5 detik) tapi **itu bukan pengganti** idempotency check di server, tetap wajib diimplementasi di endpoint masing-masing. Auto-focus + refocus-after-blur untuk device yang menetap. **Belum dites di layar sungguhan** (Scan Putaway/Pick/Gate-Out belum ada) — baru dites render Blade-nya saja, verifikasi penuh menyusul begitu salah satu layar scan pertama dibangun.
- [x] State machine status cage (`PENDING → STORED → PARTIAL/PICKED → OUT`) — **(2026-08-24, dev-a branch):** Model `Cage` + `App\CageStatus` (native PHP backed enum) sudah ada, cage baru dibuat mulai di `PENDING`. Transisi `PENDING → STORED` di Scan Putaway (Developer A). **Dicentang penuh (2026-08-26)** setelah dicek ulang bahwa sisa transisinya benar-benar sudah dibangun & teruji di sisi Developer B, bukan cuma diasumsikan dari status "7 layar selesai" di bagian bawah dokumen ini — dikonfirmasi literal lewat baca kode `PartialPickService`/`GateOutService` (STORED→PARTIAL, STORED/PARTIAL→PICKED atau langsung→OUT tergantung dua busur berbeda, PICKED→OUT) DAN jalankan ulang test suite gabungan (`ScanPutawayTest`, `PartialPickServiceTest`, `ScanPickTest`, `ScanGateOutTest`): **29/29 lolos (96 assertion)**. Lifecycle penuh sekarang benar-benar terbukti jalan end-to-end, bukan cuma enum yang "siap dipakai".
- [x] Konvensi kode: format Cage ID, Code128, layout PDF dasar (A4) — **Diputuskan (2026-08-24, dev-a branch):**
  - **Cage ID**: `CG-{YYMMDD}-{urutan 4 digit, reset harian}` — formalisasi dari contoh yang sudah dipakai di `RULES.md`/`AGENTS-developer-A.md` (`CG-260819-0007`). Generator-nya akan diimplementasi bareng model `Cage` (belum ada tabelnya, jadi belum bisa generate beneran).
  - **Barcode**: Code128, isi = Cage ID persis (sesuai prd.md §6). Wrapper generator sudah jadi: `App\Services\BarcodeService` (pakai `picqer/php-barcode-generator`, sudah di-`composer require`), method `toSvg()`/`toSvgDataUri()`/`toPng()`/`toPngDataUri()` — dites, jalan. **Pakai service ini, jangan generate barcode dari nol di modul lain** (Scan Pick/Gate-Out juga boleh reuse untuk menampilkan barcode cage kalau perlu).
  - **PDF dasar**: `resources/views/pdf/layout.blade.php` (extend, isi section `title` + `content`), margin/header/kop dibaca dari `config/print.php` (bukan hardcode — lihat komentar di file itu, ini config sementara sampai ada layar setting sungguhan). Package: `barryvdh/laravel-dompdf`, sudah di-`composer require` & dites render (`%PDF-1.7` valid). Dokumen spesifik (Label Cage/Tanda Terima punya A, Surat Jalan/Invoice punya B) tinggal `@extends('pdf.layout')`.

- [x] **Bugfix infra testing (2026-08-26, Developer B):** `phpunit.xml` belum override `APP_URL` — otomatis warisan `/cold-storage` dari `.env` (dipakai `AppServiceProvider` untuk deployment subpath, lihat item konvensi kode di atas). Laravel sendiri pakai `url()` untuk build URI di helper testing (`$this->get('/')`, dan transitif di `Livewire::test()` untuk full-page component), jadi prefix itu ikut ke-inject ke SEMUA request test. Efeknya: **`php artisan test` fresh gagal total (23 dari 27 test merah)** — bukan bug di kode manapun, murni salah konfigurasi testing environment. Ditemukan & diverifikasi saat Developer B jalankan full suite sebelum mulai kerja (bukan cuma percaya centang di dokumen ini). Fix: `<env name="APP_URL" value="http://localhost"/>` ditambahkan ke `phpunit.xml`. Setelah fix: **27/27 test lolos (146 assertion)** — mengonfirmasi klaim testing Developer A di atas memang valid, bukan cuma ditulis. **Siapa pun yang bikin test baru**: kalau tiba-tiba dapat 404/null aneh di `Livewire::test()`/`$this->get()` yang harusnya jalan, cek dulu apakah `phpunit.xml` di working copy kamu sudah punya baris ini sebelum curiga ke tempat lain.

### Infrastruktur & Deployment (di luar 18 layar, tapi prasyarat kerja semua orang)

- [x] Admin user pertama dibuat — **Catatan (2026-08-24):** `cold@getcore.id`, via `php artisan make:filament-user`. Ini **bukan** Master User (layar 8) — itu masih di bawah, punya Developer B.
- [x] Live di `https://intern.getcore.id/cold-storage` — nginx reverse-proxy (path prefix, full passthrough — bukan strip) + app jalan via `php artisan serve` di-manage pm2 (`cold-storage`, port 8020).
- [x] CI/CD GitHub Actions (`.github/workflows/deploy.yml`) — push/merge ke `main` otomatis: test → SSH ke server → `composer install` → `migrate --force` → restart pm2 → health check. Deploy key terpisah dari key personal, secrets di GitHub Actions repo `Getcore-ID/cold-storage`.
- [x] Server-side notes yang wajib diketahui siapa pun yang deploy/edit infra lagi:
  - PHP built-in server (`php artisan serve`) salah deteksi base URL untuk app yang di-reverse-proxy di bawah subpath → sudah di-fix di `public/index.php` (force `SCRIPT_NAME`). **Jangan dihapus** kalau tidak paham kenapa itu ada di sana.
  - Livewire generate URL script/update-nya sendiri tanpa lewat helper `url()` Laravel — override-nya ada di `app/Providers/AppServiceProvider.php`. Kalau nanti pakai fitur Livewire file upload/preview (`livewire/upload-file`, `livewire/preview-file/{filename}`), route itu **belum** di-override untuk subpath — akan 404 sampai ditambahkan serupa.
  - Symlink `public/cold-storage → .` wajib ada supaya asset statis ke-serve lewat prefix URL — dibuat otomatis tiap deploy oleh `deploy/scripts/deploy.sh`, tidak di-commit ke git (lihat `.gitignore`).
  - **Bugfix produksi nyata (2026-08-26, dev-b branch):** `routes/web.php` (`cages.label` milik Developer A, sudah live di `main`) didaftarkan **tanpa** prefix subpath — **dikonfirmasi 404 sungguhan** di `https://intern.getcore.id/cold-storage/cages/1/label` saat ditemukan, bukan spekulasi. Sebabnya: nginx production meneruskan path `/cold-storage/...` apa adanya (lihat poin di atas), tapi route biasa (`Route::get`, beda dari Filament panel yang path-nya di-hardcode di `AdminPanelProvider`, dan beda dari Livewire yang di-override manual) tidak otomatis ikut ter-prefix. **Test tidak menangkap ini** karena `phpunit.xml` sengaja pakai `APP_URL` bare root (lihat bugfix testing di atas) — cakupan test dan realita subpath production jadi dua hal terpisah untuk jenis route ini. Fix: `routes/web.php` sekarang bungkus semua route selain `/` dengan `Route::prefix($basePath)` yang dihitung sama seperti `AppServiceProvider`. **Kalau nanti nambah route biasa baru di `web.php`, taruh di dalam group itu**, jangan di luar — kalau tidak, ulang lagi 404 yang sama di production walau test hijau.
  - **⚠️ `/home/faisal/cold-storage` adalah working copy git BIASA yang JUGA jadi direktori yang dibaca pm2 (`cold-storage` process) untuk serve production** — bukan dua tempat terpisah. **Kalau kerja di branch fitur (`git checkout dev-b` dsb) di direktori ini, production langsung ikut menyajikan kode branch itu selama HEAD di sana** — dikonfirmasi sungguhan terjadi (2026-08-26): sesi kerja Developer B sempat `git checkout dev-b` cukup lama di sini untuk membangun 7 layar, artinya production sempat menyajikan kode `dev-b` yang belum direview, bukan `main`, tanpa ada yang sadar sampai mau push ke branch. Situs tetap hidup (kebetulan tidak ada perubahan yang bikin crash), tapi ini murni keberuntungan, bukan jaminan. **Sebelum keluar dari sesi kerja, WAJIB pastikan `git branch --show-current` di direktori ini kembali ke `main`** (dan `git pull` biar sinkron) — jangan tinggalkan di branch fitur. Perbaikan struktural (working copy dev terpisah dari yang di-serve pm2) belum dilakukan — kalau mau benar-benar aman, `APP_DIR` di `deploy/scripts/deploy.sh`/pm2 sebaiknya jadi clone terpisah dari yang dipakai untuk eksplorasi/dev interaktif, bukan direktori yang sama.

---

## Developer A — Barang Masuk & Lokasi

Acuan: `AGENTS-developer-A.md`. Kerja paralel dengan Developer B di branch `dev-a` (belum di-merge ke `main`).

| # | Layar | Status | Catatan |
|---|---|---|---|
| 3 | Master Customer | [x] | **(2026-08-24)** Model+migration+`CustomerResource` jalan, CRUD teruji (create/read/relasi/delete via tinker terhadap Neon). |
| 4 | Master Produk | [x] | **(2026-08-24)** Model+migration+`ProductResource` jalan, relasi `belongsTo(Customer)` teruji, unique index `(customer_id, kode)`. |
| 5 | Master Jenis Palet | [x] | **(2026-08-24)** Model+migration+`PalletTypeResource` jalan, `tare_kg` teruji — dipakai `LocationSuggestionService`/penimbangan nanti untuk auto-deduct. |
| 6 | Master Lokasi (+ import CSV) | [x] | **(2026-08-24)** Model+migration+`LocationResource` jalan & teruji (default kapasitas=1, status=aktif, badge warna). `LocationImporter` (`make:filament-importer`, bukan `make:filament-import` — command lama tidak ada di Filament 3.3.54) wired ke `ImportAction`, upsert by `kode`. **Update (2026-08-24, chunk Laporan)**: sempat diam-diam gagal total karena tabel `imports` belum ada (lihat bugfix Fase 0 di atas) — sekarang sudah fix & ada test (`LocationImporterTest`, 3 test lolos, cover upsert-by-kode & create-baru lewat `Importer::__invoke()`). |
| 9 | Inbound Order (list + form) | [x] | **(2026-08-24)** Model+migration+`InboundOrderResource` jalan. `no` auto-generate format `IN-{YYMMDD}-{4 digit harian}` (`InboundOrder::booted()`), tidak ada di form create. Status order: draft/proses/selesai (bukan status cage) — asumsi sendiri, tidak ada di prd.md secara eksplisit, ditandai kalau perlu direvisi. |
| 10 | Layar Penimbangan & Buat Cage | [x] | **(2026-08-24)** Custom Filament page `App\Filament\Pages\Penimbangan`. Auto-deduct tare via `TareCalculatorService` (net = gross − tare, preview live di form). Cage ID via `CageIdGenerator` (format `CG-{YYMMDD}-{4 digit harian}`, disepakati Fase 0), retry-on-collision 3x kalau race condition kena unique constraint. Satu cage = satu SKU + satu lot dipaksa lewat bentuk form (satu product_id + satu lot_no per submit) — SKU juga difilter ke customer milik Inbound Order yang dipilih + divalidasi ulang di server. Tulis `stock_movements` tipe IN sesuai kontrak §5/§7. **Tambahan di luar skema ringkas prd.md §7**: kolom `stock_status` (Normal/Hold/Damaged) di `cages` — diminta prd.md §5.2.2 & §5.5 tapi tidak tercantum di §7, field terpisah dari `status` lifecycle (bukan pelanggaran RULES.md §7). **Update (2026-08-24, recheck)**: sempat ada bug nyata yang lolos dari verifikasi pertama — `Select::make('pallet_type_id')->relationship('palletType','nama')` crash (`isRelation() on null`) begitu benar-benar di-render lewat Livewire, karena halaman ini custom Page tanpa Eloquent record terikat (beda dari Filament Resource biasa yang punya record kosong otomatis). Ketauan karena verifikasi awal cuma lewat tinker (bypass form Filament sepenuhnya), bukan lewat form sungguhan. Sudah diperbaiki (ganti ke `->options(fn () => PalletType::pluck(...))`), dan sekarang **dites lewat form Livewire sungguhan** (`PenimbanganTest`, 70 assertion) yang secara literal membuktikan acceptance item §12 #1 & #2: 1 Inbound Order → generate 20 cage unik, 2 jenis palet berbeda dengan auto-deduct tare yang benar untuk masing-masing. |
| 11 | Cetak Label Cage | [x] | **(2026-08-24)** `CageLabelController@show` (route `cages.label`, auth-protected) + `resources/views/pdf/label-cage.blade.php` — sticker (default 100mm×60mm, **belum final**, urusan pengadaan label fisik per prd.md §6.3), isi Code128 (via `BarcodeService`) + Cage ID + SKU + tgl masuk sesuai prd.md §5.7. Tombol "Cetak Label" muncul di tabel "Cage Dibuat Sesi Ini" pada layar Penimbangan. **Update (2026-08-24, recheck)**: ukuran & margin sticker sempat **hardcode langsung di CSS Blade** (`@page { size: 100mm 60mm; margin: 3mm; }`) — pelanggaran nyata AGENTS-developer-A.md §6 ("jangan hardcode margin... di layout cetak"), lolos dari verifikasi pertama karena cuma dicek "render jadi PDF valid", bukan dicek isi/sumber nilainya. Sudah diperbaiki: dipindah ke `config('print.label.*')` (config baru, bukan hardcode), dipakai bareng oleh CSS `@page` di Blade DAN `setPaper()` di controller (sebelumnya dua tempat itu masing-masing hardcode angka berbeda satuan yang berpotensi tidak sinkron). Sekarang dites end-to-end lewat HTTP request sungguhan (bukan cuma tinker) di `PenimbanganTest`, assert response PDF valid. **⚠️ Update (2026-08-27) — deviasi sadar dari prd.md §6, atas permintaan eksplisit pemilik proyek**: layout dirombak total meniru referensi label pengiriman (foto dikirim pemilik) — simbologi diganti dari **Code128 ke QR** (`App\Services\BarcodeService::toQrSvg()`/`toQrPng()`, pakai `endroid/qr-code`, method Code128 lama **tidak dihapus**, tetap ada untuk siapa pun yang masih pakai), field ditata dengan badge label hitam + hierarki info (Customer+alamat, Produk/SKU, Lot, **"Cage ke- N/Total"** — posisi cage di antara cage lain dari Inbound Order yang sama, dihitung via `Cage::positionAmongInboundSiblings()`, bukan kolom baru di skema, Berat Bersih, Jumlah Dus, Tanggal Masuk). **Implikasi hardware yang wajib diketahui sebelum beli alat scan gudang**: prd.md §6 literal minta Code128 karena kompatibel scanner HID 1D biasa; QR **butuh scanner HID model 2D imager** (bukan semua handheld scanner gudang bisa baca QR) — kalau alat yang dibeli nanti cuma 1D, label baru ini TIDAK akan bisa discan di Scan Putaway/Pick/Gate-Out. Ini keputusan sadar pemilik proyek, bukan lolos tanpa disadari. Diuji: 12 test baru (`BarcodeServiceTest` 4 test — SVG/PNG valid, dua value beda hasilkan gambar beda; `CageLabelControllerTest` 4 test — PDF valid, tidak crash kalau alamat customer kosong, hitungan posisi cage benar untuk 3 skenario). Full suite 150/150. Preview PDF (data cage sungguhan) dikirim ke pemilik untuk approve sebelum deploy.

**🐛 Bug nyata ketemu & diperbaiki (2026-08-27) — lolos dari 12 test di atas, ketauan lewat verifikasi visual sungguhan (render PDF ke PNG pakai PyMuPDF, bukan cuma cek "PDF valid"):** layout awal pakai `<table>` bersarang di dalam `<td>` untuk band bawah (Cage ke-N, Berat Bersih, dst) — dompdf diam-diam **memecah konten itu ke HALAMAN KEDUA** yang tidak akan pernah ke-print di sticker fisik (printer label cuma cetak page 1). Semua 12 test lolos karena cuma assert `response->assertOk()` + Content-Type, tidak pernah cek jumlah halaman/isi tiap halaman. Diperbaiki bertahap, tiap langkah diverifikasi visual ulang (bukan diasumsikan dari teori CSS):
1. Nested `<table>` diganti ke `<div>` biasa (`display:inline-block` untuk band bawah) — hilangkan pemicu paginasi.
2. Ternyata teks bebas-panjang (nama customer/produk) masih bisa bikin 2 halaman kalau ke-wrap ke baris ekstra sebelum ke-Str::limit() — dompdf tidak clip overflow vertikal seperti browser, dia paginate. `table-layout:fixed` sempat dicoba untuk mengunci lebar kolom, tapi malah merusak posisi kolom QR di dompdf (kolom QR ikut melebar tidak terduga) — didrop.
3. Solusi akhir: **struktur 2 kolom pakai `float:left` (bukan `<table>` sama sekali)** + `Str::limit()` dengan batas karakter yang KONSERVATIF (bukan cuma "muat secara teori"), divalidasi empiris dengan data super panjang (nama customer/produk >60 karakter) sampai benar-benar terbukti tetap 1 halaman & tidak overflow keluar batas sticker.

Regresi ditambahkan: `CageLabelControllerTest::test_label_pdf_is_exactly_one_page_not_split_across_pages` — assert literal `$pdf->getDomPDF()->getCanvas()->get_page_count() === 1` pakai data yang SEBELUMNYA terbukti memicu 2 halaman (bukan cuma data pendek yang kebetulan muat). Full suite setelah fix: **151/151**. Preview final (data normal + data ekstrem) dikirim & dicek visual sebelum lanjut.

**Update (2026-08-27) — layout dirombak lagi supaya "mirip banget" dengan referensi (permintaan eksplisit pemilik):** ditambah garis pembatas vertikal antara QR & info customer, garis horizontal solid pemisah band atas/bawah, badge "CAGE" + angka besar (analog "PACKAGE 03/05" di referensi), garis vertikal kedua di band bawah, dan 3 baris **ikon + label** (Berat Bersih/Jumlah Dus/Masuk — analog FLEET/PACKED BY/PACKED AT di referensi, tapi field yang relevan untuk cage inbound, bukan dikarang). **Yang sengaja TIDAK ditiru**: logo "AB FRESH" di pojok kanan atas referensi itu branding perusahaan lain — diganti `config('print.company.name')` milik kita sendiri. Ikon digambar sendiri sebagai SVG generik (pin lokasi, kotak, kalender, lingkaran) — bukan aset dari icon library manapun.

**Kendala teknis tambahan yang ketemu & diperbaiki** (lagi-lagi ketauan lewat render visual, bukan teori): ikon inline `<svg>` langsung di HTML **tidak konsisten dirender dompdf** (hilang total tanpa error) — diganti ke `<img src="data:image/svg+xml;base64,...">`, pola yang sama persis dengan QR code (sudah terbukti reliable). Perubahan struktur ini sempat bikin regresi 2-halaman muncul lagi (ketauan test `test_label_pdf_is_exactly_one_page_not_split_across_pages` gagal sebelum sempat dikirim ke pemilik) — diperbaiki dengan memperkecil spacing/font band bawah. Full suite setelah semua perubahan ini: **151/151**, termasuk ulang uji data ekstrem (nama customer/produk >60 karakter) tetap 1 halaman.

**Update (2026-08-27) — iterasi visual lanjutan bareng pemilik**: sebelum diterapkan ke label produksi, pemilik minta dibuatkan **HTML mockup terpisah** (`bukan bagian dari codebase, cuma file scratch lokal`) yang meniru foto referensi APA ADANYA (termasuk teks "AB FRESH" & data contoh) supaya struktur CSS/proporsi bisa dicocokkan dulu sebelum diadaptasi — berhasil dirender & di-screenshot sendiri secara lokal (baru bisa dilakukan setelah `apt-get download` + ekstrak manual beberapa shared library Chromium headless yang hilang, tanpa akses root/sudo). Setelah pemilik approve lewat beberapa putaran revisi visual (angka "CAGE ke-" digedein, nama customer & alamat digedein + kurangi spasi kosong, konfirmasi garis putus-putus pemisah nama/alamat), hasil akhirnya **diterapkan ke `label-cage.blade.php` produksi** (bukan file mockup-nya) — customer-name 10px→12px, alamat 7px→8px, separator solid dikembalikan ke dotted (persis referensi), `Str::limit()` dikencangkan lagi mengimbangi font lebih besar. Full suite tetap **151/151**, diuji ulang dengan data ekstrem tetap 1 halaman.

**Update (2026-08-28) — font PDF ternyata beda jauh dari mockup, ketauan langsung oleh pemilik ("kok pake yang lama?")**: pemilik bandingkan hasil live vs mockup HTML dan sadar PDF produksi masih pakai DejaVu Sans Bold (font bawaan dompdf), bukan "Anton" (font bold-condensed yang dipakai mockup, dan yang bikin mockup keliatan "premium"/mirip referensi) — dompdf **tidak bisa akses Google Fonts** seperti browser biasa, jadi CSS `font-family: 'Anton'` diam-diam fallback ke DejaVu Sans tanpa error, lolos dari cek sebelumnya karena tidak pernah dibandingkan visual head-to-head. Diperbaiki dengan cara yang benar (bukan workaround): font Anton (Google Font, lisensi OFL — bebas dipakai/didistribusikan ulang, lisensinya ikut disertakan `resources/fonts/Anton-OFL.txt`) diunduh ke `resources/fonts/Anton-Regular.ttf`, didaftarkan ke dompdf via `Dompdf::getFontMetrics()->registerFont()` di `CageLabelController` sebelum render (idempotent, aman dipanggil tiap request — dompdf skip kalau sudah terdaftar). `storage/fonts/` (lokasi cache font dompdf) ditambah `.gitignore` standar Laravel supaya direktorinya ke-track git & otomatis ada setelah deploy. Ukuran font Anton untuk customer-name & angka besar "CAGE ke-" dinaikkan (12px→15px, 25px→25px) lalu di-tuning ulang beberapa kali (verifikasi visual + `Str::limit()`/spacing dikencangkan) sampai tetap 1 halaman baik data normal maupun ekstrem. **Regresi test disesuaikan**: `test_label_pdf_is_exactly_one_page_not_split_across_pages` awalnya gagal setelah perubahan ini karena test-nya sendiri tidak mendaftarkan font Anton sebelum render (beda dari alur controller sungguhan) — diperbaiki supaya test mendaftarkan font yang sama persis, biar test benar-benar merepresentasikan perilaku production, bukan skenario font-fallback yang tidak pernah terjadi di production. Full suite: **151/151**. Diverifikasi live di Chrome — font Anton benar-benar tampil (bukan DejaVu Sans), 1 halaman.

**Update (2026-08-28) — proporsi masih dianggap kekecilan dibanding mockup ("hasilnya beda banget")**: pemilik minta konfirmasi spesifik — bukan salah elemen, murni proporsi/skala terlalu kecil dibanding mockup yang bold & lega. Perbaikan: baris Produk+Lot digabung jadi satu baris (hemat 1 baris tinggi), ruang yang didapat dipakai naikkan customer-name (16px→22px) dan angka besar "CAGE ke-" (38px→40px). **Batas keras dompdf ditemukan empiris**: di atas ~41px, blok angka besar (`.cage-stat`) beserta kolom info-rows di sebelahnya **hilang total tanpa error** (bukan overflow/terpotong, benar-benar tidak dirender di halaman manapun yang terlihat — ternyata pindah ke page 2, dikonfirmasi cek `get_page_count()`), dicoba 42/44/50px semua gagal, baru stabil lagi di 40px. Slash "/" juga dibikin lurus (bukan skew miring) atas permintaan eksplisit — skew sebelumnya bikin "1/1" terkesan kepotong 2 baris. Full suite: 151/151, diuji ulang data ekstrem + angka 2 digit ("20/20") tetap 1 halaman & tidak nabrak batas kolom. **Disetujui pemilik untuk commit (2026-08-28).** |
| 12 | Layar Scan Putaway (mobile) | [x] | **(2026-08-24)** Custom Filament page `App\Filament\Pages\ScanPutaway`, pakai `<x-barcode-scan-input>` shared (satu input dipakai bergantian: scan cage dulu, lalu scan lokasi — step disimpan di properti `$step`). `LocationSuggestionService` baru dibuat di chunk ini (lokasi kosong terdekat = urutan kanonik chamber→baris→level, **bukan** jarak fisik sungguhan — skema `locations` tidak punya koordinat, lihat komentar di service; kelompokkan per customer+SKU kalau ada cage lain dari kombinasi sama). Alasan **wajib** kalau lokasi aktual ≠ saran (radio: lokasi penuh/rusak/lainnya), tidak bisa disimpan tanpa itu — dites eksplisit. Idempotency: `lockForUpdate()` di kedua row (cage & lokasi) dalam transaction, cage yang sudah bukan PENDING ditolak (bukan diproses ulang diam-diam) — ini yang jadi guard utama terhadap scan dobel, bukan cuma guard client di komponen shared. Kapasitas lokasi dicek ulang di server saat commit (bukan cuma waktu scan awal), jadi race dua driver scan lokasi sama nyaris bersamaan tetap aman. **Dites penuh** — `tests/Feature/ScanPutawayTest.php` (7 test: sukses langsung, wajib-alasan, reason kosong ditolak, override dengan alasan, barcode tidak ditemukan, double-scan cage yang sudah STORED ditolak, lokasi penuh ditolak), semua lolos. **Belum diuji lewat UI Livewire sungguhan di browser** (baru via Livewire::test() otomatis). |

**Update (2026-08-26): keduanya sekarang punya draft awal** — user diberi 3 pilihan eksplisit (kirim referensi fisik / buatkan draft generik boleh direvisi / biarkan blocked) dan **memilih draft generik**. Ini BUKAN "selesai" — ditandai DRAFT di banyak tempat sekaligus (komentar kode, banner kuning di UI Filament, banner merah-kuning literal DI DALAM PDF yang dicetak) supaya tidak ada yang salah kira sudah final:
- **Cetak Tanda Terima**: `InboundReceiptController` (route `inbound-orders.receipt`, pola sama `cages.label`/`invoices.print` — auth + role `canAccessBackOffice()` sebagai defense-in-depth). Tombol "Cetak Tanda Terima" di list `InboundOrderResource`. Isi PDF: header order (No. Tanda Terima, No. Inbound, tanggal, customer, supplier, container/ASN), tabel cage (Cage ID, produk, lot, expiry, jml dus, berat kotor/bersih, kondisi), 3 kolom tanda tangan (Diserahkan/Diperiksa/Diterima). Isinya berdasarkan pengetahuan umum tanda terima gudang cold storage, **BUKAN salinan form fisik pemilik yang sesungguhnya** (form itu belum pernah dilihat).
- **Laporan Inbound**: `App\Filament\Pages\LaporanInbound` — prd.md cuma bilang "Per periode / per order" tanpa daftar kolom (beda dari Stock by Location yang eksplisit), jadi interpretasi yang dipakai: satu baris = satu Inbound Order (kolom No. Order, Customer, Supplier, Tanggal, Container, ASN, Status, Jml Cage, Total Dus, Total Berat), filter customer/status/tanggal (memenuhi "per periode"), Export Excel+PDF. **Kalau interpretasinya salah, gampang diubah** — cuma satu file page + satu exporter, tidak ada dependency lain.

**Ditemukan sekalian (bug pre-existing, bukan diperbaiki di sini)**: middleware `auth` polos di `routes/web.php` (dipakai `cages.label`/`invoices.print`/rute baru ini) coba redirect ke route bernama `login` yang **tidak pernah didaftarkan** di app ini (cuma ada `filament.admin.auth.login`) — guest yang akses rute-rute itu dapat 500 mentah, bukan redirect bersih ke login. Bukan lubang keamanan (tetap tidak bisa akses kontennya), tapi UX jelek. Di luar scope kerjaan ini untuk diperbaiki (bukan cuma soal controller baru, mempengaruhi rute lain yang sudah live).

Diuji: 8 test baru (`InboundReceiptControllerTest`, `LaporanInboundTest`, `InboundOrderResourceListTest`) — role gating cetak, agregasi jml cage/dus/berat per order benar, filter customer/tanggal, PDF & Excel export (termasuk job-benar-benar-selesai), list page tidak crash gara-gara action baru. Full suite 137/137. **Diverifikasi live setelah deploy (PR #19)**: Laporan Inbound render bersih dengan banner DRAFT terlihat jelas + data cocok (8 order, total 168 dus/976 kg — sesuai data demo). Klik "Cetak Tanda Terima" → PDF beneran ter-generate, banner DRAFT sama-sama tampak jelas DI DALAM PDF-nya sendiri (bukan cuma di UI), data cage benar (CG-260826-0001, Ayam Fillet Beku, 25 dus, berat kotor/bersih cocok).

---

## 🐛 Bugfix dari uji coba manual di browser (test-dev-a.md, 2026-08-26)

Setelah recheck di atas, dilakukan satu putaran uji coba manual sungguhan lewat browser (`intern.getcore.id`, dicatat detail per skenario di `test-dev-a.md`) — bukan `Livewire::test()` lagi, tapi klik langsung seperti user asli. Ketemu 2 bug produksi baru, **keduanya sudah diperbaiki**:

1. **Export Excel Laporan macet permanen** — ternyata **2 lapis bug bertumpuk**, ketemu satu-satu lewat verifikasi live setelah tiap fix:
   - **Lapis 1**: `QUEUE_CONNECTION=database` di production, tapi tidak ada proses queue worker yang jalan sama sekali. Job export nyangkut selamanya di tabel `jobs`. **Fix**: `deploy/scripts/deploy.sh` start/restart proses pm2 kedua (`cold-storage-queue`, `php artisan queue:work --max-time=3600`) tiap deploy, idempotent (`pm2 describe` dulu). **Sudah live & terverifikasi bekerja** (PR #10) — job yang tadinya nyangkut permanen sekarang benar-benar diproses.
   - **Lapis 2 (baru ketahuan setelah lapis 1 live)**: job yang diproses ternyata **gagal** — `relation "notifications" does not exist`. `Filament\Actions\Exports\Jobs\ExportCompletion` (vendor) kirim notifikasi selesai lewat `->sendToDatabase()` kalau queue connection BUKAN `sync` (production pakai `database`) — butuh tabel `notifications` yang **tidak pernah ada** (migrasi bawaan Laravel `notifications:table` tidak pernah dijalankan). Testing tidak pernah menyentuh cabang kode ini karena `phpunit.xml` pakai `QUEUE_CONNECTION=sync`, yang lewat cabang kode LAIN (flash notification, tidak butuh tabel). Pola identik dengan bug `imports`/`exports`/`failed_import_rows` di Fase 0. **Fix**: migrasi baru `2026_08_26_045005_create_notifications_table.php`. Test regresi baru (`LaporanStockByLocationTest::test_export_excel_job_actually_completes_and_notifies_user`) sengaja override `queue.default=database` di dalam test + jalankan `queue:work` manual supaya benar-benar menembus code path production, bukan cabang `sync` yang menyamarkan bug ini — dikonfirmasi gagal tanpa migrasi, lolos dengan migrasi. Dideploy via PR #11, terverifikasi live lewat klik Export Excel sungguhan di browser + cek tinker: job selesai sukses, baris `notifications` benar ada dengan action "Download .xlsx".
   - **Lapis 3 (baru ketahuan setelah cek apakah notifikasi lapis 2 benar-benar kelihatan di UI)**: **tidak ada bell icon notifikasi sama sekali** di panel admin. `AdminPanelProvider.php` tidak pernah memanggil `->databaseNotifications()` — tanpa itu Filament tidak merender komponen notifikasi database sama sekali, walau barisnya sudah benar tersimpan. User klik export, job sukses, tapi **tidak ada cara apa pun di UI untuk tahu atau dapat link download-nya**. **Fix**: tambah `->databaseNotifications()` (satu baris, aditif, dipakai default polling 30 detik Filament) di `app/Providers/Filament/AdminPanelProvider.php` — file shared (bukan cuma layar A), menguntungkan fitur export apa pun juga di sisi B. Test baru `AdminPanelNotificationsTest`, dikonfirmasi gagal tanpa baris itu (reproduce via `git stash`) dan lolos dengan baris itu. Dideploy, terverifikasi live: bell icon 🔔 muncul, klik → notifikasi "Export completed" dengan tombol "Download .xlsx" tampil persis seperti yang user asli akan lihat. (Sempat lihat 500 di seluruh panel tepat setelah deploy — dikonfirmasi transient/pola sama seperti "403 transient" #9, bukan regresi kode, karena reload & trigger manual berikutnya semua normal.)
   - **Lapis 4 (baru ketahuan setelah benar-benar KLIK "Download .xlsx", bukan cuma lihat notifikasinya)**: link download **404 Not Found** — URL yang dihasilkan hilang prefix `/cold-storage` (`https://intern.getcore.id/filament/exports/3/download...` alih-alih `.../cold-storage/filament/exports/...`). Root cause: rute `filament.exports.download`/`filament.imports.failed-rows.download` didaftarkan `Filament\Actions\ActionsServiceProvider` sebagai rute PACKAGE GLOBAL berprefix polos `"filament"` (`config('filament.system_route_prefix')`), sama sekali di luar grup `path('cold-storage/admin')` Panel — beda dari rute Panel biasa yang otomatis kebawa prefix. Pola sama seperti catatan lama soal Livewire butuh override manual serupa (lihat `AppServiceProvider`). **Fix**: `AppServiceProvider::register()` (BUKAN `boot()` — config ini dibaca apa adanya, bukan lazy, saat `ActionsServiceProvider::boot()` mendaftarkan rutenya; semua provider selesai `register()` sebelum satu pun mulai `boot()`, jadi taruh di sini aman terhadap urutan provider) set `config(['filament.system_route_prefix' => $basePath.'/filament'])`. Dikonfirmasi manual lewat `APP_URL=.../cold-storage php artisan route:list` (rute berubah dari `filament/exports/...` jadi `cold-storage/filament/exports/...`). Test baru `AppServiceProviderUrlSubpathTest` (2 test) — manggil `AppServiceProvider::register()` langsung karena `phpunit.xml` override `APP_URL` tanpa subpath untuk alasan lain yang sudah ada, jadi skenario ini tidak pernah tersentuh test HTTP biasa.

   Full suite setelah keempat lapis: **33/33 lolos**. Dideploy, diverifikasi final: klik "Download .xlsx" sungguhan 2x (export #4 dan #5 terpisah) — pola tab-terbuka-lalu-otomatis-tertutup, standar browser untuk file attachment yang berhasil ke-download. **Item #12 (Export Excel) resmi tuntas 100%** — 4 lapis bug, semua ditemukan & diperbaiki lewat verifikasi end-to-end sungguhan, bukan cuma cek status di database.

   **Pelajaran debugging**: tinker lokal terhubung ke Neon (DB) yang sama dengan production, tapi **storage file TIDAK shared** — cek `Storage::disk('local')->exists(...)` lewat tinker lokal untuk file export production akan SELALU bilang "tidak ada" (karena mengecek disk mesin developer, bukan disk server), jangan disalahartikan sebagai bug.
2. **Delete Master Data yang masih dipakai FK restrict → 500 error mentah** — constraint-nya sendiri benar (tidak ada data loss, sudah diverifikasi lewat tinker), tapi Filament `DeleteAction`/`DeleteBulkAction` default tidak menangkap `QueryException`-nya, jadi admin lihat halaman 500 generik alih-alih pesan yang jelas. **Fix**: `app/Filament/Support/GuardedDelete.php` (helper baru, dipakai di `CustomerResource`, `ProductResource`, `PalletTypeResource`, `LocationResource`, `InboundOrderResource` — kelima Master Data/Inbound resource Developer A) — bungkus delete dengan try/catch, tangkap `QueryException` khusus FK violation (SQLSTATE 23503 Postgres, fallback cocokkan pesan case-insensitive untuk MySQL/SQLite), tampilkan notifikasi Filament yang manusiawi + `$action->halt()` (bukan redirect seolah berhasil). Ada test regresi (`tests/Feature/GuardedDeleteTest.php`, 2 test: delete diblokir FK → notifikasi bukan 500 + data tetap ada; delete tanpa referensi lain tetap berhasil normal).

Full test suite: **29/29 lolos** setelah kedua fix ini (`php artisan test`).

---

## 🔍 Recheck Menyeluruh (2026-08-24) — Temuan & Perbaikan

User eksplisit minta di-cek ulang apakah sisi Developer A benar-benar lengkap. Hasil cross-check kode aktual (bukan cuma baca ulang catatan di atas) terhadap `AGENTS-developer-A.md` §4/§6/§12 poin per poin, dengan menambah test yang benar-benar menembus lapisan Livewire/Filament (bukan cuma tinker/Eloquent langsung seperti sebelumnya). Ketemu 2 bug nyata + 1 gap dokumentasi:

1. **Bug**: `pallet_type_id` Select di Penimbangan crash kalau di-render sungguhan (`->relationship()` butuh Eloquent record yang tidak ada di custom Page). **Diperbaiki.**
2. **Bug**: margin/ukuran label cage hardcode di Blade, melanggar §6 eksplisit. **Diperbaiki**, dipindah ke `config('print.label.*')`.
3. **Gap dokumentasi**: "Laporan Inbound" (bagian dari §4.9) belum pernah disebut sebagai item terpisah dari Tanda Terima — sekarang eksplisit ditandai blocked juga (lihat di atas).

Kenapa bug #1 & #2 lolos dari verifikasi awal: verifikasi sebelumnya andalkan tinker (manggil Service/Model langsung) untuk business logic, dan render PDF manual untuk cetak — keduanya **melewati lapisan form Filament/Livewire yang sesungguhnya dipakai user**. Setelah recheck ini, ditambahkan test yang benar-benar men-drive form lewat `Livewire::test(...)->fillForm([...])->call(...)` untuk: Penimbangan (termasuk skenario literal §12 #1 dan #2 — 20 cage, 2 jenis palet), dan create form Customer/PalletType/Location/Product/InboundOrder yang sebelumnya juga cuma pernah dites lewat Eloquent langsung.

**Status jujur acceptance checklist §12 sekarang:**
- [x] Input inbound 1 container → generate 20 cage → cetak label — **dibuktikan literal** oleh `PenimbanganTest`, bukan diasumsikan.
- [x] Auto-deduct tare 2 jenis palet — **dibuktikan literal** di test yang sama.
- [x] Scan putaway dari perangkat di area gudang → lokasi terupdate — **Update (2026-08-26, lihat `test-dev-a.md` #5/#6/#9/#10/#11)**: sekarang **sudah** dites lewat browser sungguhan di `intern.getcore.id` (bukan cuma `Livewire::test()`) — match langsung, mismatch+alasan wajib, lokasi penuh ditolak, saran lokasi mengelompok per customer+SKU, idempotency scan dobel — semua dikonfirmasi jalan. Baris ini sebelumnya `[~]` (2026-08-24), dicentang penuh sekarang karena buktinya sudah ada, bukan diasumsikan.
- [ ] Laporan Stock by Location sama isinya dengan hitungan fisik — **tidak bisa diverifikasi sama sekali sampai ada data gudang fisik sungguhan**; kolom & logic sudah sesuai prd.md §5.5 tapi ini bukan klaim "sudah sama dengan fisik", itu klaim yang cuma bisa dibuktikan pas go-live.
- [ ] Cetak Tanda Terima sesuai form fisik — blocked, belum ada referensi.

**Kesimpulan (update 2026-08-26)**: dari 5 acceptance item di §12, sekarang **3 sudah dicentang penuh dengan bukti nyata** (input inbound→cage→label, auto-deduct tare, Scan Putaway lewat browser sungguhan). Sisa 2 item masih tidak bisa diklaim selesai: (b) data & laporan fisik sungguhan untuk validasi Stock by Location, (c) referensi form fisik untuk Tanda Terima & Laporan Inbound. Ini bukan kode yang kurang — keduanya butuh input dari luar (data operasional/dokumen fisik) yang belum tersedia di tahap ini, bukan sesuatu yang bisa dikerjakan lebih lanjut tanpa itu.

**✅ Review #1 (2026-08-31) — perbaikan sisi Developer A, semua sudah dites:** Bos user mengirim `Review1_ColdStorage.pdf` (review eksternal atas aplikasi live, 31 Agustus 2026, mengacu Spek v1.2). Dari 28 temuan di review itu, dipetakan mana yang murni modul A (lihat `pembagian-tugas.md` §3) lalu dicek satu-satu ke kode sungguhan sebelum dieksekusi (2 dari 8 dugaan awal ternyata BUKAN bug A, lihat catatan di bawah). Full suite: **177/177 lolos (643 assertion)** setelah semua perubahan berikut.

1. **D-1 — `pallet_denomination` di Master Produk**: field ini memang belum ada sama sekali (bukan cuma belum ditampilkan) — Laporan Stock by Location & export-nya salah ambil dari `palletType.nama` (nama jenis palet, mis. "Pallet Kayu Standar"), padahal prd.md §8.1 minta angka standar dus/palet dari master produk. Ditambah kolom baru (`products.pallet_denomination`, nullable integer), field form + kolom tabel di `ProductResource`, sumber kolom di `LaporanStockByLocation`/`CageExporter`/PDF-nya dialihkan ke `product.pallet_denomination`. Data demo diisi juga (terkait D-2). Test baru: `ProductResourceCreateTest`, `LaporanStockByLocationTest`.
2. **D-6 — Status Lokasi kosong/terisi/blocked**: Master Lokasi dulu cuma tampilkan "aktif" untuk SEMUA baris (termasuk yang sudah penuh) — prd.md §4.4 minta 3 state. Keputusan desain: "kosong"/"terisi" **bukan field manual baru**, dihitung on-the-fly dari okupansi cage sungguhan (`Location::occupancyStatus()`) — cuma satu bit manual yang tersisa (`blocked`, dulu namanya `nonaktif`). Migration rename nilai kolom `aktif→normal`, `nonaktif→blocked` (bukan tambah kolom, `Schema::change()` dihindari karena project ini tidak punya `doctrine/dbal`). Disebarkan ke semua titik pakai: `LocationResource` (form+table+filter, filter kosong/terisi pakai correlated subquery di WHERE, bukan referensi alias `withCount()` yang tidak valid di Postgres/MySQL), `ScanPutaway` (tolak lokasi `blocked`), `LocationSuggestionService` (kecualikan `blocked` dari saran), `LaporanOkupansi`, `LocationImporter`. Test baru: `LocationOccupancyStatusTest` (7 test, termasuk kasus eksplisit "kolom masih `normal` tapi tampil `terisi`" dan reject scan ke lokasi blocked), plus rename nilai di test lama (`LaporanOkupansiTest`, `LocationImporterTest`, `MasterDataResourceCreateTest`).
3. **D-7 — Status Inbound Order otomatis**: dulu dropdown manual 100%, order yang cage-nya sudah keluar semua pun bisa nyangkut "proses" kalau admin lupa update. `InboundOrder::syncStatusFromCages()` (baru) menghitung status dari status cage-cage-nya: belum ada cage → tidak diapa-apakan (tetap draft manual); ada cage `PENDING` → `proses`; semua cage sudah lewat PENDING → `selesai`. Dipanggil dari `Penimbangan::create()` (cage baru dibuat — juga membuka lagi order yang tadinya "selesai" kalau ternyata ditimbang cage susulan) dan `ScanPutaway::finalizePutaway()` (cage di-putaway), dalam transaction yang sama. Field status di form `InboundOrderResource` di-disable begitu order sudah punya cage (read-only, sekadar menampilkan nilai otomatis). Test baru di `PenimbanganTest`/`ScanPutawayTest`.
4. **T-8 — Layar Cetak Label Cage tersendiri**: sebelum ini tombol "Cetak Label" cuma ada di tabel sesi Penimbangan, hilang begitu operator pindah halaman/reload — tidak ada cara cetak ulang label yang rusak/lepas di chamber −25°C (prd.md §11.3). Halaman baru `App\Filament\Pages\CetakLabelCage` (menu Inbound) — daftar semua cage (filter customer/inbound order/status) + tombol "Cetak Label" per baris ke route `cages.label` yang sudah ada. Sengaja **bukan** Resource Cage penuh (itu T-2 di review, cross-cutting ke modul B — partial pick/invoice — butuh koordinasi terpisah, belum dikerjakan). Test baru: `CetakLabelCageTest` (5 test, termasuk role-gating & cage dari order lama tetap ketemu).
5. **T-4 (bagian A) — Banner DRAFT keluar dari isi PDF**: banner "⚠ DRAFT..." dulu ikut TERCETAK di dalam `pdf.tanda-terima` (sampai ke tangan customer kalau dicetak). Dipindah jadi `requiresConfirmation()` di tombol "Cetak Tanda Terima" (`InboundOrderResource`) — dilihat operator sebelum PDF dibuka, bukan ikut ke kertas. **Bonus temuan** (bug sejenis, tidak disebut eksplisit di review tapi ditemukan sekalian): banner yang sama juga ikut tercetak di `pdf.laporan-inbound` — dihapus juga (layar Laporan Inbound sudah ada peringatan yang sama sebelum sampai ke tombol Export PDF, jadi tidak perlu diulang di dalam dokumennya).
6. **3.4 — Label kolom auto-generate**: `npwp`/`pic`/`telp` (Customer, form+table), `uom` (Produk, table), `tare_kg` (Jenis Palet) tidak punya `->label()` eksplisit, jadi Filament auto-generate "Npwp"/"Pic"/"Uom"/"Tare kg". Ditambah label eksplisit: NPWP/PIC/Telepon/UOM/Berat Tare (kg). Sekalian "Jml Cage"→"Jumlah Cage" di `InboundOrderResource`/`LaporanInbound` (bukan auto-generate, tapi jenis perbaikan sama, disebut eksplisit di review).

**✅ Review #1 — lanjutan (2026-08-31, PR #29 sudah merge ke main): sisa item Developer A.** Setelah PR #29 di-review & merge, user diberi ringkasan 28 temuan (mana sudah/belum, per owner) dan minta lanjut lengkapi sisa item Developer A. Full suite: **180/180 lolos (656 assertion)**.

7. **D-2 — Data seed Expiry Date/No. Container/No. ASN kosong**: bukan bug fitur (kolom Laporan Stock by Location & Laporan Inbound sudah benar narik dari field yang tepat), murni `DemoSeeder.php::makeCage()` tidak pernah mengisi ketiganya. Diperbaiki: `container_no`/`asn_no` diisi saat generate `InboundOrder`, `expiry_date` default 12 bulan dari `tgl_masuk` (asumsi umur simpan beku generik, gampang di-override per cage lewat `$overrides` kalau nanti perlu skenario "mendekati expiry" spesifik). Test baru: `DemoSeederTest` — jalankan seeder penuh, assert tidak ada order/cage yang null di ketiga field itu.
8. **3.1 — Format tanggal tidak konsisten**: sisi A dulu punya 2 gaya sendiri (`InboundOrderResource`/`LaporanInbound`/`LaporanAgingStock`/`LaporanStockByLocation`/`CetakLabelCage` pakai default Filament "Aug 26, 2026"; Scan Putaway pakai `translatedFormat('d M Y')` → "26 Aug 2026"). Disamakan semua ke `d/m/Y` — konvensi yang sudah jadi mayoritas di Invoice/Pick List/Laporan Outbound/PDF cetak (bukan bikin gaya baru). `LaporanMovementLog` (dibangun A per keputusan user sebelumnya, lihat bagian "Bersama") ikut disamakan juga.
9. **3.3 — Enum status tampil mentah**: kolom status di `InboundOrderResource` & `LaporanInbound` dulu tampil huruf kecil apa adanya ("draft"/"proses"/"selesai", tidak ada `formatStateUsing()`). Ditambah `InboundOrder::statusLabel()` (satu titik label, dipakai dua tempat itu) → "Draft"/"Proses"/"Selesai".

**Sengaja TIDAK dikerjakan dari sisa temuan grup 3 (Konsistensi Antarmuka):**
- **3.2** (format mata uang) — di luar scope A sepenuhnya, A tidak punya tampilan uang sama sekali (semua contoh reviewer dari Invoice/Tarif, milik B).
- **3.5** (judul halaman campur bahasa, contoh "Customer" vs "Produk"/"Lokasi") — **sengaja tidak diubah**: `prd.md`/`pembagian-tugas.md` sendiri menyebut layar ini literal "Master Customer" (bukan "Master Pelanggan"), jadi "Customer" kemungkinan besar loanword yang memang disengaja di spek, bukan kelalaian konsistensi. Mengubahnya berisiko malah menyimpang dari nama layar di spek — perlu dikonfirmasi ke pemilik proyek dulu, bukan diasumsikan sepihak.
- **3.6** (URL campur bahasa) — keputusan konvensi project-wide (saran reviewer: URL selalu Inggris), tapi A dan B sama-sama punya pola Indonesia di URL custom page masing-masing (`/penimbangan` punya A, `/laporan-outbound` punya B). Perbaikan sepihak di A saja tidak menyelesaikan inkonsistensinya, malah berisiko ubah URL yang sudah dipakai/di-bookmark tanpa hasil yang lebih konsisten. Butuh satu keputusan & eksekusi bersama kedua sisi, bukan dikerjakan A sendirian.
- **3.7** (QR vs Barcode, prioritas kamera) — masih sama seperti sebelumnya, komponen shared dengan Scan Pick/Gate-Out (B), belum dikerjakan.

**✅ Review #1 — lanjutan kedua (2026-08-31, PR #30 sudah merge ke main): item Bersama/cross-cutting di luar scope Developer B.** Setelah PR #30 di-review & merge, user diminta lanjut ke item yang di luar scope Developer B (supaya tidak menyentuh modul B tanpa koordinasi, tapi progress tetap jalan). Full suite: **201/201 lolos (716 assertion)**.

10. **D-3 — Movement log seeder (akhirnya diperbaiki)**: sebelumnya cuma diluruskan (bukan bug `Penimbangan`), sekarang benar-benar diperbaiki di akarnya — `DemoSeeder::makeCage()` sekarang ikut menulis `stock_movements` tipe IN untuk tiap cage demo (kontrak kolom sama persis dengan `Penimbangan::create()`), `$actor` (user) disebar dari `run()` ke `seedCages()`/`makeCage()`. Test baru: `DemoSeederTest::test_every_seeded_cage_has_a_matching_in_movement`.
11. **D-4 — Movement Log tampilkan ID mentah**: `StockMovement::referenceLabel()` sebelumnya sudah "ramah" secara kata ("Inbound Order #7") tapi angkanya MASIH `ref_id` mentah (primary key), bukan nomor dokumen yang dipakai user di layar lain (IN-260826-0002 / OUT-260826-0001) — setengah perbaikan. Sekarang resolve ke `InboundOrder->no` / `Pick->outboundOrder->no` sungguhan, fallback ke bentuk lama kalau baris rujukannya sudah terhapus. Test baru + diperbarui di `LaporanMovementLogTest`.
12. **T-2 (sebagian) — Resource Cage read-only (list + detail + riwayat movement)**: `App\Filament\Resources\CageResource` (menu Inbound, "Daftar Cage") — sengaja **read-only**, tidak ada create/edit/delete (cage cuma boleh berubah lewat Penimbangan/Scan Putaway/Pick/Gate-Out, bukan form CRUD generik yang bisa menabrak state machine). Halaman detail (`ViewCage`) pakai Infolist (identitas, isi & berat, lokasi) + `StockMovementsRelationManager` (riwayat masuk/keluar). Disambungkan dari `InboundOrderResource` (RelationManager baru: daftar cage per order + tombol cetak label — dulu form Inbound Order tidak menampilkan cage sama sekali), `LaporanStockByLocation`, `LaporanAgingStock`, dan `CetakLabelCage` (tombol "Lihat Detail"). **Belum** disambungkan dari Pick List/Invoice (milik Developer B) — butuh koordinasi terpisah, tidak dikerjakan sepihak. `CagePolicy` baru (pola `AuthorizesByRole` yang sama dengan resource lain). Test baru: `CageResourceTest` (5 test).
13. **T-3 (sebagian) — Dashboard bersih dari branding Filament**: `AdminPanelProvider` tidak lagi mendaftarkan `Widgets\AccountWidget`/`Widgets\FilamentInfoWidget` (kartu "Welcome"/branding "filament v3.3.54"). `OperationalOverviewWidget`/`StockByCustomerWidget` (isi sungguhan Dashboard, sudah dibuat sebelumnya) tetap otomatis terpasang lewat `discoverWidgets()`. **Belum** dihapus: `App\Filament\Pages\LaporanOverview` (halaman "Laporan → Overview" yang isinya duplikat) — file itu dibuat Developer B (commit `5878878`, "Overview per grup navigasi"), sengaja tidak dihapus sepihak tanpa konfirmasi. Test baru: `AdminDashboardWidgetsTest`.
14. **T-5 — Halaman Pengaturan (BARU)**: `App\Filament\Pages\Pengaturan` (menu Pengaturan, Supervisor-only sama seperti Master Tarif/User) — identitas perusahaan (nama, alamat, NPWP, telepon, logo sebagai path/URL teks — **bukan** file upload, sengaja dihindari karena berisiko kena masalah subpath production yang sama seperti aset lain, lihat catatan Livewire/notifikasi di Fase 0) + margin cetak (atas/kanan/bawah/kiri, mm). Tabel baru `settings` (single-row, `App\Models\Setting::current()`). **Titik kuncinya**: `AppServiceProvider::boot()` (`applySettingsOverridesToPrintConfig()`) meng-override `config('print.*')` SEKALI di sana kalau baris setting terisi (field kosong tetap fallback ke `.env`/default lama) — jadi SEMUA PDF yang baca `config('print.*')` (Label Cage/Tanda Terima milik A, Surat Jalan/Invoice milik B) otomatis ikut ter-update tanpa menyentuh file blade/controller masing-masing satu-satu. **Sengaja tidak termasuk** "format penomoran dokumen" (mis. ubah format `IN-YYMMDD-NNNN`) — itu dipakai sebagai kontrak keunikan/urutan FIFO di banyak model, mengubahnya jadi configurable di luar scope perbaikan kop dokumen yang jadi keluhan utama review, berisiko tinggi tanpa koordinasi eksplisit. Test baru: `PengaturanTest` (5 test, termasuk pastikan override config beneran jalan & tidak crash kalau tabel belum ada).
15. **T-9 — Layar Log Aktivitas (BARU)**: `App\Filament\Pages\LogAktivitas` (menu Pengaturan, Supervisor-only) — tabel & hook penulisan (`ActivityLogger`) sudah ada sejak Fase 0, tapi belum pernah ada UI untuk melihatnya (`/admin/activity-logs` 404). Kolom: Waktu, User, Aksi, Tabel, Record ID. Filter user/aksi/tanggal. **Catatan penting yang sama seperti sebelumnya**: write-path Developer B (Scan Pick/Gate-Out/Invoicing) belum di-hook ke `ActivityLogger`, jadi layar ini sekarang cuma menampilkan aktivitas sisi A — itu gap di titik tulis B, bukan bug layar ini. Test baru: `LogAktivitasTest` (3 test).
16. **T-10 — URL login kepanjangan**: `cold-storage/admin/login` jalan, tapi `cold-storage/login` dan bare `cold-storage` 404 sebelumnya. Ditambah 2 redirect di `routes/web.php` (bare `cold-storage` → dashboard kalau login, login page kalau belum; `cold-storage/login` → halaman login sungguhan). **Sengaja TIDAK mengubah path panel Filament itu sendiri** (`AdminPanelProvider::path('cold-storage/admin')`) — blast radius terlalu besar, akan mengubah SEMUA URL admin yang sudah dipakai/di-bookmark. Route baru pakai literal `'cold-storage'` (bukan `$basePath` yang dari `APP_URL`) supaya jalan di local/test JUGA, bukan cuma production — path panel Filament memang hardcode sama di semua environment. Test baru: `ColdStorageLoginRedirectTest` (4 test).

**Dua dugaan awal yang ternyata BUKAN bug Developer A (diluruskan sebelum eksekusi, lihat riwayat chat kalau perlu detail):**
- **D-3** (Movement Log tidak lengkap): kode `Penimbangan::create()` **benar**, selalu tulis `stock_movements` tipe IN. Akar masalah ada di `DemoSeeder.php::makeCage()` yang bikin cage demo langsung lewat `Cage::create()`, melompati Penimbangan. ~~Belum diperbaiki~~ — **sudah diperbaiki di iterasi berikutnya**, lihat poin #10 di bawah.
- **3.7** (QR vs Barcode, kamera menonjol): komponennya (`barcode-scan-input.blade.php`) eksplisit shared dipakai Scan Putaway (A) DAN Scan Pick/Gate-Out (B) — **belum diperbaiki**, perlu koordinasi dengan Developer B dulu karena mengubahnya mempengaruhi 3 layar sekaligus.

**✅ Verifikasi Review #1 (2026-09-01) — semua fix Developer A dicek ulang live sebelum lanjut ke Developer B:** Full suite otomatis dijalankan ulang (**201/201, 716 assertion**, tidak ada regresi), lalu tiap item T-2/T-3/T-4(A)/T-8/T-9/T-10/D-4/D-6/D-7/3.1/3.3/3.4 di-klik langsung di `intern.getcore.id` (login Admin demo + Supervisor untuk 2 layar yang butuh role itu, `Pengaturan` & `Log Aktivitas` — keduanya render benar). Semua terkonfirmasi jalan sesuai klaim di atas, termasuk T-1 (state machine gate-out) yang ternyata sudah benar di kode — cage tetap "Sudah Dipick" (lokasi belum kosong) sampai Gate-Out, skenario yang dikeluhkan reviewer tidak lagi terjadi.

**⚠️ Temuan dari verifikasi live: beberapa fix BENAR di kode tapi TIDAK PERNAH di-backfill ke data production yang sudah ada** (fix-nya cuma berlaku untuk data baru sejak fix itu ada — cage/order lama yang dibuat sebelumnya tetap menunjukkan gejala asli yang dikeluhkan reviewer, walau kodenya sudah benar & lolos test):
- D-1 (`pallet_denomination`): kolom ada, tapi tampil "—" di semua 6 produk live.
- D-2 (expiry/container/ASN): kosong di semua 8 Inbound Order & 9 cage live.
- D-3 (movement IN untuk cage lama): `CG-260811-0001` cuma punya 1 baris "Keluar", baris "Masuk"-nya tidak ada.
- D-7 (status order otomatis): `IN-260826-0004` (cage-nya sudah lewat PENDING) masih nyangkut "Proses" karena `syncStatusFromCages()` cuma jalan di event baru (buat cage/putaway), bukan retroaktif.
- T-5 (kop dokumen): halaman Pengaturan ada & berfungsi, tapi field identitas perusahaan masih kosong semua — Tanda Terima live masih cetak "Nama Perusahaan / Alamat perusahaan belum diisi".

**Diperbaiki (2026-09-01):** dibuat `App\Console\Commands\BackfillReview1Data` (`php artisan app:backfill-review1-data`, ada `--dry-run`) — HANYA mengisi kolom yang NULL/kosong (tidak pernah menimpa nilai yang sudah ada), idempotent, dijalankan dengan transaksi. Backfill `net_kg`/`dus` untuk movement IN yang hilang direkonstruksi matematis (sisa sekarang + total yang sudah keluar lewat movement OUT yang sudah benar), divalidasi silang terhadap `dus_awal × berat_per_dus` per produk — cocok persis untuk semua 8 cage yang diperbaiki. Dijalankan `--dry-run` dulu, hasilnya diverifikasi masuk akal, baru dijalankan live. **Hasil dikonfirmasi ulang lewat browser sungguhan** (Laporan Stock by Location, View Cage, Inbound Order list) — D-1/D-2/D-3/D-7 sekarang benar-benar tampil benar di `intern.getcore.id`, bukan cuma di kode. Full suite tetap 201/201 setelah backfill (command ini tidak mengubah logic aplikasi, cuma data). **T-5 (identitas perusahaan) SENGAJA tidak di-backfill** — itu data bisnis asli (nama/alamat/NPWP/telepon perusahaan), bukan sesuatu yang aman ditebak; user diberi pilihan dan memilih mengisi sendiri nanti lewat halaman Pengaturan.

**Perlu perhatian — tensi arsitektur dengan RULES.md §6 (standar response JSON):** `RULES.md`/`AGENTS-developer-A.md` §9 mewajibkan struktur `{status, message, data}` untuk "endpoint yang kamu buat untuk Scan Putaway dan endpoint AJAX lain dari layar custom kamu". Implementasi di sini **tidak** membuat endpoint AJAX/JSON terpisah — komponen shared HID (Fase 0) sengaja didesain memanggil `$wire.scan()` langsung (protokol Livewire, bukan `fetch()`/JSON mentah), supaya tidak perlu lapisan endpoint terpisah. Pola `status/message/data` tetap dipertahankan **secara konseptual** (properti `$status`/`$message` di komponen + event `scan-fed-back`), tapi tidak pernah benar-benar diserialisasi sebagai JSON HTTP response karena memang tidak ada request AJAX terpisah untuk alur scan ini. Ini keputusan yang dibuat sadar (konsisten dengan arsitektur shared component dari Fase 0), tapi berpotensi dianggap tidak sesuai baca literal RULES.md §9 — **perlu dikonfirmasi ke user/Developer B apakah ini dapat diterima**, sebelum pola yang sama dipakai lagi di Scan Pick/Gate-Out (B).

---

## Developer B — Barang Keluar & Uang

Acuan: `AGENTS-developer-B.md`. **(2026-08-26) Semua 7 layar selesai & teruji**, dikerjakan di branch `dev-b` (belum di-merge ke `main` — menunggu review, sama pola dengan `dev-a`). 89 test lolos total (372 assertion) mencakup service murni (FIFO, partial pick, gate-out, periode billing) **dan** UI lewat `Livewire::test()` sungguhan untuk tiap layar — bukan cuma tinker, belajar dari pengalaman recheck Developer A soal gap antara service test dan form sungguhan. **Belum sempat dites manual lewat browser/perangkat asli** — tool browser yang tersedia di sesi ini cuma bisa jangkau domain production (`intern.getcore.id`), tidak bisa jangkau server lokal untuk uji `dev-b` yang belum di-deploy; jangan anggap ini setara "sudah diverifikasi di device gudang sungguhan".

Ringkasan dependency dari Developer A yang dipakai (dicek dulu sebelum mulai, 2026-08-26):

- Cage `STORED` **sudah ada** — `App\Models\Cage` + `App\CageStatus` enum + transisi `PENDING → STORED` lewat Scan Putaway sudah jalan & teruji (`ScanPutawayTest`, 7/7 lolos). → FIFO & Pick List **tidak lagi terblokir**.
- Barcode cage (`Cage::$barcode`, Code128 via `App\Services\BarcodeService`) **sudah ada** dari Inbound A. → Scan Pick **tidak lagi terblokir**.
- Struktur `cages` (`net_kg`, `location_id`, `tare_kg`, `status`, `tgl_masuk`) **persis sesuai kontrak** yang dibutuhkan Partial Pick & Invoicing — sudah diverifikasi field-by-field terhadap `AGENTS-developer-B.md` §5.
- `stock_movements` (tipe IN sudah ditulis Developer A saat inbound) **sudah ada**, format kolom sesuai kontrak §7 — tinggal ditulis tipe OUT dari sisi B.
- Komponen scan barcode HID shared (`<x-barcode-scan-input>`) **sudah ada & siap dipakai ulang** untuk Scan Pick/Gate-Out (kontrak: method `scan()` + event `scan-fed-back`, lihat catatan Fase 0 di atas).
- `Customer`, `Product` model **sudah ada** — dipakai `rate_cards`/Outbound tanpa perlu bikin ulang.

**Belum ada dari sisi B sendiri** (bukan blocker dari A, ini yang harus dibangun): `rate_cards`, `outbound_orders`, `outbound_lines`, `picks`, `billing_periods`, `invoices`, `invoice_lines`. Urutan kerja internal tetap harus FIFO → Pick List → Scan Pick → Scan Gate-Out → Partial Pick (AGENTS-developer-B.md §3), tapi Master Tarif/User/Outbound Order form bisa disisipkan kapan saja karena independen.

**⚠️ Cetak Surat Jalan — status upgrade dari BLOCKED ke DRAFT (2026-08-26), atas permintaan eksplisit user, konsisten dengan preseden Tanda Terima milik Developer A:** `AGENTS-developer-B.md` §12 & prd.md §5.7/§14 eksplisit minta Surat Jalan (kertas ungu) "layout mengikuti form yang dipakai sekarang" dan "Developer wajib minta contoh fisik/scan sebelum mulai desain layout" — kalimat sumbernya SAMA PERSIS dengan yang membuat Developer A menahan Tanda Terima. **Masih belum ada contoh fisik dari pemilik** — layout DRAFT ini disusun dari pengetahuan umum format surat jalan gudang cold storage (No. SJ, No. Outbound Order, tujuan, no. kendaraan, tabel cage/produk/dus/berat, kolom tanda tangan Admin Gudang/Sopir/Penerima), BUKAN salinan form fisik asli, dan **WAJIB direview begitu contoh fisik tersedia** — bukan langsung dianggap final. Banner peringatan DRAFT literal tercetak di setiap PDF yang dihasilkan (sama pola dengan `pdf.tanda-terima`), supaya siapa pun yang pegang cetakannya tahu ini belum final. Implementasi: `OutboundDeliveryNoteController` (route `outbound-orders.surat-jalan`, guard `canAccessBackOffice()`), `pdf.surat-jalan` blade, tombol "Cetak Surat Jalan" (warna gray, konsisten penanda draft) di `OutboundOrderResource`. Isi tabel = semua `Pick` milik order yang sudah `picked_at` terisi (barang yang benar-benar sudah discan keluar dari cage), bukan menunggu status gate-out — supaya tetap bisa dicetak progresif kalau order dikirim bertahap. 2 test baru (`OutboundDeliveryNoteControllerTest`), pola sama `InboundReceiptControllerTest` (cuma memastikan route/role-gating/PDF generation jalan teknis, bukan klaim layout sudah benar).

| # | Layar | Status | Catatan |
|---|---|---|---|
| 7 | Master Tarif | [x] | **(2026-08-26, dev-b branch)** Model+migration+`RateCardResource` jalan (`app/RateCardMethod.php` enum: per_palet_periode/per_kg_hari/per_kg_periode sesuai prd.md §5.6). `product_id` nullable = berlaku semua produk customer itu. **Catatan teknis penting**: unique constraint kombinasi customer+produk+metode **tidak bisa** pakai DB unique index biasa (`NULL != NULL` secara SQL — dua baris `product_id=NULL`, kasus paling umum, tidak akan pernah kedeteksi duplikat oleh index). Divalidasi di form (`->unique(modifyRuleUsing: ...)`) sebagai gantinya — lihat komentar di migration & test `test_duplicate_customer_product_metode_is_rejected_by_form_validation`. 4 test lolos (`RateCardResourceTest`), termasuk kasus override per-produk. |
| 8 | Master User | [x] | **(2026-08-26, dev-b branch)** `UserResource` jalan. Password di-hash saat create (`dehydrateStateUsing`), kosong saat edit = tidak berubah (`dehydrated(fn ($state) => filled($state))`) — dites eksplisit kedua skenario. **Tambahan skema**: kolom `role` baru ditambah ke `users` (migration terpisah, bukan edit migration lama) — `App\UserRole` enum (admin/supervisor/forklift_driver/gate_security sesuai prd.md §4). **Keputusan sadar, bukan penuh sesuai prd.md**: prd.md §4 bilang login pakai *username*, tapi sistem yang sudah jalan (Fase 0) pakai *email* — TIDAK diganti ke username karena itu akan mengubah alur login yang sudah dites & di-deploy; role BARU jadi kolom data, **belum ada enforcement** (middleware/policy yang membatasi Driver/Security cuma boleh akses layar scan) — itu governance lintas-modul (mempengaruhi layar A juga), di luar scope "bikin CRUD Master User", masih `[~]` di item Fase 0 "Auth + role" di atas. 3 test lolos (`UserResourceTest`). |
| 13 | Outbound Order (list + form) | [x] | **(2026-08-26, dev-b branch)** Model+migration+`OutboundOrderResource` jalan. `no` auto-generate `OUT-{YYMMDD}-{4 digit harian}` (pola sama `InboundOrder`). Baris SKU pakai Filament `Repeater` dengan `->relationship()` ke `outbound_lines` (qty + uom dus/kg/ton). 2 test lolos (`OutboundOrderResourceTest`), termasuk multi-baris via repeater & increment nomor per hari. |
| 14 | Pick List + FIFO (dengan tombol override) | [x] | **(2026-08-26, dev-b branch)** `App\Services\FifoService` (pure, dites terpisah dari UI — 7 test `FifoServiceTest`) + custom page `App\Filament\Pages\PickList`. FIFO: cage `PARTIAL` (sisa) **selalu didahulukan** di atas urutan `tgl_masuk`, baru `STORED` diurutkan `tgl_masuk` (AGENTS-developer-B.md §4 poin 8) — dites eksplisit, bukan diasumsikan dari urutan query. Konversi kg/ton→dus lewat `product.berat_per_dus` (dibulatkan ke atas). Override cage: wajib isi alasan, disimpan di `picks.alasan_override` (form ditolak kalau kosong, dites). **Tambahan skema di luar §7**: `picks.outbound_line_id` — tanpa ini, generate ulang pick list bisa dobel-alokasi kalau satu order sempat punya >1 baris produk sama (ketemu & diperbaiki lewat test `test_regenerating_pick_list_keeps_already_picked_rows`, bukan asumsi). Shortage (stock cage kurang dari target) ditampilkan sebagai notifikasi, bukan gagal diam-diam. |
| 15 | Layar Scan Pick (mobile) | [x] | **(2026-08-26, dev-b branch)** `App\Services\PartialPickService` (invarian kritis, dites terpisah — 7 test `PartialPickServiceTest`) + custom page `App\Filament\Pages\ScanPick` (6 test `ScanPickTest` lewat Livewire sungguhan, bukan cuma service). **State machine yang diimplementasi persis sesuai spec, termasuk satu titik yang keliatan janggal tapi memang eksplisit di prd.md §5.4.1 & state diagram system-flow.md §7**: cage yang habis dalam SEKALI ambil (STORED→habis) jadi status `PICKED` (nunggu gate-out, lokasi belum kosong); tapi cage yang SUDAH `PARTIAL` lalu sisa terakhirnya habis, langsung jadi `OUT` + lokasi kosong TANPA lewat `PICKED`/gate-out lagi — dua busur terpisah di state diagram, bukan salah implementasi. Invarian `tgl_masuk`/`cage_id`/`barcode` tidak berubah saat partial — dites eksplisit. Satu `stock_movements` OUT per event pick (bukan digabung) — dites dengan skenario 1 cage keluar 3x = 3 baris beda net_kg. |
| 16 | Layar Scan Gate-Out (mobile) | [x] | **(2026-08-26, dev-b branch)** `App\Services\GateOutService` (5 test) + `App\Filament\Pages\ScanGateOut` (4 test Livewire). Tidak perlu pilih Outbound Order dulu — cukup scan cage, validasi murni dari status cage (`PICKED` = boleh lanjut; `STORED`/`PARTIAL`/sudah `OUT` = ditolak). Cage yang habis lewat partial (langsung `OUT` di Scan Pick) otomatis tidak akan pernah lolos gate-out lagi (dites) — konsisten dengan catatan di baris 15. |
| 18 | Invoicing (list, generate, cetak) | [x] | **(2026-08-26, dev-b branch)** `App\Services\BillingPeriodCalculator` (periode 30 hari — **10 test eksplisit termasuk contoh literal prd.md §6: masuk 5 Mei → periode 1 = 5 Mei–3 Juni, periode 2 = 4 Juni–3 Juli**, plus bukti "hari ke-30 langsung periode 2 penuh, tidak diprorata" dan "keluar di tengah periode tetap ditagih penuh, tidak ada refund") + `App\Services\InvoiceGenerationService` (8 test) + `InvoiceResource` (3 test UI). Tombol "Generate Invoice Bulanan" per customer, idempoten (regenerate hari yang sama tidak menagih ulang — dijaga `billing_periods` unique index & `stock_movements.invoice_line_id`). 3 metode tagih semua jalan: per_palet_periode & per_kg_periode (berbasis periode, satu baris per periode baru), per_kg_hari (**satu baris per event stock_movement OUT, TIDAK diagregasi — dibuktikan literal dengan skenario 1 cage keluar 3x = 3 baris beda hari, sesuai acceptance item prd.md §13**). Baris manual + diskon (nilai negatif) bisa ditambah lewat relation manager, total re-kalkulasi otomatis. Cetak PDF pakai `pdf.layout` bersama. **Keputusan terbuka, belum diputuskan pemilik**: PPN 11% (prd.md §12 pertanyaan #4) — kolom `ppn` ada tapi default 0, admin isi manual kalau perlu, TIDAK auto-hitung 11%. **Update (2026-08-26)**: laporan "cage yang jatuh tempo periode baru bulan ini" (prd.md §5.6) **sudah dibuat** — `App\Filament\Pages\LaporanJatuhTempoPeriode`, 4 test. Bukan Filament `HasTable` biasa karena datanya murni hasil hitungan `BillingPeriodCalculator` per cage (periode mana yang mulai di bulan kalender berjalan & belum tercatat di `billing_periods`), bukan query tabel langsung — halaman custom dengan tabel HTML manual (pola sama `ScanPutaway`). "Bulan ini" cuma acuan kalender buat jadwal cek admin, bukan cara periode 30 hari dihitung (itu tetap murni dari `tgl_masuk`, tidak berubah). |

**✅ Review #1 — perbaikan sisi Developer B (2026-09-01, commit `3048967`):**
1. **Delete Outbound Order dengan FK RESTRICT** — `OutboundOrderResource` sekarang pakai `GuardedDelete::action()`/`GuardedDelete::bulkAction()` (reuse helper milik A), jadi hapus order yang sudah punya `picks` tidak lagi 500 mentah, muncul notifikasi Filament "Masih dipakai oleh data lain".
2. **Format mata uang & enum status sisi B** — `RateCardResource`, `InvoiceResource`, dan `LinesRelationManager` sekarang tampil `Rp 825.000` (tanpa desimal, pemisah ribuan titik). Enum `status` invoice tampil `Draft`/`Terbit`/`Lunas` (bukan lowercase). Plural label `Invoice`/`User`/`Tarif`/`Outbound Order` di-set eksplisit biar tidak jadi "Invoices"/"Users"/"Tarifs". ~~Enum `metode` di tabel Invoice sudah pakai label rapi lewat `RateCardMethod::label()` sebelumnya.~~ **Koreksi (2026-09-01): klaim ini tidak akurat** — dicek ulang literal ke kode di commit `0482378`, kolom `metode` di `InvoiceResource::table()` MASIH `->badge()` polos tanpa `formatStateUsing()` sama sekali (beda dari `status` yang memang sudah diperbaiki di commit yang sama). Sudah benar-benar diperbaiki sekarang, lihat poin #7.
7. **Enum `metode` di tabel Invoice (2026-09-01)** — masih tampil mentah (`per_palet_periode`) sampai poin ini; sekarang `->formatStateUsing(fn (string $state) => RateCardMethod::from($state)->label())`, satu sumber label yang sama dengan halaman Tarif ("Per Palet / Periode 30 Hari"), bukan duplikasi `match()` baru. `Invoice::metode` disimpan string biasa (tidak di-cast ke enum di model, beda dari `RateCard::metode` yang di-cast), makanya perlu `RateCardMethod::from()` manual. Test baru: `InvoiceResourceTest::test_table_shows_human_readable_metode_and_status_labels` (assert `assertTableColumnFormattedStateSet` untuk `metode` DAN `status` sekaligus — status sudah benar dari commit sebelumnya tapi belum pernah dites eksplisit lewat formatted state, jadi sekalian ditutup di sini). Full suite: **202 passed (727 assertions)**.
3. **Banner DRAFT keluar dari PDF Surat Jalan** — banner dihapus dari `pdf.surat-jalan`; dipindah ke `requiresConfirmation()` di tombol "Cetak Surat Jalan" (`OutboundOrderResource`) sehingga operator baca peringatan sebelum PDF dibuka, dan kertas yang jatuh ke tangan customer tidak bawa banner.
4. **PDF B baca config print dari Pengaturan** — `InvoicePrintController` dan `OutboundDeliveryNoteController` sekarang pakai `config('print.paper')` dan `config('print.margin.*')` yang di-override oleh `AppServiceProvider` dari tabel `settings` (halaman Pengaturan milik A), jadi kop/margin dokumen B ikut terupdate tanpa ubah file blade/controller.
5. **Link ke halaman Cage dari sisi B** — kolom Cage ID di `PickList`, `LaporanOutbound`, dan `LaporanJatuhTempoPeriode` sekarang jadi link yang membuka halaman detail `CageResource::view` (tab baru), menyambung alur Outbound → Cage.
6. **Activity Log write-path B** — `PartialPickService` (pick cage → `outbound.pick` pada `stock_movements`), `GateOutService` (gate-out → `outbound.gate_out` pada `picks`), dan `InvoiceGenerationService` (generate invoice → `invoicing.generate` pada `invoices`) sekarang semua menulis ke `activity_logs` lewat `ActivityLogger::record()`. Log aktivitas layar `LogAktivitas` kini mencakup sisi B juga.

**✅ Review #1 — sisa Developer B (2026-09-02): D-5, T-6, T-7.** Dicek satu-satu ke kode sungguhan sebelum dieksekusi (bukan cuma percaya status di dokumen ini). Full suite: **205 passed (746 assertions)**.

8. **D-5 — Piutang Belum Lunas menghitung invoice Draft**: `InvoicingOverview::outstandingReceivables` dulu `whereIn('status', ['draft', 'terbit'])` — invoice Draft belum ditagihkan ke customer, jadi belum benar-benar piutang (prd.md §9.2). Diperbaiki jadi cuma `status = 'terbit'` (Lunas juga dikecualikan — sudah dibayar). **Sekalian**: prd.md §9.2 minta "laporan piutang sederhana **per customer**", sebelumnya cuma satu kartu angka gabungan — ditambah `outstandingByCustomer` (grouped by customer, sorted terbesar dulu), dirender sebagai tabel kecil di halaman yang sama (bukan halaman/menu baru terpisah — tetap di `Invoicing → Overview`, cukup untuk "sederhana" sesuai literal spek). Test baru: `OverviewPagesTest::test_outstanding_receivables_only_counts_terbit_not_draft_or_lunas` (3 invoice beda status, assert cuma yang Terbit yang masuk hitungan & tabel per-customer).
9. **T-6 — Invoice form tidak menampilkan Metode/Subtotal/Total**: `InvoiceResource::form()` dulu cuma No. Invoice/Customer/Periode/PPN/Status — tagihan tidak bisa ditelusuri metode apa & subtotalnya berapa sebelum PPN. Ditambah 3 `Placeholder` read-only (bukan field editable — Metode dipatok saat generate dari `rate_cards`, Subtotal/Total dihitung `Invoice::recalculateTotals()` dari `SUM(invoice_lines.jumlah)`, mengizinkan edit manual di sini akan bikin nilainya tidak sinkron dengan baris-baris invoice_lines yang sudah ada). Metode pakai `RateCardMethod::from()->label()` yang sama dengan fix poin #7. Test baru: `InvoiceResourceTest::test_edit_form_shows_metode_subtotal_and_total`.
10. **T-7 — Pick List tidak menampilkan berat**: prd.md §7.2 eksplisit minta "no. cage, lokasi, jumlah dus yang diambil, **berat**" di Pick List — kolom ini tidak ada sama sekali sebelumnya. Ditambah kolom "Berat (kg)" — sebelum discan (`net_kg_keluar` belum terisi), tampil **estimasi** (`dus_rencana × produk.berat_per_dus`, ditandai prefiks "≈" biar tidak disalahartikan sebagai angka final); setelah discan, tampil berat **aktual** dari `PartialPickService`. Format angka polos (`number_format($x, 2)`, bukan format Rp) — konsisten dengan tampilan berat kg lain di aplikasi (`pdf.surat-jalan`, View Cage), bukan gaya baru. Test baru: `PickListTest::test_berat_column_shows_estimate_before_pick_and_actual_after` (assert estimasi SEBELUM update `net_kg_keluar`, assert aktual DAN estimasi lama tidak lagi tampil SESUDAH).

**✅ Review #1 — sisa Bagian 3 "Konsistensi Antarmuka" (2026-09-02): 3.5, 3.6, 3.7.** Tiga item terakhir yang sebelumnya sengaja ditahan (butuh keputusan user, cross-cutting A+B). User diminta pilih pendekatan lewat 2 pertanyaan eksplisit sebelum eksekusi (lihat riwayat chat) — hasilnya jadi keputusan di bawah. Full suite: **219 passed (801 assertions)**.

11. **3.5 — "Customer" tampil sendirian di antara layar lain yang sudah Indonesia**: prd.md sendiri literal menyebut "Master Customer" di daftar layar, tapi itu nama dokumen developer, bukan mandat teks user. **Keputusan user**: terjemahkan LABEL tampilan ke "Pelanggan" (nav, judul halaman, kolom, filter, pesan validasi, dokumen cetak) di ~20 titik lintas app — route/model/table (`customers`) SENGAJA TIDAK disentuh (konsisten dengan 3.6: URL Inggris, teks layar Indonesia). Test lama disesuaikan (`OverviewPagesTest`).
12. **3.6 — URL campur Inggris/Indonesia**: 12 custom Filament Page (`Penimbangan`, `CetakLabelCage`, 7×`Laporan*`, `Pengaturan`, `LogAktivitas`) dulu punya slug URL Indonesia (mis. `/laporan-okupansi`, `/pengaturan`) — ditambah `protected static ?string $slug` bahasa Inggris di tiap class (mis. `occupancy-report`, `settings`), plus route `outbound-orders/{id}/surat-jalan` → `outbound-orders/{id}/delivery-note` (samakan pola dengan `receipt` milik A). **Keputusan user**: URL lama TETAP JALAN lewat redirect (bukan clean break) — 12 redirect panel (`routes/web.php`, pola sama T-10: literal `cold-storage/admin/...`, bukan `$basePath`, supaya jalan di semua environment) + 1 redirect route surat-jalan. Semua href hardcoded di blade (`*-overview.blade.php`) ikut diupdate ke slug baru. Test baru: `Section3UrlConsistencyTest` (13 test — tiap page: slug baru jalan, slug lama redirect; plus surat-jalan → delivery-note).
13. **3.7 — Prioritas kamera vs HID/QR wording** (`barcode-scan-input.blade.php`, shared A+B): tombol "Pakai kamera" dulu paling menonjol (badge primary-color di atas, sebelum input) padahal itu metode paling sulit dipakai di chamber −25°C bersarung tangan tebal — input HID sebenarnya sudah fokus otomatis, cuma kalah menonjol secara visual. Diperbaiki: input jadi elemen PALING ATAS & menonjol (tidak berubah fungsinya, cuma urutan/hierarki visual), kamera+galeri diturunkan jadi teks kecil netral bertanda "(cadangan)" di bawah input. **Ditemukan tensi nyata sebelum eksekusi**: reviewer minta ganti kata "QR" jadi "Barcode" (mengutip spek §11 Code128), tapi PROGRESS.md sendiri mencatat label cage SUDAH diganti ke QR sungguhan sejak T-8 (2026-08-27, disetujui eksplisit pemilik proyek, SEBELUM review ini ditulis) — mengikuti saran reviewer literal akan bikin teks jadi TIDAK akurat lagi. **Keputusan user**: pertahankan kata "QR" apa adanya, cuma perbaiki prioritas visual kamera vs HID. Test baru: `BarcodeScanInputComponentTest::test_hid_input_is_primary_and_camera_is_demoted_to_fallback`.

**✅ Review #1 3.1 (sisa, 2026-09-02) — kolom tanggal Outbound Order masih default Filament:** Fix 3.1 sebelumnya (PR #30) cuma menyentuh resource sisi A (`InboundOrderResource`, `LaporanInbound`, dkk) — `OutboundOrderResource::table()` (sisi B) tidak ikut, jadi kolom Tanggal di list Outbound Order masih tampil "Aug 26, 2026" (default Filament), bukan `d/m/Y` seperti konvensi yang sudah disepakati. Ditemukan lewat cek ulang langsung ke `intern.getcore.id` (bukan asumsi dari dokumen ini), dicek juga apakah ada `->date()` tanpa format lain yang kelewat (`InvoiceResource` punya satu tapi sudah ketutup `formatStateUsing()` custom, jadi bukan bug). Diperbaiki: `->date('d/m/Y')`. Test baru: `OutboundOrderResourceTest::test_table_shows_tanggal_in_dmy_format`. Full suite: **220 passed (803 assertions)**.

**✅ Review #1 — sapuan kedua cari pola "fix sisi A, kelewat sisi B" (2026-09-02), diminta eksplisit user setelah temuan 3.1 di atas.** Dicek sistematis semua kolom `status`/`metode` (grep tiap `TextColumn::make('status'|'metode'|'stock_status')` + 8 baris sesudahnya, cek ada `formatStateUsing()` atau tidak) dan semua tempat uang ditampilkan (admin table + PDF), bukan cuma baca ulang dokumen ini. Ketemu 2 lagi:

- **3.3 (sisa) — status Outbound Order tampil mentah**: `OutboundOrderResource::table()` kolom `status` punya `->color()` yang match warna badge dengan benar, tapi **tidak ada `->formatStateUsing()`** — jadi teksnya tetap "draft"/"proses"/"selesai" huruf kecil, padahal warnanya sudah benar (gray/warning/success). Pola identik dengan bug `InvoiceResource` metode/status yang sudah diperbaiki sebelumnya. Diperbaiki: `formatStateUsing()` map ke "Draft"/"Proses"/"Selesai". **Bukan bug** (dicek juga, false alarm): `RateCardResource` metode, `LaporanOkupansi`/`LaporanInbound`/`CetakLabelCage`/`CageResource`/`InboundOrderResource` status — semua sudah punya `formatStateUsing()` dari fix-fix sebelumnya. Test baru: `OutboundOrderResourceTest::test_table_shows_status_as_human_readable_label`.
- **3.2 (sisa, lebih signifikan) — PDF Invoice yang benar-benar dicetak & diterima customer tidak pakai format Rp sama sekali**: fix 3.2 sebelumnya cuma menyentuh tabel di layar admin (`RateCardResource`/`InvoiceResource`, sudah tampil "Rp 825.000"). **Dokumen `pdf.invoice` (yang benar-benar dikirim ke customer) TIDAK PERNAH disentuh** — semua nilai uang (tarif baris, jumlah baris, subtotal, PPN, total) pakai `number_format($x, 2)` polos tanpa argumen locale, hasilnya format Inggris ("825,000.00") dan **tanpa "Rp" sama sekali** di header kolom maupun tiap baris. Ini lebih penting dari tabel admin karena dokumen ini yang sungguhan sampai ke tangan customer. Diperbaiki: semua field uang di `pdf.invoice` sekarang `'Rp '.number_format($x, 0, ',', '.')`, sama persis formula yang sudah dipakai di tabel admin. Test baru: `InvoiceResourceTest::test_print_pdf_shows_rp_prefixed_amounts_not_raw_english_format` — render Blade `pdf.invoice` langsung (bukan parse byte PDF biner) supaya bisa `assertStringContainsString` pada HTML mentahnya, plus assert regex format Inggris lama tidak muncul lagi sama sekali.

Full suite setelah kedua fix: **222 passed (815 assertions)**.

**⚠️ Ketemu sekalian, TAPI TIDAK BISA diperbaiki dari sini — butuh aksi user di server production (2026-09-02):** saat cek PDF Invoice live, field "Tanggal" tampil **"26 August 2026"** (Inggris), bukan "26 Agustus 2026" — padahal kode-nya pakai `translatedFormat('d F Y')` yang seharusnya otomatis terjemahan sesuai locale app. Ditelusuri sampai akar masalah: **`config('app.locale')` (dari `APP_LOCALE` di `.env`) masih `'en'`**, bukan `'id'` — dikonfirmasi lewat tinker: `Carbon::parse(...)->translatedFormat(...)` menghasilkan **"26 Agustus 2026" dengan benar** begitu locale di-set manual ke `'id'` (Carbon memang sudah mendukung Indonesia out of the box, `'en'` di production murni belum pernah diganti, bukan keterbatasan library). Bug ini **bukan cuma di invoice** — `pdf.layout` (base template SEMUA dokumen cetak, dipakai bareng Label Cage/Tanda Terima milik A dan Surat Jalan/Invoice milik B) punya footer "Dicetak dari sistem... {tanggal}" yang sama-sama kena, plus `laporan-jatuh-tempo-periode.blade.php` ("...memasuki periode baru di bulan {bulan}").

**Kenapa tidak saya perbaiki langsung**: `APP_LOCALE` ada di `.env`, bukan file yang di-deploy lewat git (`.gitignore` baris 3) — nilai production-nya cuma bisa diubah lewat akses SSH langsung ke server, yang di luar akses developer/agent dari sesi ini (beda direktori dari checkout lokal manapun, lihat catatan `/home/faisal/cold-storage` di Fase 0 di atas). **Sudah dilakukan yang bisa dilakukan dari sini**: `.env.example` diperbarui jadi `APP_LOCALE=id` (template untuk siapa pun setup environment baru ke depannya, `APP_FALLBACK_LOCALE` sengaja TETAP `en` supaya string Filament yang belum ada terjemahan `id`-nya jatuh ke Inggris dengan aman, bukan error) + test baru `LocaleFormattingTest` (3 test, termasuk 1 kontrol negatif yang membuktikan assertion-nya benar-benar bisa gagal, bukan selalu lolos) yang **membuktikan kode-nya sendiri sudah 100% siap** — begitu `APP_LOCALE` production diubah ke `id` (perlu restart pm2 juga, sama seperti env var lain), semua tempat ini otomatis benar tanpa perlu sentuh kode lagi.

**Aksi yang dibutuhkan dari user**: SSH ke server, ubah `APP_LOCALE=en` → `APP_LOCALE=id` di `.env` production, lalu restart proses pm2 (`cold-storage`) supaya config ter-cache ulang (`php artisan config:clear` kalau config di-cache).

**Update (2026-09-02) — ternyata ada 2 checkout terpisah di server, `.env` yang diubah bukan yang dibaca production:** dicoba di-set `APP_LOCALE=id` di `/home/deira/apps/cold-storage/.env`, tapi PDF live tetap tampil "August" (dikonfirmasi lewat `config:clear` + `pm2 restart cold-storage` dari user — keduanya tidak berefek). Ditelusuri lewat `ps aux | grep artisan` di server: proses yang BENERAN serve `intern.getcore.id/cold-storage` (port 8020, dikonfirmasi lewat `ss -tlnp`) jalan sebagai **`php /home/faisal/cold-storage/artisan serve`**, dimiliki user `faisal` (bukan `deira`) — checkout & `.env` yang sepenuhnya terpisah dari yang diedit di atas. `pm2 list` di sesi `deira` kosong (daemon pm2 terpisah per-user, bukan proses global) — konsisten dengan temuan ini. **Diputuskan user: diabaikan/ditunda dulu**, butuh koordinasi dengan Faisal (akses ke `/home/faisal/cold-storage/.env`) untuk benar-benar mengubah locale production — bukan sesuatu yang bisa diselesaikan sepihak dari sesi `deira`. Kode & test (`LocaleFormattingTest`) tetap seperti sebelumnya, tetap 100% siap begitu locale yang BENAR (punya Faisal) diubah.

**~~Catatan kosmetik (2026-08-26)~~ — SUDAH DIPERBAIKI (2026-08-31, Review #1 D-3)**: `database/seeders/DemoSeeder.php::makeCage()` membuat 7 cage demo langsung lewat `Cage::create()` (untuk data bertanggal mundur, demo Aging/FIFO) dulu **tanpa** menulis baris `stock_movements` tipe IN yang menyertainya — melewati alur `Penimbangan::create()` yang sesungguhnya. Efeknya: Movement Log/Kartu Stock untuk ke-7 cage demo ini tampil tanpa baris "Masuk". Ini yang jadi temuan D-3 di Review #1 — sekarang `makeCage()` ikut menulis `stock_movements` tipe IN untuk setiap cage demo, lihat detail di bagian Developer A di atas.

---

## Bersama

Acuan: `pembagian-tugas.md` §3 tabel "Bersama".

| # | Layar | Status | Catatan |
|---|---|---|---|
| 1 | Login | [x] | **(2026-08-24, update 2026-08-26)** Login/logout admin jalan di `/cold-storage/admin/login`. Pembedaan akses per role **sudah diimplementasikan** (lihat item "Auth + role" di Fase 0 — `feature-role-access` branch, PR #8) — tinggal login field masih email, bukan username literal seperti diminta prd.md (keputusan sadar, didokumentasikan). |
| 2 | Dashboard | [x] | **(2026-08-26, dev-a branch)** Dua widget baru menyusul default Filament (Welcome/versi): `OperationalOverviewWidget` (stats: Total Cage Tersimpan, Okupansi Keseluruhan, Inbound Hari Ini, Outbound Hari Ini, Stock Mendekati Expiry) + `StockByCustomerWidget` (tabel total berat bersih per customer). "Okupansi" delegasi ke `Location::occupancySummary()` (satu sumber kebenaran, dipakai juga `LaporanOkupansi`, tidak dihitung ulang terpisah). "Outbound Hari Ini" query read-only ke `outbound_orders` (Developer B) — item ini "Bersama" per `AGENTS-developer-A.md` §4, tidak mengubah model/service sisi B. Ambang "mendekati expiry" **diasumsikan 7 hari** (tidak disebutkan angka pasti di prd.md §5.5) — didokumentasikan sebagai keputusan sendiri di komentar widget, gampang diubah kalau salah. Kedua widget disembunyikan dari Forklift Driver/Gate Security (`canView()` → `canAccessBackOffice()`, konsisten dengan gate Laporan). Diuji: 5 test baru (`OperationalOverviewWidgetTest`, `StockByCustomerWidgetTest`) — angka benar (OUT ter-exclude, ambang expiry tepat), role gating, exclude customer tanpa stock aktif. **Diverifikasi live setelah deploy (PR #17)**: kedua widget render bersih di `intern.getcore.id/cold-storage/admin`, angka cocok dengan data demo (6 cage tersimpan, 60% okupansi, 3 customer dengan berat masing-masing benar). |
| 17 | Laporan (Stock by Location, Aging, Okupansi — sisi A; Outbound, Movement — sisi B) | [~] | **(2026-08-24, dev-a branch)** Sisi A: `LaporanStockByLocation` & `LaporanAgingStock` (custom Filament page, `HasTable`/`InteractsWithTable`), keduanya export Excel (native Filament `ExportAction` + `CageExporter`) & PDF (custom action, base template `pdf.layout`). Filter customer/produk/lokasi (+ tanggal masuk khusus Stock by Location). Kolom Stock by Location mengikuti daftar prd.md §5.5 persis, tapi **layout/urutan visual belum diverifikasi ke laporan fisik asli** (belum ada contoh, sama seperti kendala Tanda Terima). Diuji: 11 test (`LaporanStockByLocationTest`, `LaporanAgingStockTest`) — filter kerja, status PENDING/OUT ter-exclude, QTY Available=0 kalau stock_status≠Normal, urutan aging (proxy lewat `tgl_masuk` karena `aging_hari` kolom turunan bukan kolom DB), export Excel & PDF jalan tanpa error. **Update (2026-08-26): Okupansi sekarang sudah dibuat** — `LaporanOkupansi` (custom Filament page), satu baris per `Location`, kolom Kapasitas/Terpakai/Kosong/Okupansi %, ringkasan (total lokasi aktif, kosong, terisi sebagian, penuh, okupansi keseluruhan) di atas tabel. "Terpakai" pakai definisi kanonik yang sama dengan `ScanPutaway`/`LocationSuggestionService` (`Location::occupyingCages()`, status apa pun selain OUT) — bukan hitungan terpisah yang bisa mencong dari yang menentukan lokasi penuh/tidak saat putaway sungguhan. Lokasi nonaktif tetap tampil di tabel tapi tidak dihitung ke ringkasan (nonaktif = bukan storage yang bisa dipakai, sama seperti `LocationSuggestionService` cuma menyarankan lokasi aktif). Filter chamber & status. Export Excel & PDF, keduanya termasuk export-job-benar-benar-selesai test (pola dari regresi #12, bukan cuma "action tidak error"). Diuji: 8 test baru (`LaporanOkupansiTest`) — kosong/penuh/sebagian/OUT-tidak-dihitung/nonaktif-dikecualikan-dari-ringkasan/filter/PDF/Excel job selesai sungguhan. Setelah deploy (PR #16, merge dengan role-access dari main — `canAccess()` ditambahkan menyusul supaya konsisten dengan `LaporanStockByLocation`/`LaporanAgingStock`, sempat luput karena page ini ditulis di branch terpisah sebelum role-access merge), **diverifikasi lewat browser sungguhan di `intern.getcore.id`**: render bersih, data cocok (10 lokasi aktif, 6 penuh, 4 kosong, 60% — sesuai cage sungguhan yang ada), filter Chamber/Status Lokasi muncul & berfungsi. **Layout belum diverifikasi ke laporan fisik** (sama seperti Stock by Location — belum ada contoh fisik). **Widget Okupansi (%) di Dashboard tetap belum dibuat** (item terpisah, milik "Bersama" bukan A sendirian). **Update (2026-08-26, feature-laporan-outbound branch, Developer B)**: sisi B **sudah dibuat juga** — `App\Filament\Pages\LaporanOutbound`, satu baris = satu pick (bukan satu baris per Outbound Order, biar partial pick & pick berkali-kali per cage tetap kelihatan detail), export Excel (`PickExporter`) & PDF. Filter customer/produk/outbound order/tanggal pick. 3 test (`LaporanOutboundTest`). **Bug Filament ketemu saat bikin ini**: closure `->query()` di custom `SelectFilter` WAJIB nama parameter persis `$query` (bukan `$q` atau nama lain) — Filament inject argumen berdasarkan NAMA parameter, bukan urutan/tipe; salah nama bikin filter diam-diam tidak jalan sama sekali (ketauan dari test filter yang gagal, bukan error yang jelas). **Update (2026-08-26): Kartu Stock/Movement Log sekarang sudah dibuat juga** — user memutuskan Developer A yang membangun (lihat catatan keputusan di bawah, sebelumnya ini yang jadi satu-satunya laporan belum dikerjakan karena kontradiksi kepemilikan di dokumen). Semua 6 laporan di prd.md §5.5 (Stock by Location, Aging, Okupansi, Outbound, Movement Log — Inbound masih blocked di Tanda Terima) sekarang ada. **Verifikasi live setelah deploy (PR #18) sempat membingungkan**: tool navigasi browser yang dipakai sesi ini menunjukkan "Security error" berulang kali khusus untuk URL `/admin/laporan-movement-log` (gagal ambil screenshot, "Frame with ID 0 is showing error page") — tapi dikonfirmasi lewat 3 cara independen bahwa halamannya **sungguh-sungguh baik-baik saja**: (1) `curl` langsung ke URL (tanpa auth) dapat 302 redirect ke login yang normal, bukan 500; (2) test HTTP penuh lokal (`$this->actingAs($user)->get(...)`) sukses 200; (3) `fetch()` dari DALAM tab browser yang sama (via `credentials:'include'`, pakai session asli) dapat 200 dengan HTML lengkap yang benar (title "Kartu Stock" & nav "Movement Log" ada). Kesimpulan: ini murni artefak tool browser-automation sesi ini (kemungkinan gagal attach CDP frame khusus untuk full top-level navigation ke URL ini, entah kenapa), BUKAN bug aplikasi — user asli yang buka URL ini di Chrome normal tidak akan mengalami apa pun. |

**✅ Halaman "Overview" per grup navigasi (2026-08-28, Developer B, commit `5878878`, sudah di-main) — diverifikasi sisi A:** Developer B menambahkan halaman ringkasan angka + tautan cepat di 6 grup navigasi (Inbound/Putaway/Master Data — domain A; Invoicing/Outbound — domain B; Laporan — bersama). Diverifikasi via browser sungguhan (`test-dev-a.md` #22) untuk 4 halaman yang menyentuh domain A: `InboundOverview`, `PutawayOverview`, `MasterDataOverview`, `LaporanOverview` — render bersih, semua angka cocok persis dengan query DB langsung (termasuk cross-check silang antar halaman, misal Lokasi=10 di Master Data = Kosong 4 + Penuh 6 di Putaway). Tidak ada bug ditemukan, tidak ada perubahan kode. `InvoicingOverview`/`OutboundOverview` di luar scope A, belum dites (murni domain B).

**✅ Kontradiksi di dokumen — SUDAH diputuskan user (2026-08-26):** `AGENTS-developer-A.md` §2 bilang "jangan sentuh bagian Laporan Outbound/Movement/Invoicing" (Movement = bukan punya A), tapi §3 di file yang SAMA bilang "Laporan Aging Stock & Kartu Stock/Movement (dipegang A)" (Movement = punya A). `AGENTS-developer-B.md` §2 pula bilang slice B mencakup "Outbound, Movement Log". User diminta memutuskan langsung (bukan diasumsikan sepihak) — **memilih Developer A yang membangun**. Sudah dibuat: `App\Filament\Pages\LaporanMovementLog` (screen 17, prd.md §5.5 "Kartu Stock/Movement Log: Riwayat tiap cage: masuk, pindah, keluar"). Satu baris per `stock_movements` (ditulis dua sisi: `tipe=IN` oleh Penimbangan/A, `tipe=OUT` oleh PartialPickService/B — halaman ini cuma baca, tidak menyentuh proses penulisannya). Kolom: Tanggal, Cage Number, Customer, Produk, Tipe (badge Masuk/Keluar), Jml Dus, Berat, User, Referensi. **Catatan penting**: "pindah" di prd.md TIDAK benar-benar ada datanya — tidak ada fitur relokasi cage yang sudah STORED ke lokasi lain sama sekali di aplikasi ini, dan tidak ada baris `tipe` selain `IN`/`OUT` yang pernah ditulis di kode manapun (dicek langsung, bukan diasumsikan) — laporan menampilkan apa yang benar-benar ada, bukan mengarang baris "pindah" yang tidak pernah terjadi. **Bug kecil ditemukan saat membuat**: `ref_type` tidak konsisten formatnya antara A (nama class penuh, `InboundOrder::class`) dan B (string pendek literal, `'pick'`) — bukan bug yang perlu diperbaiki (dua-duanya sudah dites & jalan di sisi masing-masing), cukup ditangani lewat `StockMovement::referenceLabel()` (helper baru) saat menampilkan. Filter customer/produk/cage/tipe/tanggal. Export Excel (`StockMovementExporter`) & PDF. Diuji: 6 test baru (`LaporanMovementLogTest`) — IN & OUT muncul, referenceLabel dua konvensi, filter customer/tipe, PDF, Excel job selesai sungguhan.

---

**✅ Review #1 6.3 (2026-09-02) — data Faker dibersihkan dari production:** "Prof. Alize Block — medhurst.cassidy@example.org" (sisa data Faker, role supervisor, `id=5`) masih ada di tabel `users` production sampai poin ini — bukan bug kode (`DemoSeeder.php` tidak pernah membuatnya), murni baris nyasar dari sesi kerja sebelumnya. **Dihapus langsung oleh user** lewat Master Data → User di `intern.getcore.id` (bukan oleh AI agent — penghapusan data permanen di luar batas yang boleh dilakukan agent, sekalipun untuk data yang jelas sampah/demo). Dikonfirmasi hilang lewat 2 cara: query `User::where('email','like','%example.org%')` count 0, dan verifikasi visual di halaman User (5 baris → 4 baris).

---

**✅ Review #1 §7/Checklist §18 (2026-09-02) — item "belum diuji" akhirnya benar-benar diuji live, bukan cuma dibaca kodenya.** Reviewer eksplisit sengaja tidak mengubah data apa pun ("murni pembacaan layar") — beberapa item checklist penerimaan cuma bisa dibuktikan dengan benar-benar menjalankan alurnya. Dikerjakan lewat browser sungguhan di `intern.getcore.id` (login Admin/Supervisor/Forklift Driver demo), bukan asumsi dari baca kode:

- **#3 Scan putaway → lokasi terupdate**: 2 cage PENDING (`CG-260826-0001`, `CG-260827-0001`) di-putaway sungguhan ke `A-04-1`/`A-05-1` — berhasil, "Menunggu Putaway" berkurang tiap kali.
- **#6 Scan ditekan 2× → data tidak dobel**: re-scan `CG-260826-0001` (sudah STORED) ditolak server dengan pesan jelas: *"Cage CG-260826-0001 sudah diproses (status: Tersimpan), tidak bisa di-putaway lagi."* — bukan cuma guard sisi klien (client-side 1.5 detik debounce beda lapisan, sudah ada sejak Fase 0), ini penolakan dari server sungguhan (nunggu >3 detik dulu supaya tidak ketutup guard klien).
- **#11 Scan cage salah → ditolak**: barcode acak (`CG-INVALID-9999`, `CG-WRONG-0000`) ditolak bersih di Scan Putaway ("Barcode cage tidak ditemukan") dan Scan Pick ("Barcode cage tidak cocok dengan pick list") — tidak crash, tidak lanjut ke step berikutnya.
- **#8 FIFO pilih cage tertua otomatis** (sudah "Baik" sebelumnya, direkonfirmasi): Outbound Order baru (10 dus AYM-01, `OUT-260901-0001`) di-generate pick list, FIFO otomatis pilih `CG-260820-0001` (tgl_masuk 20/08, paling tua di antara 3 cage AYM-01 milik customer yang sama).
- **#9 Partial pick — cage sisa ditimbang ulang, balik ke lokasi semula**: Pick di-override manual ke `CG-260826-0001` (alasan wajib diisi, tervalidasi), lalu Scan Pick ambil 10 dari 25 dus → trigger alur "Partial pick — cage sisa (15 dus) wajib ditimbang ulang", input gross baru 170 kg → **semua invarian kritis (prd.md §5.4 poin 7) terbukti benar** setelah dicek ulang di Daftar Cage: status jadi "Sebagian Diambil", **lokasi tetap A-04-1** (tidak pindah), **tgl_masuk tetap 26/08/2026** (tidak berubah), **Cage ID/barcode tetap `CG-260826-0001`** (tidak generate baru), dus sisa 15, berat bersih 150 kg (170−20 tare) — persis sesuai hitungan.
- **#10 Cage sisa muncul paling atas di FIFO berikutnya**: ini yang paling rawan diklaim "lolos kebetulan" kalau cuma tes asal — sengaja dirancang supaya TIDAK ambigu: override di atas sengaja pilih cage yang **bukan** paling tua (`CG-260826-0001`, 26/08) walau ada cage lebih tua yang masih penuh STORED (`CG-260820-0001`, 20/08, 25 dus utuh). Order baru kedua (5 dus AYM-01, `OUT-260901-0002`) di-generate pick list — FIFO otomatis pilih `CG-260826-0001` (yang PARTIAL, sisa 15 dus) **bukan** `CG-260820-0001` (yang lebih tua tapi masih penuh) — membuktikan aturan "cage sisa selalu prioritas FIFO teratas, terlepas dari tanggal" sungguhan berjalan, bukan cuma kebetulan sejalan dengan urutan tanggal.
- **#16 Export Excel & PDF**: Export PDF di Laporan Stock by Location — klik sukses (200, tidak error). Export Excel — job selesai sungguhan ("Export selesai, 8 baris berhasil diexport"), notifikasi + link "Download .xlsx" muncul & diklik tanpa error — pola sama dengan verifikasi 4-lapis bug Export Excel yang sudah pernah dituntaskan sebelumnya (lihat bagian Developer A), dikonfirmasi masih berfungsi sekarang.
- **Role enforcement** (bonus, di luar checklist §18 tapi bagian dari item "belum diuji" di §7): login sebagai Forklift Driver (`forklift@demo.local`) — nav sidebar cuma tampil Scan Pick & Scan Putaway (UI-level), DAN akses langsung ke `/admin/invoices` (coba lewat URL bar, bypass nav) dapat **403 Forbidden** sungguhan dari server, bukan cuma disembunyikan dari menu.

**Efek samping yang disengaja (data test, bukan bug)**: 2 Outbound Order baru (`OUT-260901-0001`, `OUT-260901-0002`, customer PT Sumber Rejeki Frozen, Tujuan diberi label eksplisit "Test §18...") dan cage `CG-260826-0001` sekarang berstatus Sebagian Diambil (15 dus sisa) — semuanya transaksi asli lewat alur UI sungguhan (bukan seed/tinker), sengaja dibiarkan sebagai bukti hidup pengujian ini, bukan dihapus sepihak oleh agent (penghapusan data di luar batas yang boleh dilakukan agent, sama seperti keputusan di 6.3 di atas) — silakan dibersihkan manual kalau tidak diperlukan lagi.

**Masih belum bisa diuji** (butuh hal di luar akses sesi ini, bukan diabaikan): akurasi tare di perangkat timbangan fisik sungguhan (logic-nya sendiri sudah dites eksplisit lewat `PenimbanganTest`), dan rendering di perangkat Android fisik (butuh device sungguhan, browser automation ini bukan Android asli). #4 (sinyal jaringan) dan #5 (durabilitas label fisik) tetap N/A — eksplisit di luar tanggung jawab developer per review.

---

**✅ UI redesign — palet warna & font (2026-09-02):** Permintaan user — panel Filament direstyle terinspirasi warna logo "AB FRESH" (referensi visual saja, BUKAN nama/logo itu sendiri — lihat catatan T-8 soal label cage, sengaja tidak pernah dicopy ke produk) + layout referensi "Waroeng Command Center" (sidebar + kartu, sudah jadi struktur default Filament). Semua lewat konfigurasi panel bawaan Filament (`->colors()`, `->font()`, `->defaultThemeMode()`), **tanpa custom Tailwind/Vite theme build** — dicek dulu di source Filament (`HasFont` trait, `Color::hex()`) supaya tidak perlu setup `->viteTheme()` yang lebih berisiko:
- `primary`: `Color::hex('#F2994A')` — oranye segar (sisi jeruk logo), gantikan Amber default.
- `success`: `Color::hex('#5B9A3B')` — hijau daun (sisi leaf logo).
- `warning`: tetap `Color::Amber` (sengaja dipertahankan supaya beda jelas dari primary yang sudah pindah dari Amber).
- `danger`/`info`: default Filament (Red/Blue) — tidak diubah, tidak ada alasan spek untuk itu.
- `gray`: `Color::Stone` — nuansa krem hangat, mendekati kesan sidebar reference tanpa custom CSS.
- Font: `Plus Jakarta Sans` via `->font()` (Bunny Font Provider bawaan, auto-inject `<link>`, tidak perlu bundling manual).
- `->defaultThemeMode(ThemeMode::Light)` ditambahkan eksplisit (reference pakai light theme; Filament tetap sediakan toggle dark mode, user bisa switch manual kalau mau).

File yang berubah: `app/Providers/Filament/AdminPanelProvider.php` — cuma bagian konfigurasi panel, tidak menyentuh resource/model/logic apa pun. Diuji: full test suite (225 test) tetap hijau — perubahan ini murni visual, tidak ada test yang bergantung pada warna/font. Diverifikasi lokal via `curl` ke halaman login: `<link>` font Bunny (`plus-jakarta-sans`) & CSS variable `--primary-*`/`--gray-*` baru terkonfirmasi ter-inject dengan benar sebelum push.

**Belum/tidak dikerjakan di scope ini** (di luar permintaan user — cuma warna+font+light mode default): kartu widget Dashboard tidak di-restyle ulang secara struktural (layout Filament bawaan sudah mirip reference: sidebar + top bar + kartu), tidak ada logo/branding "AB FRESH" apa pun yang ditambahkan ke aplikasi (sengaja, sesuai batasan yang sama seperti T-8).

**✅ UI redesign lanjutan — background sidebar dibedakan dari halaman utama (2026-09-02):** Setelah fix warna/font di atas, user sempat lapor "warnanya kok ga berubah" — root cause **bukan gagal deploy**, tapi 2 hal terpisah yang ditemukan lewat verifikasi live di browser sungguhan:
1. Browser sesi ini sudah punya `localStorage theme=system` tersimpan dari sesi kerja sebelumnya, jadi `->defaultThemeMode(Light)` (yang cuma berlaku di kunjungan pertama sebelum ada apa pun di localStorage) tidak pernah kepakai — panel ke-render dark mode, di mana oranye baru & Amber lama nyaris tidak beda kelihatan. Bukan bug, murni artefak browser test session ini (dikonfirmasi: `localStorage.getItem('theme')` = `"system"`). User baru/browser bersih otomatis dapat light mode default tanpa perlu apa pun.
2. **Bug nyata yang ditemukan**: Filament v3 secara default membuat `.fi-sidebar` jadi `lg:bg-transparent` di layar desktop (sengaja "menyatu" dengan `body` yang `bg-gray-50`/Stone-50) — jadi sidebar & background halaman utama SELALU sama warnanya di desktop, `->colors()` custom sekalipun (tidak ada key `->colors()` terpisah untuk sidebar). Ini yang bikin sidebar & page kelihatan "gak ada bedanya" walau warna primary/gray sudah benar berubah.

**Fix**: `->renderHook(PanelsRenderHook::HEAD_END, ...)` di `AdminPanelProvider.php` — inject `<style>` inline (bukan custom Tailwind/Vite theme, sama prinsip zero-build seperti colors/font) yang override `.fi-sidebar` jadi warna solid: krem hangat `#F6EFE0` (light) / `#1F1A15` (dark), + border tipis pemisah (`border-inline-end`). Ditempatkan di `HEAD_END` supaya urutan cascade-nya setelah stylesheet Filament bawaan (menang tanpa perlu `!important` di semua rule, dicek langsung lewat `curl` bahwa `<style>` ini muncul setelah `<link>` CSS Filament di HTML).

---

**✅ UI redesign lanjutan — ruang kosong kanan-kiri di layar lebar (2026-09-02):** User lapor (screenshot layar "Penimbangan & Buat Cage") banyak ruang kosong di kanan-kiri form pada monitor lebar. **Root cause bukan padding form itu sendiri** (`Penimbangan.php`/blade-nya tidak override apa pun) — Filament v3 SECARA DEFAULT membatasi lebar konten SETIAP halaman (Page maupun Resource) ke `max-w-7xl` (1280px, lihat `vendor/filament/filament/resources/views/components/layout/index.blade.php`) terlepas dari lebar browser, jadi di monitor >1280px selalu ada margin kosong simetris kiri-kanan — ini panel-wide, bukan spesifik ke satu halaman.

**Fix**: `->maxContentWidth(MaxWidth::Full)` di `AdminPanelProvider.php` — berlaku ke semua Page/Resource sekaligus lewat satu baris config panel (bukan per-halaman), gutter kecil bawaan (`px-4 md:px-6 lg:px-8`) tetap dipertahankan supaya konten tidak mepet ke tepi browser. **Sengaja TIDAK menyentuh** halaman Login/auth (`getSimplePageMaxContentWidth()`, terpisah dari `maxContentWidth()`) — form login memang seharusnya tetap sempit di tengah, dicek via `curl` bahwa halaman login tetap `max-w-sm`/`max-w-lg` seperti semula, hanya halaman dalam panel (dashboard, form, tabel) yang melebar. Dikonfirmasi lewat `php artisan tinker`: `filament()->getMaxContentWidth()` → `MaxWidth::Full`.

File yang berubah: `app/Providers/Filament/AdminPanelProvider.php` saja. Diuji: full test suite (225 test) tetap hijau. **PR dibuat dulu untuk direview sebelum merge** (atas permintaan user, beda dari alur biasa sesi ini yang langsung merge setelah tes hijau) — **user sendiri yang merge PR #45** setelah review, sudah live di `intern.getcore.id`.

---

**✅ UI redesign — Fase 1: topbar & global search (2026-09-02):** User kirim referensi visual (screenshot dashboard "NexaFlow") — sidebar struktur SUDAH disukai (tidak diubah), tapi minta topbar diganti (bukan wordmark polos + bell + avatar seperti sekarang) + grafik/insight di tiap halaman Overview + animasi. Diminta presentasi rencana dulu sebelum coding (dijawab lewat pesan terpisah, phasing: topbar → header per-halaman → chart per Overview → animasi) — ini Fase 1 dari rencana itu, fase-fase lain menyusul terpisah, TIDAK di-merge otomatis (instruksi eksplisit user: "jangan langsung merge juga").

**Search bar** (elemen baru paling signifikan, bukan cuma restyle): Filament SEBENARNYA sudah punya global search bar bawaan (livewire `GlobalSearch`, dirender otomatis kalau `filament()->isGlobalSearchEnabled()` true) — tapi tidak pernah muncul sama sekali di app ini, karena butuh MINIMAL SATU Resource "boleh dicari" (`canGloballySearch()`), yang bergantung ke `$recordTitleAttribute` per Resource -- default-nya `null` di SEMUA Resource kita (belum pernah di-set dari awal proyek), jadi `getGloballySearchableAttributes()` bawaan selalu balik `[]`. Ditambahkan `$recordTitleAttribute` + `getGloballySearchableAttributes()` eksplisit ke 6 Resource yang paling sering dicari manual:
- `CageResource`: cage_id, barcode, lot_no
- `CustomerResource`: nama, kode
- `ProductResource`: kode, deskripsi
- `InboundOrderResource`: no, container_no, asn_no
- `OutboundOrderResource`: no, tujuan, no_kendaraan
- `InvoiceResource`: no

Role-gating tetap otomatis berlaku (`canGloballySearch()` sudah lewat `canAccess()` yang sama dipakai menu/halaman) — TIDAK butuh guard tambahan, tapi tetap dites eksplisit (Forklift Driver cari nama Customer → tidak muncul di hasil, sama seperti Customer tidak muncul di sidebar dia).

**Topbar visual**: `->renderHook(HEAD_END, ...)` ditambah aturan `.fi-topbar > nav` — border-bottom + shadow lembut warna hangat (konsisten dengan border sidebar dari fix sebelumnya), supaya topbar kelihatan sebagai elemen terpisah dari konten, bukan menyatu rata seperti sebelumnya. Restrukturisasi topbar yang lebih besar (gaya "floating card" penuh seperti referensi NexaFlow, avatar stack, dst.) sengaja BELUM dikerjakan di fase ini — ditunda sampai user lihat hasil fase 1 & kasih komentar, sesuai alur yang diminta.

File yang berubah: `AdminPanelProvider.php` + 6 Resource class (cuma tambah 2 properti/method masing-masing, tidak menyentuh form/table/logic lain) + test baru `tests/Feature/GlobalSearchTest.php` (5 test: search enabled, cari Cage by cage_id/lot/barcode, cari Customer by partial nama, cari Invoice by no, role gating Forklift Driver). Diuji: full test suite 230 test (225 lama + 5 baru) tetap hijau. **PR #46 sudah di-merge user & di-deploy** — diverifikasi live di `intern.getcore.id`: ketik "Sumber Rejeki" di search bar topbar, muncul hasil sungguhan "PT Sumber Rejeki Frozen" (grup "Pelanggan"), cocok dengan data asli di tabel dashboard.

---

**✅ UI redesign — hapus tulisan "FIFO" dari label Pick List (2026-09-02, PR #47, belum merge):** User minta tulisan "FIFO" dihapus dari UI. Dihapus dari 3 tempat yang murni LABEL (bukan teks penjelasan): nav label & page title `PickList.php` ("Pick List + FIFO" → "Pick List"), tombol generate di `pick-list.blade.php` ("Generate Pick List (FIFO)" → "Generate Pick List"), quick-link di `outbound-overview.blade.php` ("Pick List + FIFO" → "Pick List"). **Sengaja tidak disentuh**: nama class `FifoService` (bukan teks UI), komentar kode, dan helper text alasan override manual (`"Wajib diisi — kenapa cage FIFO otomatis diganti manual"`) — itu teks edukatif yang menjelaskan LOGIKA ke admin, beda konteks dari label judul/tombol. Diuji: full suite 230 test tetap hijau (tidak ada test yang gantung ke teks lama). **Sengaja belum di-PR/merge** (instruksi eksplisit user: "jangan langsung PR").

---

**✅ UI redesign lanjutan — box logo sidebar disamakan warnanya (2026-09-02, belum di-branch/PR):** User lapor (screenshot) box "WMS Cold Storage" di atas sidebar warnanya beda (putih) dari sidebar di bawahnya (krem `#F6EFE0`). **Root cause**: `.fi-sidebar-header` adalah elemen TERPISAH dari `.fi-sidebar` di markup Filament (lihat `vendor/filament/filament/resources/views/components/sidebar/index.blade.php`), punya `bg-white` eksplisit + `ring-1`/`shadow-sm` sendiri yang TIDAK otomatis ikut ketika `.fi-sidebar` di-override sebelumnya (fix sidebar sebelumnya cuma menyasar `.fi-sidebar`, bukan `.fi-sidebar-header`).

**Fix**: tambah blok CSS baru di `->renderHook(HEAD_END, ...)` yang sama — `.fi-sidebar-header` disamakan ke krem `#F6EFE0` (light) / `#1F1A15` (dark), `box-shadow: none` (hapus ring/shadow bawaan yang jadi bikin box ini kelihatan terpisah), border-bottom tipis sebagai pengganti (konsisten dengan pola border di elemen lain). Dicek via `curl` bahwa rule ini muncul benar di HTML setelah stylesheet Filament bawaan. Diuji: full suite 230 test tetap hijau (perubahan CSS murni). Awalnya sengaja belum push/PR (instruksi user saat itu: "jangan langsung PR") — **sekarang di-bundle jadi satu PR bareng Fase 2-4 di bawah** (branch diganti nama dari `ui-sidebar-header-bg-match` ke `ui-dashboard-redesign-phase-2-3-4`, commit ini jadi commit pertama di branch itu).

---

**✅ UI redesign — Fase 2, 3, 4 sekaligus: header per-halaman, chart/insight, animasi (2026-09-02):** Lanjutan Fase 1 (topbar & search) — user minta 3 fase sisanya dijalankan sekaligus lalu di-bundle jadi satu PR & di-merge (beda dari Fase 1 yang satu PR per fase).

**Fase 2 — Header per halaman**: tiap 6 halaman Overview + Dashboard dapat `getSubheading()` (Filament bawaan, `BasePage::getSubheading()`, tidak perlu apa pun tambahan). 4 dari 6 Overview (Inbound/Outbound/Invoicing) + Dashboard baru juga dapat `getHeaderActions()` — tombol aksi cepat yang nunjuk ke alur kerja paling relevan di halaman itu (mis. "Timbang & Buat Cage" di Inbound Overview). Putaway/MasterData/Laporan Overview SENGAJA tidak dikasih tombol -- tidak ada satu aksi utama yang jelas (quick-link grid yang sudah ada sudah cukup). **Dashboard sendiri butuh trik**: sebelumnya panel pakai `Filament\Pages\Dashboard` bawaan langsung (`->pages([Pages\Dashboard::class])`), tidak bisa di-subheading tanpa subclass -- dibuat `App\Filament\Pages\Dashboard extends \Filament\Pages\Dashboard` (cuma override `getSubheading()`), didaftarkan lewat `discoverPages()` yang sudah ada (BUKAN didaftar manual lagi lewat `->pages()` -- kalau keduanya sekaligus, dua class beda dengan `routePath` sama-sama `/` akan TABRAKAN route). Dicek `php artisan route:list` cuma ada 1 route `filament.admin.pages.dashboard` setelah perubahan, tidak dobel.

**Fase 3 — Chart & insight**: kartu angka tulis-tangan di tiap halaman Overview dipindah ke `StatsOverviewWidget`/`ChartWidget` RESMI Filament (Chart.js sudah dibundel Filament sendiri, TIDAK ada dependency/library baru):
- `InboundOverviewStatsWidget`, `OutboundOverviewStatsWidget`: sparkline (`Stat::make()->chart([...])`) di angka yang punya histori harian NYATA (Inbound Order/Cage dibuat/Pick selesai per hari, 7 hari terakhir) -- angka snapshot status sekarang (mis. "Cage Menunggu Putaway") SENGAJA tidak dikasih chart, supaya tidak menyesatkan (bukan tren, cuma angka satu waktu).
- `InvoicingOverviewStatsWidget` + `InvoiceStatusChartWidget` (doughnut Draft/Terbit/Lunas), `PutawayOverviewStatsWidget` + `OccupancyChartWidget` (doughnut Kosong/Sebagian/Penuh, sumber data SAMA PERSIS `Location::occupancySummary()` yang dipakai LaporanOkupansi -- tidak dihitung ulang beda definisi).
- `OperationalOverviewWidget` (Dashboard) TIDAK dibuat ulang -- cuma `getStats()` ditambah `->chart()` di 2 dari 5 stat (Inbound/Outbound Hari Ini, satu-satunya yang punya histori harian nyata), `computeStats()` (dipakai `OperationalOverviewWidgetTest`) SENGAJA TIDAK diubah bentuknya sama sekali.
- Trend 7-hari dihitung lewat trait baru `App\Filament\Widgets\Concerns\HasDailyTrend` -- grouping tanggal dilakukan di PHP (ambil baris mentah lalu `groupBy` Carbon date), BUKAN `GROUP BY` SQL mentah, supaya portable lintas SQLite (test) & Postgres (production) tanpa peduli kolom `date` vs `datetime`.
- Insight list baru (bukan chart, tabel kecil query langsung): "Inbound Order Belum Selesai" (Inbound), "Outbound Order Masih Berjalan" + umur hari (Outbound), "Cage Menunggu Putaway Terlama" + umur hari (Putaway). "Piutang per Pelanggan" (Invoicing) SUDAH ada sebelumnya, dipertahankan apa adanya. MasterData/LaporanOverview SENGAJA tidak dikasih chart/insight baru -- angkanya statis (jumlah master data) atau sudah lengkap di laporan yang ditautkan, chart baru di situ cuma jadi dekorasi.

**Fase 4 — Animasi**: CSS murni (extend `<style>` di `->renderHook(HEAD_END, ...)` yang sama, tidak ada Alpine/JS baru) -- `@keyframes wms-fade-in-up` (fade + slide 8px) diterapkan ke `.fi-wi-stats-overview-stat`/`.fi-wi-chart` (kelas bawaan Filament, otomatis kena semua stat/chart widget di app, termasuk yang sudah ada) + class baru `.wms-animate-in` (ditambahkan manual ke kartu quick-link & tabel insight di tiap blade Overview). Stagger ringan lewat `:nth-child` (delay 0-300ms, dibatasi 6 supaya tidak perlu daftar tak terbatas). Sparkline & doughnut chart TIDAK perlu animasi tambahan -- Chart.js (dibundel Filament) sudah animasi masuk otomatis dari bawaannya sendiri. `prefers-reduced-motion: reduce` dihormati (animasi dimatikan). Angka count-up (0 → nilai akhir) SENGAJA TIDAK dikerjakan -- butuh publish/override view Filament bawaan buat stat value (`vendor/filament/widgets/resources/views/stats-overview-widget/stat.blade.php`) yang lebih berisiko/besar dibanding CSS murni di atas; kalau user masih mau ini secara spesifik, bisa jadi item terpisah.

**Bug ditemukan & diperbaiki saat mengerjakan**:
1. Tombol header action awal InvoicingOverview mengarah ke `InvoiceResource::getUrl('create')` -- **route itu memang tidak pernah ada** (`InvoiceResource::getPages()` cuma `index`+`edit`, invoice dibuat lewat action modal "Generate Invoice Bulanan" di header tabel `ListInvoices`, bukan form create terpisah). Ketauan dari test yang crash (`RouteNotFoundException`), bukan tebakan -- diperbaiki jadi link ke `getUrl('index')`.
2. Filament header widget LAZY by default (`x-intersect`, baru render begitu masuk viewport) -- di request sungguhan langsung kepicu (elemen kelihatan begitu halaman dimuat, IntersectionObserver cek visibilitas SAAT INI juga, bukan cuma event scroll masa depan), TAPI `Livewire::test(Page::class)` headless tidak pernah men-trigger observer itu sama sekali, jadi HTML yang di-assert cuma skeleton `animate-pulse` kosong. Ketauan dari dump HTML mentah (bukan asumsi) sebelum nulis ulang test -- solusinya BUKAN mengubah widget jadi non-lazy (itu justru mengubah perilaku production demi lolos test), tapi test widget content lewat `Livewire::test(Widget::class)` LANGSUNG (tidak lewat parent page) + `getVisibleHeaderWidgets()` untuk verifikasi widget yang benar terdaftar & lolos role gating di halaman.

**Test**: `tests/Feature/OverviewPagesTest.php` ditulis ulang (assertion HTML widget-owned dihapus, diganti assert `getVisibleHeaderWidgets()` + konten yang TETAP dimiliki halaman langsung seperti subheading/insight list/piutang table) + 6 file test baru per widget (`InboundOverviewStatsWidgetTest`, `OutboundOverviewStatsWidgetTest`, `InvoicingOverviewStatsWidgetTest`, `InvoiceStatusChartWidgetTest`, `PutawayOverviewStatsWidgetTest`, `OccupancyChartWidgetTest`) -- masing-masing tes `computeStats()`/`computeCounts()` langsung dengan data nyata + 1 tes role-gating (`canView()` false untuk role non-back-office). Full suite: 242 test (230 lama + 12 baru) tetap hijau.

**Efek samping (perbaikan tambahan, bukan bug baru)**: quick-link "Pick List + FIFO" di `outbound-overview.blade.php` ikut diganti jadi "Pick List" saat file itu ditulis ulang -- overlap dengan PR #47 (FIFO label removal) yang masih terbuka terpisah, PR #47 kemungkinan perlu direbase/sebagian isinya jadi redundan setelah PR ini merge (2 file lain di PR #47 -- `PickList.php`, `pick-list.blade.php` -- tidak overlap, tetap valid).

---

**✅ Insight batch — informasi baru di Dashboard & tiap Overview (2026-09-02):** User bilang Overview/Dashboard "kurang banget" informasinya setelah Fase 2-4 -- diminta brainstorm dulu (TANPA coding), lalu diminta implementasikan semua yang diajukan. Semua item di bawah pakai data yang SUDAH ADA di skema (tidak ada migrasi/kolom baru) -- 2 ide awal (rata-rata lead time inbound→stored, rate override lokasi putaway) DIBATALKAN pas riset karena TIDAK ADA kolom yang menyimpan histori-nya (`updated_at` cage tidak reliable buat lead time karena bisa ke-overwrite event lain; alasan override putaway di `ScanPutaway.php` cuma hidup di memori Livewire session, tidak pernah disimpan ke DB) -- dropped, bukan dipaksakan dengan data yang menyesatkan.

**Dashboard** — 2 widget baru + delta di widget lama:
- `AttentionWidget` ("Perlu Perhatian"): 3 list (cage Hold/Damaged, cage mendekati expiry, invoice Terbit terlama) -- sebelumnya cuma ANGKA gabungan atau tidak ada sama sekali.
- `RecentActivityWidget`: cuplikan 5 baris terakhir dari `activity_logs` -- **keterbatasan yang sudah ada sebelumnya, bukan bug baru**: `ActivityLogger` baru terhubung ke write-path sisi A (Penimbangan/Putaway), jadi cuplikan ini HANYA aktivitas inbound/putaway untuk sekarang -- ditulis eksplisit di heading widget, bukan didiamkan.
- `OperationalOverviewWidget`: Inbound/Outbound Hari Ini dapat `->description()` "+N dari kemarin"/"-N dari kemarin" -- `computeStats()` (dipakai test lama) TIDAK diubah bentuknya, cuma ditambah 2 key baru.

**Inbound Overview**:
- `InboundOverviewStatsWidget` +1 Stat "Data Kurang Lengkap" -- order AKTIF (belum selesai) yang container_no/asn_no-nya kosong.
- Insight baru "Top Supplier Bulan Ini" -- kolom `supplier` di InboundOrder sudah ada sejak awal proyek, TIDAK PERNAH ditampilkan di layar manapun sampai sekarang.

**Putaway Overview**:
- Insight baru "Okupansi per Chamber" -- breakdown per chamber (bukan cuma gabungan seluruh gudang seperti `OccupancyChartWidget`), progress bar per chamber dengan warna berjenjang (hijau/amber/merah).
- Insight baru "Cage Hold/Damaged di Gudang" -- beda sudut pandang dari `AttentionWidget` (Dashboard gabung semua status aktif, ini spesifik yang SUDAH tersimpan/STORED).

**Outbound Overview** — `OutboundOverviewStatsWidget` +3 Stat, semuanya dari kolom yang sudah ada tapi belum pernah diagregasi:
- "Override Rate FIFO" -- % pick yang `alasan_override`-nya terisi (cage FIFO diganti manual).
- "Akurasi Pick" -- % pick yang sudah discan dengan `dus_aktual` PERSIS SAMA dengan `dus_rencana`.
- "Rata-rata Pick → Gate-Out" -- durasi rata-rata dari pick sampai gate-out, buat pick yang punya kedua timestamp.

**Invoicing Overview** — gap paling besar sebelumnya: TIDAK ADA satu pun tempat yang menunjukkan "uang dari waktu ke waktu", semua snapshot titik waktu:
- `RevenueChartWidget` (bar chart) -- total invoice per bulan, 6 bulan terakhir, dikelompokkan by `created_at` (konsisten dengan definisi "Invoice Bulan Ini" yang sudah ada, bukan definisi ketiga yang beda sendiri).
- Insight baru "Aging Piutang" -- bucket 0-30/31-60/61-90/90+ hari. **TIDAK ADA kolom `due_date` di skema `invoices`** -- bucket dihitung dari umur `periode_akhir` (akhir periode billing), proxy paling masuk akal yang tersedia, ditulis eksplisit di UI (bukan disamarkan sebagai tanggal jatuh tempo sungguhan).
- Insight baru "Top Pelanggan Tahun Ini (Semua Status)" -- beda cakupan dari "Piutang per Pelanggan" yang sudah ada (Terbit-only) -- ini SEMUA status, gambaran "siapa pelanggan paling besar nilainya" bukan cuma yang masih nunggak.

**Master Data Overview**:
- Insight baru "Pelanggan Tanpa Master Tarif" -- `Customer::whereDoesntHave('rateCards')`, satu-satunya insight "aktif" yang masuk akal untuk halaman ini (sisanya memang murni hitungan statis, sengaja tidak dipaksakan chart/insight lain).

**Laporan Overview**: sengaja tidak disentuh (pure link-hub, sudah didiskusikan sebelumnya, user tidak keberatan).

**Test**: 3 file test widget baru (`AttentionWidgetTest`, `RecentActivityWidgetTest`, `RevenueChartWidgetTest`), 5 file test lama diperluas (`InboundOverviewStatsWidgetTest`, `OutboundOverviewStatsWidgetTest`, `OperationalOverviewWidgetTest`, `AdminDashboardWidgetsTest` -- widget baru Dashboard ditambah ke assertion array, `OverviewPagesTest` -- 4 test baru untuk insight per halaman + 1 assertion lama diperbaiki karena scope-nya memang berubah [`PT Draft Saja` sekarang MEMANG muncul di tabel "Top Pelanggan" yang cakupannya semua status, `assertDontSee` page-wide yang lama jadi salah kalau dipertahankan]). Full suite: **259 test** (243 lama + 16 baru) tetap hijau.

---

**✅ UI redesign lanjutan — judul "Home", sidebar dikecilin, Scan Putaway dipercantik (2026-09-02):**
- **Judul Dashboard "Dasbor" → "Home"**: "Dasbor" itu terjemahan BAWAAN Filament sendiri untuk locale 'id' (`vendor/filament/filament/resources/lang/id/pages/dashboard.php`), bukan teks yang pernah kita tulis manual. `App\Filament\Pages\Dashboard::$title` di-set eksplisit ke `'Home'` -- otomatis dipakai baik untuk page heading maupun nav label sidebar (keduanya fallback ke `$title` di `Filament\Pages\Dashboard::getNavigationLabel()`/`getTitle()`), tidak perlu sentuh file terjemahan vendor.
- **Sidebar dikecilin**: `->sidebarWidth('16rem')` di `AdminPanelProvider.php` (default Filament 20rem/320px → 16rem/256px). Pakai method resmi panel Filament (bukan override CSS manual di render hook) karena ini juga otomatis sinkron dengan variabel `--sidebar-width` yang dipakai perhitungan JS collapse/expand sidebar -- override CSS manual berisiko out-of-sync.
- **Scan Putaway dipercantik**: murni visual, TIDAK ada logic yang disentuh (dikonfirmasi: semua 8 test `ScanPutawayTest` -- scan cage → scan lokasi → alasan override → simpan -- tetap hijau tanpa perubahan). Kartu "Sedang Diproses" pindah dari abu-abu polos ke aksen primary oranye, input scan & kedua tabel (Menunggu Putaway, Berhasil Di-Putaway Sesi Ini) dibungkus card style yang sama dipakai di semua halaman Overview (`rounded-xl bg-white shadow-sm ring-1`), pemilihan alasan override diganti dari radio HTML polos jadi kartu radio yang bisa diklik (touch-friendly, penting karena dipakai driver forklift di HP), ditambah subheading.

Diuji: full suite tetap 259 test hijau (perubahan CSS/blade/1 properti judul, tidak ada logic baru).

---

**✅ Dark mode dimatikan sepenuhnya — settingan default dipaksa cerah, termasuk login page (2026-09-02):** User minta settingan default dibuat cerah + login page disesuaikan. `->defaultThemeMode(ThemeMode::Light)` (sudah ada sejak awal redesign) TERNYATA tidak cukup -- itu cuma "default kalau `localStorage.theme` masih kosong", begitu ada apa pun tersimpan di situ (browser mana pun yang PERNAH ditoggle ke dark/system sebelumnya -- persis pola bug yang sama ditemukan sesi ini di catatan sidebar background sebelumnya) nilai itu yang menang, DI SEMUA HALAMAN termasuk login (satu base layout yang sama, `vendor/filament/filament/resources/views/components/layout/base.blade.php`).

**Fix**: `->darkMode(false)` di `AdminPanelProvider.php` -- method resmi Filament yang benar-benar MEMATIKAN dark mode (bukan cuma ganti default): `base.blade.php` punya cabang khusus begitu `hasDarkMode()` false, SELALU `localStorage.setItem('theme', 'light')` di SETIAP load, menang atas localStorage lama & preferensi OS sekalipun. Tombol toggle di user menu juga otomatis hilang (Filament sendiri yang menyembunyikannya lewat kondisi `hasDarkMode() && !hasDarkModeForced()`). `->defaultThemeMode(Light)` TETAP dipertahankan sebagai fallback yang benar kalau suatu saat dark mode diaktifkan lagi. Rule CSS `html.dark ...` di render hook (sidebar/topbar dark variant dari fix-fix sebelumnya) TIDAK dihapus -- dikasih catatan jadi DORMANT (tidak akan pernah nyala lagi selama dark mode mati), bukan dihapus, supaya gampang dihidupkan lagi kalau perlu.

Diuji: test baru `AdminPanelThemeTest` (`filament()->hasDarkMode()` === false) + verifikasi lokal via `curl` bahwa script `localStorage.setItem('theme', 'light')` muncul tanpa syarat di halaman login. Full suite: 260 test (259 lama + 1 baru) tetap hijau.

---

**✅ "Overview" dipindah jadi item paling atas di tiap sub-menu sidebar (2026-09-02):** User minta "Overview" selalu jadi item pertama di grup navigasinya masing-masing (Inbound → Overview di atas, Outbound → Overview di atas, dst). **Root cause bukan salah urutan file/kode** -- `navigationSort = -1` yang sudah di-set di keenam *Overview page (Inbound/Outbound/Putaway/Invoicing/MasterData/Laporan) sejak Fase 2 TERNYATA tidak cukup: `-1` itu JUGA nilai DEFAULT Filament untuk item MANA PUN yang tidak eksplisit set `navigationSort` sama sekali (`NavigationItem::getSort()` di vendor Filament balikin `?? -1`) -- jadi "Overview" cuma SERI dengan semua item lain di grup yang sama (Cetak Label Cage, Penimbangan, dst, semuanya tidak pernah di-set `navigationSort`), dan kalah di tie-break (urutan discovery/alfabetis file).

**Fix**: `navigationSort` di keenam *Overview page dinaikkan dari `-1` ke `-2` -- angka yang jelas lebih kecil dari default `-1` mana pun, jadi selalu menang. Dikonfirmasi lewat `php artisan tinker` (baca `filament()->getNavigation()` langsung, bukan asumsi) untuk keenam grup sebelum & sesudah fix.

Diuji: test regresi baru `NavigationOverviewOrderTest` -- assert item pertama di keenam grup adalah "Overview", supaya tidak kebobol lagi kalau ada halaman baru ditambah nanti dengan `navigationSort` default (yang diam-diam juga `-1`). Full suite: **261 test** (260 lama + 1 baru) tetap hijau.

---

**✅ Sweep menyeluruh seluruh aplikasi — bug ditemukan & diperbaiki, dirapihin (2026-09-02):** User minta ditelusuri semua fitur/tombol di seluruh web, bug dibenerin, yang berantakan dirapihin. Dijalankan via browser sungguhan (login ulang tanpa sengaja ke-logout saat eksplorasi menu user — diminta izin dulu sebelum login lagi pakai kredensial tersimpan browser, sesuai batasan submit form) menyusuri semua grup navigasi: Dashboard, Inbound (5 halaman), Putaway (2), Outbound (5), Invoicing (3), Laporan (7), Master Data (7), Pengaturan (2).

**Bug sistemik ditemukan — akar masalah tunggal, dampak ke banyak halaman**: project ini TIDAK punya build Tailwind sendiri yang men-scan blade file kita (`->colors()` Filament cuma inject CSS custom property, BUKAN men-generate utility class baru). CSS yang dimuat (`vendor/filament/filament/dist/theme.css`) di-compile dari SOURCE FILAMENT SENDIRI saat mereka build package -- class Tailwind literal yang kita tulis di blade kita (`bg-danger-500`, `text-warning-600`, `hover:ring-primary-500`, `h-2`, dst) TIDAK OTOMATIS dapat CSS kecuali KEBETULAN sama persis dengan class yang Filament sendiri pakai di komponennya. Kalau tidak, HTML-nya tetap ada tapi TIDAK ADA gaya sama sekali (silent no-op, bukan error yang kelihatan di console). Dibuktikan langsung: `grep -c "\.bg-danger-500\b" vendor/filament/filament/dist/theme.css` → 0, dicek juga computed style elemen live (`getComputedStyle().color` balik hitam default, bukan warna yang dimaksud).

**Halaman yang kena** (baik dari redesign sesi ini maupun kode lama Developer A):
- `putaway-overview.blade.php`: bar progress "Okupansi per Chamber" TIDAK KELIHATAN SAMA SEKALI (bg-danger/warning/success-500, h-2, duration-700 semuanya no-op).
- `scan-putaway.blade.php`: kartu "Sedang Diproses", box konfirmasi alasan override, ikon-ikon -- semua warna primary/warning/success-nya tidak pernah nyala (dicek langsung: `getComputedStyle` ikon jam di "Menunggu Putaway" balik `rgb(12,10,9)` hitam, bukan amber).
- 6 halaman Overview (Inbound/Outbound/Putaway/Invoicing/MasterData/Laporan): hover ring oranye di SEMUA kartu quick-link (`hover:ring-primary-500`) tidak pernah nyala sejak dibuat.
- `master-data-overview.blade.php` & `scan-pick.blade.php`: tint krem-oranye di kotak ikon (`bg-primary-50`) tidak pernah nyala.
- `laporan-okupansi.blade.php` (kode LAMA, bukan dari sesi ini): "Kosong" & "Terisi Sebagian" tidak berwarna -- "Penuh" KEBETULAN tetap merah (`text-danger-600` kebetulan ada di compiled CSS), itu yang bikin bug ini tidak ketauan lama (cuma 2 dari 3 yang kelihatan salah, bukan 3-3-nya).
- `laporan-inbound.blade.php` (kode LAMA): ikon & judul "DRAFT — belum dikonfirmasi" harusnya amber, render hitam polos.

**Fix**: diganti inline `style="...rgb(var(--{color}-{shade}))"` (CSS custom property yang Filament SUNGGUHAN selalu inject dari `->colors()`, dijamin ada apa pun isi compiled CSS bundle-nya) di tempat yang cuma sekali pakai, atau class CSS baru yang didaftarkan SEKALI di `AdminPanelProvider::renderHook()` (`.wms-hover-ring-primary`, `.wms-bg-primary-tint`, `.wms-reason-option:has(:checked)`) untuk pola yang berulang di banyak file -- supaya tidak nulis inline style yang sama berkali-kali. `.wms-hover-ring-primary` manfaatkan variable `--tw-ring-color` yang SUDAH dipakai `.ring-1` bawaan Filament (dicek langsung di compiled CSS), jadi cukup override variable-nya saat hover, tidak perlu bikin box-shadow sendiri.

**Bug kedua ditemukan (tidak berhubungan)**: kolom "Umur" di `outbound-overview.blade.php` & `putaway-overview.blade.php`, plus bucket aging piutang di `InvoicingOverview.php`, nampilin/menghitung angka desimal mentah (mis. "7.431418949213 hari") -- `diffInDays(now())` membandingkan kolom DATE (jam 00:00:00) dengan `now()` (jam SEKARANG), tidak dibulatkan. Bukan cuma kosmetik untuk yang di InvoicingOverview -- bisa salah BUCKET tepat di angka perbatasan (invoice umur "30 hari pas" bisa kehitung 30.4 hari tergantung jam berapa request jalan, kebobol masuk bucket 31-60 padahal harusnya masih 0-30). Diganti `diffInDays(today())` (today() sudah midnight) -- pola yang SUDAH BENAR di kode lama `LaporanAgingStock.php` (`->startOfDay()->diffInDays(now()->startOfDay())`), cuma belum diikuti konsisten di 3 tempat baru ini.

**Bug ketiga (stale documentation, ditemukan lewat data sungguhan)**: widget "Aktivitas Terbaru" di Dashboard (dibuat sesi ini) dikasih heading eksplisit "(Inbound & Putaway)" berdasarkan catatan lama yang bilang write-path Developer B belum terhubung ke `ActivityLogger`. Pas dicek live di browser, ada baris `outbound.pick` beneran muncul di tabelnya -- ketauan lewat `grep ActivityLogger::record` di seluruh `app/`: `PartialPickService`, `GateOutService`, `InvoiceGenerationService` SEMUANYA sudah memanggil ActivityLogger (entah kapan ditambahkan, catatannya tidak ikut diperbarui). Diperbaiki di 3 tempat: `ActivityLogger.php` (sumber klaim lama), `LogAktivitas.php`, `RecentActivityWidget.php` (heading & docblock) -- supaya tidak dikutip lagi jadi stale claim di tempat lain.

**Tidy-up (2026-09-02)**: SEMUA class `dark:*` dihapus dari `resources/views/filament/` (bukan cuma yang kena bug warna di atas) -- sudah 100% dead code sejak `->darkMode(false)` (fix sebelumnya), `.dark` tidak akan pernah lagi ditambahkan Filament ke elemen manapun.

**Temuan yang TIDAK bisa diselesaikan sesi ini, dilaporkan apa adanya**: navigasi ke `/admin/activity-log` sempat menunjukkan "Security error" di tool browser-automation, dengan gejala yang LEBIH KUAT dari kejadian serupa sebelumnya (`/admin/laporan-movement-log`) -- kali ini bahkan `javascript_tool` gagal attach ke tab ("Cannot attach to this target"), konsisten dengan interstitial keamanan native Chrome yang BENERAN aktif (bukan cuma gagal render frame biasa), bukan dipastikan cuma artefak tooling. Diverifikasi server-side SEHAT lewat 2 cara independen (curl → 302 redirect normal ke login, request HTTP Kernel langsung dengan sesi asli → 200, konten benar, tidak ada exception) -- tapi ini TIDAK membuktikan/membantah apakah Google Safe Browsing beneran menandai domain/URL ini di sisi Chrome (sama seperti kejadian awal sesi ini yang juga tidak pernah terselesaikan tuntas, WebFetch/WebSearch untuk cek Transparency Report Google gagal karena masalah tool). Browser tool sempat/masih tidak responsif (timeout "host client may be unreachable") pas mencoba verifikasi visual final setelah deploy -- perlu dicoba lagi nanti, atau user cek sendiri.

**Susulan (dicek ulang sekali lagi, jangan cuma percaya sudah lengkap)**: setelah rewrite pertama, di-grep ULANG `class="..."` sungguhan (bukan yang kena dedup false-positive di grep pertama) -- ketemu 3 lagi yang kelewat: `focus:ring-primary-500` di `barcode-scan-input.blade.php` (input HID/manual utama, DIPAKAI DI SEMUA halaman Scan -- ring fokus oranye tidak pernah nyala di mana pun), `border-warning-500`/`bg-warning-50` di `scan-pick.blade.php` (box "Partial pick -- wajib timbang ulang"), `text-warning-600` di `attention-widget.blade.php` (tanggal Mendekati Expiry). Diperbaiki dengan pola yang sama (class baru `.wms-focus-ring-primary`, mandiri/tidak bergantung utility ring lain -- salah satu titik pakainya, dropdown pilih kamera, tidak punya utility ring/width apa pun sebagai dasar). Cross-check terakhir: SEMUA class `wms-*` yang dipakai di blade sudah didefinisikan di render hook, tidak ada yang typo atau kelupaan.

**Test**: 1 assertion baru ditambahkan ke `OverviewPagesTest::test_putaway_overview_shows_chamber_occupancy_and_hold_damaged_cages_in_storage()` -- assert HTML sungguhan mengandung `background-color: rgb(var(--success-500))` (bukan cuma "kartunya ada"), assert class lama (`bg-danger-500` dkk) TIDAK ADA lagi, assert format "Umur" bilangan bulat bukan desimal. Full suite: **261 test** tetap hijau.

**✅ (2026-09-03) Login page redesign + 3 tidy-up kecil dari laporan live, keduanya sudah di-`main` (PR #54, #55):**

- **Login split-screen**: halaman login default Filament (kartu putih terpusat, `components/layout/simple.blade.php`) diganti custom split-screen (panel kiri gelap branding/tagline, panel kanan form) sesuai referensi visual yang dikasih user, warna/font disamakan dengan palet yang sudah ada (`AdminPanelProvider::colors()`, BUKAN warna baru). Butuh override `$view` DAN `$layout` sekaligus (layout `simple` bawaan memaksa kartu terpusat, tidak ada cara resmi opt-out per halaman) — `App\Filament\Pages\Auth\Login` + `resources/views/filament/components/layout/login.blade.php` + `resources/views/filament/pages/auth/login.blade.php`. Field email/password/remember/tombol tetap komponen resmi Filament, tidak disentuh (validasi/rate-limit/warna tombol otomatis tetap benar).
- **Simpan button Pengaturan**: dulu `<x-filament::button class="mt-4">` rata kiri ngambang di bawah Section terakhir — dikasih garis pemisah + rata kanan (pola action-bar standar).
- **"per halaman" tidak lagi center**: root cause di grid pagination Filament sendiri (`1fr_auto_1fr`) — kolom 3 kosong kalau tabel cuma 1 halaman, bikin dropdown per-halaman (kolom 2, auto-width) kelihatan pas di TENGAH baris. Fix lewat view override resmi Laravel (`resources/views/vendor/filament/components/pagination/index.blade.php` — otomatis menang dari view package aslinya, BUKAN edit `vendor/` langsung, lihat komentar di file), rata kanan kalau tidak ada daftar nomor halaman, perilaku lama dipertahankan kalau ada (multi-halaman).
- **Kartu chart Invoicing Overview beda tinggi**: `InvoiceStatusChartWidget`/`RevenueChartWidget` beda `$maxHeight` (240px vs 260px) — disamakan 260px.

**⚠️ (2026-09-03) Scan Pick — kebocoran data lintas customer ke Forklift Driver, DITEMUKAN & DIPERBAIKI dari laporan user (screenshot), bukan hasil sweep terjadwal:** langkah pertama layar Scan Pick sebelumnya dropdown "Pilih Outbound Order" yang nampilin **nomor order + NAMA CUSTOMER semua order aktif** — `canAccess()` layar ini terbuka untuk role Forklift Driver (`canScanPick()`), bukan cuma back office, jadi siapa pun pegang device scan bisa lihat seluruh order book lintas customer sebelum scan apa pun. Beda sendiri dari pola scan-dulu yang dipakai `ScanPutaway`/`ScanGateOut` (`ScanGateOut` bahkan eksplisit di docblock-nya: "Tidak perlu pilih Outbound Order dulu"). `App\Filament\Pages\PickList` (dropdown serupa) **TIDAK ikut diubah** — itu memang back-office-only (`canAccessBackOffice()`), bukan kebocoran.

**Fix (didiskusikan & disetujui user dulu lewat 3 pilihan eksplisit, bukan diasumsikan sepihak)**: scan barcode cage jadi satu-satunya entry point (`App\Filament\Pages\ScanPick::scan()`), sistem cari sendiri pick list yang cocok — TIDAK PERNAH ada UI browsing daftar order/customer lagi. Kalau ada order "aktif" dari scan sebelumnya di sesi itu, dicek dulu ke situ (cepat); kalau tidak cocok atau belum ada order aktif, cari ke SEMUA Outbound Order berstatus proses.

**Temuan sampingan yang ikut kebongkar saat menganalisis fix ini (didokumentasikan, TIDAK diperbaiki — di luar scope)**: `FifoService::availableCagesFifoOrder()` saat ini tidak mengecualikan cage yang sudah "dijanjikan" ke `Pick` order lain yang belum discan — artinya cage yang sama secara teknis BISA nyangkut di pick list lebih dari satu Outbound Order sekaligus kalau dua order butuh customer+produk yang sama sebelum salah satunya discan. Redesign Scan Pick di atas TIDAK auto-pilih salah satu kalau ini kejadian (risiko salah order/FIFO/billing) — step `disambiguate` baru muncul, cuma nampilin NOMOR ORDER dari yang benar-benar match (tanpa nama customer) untuk driver pilih manual. Tapi akar masalahnya sendiri (FifoService bisa dobel-alokasi cage yang sama) **belum diperbaiki** — kemungkinan butuh exclude cage yang punya `picks` aktif (`whereDoesntHave('picks', fn ($q) => $q->whereNull('picked_at'))` atau serupa) di `availableCagesFifoOrder()`, tapi itu perubahan logic alokasi FIFO inti yang lebih baik dikerjakan+dites terpisah, bukan ditempel sebagai bagian dari fix UI ini.

Test: `ScanPickTest` ditulis ulang (dropdown/`selectOrder()` dihapus total dari kelas & test), 2 test baru (`test_scan_falls_back_to_global_search_when_active_order_has_no_match`, `test_scan_matching_multiple_pending_orders_requires_disambiguation` — termasuk memastikan pilih kandidat KEDUA resolve ke pick yang benar, bukan `Pick::first()`). `BarcodeScanInputComponentTest` disesuaikan (hapus panggilan `selectOrder()` yang sudah tidak ada). Full suite: **262 passed (952 assertions)**.

**✅ (2026-09-04) Sidebar dirampingkan — group "Putaway" digabung ke "Inbound":** User tanya pendapat soal sidebar kebanyakan group, disetujui untuk digabung. Group "Putaway" cuma berisi 2 item (Overview, Scan Putaway) — kekecilan buat jadi group sendiri, dan secara alur bisnis putaway itu kelanjutan langsung dari inbound (`system-flow.md`: barang masuk → ditimbang → cage dibuat → putaway ke lokasi), juga satu tanggung jawab yang sama dengan Inbound (`AGENTS-developer-A.md`). `PutawayOverview.php` & `ScanPutaway.php`: `$navigationGroup` diganti dari `'Putaway'` ke `'Inbound'`. `PutawayOverview` juga di-rename navigationLabel-nya dari `'Overview'` jadi `'Overview Putaway'` (group "Inbound" sudah punya item "Overview" sendiri yang dikunci di posisi teratas, `navigationSort = -2` — dua item berlabel sama di satu grup akan membingungkan) dan `navigationSort` eksplisitnya dilepas (balik ke default, slot teratas sudah dipegang `InboundOverview`). Total group sidebar: 7 → 6.

Test: `NavigationOverviewOrderTest` diupdate (daftar grup dikurangi jadi 5, `Putaway` dihapus dari assertion "Overview di atas") + 1 test baru `test_putaway_group_no_longer_exists_and_its_pages_live_under_inbound` (assert grup "Putaway" sudah tidak ada, assert "Overview Putaway" & "Scan Putaway" ada di dalam grup "Inbound").

**✅ (2026-09-04) Home dirombak — filter periode, 2 grafik baru, badge notifikasi diperbaiki:** User minta "bagian HOME dibagusin lagi... jangan today aja, bisa di set hari ini 7 hari 1 bulan 1 tahun... grafik grafik visualisasinya pakai yang bagusan lagi... jangan lupa bunderan merah di notifikasi jika ada notif yang belum di clear."

**1. Filter periode (Hari Ini / 7 Hari / 30 Hari / 1 Tahun).** `App\DashboardPeriod` (enum baru di `app/`, pola sama dengan `App\CageStatus`) jadi SATU sumber kebenaran untuk: opsi tombol filter, rentang tanggal widget, rentang PEMBANDING, satuan & jumlah bucket chart. Dipasang lewat `HasFiltersForm` + `ToggleButtons->grouped()` bawaan Filament — BUKAN properti Livewire + tombol tulis tangan: trait itu yang otomatis mengalirkan state ke semua widget (`['filters' => $this->filters]` di `dashboard.blade.php`), dan `InteractsWithPageFilters` menandai `$filters` sebagai `#[Reactive]` sehingga widget re-render tanpa reload. Untuk ChartWidget, `rendering()` bawaan Filament ikut jalan → dispatch `updateChartData` → Chart.js update datanya sendiri.

Keputusan rentang yang sengaja diambil & dites: **7 hari INKLUSIF hari ini** (29 Agu–4 Sep, bukan 8 hari); **pembanding = rentang sepanjang periode yang digeser mundur** (7 hari dibandingkan ke 7 hari sebelumnya, bukan lagi selalu "vs kemarin" seperti sebelumnya); **1 tahun = 12 bulan kalender mundur ke awal bulan**, bukan 365 hari mundur — supaya chart-nya pas 12 batang bulanan penuh, bukan 13 batang dengan bulan pertama/terakhir terpotong (yang bikin batang pertama selalu kelihatan "anjlok" padahal cuma periodenya lebih pendek). Batas atas rentang pakai `endOfDay()` supaya kolom datetime (`picks.picked_at`) ikut terhitung sampai transaksi terakhir hari ini, bukan cuma yang kebetulan jam 00:00:00.

**Yang SENGAJA tidak ikut periode**: kartu "Total Cage Tersimpan", "Okupansi Keseluruhan", "Stock Mendekati Expiry", dan doughnut sebaran status — itu snapshot posisi SEKARANG, dan tidak ada histori harian okupansi/stok di skema, jadi "okupansi 30 hari" tidak punya arti yang bisa dihitung jujur. Ditandai "Posisi saat ini" di layar supaya bedanya kelihatan user, bukan cuma di komentar kode.

**2. Dua grafik sungguhan** (sebelumnya Home tidak punya grafik apa pun selain sparkline mini di dalam kartu):
- `GoodsFlowChartWidget` — "Arus Barang", bar berkelompok berat masuk vs keluar (kg), ikut periode, 2 kolom. Berat (bukan jumlah order) dipilih karena keduanya SATUAN SAMA jadi jujur ditumpuk di satu sumbu Y — "jumlah order masuk" vs "keluar" tidak setara besarannya (1 inbound bisa 30 cage, 1 outbound bisa 1 cage). Tipe `bar` (bukan line/area yang lebih cantik) keputusan sadar: periode "Hari Ini" cuma 1 bucket, dan line chart dengan satu titik kelihatan seperti grafik rusak. Tipe juga tidak bisa diganti dinamis per periode — markup Alpine chart Filament `wire:ignore`, yang diperbarui saat filter berubah cuma `data`-nya, `type` tetap dari render pertama.
- `CageStatusChartWidget` — doughnut sebaran status cage di gudang (PENDING/STORED/PARTIAL/PICKED), 1 kolom, snapshot. Menjawab yang belum dijawab kartu angka manapun: "isi gudang lagi numpuk di tahap mana" — 40 cage tersimpan rapi vs 40 cage yang 30-nya masih nunggu putaway itu dua kondisi yang sangat berbeda. `OUT` dikecualikan (bukan lagi isi gudang, dan jumlahnya menumpuk terus sampai mendominasi doughnut).

Opsi kedua chart pakai `Filament\Support\RawJs` supaya bisa memasang callback JS (format ribuan/desimal Indonesia di tooltip & sumbu Y, persentase di doughnut) — tidak bisa lewat array PHP. Diverifikasi bukan cuma "ada": string yang dirender dicek benar-benar raw JS (bukan ke-JSON-encode), lolos `node --check`, dan callback-nya DIJALANKAN dengan context Chart.js tiruan — termasuk kasus semua-nol (harus "0%", bukan NaN/Infinity dari pembagian nol).

`Dashboard::getColumns()` dinaikkan 2 → 3 supaya baris grafik seimbang (2 kolom + 1 kolom), bukan dua kotak sama besar yang satunya kosong melompong. Kartu angka bertambah 2 (Berat Masuk & Berat Keluar per periode) jadi 7, masing-masing dengan ikon berbadge warna + panah tren naik/turun di deskripsinya.

**3. Badge notifikasi — ronde 2, root cause-nya BUKAN warna.** Ronde 1 (2026-09-03) cuma menambah `badge-color="danger"` dan itu memang sudah benar. Yang salah SYARAT MUNCULNYA: diperiksa langsung ke tabel `notifications` (bukan ditebak) — ada 1 notifikasi milik user, `read_at` SUDAH terisi, barisnya masih ada. Badge bawaan Filament pakai `$unreadNotificationsCount` (**belum dibaca**), yang jadi 0 begitu panel sekali dibuka — Filament otomatis menandai semuanya terbaca — jadi badge hilang walaupun notifikasinya masih tergeletak di daftar. Persis gejala yang dilaporkan user. Acuan diganti ke **belum di-clear** (baris masih ada), sesuai permintaan eksplisit user; konsekuensinya disadari & diinginkan: badge baru hilang setelah tombol "Bersihkan" ditekan, bukan sekadar karena panelnya sempat dibuka. Query-nya sengaja meniru persis `DatabaseNotifications::getNotificationsQuery()` (termasuk filter `data->format` = 'filament') supaya angka badge tidak akan pernah beda dari jumlah item yang benar-benar tampil di dalam panel.

Test: `DashboardPeriodFilterTest` (11 test — batas rentang tiap periode, rentang pembanding tidak tumpang tindih, bucket masuk ke slot yang benar, fallback nilai filter ngawur, sparkline dimatikan saat 1 bucket, `OUT` dikecualikan dari doughnut, filter benar-benar mengalir ke widget) + `NotificationBadgeTest` (5 test — badge bertahan setelah dibaca tapi belum di-clear, warnanya danger bukan primary, hilang saat daftar kosong, cuma menghitung notifikasi user sendiri & cuma yang `format: filament`) + `OperationalOverviewWidgetTest`/`AdminDashboardWidgetsTest` disesuaikan (bentuk `computeStats()` berubah, 5 → 7 kartu, urutan `getWidgets()` sekarang ikut menentukan tata letak karena Filament merender sesuai urutan array apa adanya — `filterVisibleWidgets()` cuma memfilter, `$sort` tidak dipakai di jalur Dashboard). Full suite: **285 passed (1051 assertions)**.

**✅ (2026-09-04) Revisi — branding logo & nama PT dibatalkan, balik ke identitas generik:** User: *"gausah pake logo dan hapus nama PT nya, aku disuruh revisi, harusnya ini Warehouse Management System aja oke, jadi bebas."* Membatalkan rebrand "PT. Ocean Mega Persada" + logo asli dari 2026-09-03 (PR sebelumnya) — atas instruksi user (bukan bug), app ini kembali jadi identitas GENERIK, tidak terikat ke perusahaan klien tertentu.

- `AdminPanelProvider::panel()`: `->brandName('PT. Ocean Mega Persada')` → `->brandName('Warehouse Management System')`. `->brandLogo()` (Htmlable custom berisi `<img>` logo + teks) dan `->favicon()` (juga pakai file logo yang sama) **dihapus total**, bukan cuma diganti — tanpa `->brandLogo()`, Filament otomatis fallback ke teks `$brandName` polos (`vendor/filament/filament/resources/views/components/logo.blade.php`).
- Satu hal dari kode lama yang tetap dipertahankan: teks brand default Filament pakai `text-gray-950 dark:text-white`, dan `dark:` tidak pernah nyala di app ini (`->darkMode(false)`) — di atas sidebar navy gelap itu nyaris tidak kebaca. Override warnanya dipindah dari inline style di Htmlable lama ke satu rule CSS `.fi-sidebar-header .fi-logo` di render hook (satu-satunya tempat komponen logo pernah render di app ini — nav samping, bukan nav atas, jadi cabang logo di topbar tidak pernah kepicu).
- `login.blade.php`: `<img>` logo di blok brand kiri dihapus, tinggal teks `{{ filament()->getBrandName() }}` (otomatis ikut jadi "Warehouse Management System"). CSS `.wms-login-brand__logo img` yang jadi dead code ikut dihapus.
- `public/images/logo-ocean-mega-persada.png` dihapus dari repo — tidak direferensikan di mana pun lagi.

Test baru `GenericBrandingTest` (4 test: brand name & logo/favicon di config panel, halaman login tidak ada `<img>`/nama PT lama, sidebar Home tidak ada nama PT lama, file logo lama sudah tidak ada). Full suite: **289 passed (1064 assertions)**.

**✅ (2026-09-04) Login langsung di `cold-storage/login`, tanpa redirect ke `admin/login`:** User: *"buat loginnya km set ke https://intern.getcore.id/cold-storage/login langsung aja gausah admin/login."* Sebelumnya (T-10, 2026-08-31) `cold-storage/login` cuma redirect 302 ke `cold-storage/admin/login` — address bar browser tetap pindah ke URL yang ada "admin"-nya. Diganti jadi route sungguhan yang me-render halaman login yang sama persis, di URL ini, tidak pindah halaman.

Path panel sendiri (`AdminPanelProvider::path()`) **tetap** `cold-storage/admin` (tidak diubah — alasan sama dengan T-10: blast radius ubah SEMUA URL admin yang sudah dipakai/di-bookmark terlalu besar untuk permintaan yang cuma soal login). `routes/web.php` sekarang daftar route KEDUA yang menunjuk ke Livewire page class yang SAMA (`Filament::getPanel('admin')->getLoginRouteAction()`, bukan class ditulis ulang) dengan middleware stack PERSIS SAMA (`$panel->getMiddleware()`, termasuk `panel:admin` yang menentukan konteks panel Filament aktif). Route asli (`filament.admin.auth.login` di `cold-storage/admin/login`) tidak disentuh — tetap dipakai semua pemanggilan `route()` internal Filament, sekarang cuma ada dua URL valid untuk halaman yang sama.

Test: `ColdStorageLoginRedirectTest` diupdate (test redirect lama diganti assert render langsung + assert page class sama + assert login sungguhan berhasil autentikasi lewat URL baru). Diverifikasi juga lewat `curl -D` langsung ke server lokal: `200 OK` tanpa header `Location`, form login (3× `wire:model`) ada di response. Full suite: **291 passed (1069 assertions)**.

**✅ (2026-09-04) Visualisasi 4 halaman Overview lain dinaikkan ke level Home — filter periode + 3 chart baru + polish chart lama:** User: *"visualisasinya yang page page lain dibikin sebagus yang di home dong."* Sebelum ini, Inbound & Outbound Overview TIDAK punya chart sama sekali (cuma kartu angka "hari ini" + sparkline 7-hari tetap lewat `HasDailyTrend`), Putaway & Invoicing punya chart tapi polosan (tanpa animasi/tooltip persentase/format Rupiah) dan tidak ada satu pun yang bisa diganti rentang waktunya. Scope & 2 keputusan besarnya dikonfirmasi dulu ke user lewat pertanyaan eksplisit (bukan diasumsikan sendiri): (1) poles chart lama SEKALIGUS tambah chart baru di Inbound/Outbound (bukan cuma poles), (2) filter periode dipasang di SEMUA 4 halaman (bukan cuma sebagian).

**1. Filter periode di 4 halaman.** `InboundOverview`/`OutboundOverview`/`PutawayOverview`/`InvoicingOverview` masing-masing pakai `HasFiltersForm` + `ToggleButtons` — pola & pilihan (Hari Ini/7 Hari/30 Hari/1 Tahun) PERSIS sama dengan `Dashboard::filtersForm()`, `App\DashboardPeriod` tetap satu-satunya sumber kebenaran (tidak dibuat definisi kedua). Beda dari Home: keempat halaman ini `Filament\Pages\Page` biasa (bukan `Filament\Pages\Dashboard`), yang merender header widget lewat `getWidgetData()` (dipakai bareng oleh SEMUA header/footer widget suatu halaman) alih-alih blade khusus dashboard yang otomatis menyisipkan `['filters' => $this->filters]` sendiri — jadi keempatnya override `getWidgetData()` supaya filter benar-benar mengalir ke widget lewat `InteractsWithPageFilters`. Konsekuensi tata letak yang disadari & didokumentasikan di tiap blade: `<x-filament-panels::page>` SELALU merender header widget SEBELUM isi slot custom, jadi toggle filter muncul di BAWAH kartu angka/chart (beda dari Home yang filternya di atas) — tidak masalah secara fungsi (reaktivitas Livewire tidak peduli posisi DOM), cuma beda urutan visual dari Home.

**2. Tiga chart baru** (Inbound & Outbound sebelumnya nol chart, Putaway filternya butuh konsumen nyata):
- `InboundTrendChartWidget` / `OutboundTrendChartWidget` — bar berkelompok, 2 deret JUMLAH (bukan berat, beda dari `GoodsFlowChartWidget` Home): Inbound Order vs Cage Dibuat, Outbound Order vs Pick Selesai — supaya kelihatan rasio order ke unit yang benar-benar dihasilkan/dituntaskan.
- `PutawayInflowChartWidget` — bar DITUMPUK (stacked, beda dari 2 chart di atas): dari cage yang MASUK per hari (`tgl_masuk`, satu-satunya tanggal yang ada di skema untuk ini), dipecah "Sudah Di-Putaway" vs "Masih Menunggu" berdasarkan STATUS SEKARANG. Sengaja tidak berpura-pura ada kolom "tanggal selesai putaway" yang memang tidak ada di skema — silang tanggal-asli × status-sekarang, bukan tanggal rekayasa.

**3. Stats widget & RevenueChartWidget diubah dari "hari ini + trend 7-hari tetap" (`HasDailyTrend`) ke period-aware (`HasDashboardPeriod`, current vs previous + sparkline ikut bucket periode)** — pola sama persis `OperationalOverviewWidget` di Home:
- `InboundOverviewStatsWidget`: Inbound Order, Cage Dibuat, Berat Bersih ikut periode. Cage Menunggu Putaway & Data Kurang Lengkap TETAP snapshot (backlog sekarang).
- `OutboundOverviewStatsWidget`: Outbound Order, Pick Selesai, Berat Keluar ikut periode. Override rate FIFO/akurasi pick/rata-rata durasi gate-out JUGA di-scope ke pick dalam periode terpilih (dulu selalu all-time) — supaya SELURUH widget reaktif, bukan cuma sebagian kartunya. Pick Menunggu tetap snapshot (`picked_at` belum ada, tidak ada tanggal buat di-scope).
- `InvoicingOverviewStatsWidget`: CUMA kartu "Invoice {periode}" (dulu "Invoice Bulan Ini", terkunci ke bulan kalender) yang ikut filter. Draft/Terbit/Lunas/Piutang/Tarif Aktif TETAP snapshot — itu status pipeline/saldo/master data sekarang, bukan sesuatu yang "terjadi" di suatu tanggal (satu invoice yang sama tetap status yang sama mau lihat periode berapa pun).
- `RevenueChartWidget`: dari "6 bulan terakhir tetap" jadi bucket ikut periode (harian untuk Hari Ini/7 Hari/30 Hari, bulanan untuk 1 Tahun — `App\DashboardPeriod::bucketUnit()`), tooltip & sumbu Y format Rupiah via `RawJs`.

**4. Dua doughnut lama dipoles visualnya** (`OccupancyChartWidget`, `InvoiceStatusChartWidget`) ke level `CageStatusChartWidget` Home — `RawJs` animasi masuk, tooltip persentase-dari-total, border putih antar potongan, legend bertitik. Keduanya SENGAJA TETAP snapshot (tidak ikut filter periode halamannya) — okupansi lokasi & status pipeline invoice itu posisi SEKARANG, bukan sesuatu yang berubah tren per hari secara berarti; ditandai "Posisi saat ini" di layar (pola sama dengan `CageStatusChartWidget`/kartu snapshot Home).

Test: 3 file test widget baru (`InboundTrendChartWidgetTest`, `OutboundTrendChartWidgetTest`, `PutawayInflowChartWidgetTest`), `InboundOverviewStatsWidgetTest`/`OutboundOverviewStatsWidgetTest`/`InvoicingOverviewStatsWidgetTest`/`RevenueChartWidgetTest` ditulis ulang mengikuti bentuk `{current, previous}` baru (pola sama dengan `OperationalOverviewWidgetTest` di Home), `OverviewPagesTest` diupdate (daftar `getVisibleHeaderWidgets()` per halaman). Full suite: **303 passed (1099 assertions)**.

---

## ✅ Review 2 (2026-09-07) — kategori MERAH (`Review-2-Cold-Storage.pdf`, 6 temuan)

User minta kategori Merah dikerjakan dulu (wajib beres sebelum go-live), dites, progress di-update. **5 dari 6 selesai** (R1, R2, R3, R4, R5) — R6 sengaja **tidak diubah**, keputusan eksplisit user (lihat di bawah). Full suite setelah semuanya: **308 passed (1122 assertions)**, `pint --dirty` clean.

1. **R3 — Scan cepat hilang diam-diam (FIXED, akar masalah dikonfirmasi persis, bukan cuma tebakan)**: `resources/views/components/barcode-scan-input.blade.php` — `x-init="$refs.scanInput.focus()"` ada di elemen yang SAMA dengan `x-ref="scanInput"`-nya sendiri. Alpine memproses `x-init` SEBELUM `x-ref` terdaftar untuk elemen itu, jadi `$refs.scanInput` masih `undefined` saat dipanggil (`TypeError`, persis yang dilihat reviewer di console). Efeknya: input TIDAK PERNAH ke-fokus otomatis saat halaman dimuat, jadi scan cepat (scanner HID ketik+Enter dalam puluhan ms) tidak pernah masuk ke input sama sekali. Fix: dibungkus `$nextTick(() => $refs.scanInput.focus())`. Komponen ini SHARED (Scan Putaway/Pick/Gate-Out sekaligus, ketiga layar dari kedua developer) — satu fix ini otomatis menutup ketiga layar. **WAJIB diuji ulang dengan scanner HID fisik sungguhan** sebelum dianggap tuntas 100% (permintaan eksplisit review) — belum bisa dilakukan dari sesi ini (tidak ada perangkat scanner), jadi baris ini `[~]` sampai ada yang konfirmasi lewat perangkat asli, bukan `[x]`.

2. **R4 — Cage yang sudah keluar tetap dijadwalkan tagih periode baru (FIXED)**: `InvoiceGenerationService::planPeriodeLines()` dulu selalu pakai `$asOf` global (tanggal generate/"hari ini") untuk menghitung berapa periode yang harus ditagih per cage, TANPA peduli `tgl_keluar` — cage yang sudah OUT lama tetap terus dijadwalkan periode baru sampai tanggal generate, padahal barangnya sudah tidak ada di gudang. Fix: kalau `tgl_keluar` terisi, dipakai sebagai "as of" KHUSUS cage itu (`min(tgl_keluar, $asOf)`) — periode yang SEDANG BERJALAN saat barang keluar tetap ditagih penuh (prd.md §9.1a, tidak ada refund), tapi tidak ada periode baru SETELAHNYA. **Sengaja dikerjakan bareng R1** (satu commit/PR yang sama) sesuai urutan yang diminta review sendiri — memperbaiki generate tanpa ini akan menerbitkan tagihan salah ke customer. Test baru: `InvoiceGenerationServiceTest::test_cage_out_before_next_period_starts_is_not_billed_for_periods_after_it_left` (cage keluar 20 Mei di tengah periode 1, generate 7 September — assert cuma 1 periode yang tertagih, bukan berkali-kali sampai tanggal generate).

3. **R1 — "Generate Invoice Bulanan" tidak berfungsi sama sekali (DIPERKUAT, akar masalah persis TIDAK bisa dipastikan sesi ini — baca catatan jujur di bawah)**: Kode `InvoiceResource`'s action `generate` (dan `InvoiceGenerationService` di baliknya) LOLOS SEMUA test otomatis yang ada, termasuk lewat `Livewire::test()->callTableAction('generate', ...)` yang mensimulasikan submit form sungguhan — tidak ada exception yang ketemu di jalur manapun yang bisa direproduksi lewat PHPUnit. Browser tool (Chrome extension) TIDAK tersedia di sesi ini, jadi gejala "diam total, tidak ada modal/error" yang dilaporkan reviewer **tidak bisa direproduksi ulang atau dipastikan akar masalahnya** dari sini — kemungkinan besar isu level JS/browser produksi (mis. desync Livewire setelah `wire:navigate`), bukan bug PHP yang kelihatan lewat test. **Yang tetap dikerjakan** (perbaikan minimum yang diminta review terlepas dari akar masalahnya): action dibungkus try/catch eksplisit — apa pun yang gagal sekarang WAJIB tampil sebagai notifikasi Filament "danger" + tercatat lewat `report()`, tidak mungkin lagi tertelan diam-diam tanpa jejak. Test baru: `InvoiceResourceTest::test_generate_invoice_action_shows_error_notification_instead_of_failing_silently` (mock service melempar exception, assert notifikasi muncul & tidak ada invoice ter-buat sebagian). **Baris ini tetap `[~]`, BUKAN `[x]`** — perbaikan defensif ini valid & perlu terlepas dari apa pun akar masalahnya, tapi gejala asli yang dilaporkan reviewer (klik tombol, benar-benar diam total di browser) belum pernah diverifikasi ulang secara langsung. **WAJIB dicoba lagi di browser sungguhan** begitu dideploy — kalau ternyata masih diam total (bukan muncul notifikasi error), berarti akar masalahnya BUKAN exception PHP sama sekali dan butuh investigasi lain (cek console JS, cek Network tab saat klik).

4. **R2 — Cage hasil partial pick ditolak di gate-out (FIXED, opsi minimal sesuai keputusan user)**: User diberi 2 pilihan (rombak ke scan-per-Surat-Jalan / minimal izinkan per baris pick) — **memilih opsi minimal**. `GateOutService::execute()` dulu menolak KAPAN PUN `cage->status !== PICKED`, termasuk `PARTIAL` (sisa cage masih tersimpan di gudang, tapi porsi yang sudah dipick tidak pernah bisa gate-out sama sekali — persis skenario CG-260820-0001 di review, ambil 15 dari 25 dus). Fix: cage `PARTIAL` **juga** boleh gate-out selama ada baris `Pick` miliknya yang `picked_at` terisi tapi `gateout_at` masih kosong. **Beda krusial dari kasus PICKED**: untuk cage PARTIAL, status & `location_id` cage-nya **TIDAK diubah** (tetap PARTIAL, tetap di lokasinya) — sisa stoknya masih fisik ada di gudang, cuma baris pick yang dipilih yang ditandai gate-out. Kalau nanti dianggap kurang (mis. security butuh cara lihat "sisa apa yang belum keluar" lebih jelas), itu peningkatan UX terpisah, bukan bug. **Sengaja BUKAN opsi "scan per Surat Jalan"** yang jadi saran utama review — itu perubahan desain Bobot L (rombak alur Scan Gate-Out & cara kerja security di lapangan), ditunda sesuai keputusan user. Test baru: `ScanGateOutTest::test_scan_partially_picked_cage_completes_gate_out_for_that_pick_without_emptying_cage`.

5. **R5 — Semua timestamp memakai UTC, bukan WIB (FIXED)**: `config/app.php` hardcode `'timezone' => 'UTC'` literal (bukan baca env sama sekali) adalah akar masalahnya — bukan cuma soal tampilan jam (Log Aktivitas, kolom Jam di layar scan), tapi **konsekuensi lebih serius yang diminta dicek review**: `cages.tgl_masuk`/`tgl_keluar` (kolom DATE) diisi `now()->toDateString()` di `Penimbangan`/`GateOutService`, jadi cage yang diterima sebelum jam 07.00 WIB tercatat MUNDUR SATU HARI (00:00-06:59 WIB = 17:00-23:59 UTC hari sebelumnya) — menggeser awal periode billing 30 hari sekaligus urutan FIFO. Fix: `config('app.timezone')` sekarang baca dari `env('APP_TIMEZONE', 'Asia/Jakarta')`, `.env`/`.env.example` ditambah `APP_TIMEZONE=Asia/Jakarta`. **Verifikasi khusus yang diminta review sudah dilakukan**: test baru `TimezoneConfigTest::test_cage_created_at_six_am_wib_keeps_same_day_tgl_masuk_not_shifted_back_a_day` — cage dibuat jam 06.00 WIB persis (`Carbon::setTestNow`), assert `tgl_masuk` tetap hari yang sama, TIDAK mundur. **Cek data existing** (juga diminta review): query lewat tinker terhadap ke-10 cage yang ada sekarang di Neon — **0 yang kena drift** (tidak ada cage yang `created_at`-nya jatuh di jam rawan 17:00-23:59 UTC/00:00-06:59 WIB) — data seed/demo yang ada semuanya pakai tanggal eksplisit (bukan `now()` di jam rawan), jadi **tidak perlu ada koreksi data existing**, murni perbaikan kode untuk cage yang dibuat SETELAH ini. **⚠️ Caveat produksi — pola SAMA PERSIS dengan bug `APP_LOCALE` sebelumnya (lihat bagian Developer B di atas)**: `.env` di checkout `deira` ini **bukan** `.env` yang benar-benar dibaca production — `deploy/scripts/deploy.sh` men-default `APP_DIR=/home/faisal/cold-storage`, checkout terpisah milik user lain. Fix kode (baca dari `env()`) akan otomatis ikut ter-deploy lewat git+CI seperti biasa, TAPI nilai `APP_TIMEZONE=Asia/Jakarta` itu sendiri **hanya akan aktif di production kalau ditambahkan manual ke `/home/faisal/cold-storage/.env`** (butuh koordinasi dengan Faisal, sama seperti locale) **+ restart pm2**. Sebelum itu dilakukan, production TETAP jalan di UTC walau kodenya sudah benar.

6. **R6 — Label cage pakai QR, bukan Code128 (SENGAJA TIDAK DIUBAH — keputusan eksplisit user, 2026-09-07)**: Review minta Code128 sesuai spec §11 literal. User ditanya eksplisit (karena ini akan MEMBALIK keputusan sadar pemilik proyek yang sudah dikonfirmasi 2 kali sebelumnya — T-8 2026-08-27 & 3.7 2026-09-02) — **user memilih pertahankan QR, tidak ada perubahan kode**. Ini keputusan ketiga kalinya QR dipertahankan, dicatat di sini supaya kalau review berikutnya mengangkat isu yang sama lagi, jelas ini bukan kelalaian yang belum ditangani. **Konsekuensi yang tetap berlaku** (sudah dicatat sejak T-8, diulang di sini): gudang WAJIB beli scanner 2D imager untuk label cage, scanner 1D/laser murah TIDAK akan bisa membacanya.

**Ringkasan status jujur setelah sesi ini**: R2/R4/R5/R6 selesai tuntas (kode + test + keputusan terdokumentasi). R3 selesai kode+test tapi **butuh verifikasi scanner fisik**. R1 diperkuat (tidak mungkin lagi gagal diam-diam) tapi **akar masalah aslinya tidak terkonfirmasi** — WAJIB dicoba ulang di browser sungguhan pasca-deploy sebelum ditutup sebagai selesai.

---

## ✅ Review 2 Y13 (2026-09-07) — Rombak sidebar 32 → 18 menu

User diminta pihak lain ("aku ada disuruh ini") mengerjakan Y13 dari `Review-2-Cold-Storage.pdf` (item KUNING terbesar, sebelumnya sengaja ditunda paling akhir) — sesuai mockup `sidebar-usulan.html` & screenshot "3.5 Usulan struktur". Dikerjakan penuh sesi ini (bukan ditunda), 2 keputusan dikonfirmasi dulu ke user sebelum eksekusi:
1. **6 halaman Overview** (baru dipoles besar 3 hari sebelumnya, commit `00887d4`) — **migrasikan dulu chart-nya ke Home, baru hapus** (bukan hapus langsung).
2. **Urutan kerja** — semua sekaligus sesi ini (bukan bertahap).

**Verifikasi akhir langsung ke `filament()->getNavigation()` (bukan cuma hitung manual)**: persis **18 menu**, cocok dengan mockup:
```
(tanpa grup) 1: Home
Inbound      4: Penimbangan & Buat Cage, Scan Putaway, Daftar Cage, Inbound Order
Outbound     3: Scan Gate-Out, Scan Pick, Outbound Order
Laporan      1: Laporan (6 tab di dalamnya)
Invoicing    1: Invoice (2 tab di dalamnya)
Master Data  6: Pelanggan, Lokasi, Jenis Palet, Produk, Tarif, User
Pengaturan   2: Log Aktivitas, Identitas Perusahaan
```
Dikunci lewat test baru `SidebarStructureTest.php` (10 test — total 18, isi tiap grup persis, Pick List tidak berdiri sendiri, halaman yang disembunyikan tetap bisa diakses langsung). Full suite akhir: **285 passed (1012 assertions)**, `pint --dirty` clean.

**Pola 1 — 6 halaman "Overview" DIHAPUS** (bukan disembunyikan — file/route/class benar-benar dihapus, karena memang tidak ada nilai tambah untuk dipertahankan): `InboundOverview`, `PutawayOverview`, `OutboundOverview`, `InvoicingOverview`, `MasterDataOverview`, `LaporanOverview`, beserta blade-nya, 4 widget stat-card yang eksklusif dipakai halaman itu (`InboundOverviewStatsWidget`, `OutboundOverviewStatsWidget`, `PutawayOverviewStatsWidget`, `InvoicingOverviewStatsWidget` — file dihapus total, bukan cuma tidak didaftarkan), komponen blade `wms-mini-stat-card` (jadi dead code setelah itu), dan test-test yang premisnya jadi usang (`OverviewPagesTest`, `NavigationOverviewOrderTest`, 4 `*StatsWidgetTest`).
- **Kerja 2026-09-04 TIDAK hilang** (sesuai keputusan user): 6 CHART widget yang genuinely baru dari commit itu (`InboundTrendChartWidget`, `OutboundTrendChartWidget`, `PutawayInflowChartWidget`, `OccupancyChartWidget`, `InvoiceStatusChartWidget`, `RevenueChartWidget`) dipindah ke `Dashboard::getWidgets()` (Home) — Home sekarang render 12 widget total. **Yang SENGAJA TIDAK ikut dipindah**: 4 widget stat-card (`InboundOverviewStatsWidget` dkk, dihapus, bukan dipindah) dan tabel/list insight satu-off tiap halaman (`unfinishedOrders`, `topSuppliersThisMonth`, `openOrders`, `oldestPendingCages`, `occupancyByChamber`, `holdDamagedCagesInStorage`, `outstandingByCustomer`, `agingBuckets`, `topCustomersByValueThisYear`, `customersWithoutRateCard`) — alasannya: (a) Home sudah punya `OperationalOverviewWidget`/`AttentionWidget` yang isinya tumpang tindih dengan sebagian besar itu, (b) memindah SEMUANYA literal akan membuat Home sendiri jadi sepadat 6 halaman yang baru saja disederhanakan, bertentangan dengan tujuan Y13. **Kalau ada insight spesifik dari daftar itu yang ternyata masih dibutuhkan, gampang ditambahkan lagi** — datanya tidak hilang dari database, cuma tidak lagi tampil sebagai widget/halaman.
- Test terkunci: `AdminDashboardWidgetsTest::test_dashboard_page_widgets_do_not_leak_other_overview_widgets` (assert urutan+isi 12 widget persis).

**Pola 2 — 2 menu duplikat digabung ke tempat fungsinya sudah ada**:
- **"Cetak Label Cage" DIHAPUS** — dicek dulu, fungsinya (cari/filter cage, tombol Cetak Label, link Lihat Detail) ternyata **sudah 100% ada** di `CageResource` ("Daftar Cage") sejak Review #1 T-2, dobel persis. 2 test yang masih relevan (assert URL action cetakLabel, filter customer) dipindah ke `CageResourceTest`, sisanya (`CetakLabelCageTest`) dihapus.
- **"Pick List" disembunyikan dari sidebar** (`shouldRegisterNavigation() => false`, class & route TETAP ada) — dicek dulu, `OutboundOrderResource` **sudah** punya tombol row action "Pick List" yang link ke `PickList::getUrl(['outboundOrderId' => $record->id])` (memakai properti `#[Url] $outboundOrderId` yang sudah ada di `PickList`), jadi tidak ada apa pun yang perlu dibangun baru — cukup hilangkan entry sidebar-nya yang jadi redundant.

**Pola 3 — 6 Laporan → 1 menu "Laporan" (tab), Invoice + Jatuh Tempo Periode → 1 menu "Invoice" (tab)**. Keputusan arsitektur SADAR: **bukan** menggabung 1000+ baris logic 6 halaman jadi satu Livewire component raksasa (Filament tidak punya mekanisme native "tab yang menukar seluruh query/kolom/export" untuk custom `HasTable` page, cuma untuk scoping query yang SAMA di dalam 1 Resource List — 6 laporan ini modelnya beda-beda). Sebagai gantinya: **6+2 halaman/class/route ASLI TIDAK disentuh sama sekali** (kolom, filter, query, export Excel/PDF masing-masing — nol risiko regresi ke logic yang sudah teruji lengkap), cuma:
  1. 5 dari 6 Laporan (`LaporanAgingStock`, `LaporanOkupansi`, `LaporanOutbound`, `LaporanMovementLog`, `LaporanInbound`) + `LaporanJatuhTempoPeriode`: `shouldRegisterNavigation() => false`.
  2. `LaporanStockByLocation` jadi satu-satunya pintu masuk grup "Laporan" di sidebar (navigationLabel diganti jadi "Laporan", dipilih sebagai flagship, bukan alfabetis) — `InvoiceResource` (sudah ada) tetap jadi pintu masuk grup "Invoicing" (label tetap "Invoice").
  3. 2 komponen Blade baru **cross-page nav bar** (BUKAN Filament resource tabs, karena itu cuma untuk scope query yang sama) — `resources/views/components/laporan-tabs.blade.php` (6 tab, link `<a>` ke `::getUrl()` masing-masing halaman, styling native `<x-filament::tabs>`/`<x-filament::tabs.item tag="a">`) dan `invoicing-tabs.blade.php` (2 tab) — disertakan di baris paling atas blade tiap 6+2 halaman itu.
  4. `ListInvoices` (Resource List page, bukan custom Page) butuh `$view` kustom (`filament.resources.invoice-resource.pages.list-invoices`, replika struktur vendor `list-records.blade.php` + tab bar disisipkan) karena Resource List page defaultnya pakai blade vendor tanpa slot untuk ini.
- **Trade-off yang disadari**: ini secara teknis 8 URL terpisah yang terasa seperti 1 halaman bertab (setiap klik tab = navigasi Livewire biasa ke route lain, bukan swap state di 1 component) — BUKAN literal "1 Livewire component, 6 tab" seperti dibaca harfiah dari mockup. Dipilih karena directly reuse kode yang sudah 100% teruji (`LaporanStockByLocationTest`, `LaporanAgingStockTest`, dst — semuanya tetap hijau tanpa diubah) jauh lebih aman daripada menulis ulang ~1000 baris logic laporan dari nol ke 1 file, dan hasil akhirnya (1 entry sidebar, terasa seperti tab dari sudut pandang user) sudah memenuhi tujuan inti Y13 (32→18 menu, tidak ada lagi 6+2 entry terpisah di sidebar). **Kalau user sudah lihat hasilnya dan masih ingin benar-benar 1 Livewire component tunggal** (misal karena mau state tab tidak reset saat pindah/`wire:navigate` terasa kurang mulus), itu pekerjaan terpisah yang jauh lebih besar (perlu keputusan & effort baru), bukan disamakan diam-diam dengan yang dikerjakan sesi ini.

**Bookmark lama juga dicek** (bukan cuma menu barunya) — `routes/web.php` sudah punya pola redirect slug-lama-ke-baru dari Review #1 3.6, tapi itu untuk RENAME (tujuan selalu ada). 4 halaman yang benar-benar DIHAPUS di sesi ini (`cetak-label-cage`/`cage-labels`, `laporan-overview`/`reports-overview`) ditambah redirect terpisah ke PENGGANTI-nya (Daftar Cage, pintu masuk baru Laporan) — bukan 404 mentah. 5 halaman Overview lain (`inbound-overview`, `putaway-overview`, `outbound-overview`, `invoicing-overview`, `master-data-overview`, tidak pernah punya slug Inggris eksplisit karena tidak pernah kena 3.6) diarahkan ke Home saja (tidak ada pengganti satu-ke-satu yang jelas). Test baru: `Section3UrlConsistencyTest::test_removed_page_old_url_redirects_to_its_replacement` (4 kasus) & `test_removed_overview_page_old_url_redirects_to_home` (5 kasus).

**File baru**: `resources/views/components/laporan-tabs.blade.php`, `resources/views/components/invoicing-tabs.blade.php`, `resources/views/filament/resources/invoice-resource/pages/list-invoices.blade.php`, `tests/Feature/SidebarStructureTest.php`.

Full suite akhir (setelah fix redirect): **294 passed (1030 assertions)**.

---

## ✅ Review 2 (2026-09-07) — Tahap 1 sisanya: O3, O4, O5

Lanjutan Tahap 1 review ("sebelum bisa didemokan ke klien") setelah R1/R2/R4 & Y13. Full suite akhir: **299 passed (1039 assertions)**, `pint --dirty` clean.

1. **O3 — Catatan developer internal bocor ke layar user (FIXED, 4 tempat)**: helper text/description yang mengutip referensi dokumen internal (`prd.md §12`, `prd.md §8.1`, `lihat config/print.php`, `lihat PROGRESS.md`) diganti jadi kalimat yang ditulis untuk user, catatan internalnya dipindah jadi komentar kode di lokasi yang sama — `InvoiceResource` (field PPN), `ProductResource` (Pallet Denomination), `Pengaturan` (field Logo & section Margin Cetak). Tidak ada test yang assert string lama secara eksplisit, jadi tidak ada test yang perlu diupdate — dicek dulu lewat grep sebelum yakin aman.

2. **O5 — Identitas perusahaan kosong, dokumen tercetak placeholder (FIXED — bagian yang memang jadi tanggung jawab developer)**: review eksplisit bilang mengisi datanya sendiri **bukan** pekerjaan developer (butuh input pemilik), tapi "pertimbangkan menambah peringatan bila dokumen dicetak sementara identitas belum diisi" — itu yang dikerjakan. `App\Filament\Support\CompanyIdentityWarning` (helper baru, pola sama `GuardedDelete`) — `isIncomplete()` deteksi kalau `config('print.company.name')` masih persis placeholder default `'Nama Perusahaan'` (config/print.php) atau kosong. Ditempel ke SEMUA 4 tombol cetak dokumen (Label Cage di `CageResource`, Tanda Terima di `InboundOrderResource`, Surat Jalan di `OutboundOrderResource`, Invoice PDF di `InvoiceResource`) lewat `requiresConfirmation()` kondisional — modal cuma muncul kalau identitas memang belum diisi, dicek ulang tiap klik (bukan dibekukan saat load halaman). Pola SAMA dengan banner DRAFT (Review #1 T-4): peringatan di modal konfirmasi SEBELUM PDF dibuka, bukan ikut tercetak di dalam dokumennya sendiri (customer/supir yang pegang kertas tidak perlu lihat peringatan internal). **Bug nyata ditemukan & diperbaiki saat menulis ini**: percobaan pertama pakai `->modalHeading(static::modalHeading())` (string statis) — ternyata Filament menentukan modal muncul-tidaknya dari `hasCustomModalHeading()`/`hasModalDescription()` (isi bukan `null`), BUKAN murni dari kondisi `requiresConfirmation()` itu sendiri (`Filament\Actions\Concerns\CanOpenModal::shouldOpenModal()`) — string statis bikin modal **selalu** muncul walau identitas sudah lengkap, kebalikan dari yang dimaksud. Diperbaiki: `modalHeading`/`modalDescription`/`modalSubmitActionLabel` semuanya closure yang balikin `null` kalau lengkap. Test baru `CompanyIdentityWarningTest` (5 test, termasuk kasus khusus yang membuktikan bug ini — `test_confirm_before_print_does_not_show_modal_once_identity_is_filled`) menutup skenario itu eksplisit supaya tidak keulang. Untuk `InboundOrderResource`/`OutboundOrderResource` yang SUDAH punya `requiresConfirmation()` unconditional (modal DRAFT) — Filament cuma dukung 1 modal per action, jadi peringatan identitas digabung sebagai baris tambahan di `modalDescription` closure yang sama (bukan modal kedua bertumpuk).

3. **O4 — Data uji developer tertinggal di database demo (SEBAGIAN — lihat detail penting di bawah)**: dicek dulu ke kode `DemoSeeder.php`, ternyata **`OUT-260901-0001`/`OUT-260901-0002` (tujuan "Test §18 - Uji Partial Pick" dkk) TIDAK ada di seeder manapun** — bukan bug seeder yang bisa diperbaiki di kode, itu data live yang dibuat manual (kemungkinan acceptance testing tim sebelumnya). Dicek langsung ke Neon (bukan asumsi dari review) sebelum eksekusi apa pun:
   - ✅ **3 label "tujuan" diperbaiki** (UPDATE langsung ke DB, order & pick-nya TIDAK disentuh): `OUT-260901-0001` → "Medan - Distributor Beku Utama", `OUT-260901-0002` → "Yogyakarta - Pasar Swalayan Sejahtera", `OUT-260907-0001` → "Bekasi - Gudang Distribusi Regional".
   - ⚠️ **`OUT-260907-0001` TIDAK dihapus — beda dari saran lampiran review**, atas keputusan user setelah temuan penting: review mengkategorikan order ini "data uji yang saya buat" (aman dihapus), tapi dicek ulang lewat query langsung, order ini punya 2 pick SUNGGUHAN terhadap `CG-260820-0001` (bikin cage itu `PARTIAL`, sisa 10/25 dus) dan `CG-260826-0001` (bikin `OUT`) — dua cage yang dipakai BERSAMA oleh order lain yang legitimate (`OUT-260901-0001`, `OUT-260901-0002`, `OUT-260826-0001`, `OUT-260826-0002`). Menghapus order+pick ini tanpa reversal manual status/dus_sisa/lokasi cage akan membuat state cage tidak konsisten dengan riwayat pick yang tersisa. **Kategorisasi reviewer sendiri (aman/perlu-pertimbangan) ternyata tidak lengkap untuk item ini** — dicatat di sini supaya kalau review berikutnya menagih lagi soal ini, jelas ini keputusan sadar, bukan kelalaian.
   - ⏳ **`IN-260907-0001` + `CG-260907-0001` (data uji reviewer sendiri, terverifikasi bersih — 0 pick, 1 stock_movement, satu-satunya cage di bawah inbound order-nya) — SIAP dihapus, sudah diverifikasi aman, TAPI eksekusi DELETE-nya diblokir izin di sesi ini** (sama seperti kasus merge PR sebelumnya — operasi destructive ke DB production butuh izin eksplisit di luar jangkauan agent). Command sudah disiapkan & diberikan ke user untuk dijalankan manual:
     ```
     php artisan tinker --execute="
     use App\Models\Cage; use App\Models\InboundOrder; use App\Models\StockMovement;
     DB::transaction(function () {
         \$cage = Cage::where('cage_id', 'CG-260907-0001')->firstOrFail();
         \$inbound = InboundOrder::where('no', 'IN-260907-0001')->firstOrFail();
         StockMovement::where('cage_id', \$cage->id)->delete();
         \$cage->delete();
         \$inbound->delete();
     });
     "
     ```
     **Item ini tetap `[~]` sampai user konfirmasi sudah dijalankan.**

**File baru**: `app/Filament/Support/CompanyIdentityWarning.php`, `tests/Feature/CompanyIdentityWarningTest.php`.

---

## ✅ Review 2 (2026-09-07) — Tahap 2: O1, O2, O10

Lanjutan Tahap 2 ("sebelum go-live di gudang") — R6 (dipertahankan), R3 & R5 (kode selesai, verifikasi lapangan/production menyusul) sudah dikerjakan sesi sebelumnya. Full suite akhir: **386 passed (1154 assertions)**, `pint --dirty` clean.

1. **O1 — Feedback merah/hijau tidak berwarna, tidak ada bunyi (FIXED, dua akar masalah berbeda, keduanya dikonfirmasi literal)**:
   - **Warna**: dicek satu-satu ke `public/css/filament/filament/app.css` — `text-red-700`, `text-green-700`, `text-red-600`, `border-red-500`, `bg-red-50`, `border-green-500`, `bg-green-50` **NOL yang benar-benar ada** di compiled CSS (pola bug yang sama seperti sudah didokumentasikan di `LaporanOkupansi`/`LaporanInbound`/`ScanPutaway`, tapi belum sempat menyentuh komponen shared `barcode-scan-input.blade.php`). Diganti ke `@style` (Blade, Laravel 12) pakai CSS variable Filament (`rgb(var(--danger-500))` dkk) — pola yang SUDAH terbukti jalan di `scan-putaway.blade.php`.
   - **Bunyi**: ternyata `beep()` + `AudioContext` **sudah ada sejak Fase 0** (klaim reviewer "tidak ada kode AudioContext" tidak akurat untuk kode saat ini) — tapi TIDAK PERNAH benar-benar kedengaran. Akar masalah: `AudioContext` baru dibuat di dalam handler `@scan-fed-back.window`, yang terpicu SETELAH request Livewire (`$wire.scan()`) selesai bolak-balik ke server — browser modern menganggap itu bukan lagi bagian dari user gesture langsung, jadi context lahir dalam status `suspended` dan `osc.start()` diam tanpa suara/error sama sekali (persis "tidak ada bunyi sama sekali" yang dilaporkan). Fix: satu `AudioContext` dibuat + `.resume()` SEKALI secara SINKRON di dalam `submit()` (dipanggil langsung dari `@keydown.enter`, gesture asli), dipakai ulang untuk semua beep berikutnya termasuk yang dari handler async. Test baru: `BarcodeScanInputComponentTest` (5 test baru, termasuk assert urutan pemanggilan `ensureAudioContext()` SEBELUM `$wire.scan()` di source JS yang dirender).

2. **O2 — Semua dropdown pencarian butuh 8-15 detik (FIXED — kandidat akar masalah kuat, terverifikasi lewat kode+query, BUKAN lewat timing browser sungguhan)**: dicek dulu apakah benar soal volume data — query manual `Customer::pluck()` lewat tinker cuma **~47ms** (database memang cuma belasan baris), jadi latency-nya hampir pasti bukan soal query seperti dugaan reviewer sendiri. Ditelusuri ke `deploy/scripts/deploy.sh`: `php artisan optimize:clear` dijalankan SETIAP deploy (membersihkan cache config/routes/views) TAPI TIDAK PERNAH diikuti perintah yang membangunnya ulang — production selama ini jalan **tanpa cache sama sekali** di request manapun, re-parse semua file config (termasuk baca ulang `.env`) dan re-resolve seluruh route table di SETIAP request. Ditambah production di-serve lewat `php artisan serve` (server development bawaan Laravel, single-threaded, bukan server produksi sungguhan) yang membuat overhead ini terasa lebih berat lagi. Fix: `config:cache`/`route:cache`/`view:cache` ditambahkan setelah `optimize:clear` di `deploy.sh`. **Dicek amannya dulu** sebelum diterapkan: (a) tidak ada pemanggilan `env()` di luar `config/*.php` di seluruh `app/`/`routes/`/`database/` (grep literal, nol match — aman di-cache), (b) override runtime yang sudah ada (`AppServiceProvider` override `config('filament.system_route_prefix')`/`config('print.*')` dari tabel `settings`) tetap jalan karena itu logic PHP biasa yang dieksekusi tiap request terlepas dari config di-cache atau tidak, (c) `route:cache` dicoba manual di checkout lokal (termasuk closure route redirect slug-lama) — sukses tanpa error. **Insiden nyata saat verifikasi**: sempat coba `config:cache` di checkout lokal untuk uji coba, lalu `php artisan test` HANG (test yang bergantung `QUEUE_CONNECTION=sync` dari override `phpunit.xml` tidak lagi ke-apply karena config sudah di-cache dengan nilai `.env` asli sebelum override phpunit test berjalan) — dead process di-kill manual, config di-clear lagi, full suite kembali normal (303/303). Ini MURNI artefak testing lokal (config cache + phpunit.xml env override tidak boleh dicampur di checkout yang sama), TIDAK relevan untuk production (satu `.env` tetap, tidak ada override test yang perlu di-apply ulang) — dicatat di sini supaya siapa pun yang re-test manual di lokal tidak kaget lagi. Test baru: `DeployScriptCachingTest` (2 test — syntax bash valid, urutan `optimize:clear` sebelum `*:cache` terkunci). **⚠️ WAJIB diverifikasi live setelah deploy** — ini hipotesis kuat berdasarkan bukti kode+query, BUKAN dikonfirmasi lewat timing browser sungguhan (tidak ada akses browser di sesi ini, sama seperti keterbatasan R1).

3. **O10 — Penegakan hak akses per role belum terverifikasi (FIXED — audit sistematis penuh, bukan sample)**: `RoleAccessTest.php` yang sudah ada cuma sample beberapa layar. `tests/Feature/ComprehensiveRoleAccessTest.php` (baru, 81 test) mengaudit **SEMUA 10 Resource + 14 Page** yang terdaftar di panel (diambil literal dari `Filament::getPanel('admin')->getResources()/getPages()`, bukan daftar manual) — Forklift Driver & Gate Security ditolak dari SEMUANYA (termasuk halaman yang baru disembunyikan dari sidebar di Y13 — `shouldRegisterNavigation() => false` cuma menyembunyikan menu, dicek ulang di sini bahwa akses URL langsung tetap ditolak, persis yang diminta review), Admin bisa akses semua KECUALI Master User/Master Tarif/Log Aktivitas/Pengaturan (4 layar `canManageUsersAndRates()`, bukan cuma 2 yang sebelumnya dikira), Supervisor akses semua. **Kesalahan sendiri ditemukan & diperbaiki saat menulis test ini**: draft pertama mengira LogAktivitas & Pengaturan cuma butuh `canAccessBackOffice()` biasa (ikut grup yang Admin boleh akses) — GAGAL saat pertama dijalankan (403 untuk Admin), dicek ulang ke kode: keduanya literal `canManageUsersAndRates()` (Supervisor-only) sejak awal, bukan bug aplikasi, test-nya yang salah kelompok — diperbaiki. **Temuan tambahan (bukan bug, didokumentasikan biar tidak disalahpahami)**: Home (Dashboard) TIDAK dibatasi `canAccess()` (default Filament: `true` untuk siapa pun login) — Forklift Driver/Gate Security TETAP bisa buka URL Home, TAPI nol data bocor karena SEMUA widget di dalamnya independen sudah `canView() => canAccessBackOffice()` (sudah dites masing-masing di `*WidgetTest.php`) — dites ulang literal di sini (`test_dashboard_page_loads_for_restricted_roles_but_leaks_no_back_office_widget_content`) supaya bukan cuma dipercaya dari klaim lama.

**File baru**: `tests/Feature/DeployScriptCachingTest.php`, `tests/Feature/ComprehensiveRoleAccessTest.php`.

---

## ✅ Review 2 (2026-09-07) — Tahap 3: O6, O7, O8, O9, O11

Item terakhir Tahap 3 dari `Review-2-Cold-Storage.pdf` (Y1–Y12 KUNING masih tersisa, belum dikerjakan — lihat penutup). Full suite akhir: **406 passed (1227 assertions)**, `pint --dirty` clean.

1. **O6 — Scan Pick tidak menampilkan pick list (FIXED)**: `ScanPick::pendingPicksQueue()` (baru) — queue LINTAS SEMUA order `proses`, ditampilkan SEBELUM scan apa pun (spec §7.4), meniru pola `ScanPutaway::pendingCages()`. **SENGAJA tidak menampilkan nama customer/no. order** — beda dari `pendingPicks()` yang sudah ada (spesifik 1 order yang sudah "aktif" dari hasil scan) — redesign 2026-09-03 sengaja menghapus dropdown pilih-order karena itu membocorkan seluruh order book + nama customer ke Forklift Driver sebelum scan apa pun; queue baru ini mempertahankan batasan itu. Test baru: `ScanPickTest` (2 test, termasuk assert eksplisit nama customer TIDAK ada di HTML).

2. **O7 — Laporan piutang belum ada (FIXED)**: halaman baru `LaporanPiutang` (`App\Filament\Pages\LaporanPiutang`), tab ke-7 grup "Laporan" (lihat Y13 — pola sama, `shouldRegisterNavigation() => false`, dihubungkan lewat `x-laporan-tabs`). Definisi "belum lunas" SAMA PERSIS dengan `AttentionWidget`/D-5: status `terbit` saja (draft belum ditagihkan, lunas sudah dibayar). Filter per customer, sortable, Export Excel (`InvoiceExporter`, exporter baru) + PDF, kolom "Umur Piutang" (hari sejak `periode_akhir`, proxy yang sama dipakai di seluruh app karena tidak ada kolom `due_date`). Test baru: `LaporanPiutangTest` (6 test).

3. **O8 — Biaya handling in/out tidak masuk invoice (FIXED, keputusan user: ya, tagih otomatis)**: `rate_cards.biaya_handling` sekarang benar-benar dipakai. Satu baris per EVENT fisik (bukan per cage/periode) — "Handling Masuk" sekali per `stock_movement` tipe IN, "Handling Keluar" sekali per `stock_movement` tipe OUT (partial pick berkali-kali = berkali-kali biaya handling keluar, konsisten dengan cara `per_kg_hari` menghitung satu event = satu baris sendiri). Idempoten lewat kolom baru `stock_movements.handling_invoice_line_id` — **sengaja TERPISAH** dari `invoice_line_id` yang sudah ada (dipakai `per_kg_hari` untuk baris sewa pada movement OUT yang sama; satu FK tidak bisa nunjuk ke dua baris tagihan berbeda). Migration baru: `add_handling_invoice_line_id_to_stock_movements_table`. Test baru: `InvoiceGenerationServiceTest` (4 test, termasuk assert baris sewa & handling pada movement yang SAMA menunjuk ke `invoice_line_id` YANG BERBEDA, bukan tertukar).

4. **O9 — Diskon invoice belum ada (FIXED, keputusan user: nominal Rp)**: kolom baru `invoices.diskon` (migration `add_diskon_to_invoices_table`), field di form Edit Invoice (pola sama persis field `ppn` yang sudah ada — `live()` + `afterStateUpdated()` langsung `recalculateTotals()`). `Invoice::recalculateTotals()`: `total = subtotal - diskon + ppn`. **PDF invoice (dokumen yang benar-benar sampai ke customer) ikut ditambah baris "Diskon"** — disembunyikan otomatis kalau diskon = 0 supaya tidak mengganggu invoice yang memang tidak ada diskonnya. Test baru: `InvoiceResourceTest` (2 test).

5. **O11 — Upload logo perusahaan belum dibuat (FIXED, termasuk risiko subpath yang disebut eksplisit di review)**: `TextInput` path/URL manual diganti `FileUpload` (disk `public`, folder `company-logo`). **Path disimpan RELATIF terhadap disk, BUKAN absolut** — sengaja, karena dev & production checkout beda root filesystem tapi share DB Neon yang sama (path absolut yang disimpan salah satu environment akan salah di environment lain, pelajaran dari catatan lama soal storage tidak shared antara dev/production). Diresolve ke path absolut SAAT DIBACA (`AppServiceProvider::applySettingsOverridesToPrintConfig()`, `Storage::disk('public')->path(...)`) — dompdf butuh path absolut untuk baca file langsung, bukan URL web. **Dua risiko subpath yang disebut eksplisit di review, DUANYA belum pernah dikerjakan sebelum ini, diselesaikan sekalian**: (a) `public/storage` symlink **tidak pernah ada** di checkout ini maupun di `deploy.sh` — ditambahkan `php artisan storage:link` ke deploy.sh (idempoten, aman dijalankan tiap deploy); (b) route Livewire `livewire/upload-file` & `livewire/preview-file/{filename}` (dipakai FileUpload untuk upload & preview thumbnail) terdaftar root-relative oleh package, TIDAK ada hook resmi seperti `setUpdateRoute()`/`setScriptRoute()` untuk override subpath-nya (dicek ke `LivewireManager`) — didaftar ulang manual di `AppServiceProvider::boot()` dengan nama route sama persis, pola yang sama dengan override `livewire/update`/`livewire/livewire.js` yang sudah ada. Test baru: `PengaturanTest` (2 test — path relatif tersimpan benar, resolusi ke path absolut benar & file-nya benar ada).

---

## ✅ Review 2 (2026-09-07) — Y1–Y12 (kategori KUNING, selain Y13 yang sudah lebih dulu)

Item terakhir dari `Review-2-Cold-Storage.pdf` — dengan ini, SEMUA 30 temuan review (6 Merah, 11 Orange, 13 Kuning) sudah ditindaklanjuti. Full suite akhir: **427 passed (1288 assertions)**, `pint --dirty` clean.

1. **Y1 — Alasan override tampil sebagai kode mentah (FIXED)**: tabel "Berhasil Di-Putaway Sesi Ini" tampilkan `lokasi_penuh` mentah, bukan "Lokasi penuh". `ScanPutaway::REASON_LABELS` (const baru) — satu sumber label, dipakai di radio pilihan DAN tabel riwayat (sebelumnya cuma di radio).

2. **Y2 — Status Outbound Order tidak otomatis "Selesai" (FIXED)**: `OutboundOrder::syncStatusFromPicks()` (baru, pola sama `InboundOrder::syncStatusFromCages()` D-7) — order jadi `selesai` kalau semua pick sudah `picked_at` DAN (`gateout_at` terisi ATAU cage-nya sudah `OUT`). Kondisi kedua WAJIB karena cage yang habis lewat partial pick langsung `OUT` tanpa gate-out sama sekali (lihat `PartialPickService`) — `gateout_at` pick itu memang selalu null. Dipanggil dari `PartialPickService::execute()` DAN `GateOutService::execute()`.

3. **Y3 — Notifikasi export berbahasa campur (FIXED)**: judul "Export completed" (default vendor, tidak pernah di-override) diperbaiki jadi "Export selesai" di ke-6 exporter (isinya sudah lama Indonesia, cuma judulnya yang kelewat).

4. **Y4 — Format nomor dokumen tidak bisa diatur (FIXED)**: prefix Inbound Order/Outbound Order/Invoice sekarang bisa diatur dari Pengaturan (`settings.doc_prefix_*`, migration baru). Format tanggal+urutan SENGAJA tetap. **Cage ID SENGAJA TIDAK termasuk** — formatnya dikunci eksplisit di `CageIdGenerator` (isi barcode yang discan Developer B), beda kelas risiko dari nomor dokumen administratif.

5. **Y5 — Log aktivitas tidak mencatat pembuatan order (FIXED)**: `CreateInboundOrder`/`CreateOutboundOrder` (`afterCreate()`) sekarang menulis `inbound.buat_order`/`outbound.buat_order` ke `activity_logs` — sebelumnya cuma buat_cage/putaway.scan/pick/gate_out yang tercatat, langkah PALING AWAL di tiap alur (pembuatan order-nya sendiri) terlewat.

6. **Y6 — Master Customer tidak punya skema tarif default (TIDAK DIUBAH, keputusan user)**: Rate Card terpisah (per customer, opsional per produk) dianggap sudah cukup/lebih baik dari field tunggal yang diminta spec §4.1 — dicatat sebagai penyimpangan sadar, bukan kelalaian.

7. **Y7 — Dropdown Produk tidak konsisten antar layar (FIXED)**: `OutboundOrderResource` form baris SKU dulu cuma tampil kode ("AYM-01"), disamakan ke pola `Penimbangan` ("AYM-01 — Ayam Fillet Beku").

8. **Y8 — Detail Cage: No. Inbound Order bukan link (FIXED)**: `CageResource` infolist, field `inboundOrder.no` sekarang link ke halaman edit Inbound Order-nya.

9. **Y9 — Selesai buat cage, tidak ada jalan ke Cetak Label (FIXED, diperkuat)**: tombol "Cetak Label" di tabel "Cage Dibuat Sesi Ini" sudah ada dari sebelumnya (kontradiksi dengan bukti review, kemungkinan snapshot lama) — ditambah action button LANGSUNG di notifikasi sukses juga (`Notification::make()->actions([...])`), supaya tidak perlu scroll cari barisnya.

10. **Y10 — Selesai Scan Putaway, tidak ada link ke detail cage (FIXED)**: kolom Cage ID di tabel "Berhasil Di-Putaway Sesi Ini" sekarang link ke `CageResource::view`.

11. **Y11 — Invoice tidak punya link ke cage/movement yang ditagih (FIXED, Bobot M)**: `InvoiceLine::sourceCage()` (baru) — resolve cage sumber baris dari 3 kemungkinan asal (baris sewa periode → `billing_periods` via kolom baru `invoice_line_id`, migration baru; baris sewa per_kg_hari/handling → `stock_movements` via `invoice_line_id`/`handling_invoice_line_id` yang sudah ada dari O8). Kolom "Cage" baru di `LinesRelationManager`, link ke `CageResource::view`, placeholder "—" untuk baris manual. **Sekalian diperbaiki**: komentar lama di `LinesRelationManager` yang bilang "diskon = baris manual negatif" sudah stale sejak O9 (field diskon asli sudah ada) — diperbarui.

12. **Y12 — Data seed tidak konsisten (TIDAK DITEMUKAN — sudah tidak reproducible)**: cage spesifik yang disebut review (`CG-260827-0001`, lot_no "39", berat janggal) **tidak ada lagi di data live saat ini** — dicek by ID literal (tidak ketemu, wajar karena seeder pakai tanggal relatif `now()`) DAN by pattern (semua cage Ayam Fillet & semua lot_no non-standar disapu, nol match). Kemungkinan sudah tersapu reseed sebelumnya. Tidak ada aksi lebih lanjut yang bisa dikerjakan tanpa data konkret untuk diperbaiki.

**File baru**: `tests/Feature/ExportNotificationTitleTest.php`, `tests/Feature/OutboundOrderStatusSyncTest.php`, `tests/Feature/OrderActivityLogTest.php`, `tests/Feature/DocumentNumberPrefixTest.php`. Migration baru: `add_document_number_prefixes_to_settings_table`, `add_invoice_line_id_to_billing_periods_table`.

**🎉 Ringkasan akhir Review 2**: 6 Merah (R1–R6), 11 Orange (O1–O11), 13 Kuning (Y1–Y13) — semuanya sudah ditindaklanjuti (beberapa dengan keputusan sadar untuk tidak diubah: R6 QR dipertahankan, Y6 Rate Card dipertahankan). Yang masih perlu tindakan MANUAL dari user (di luar jangkauan agent sesi ini): (a) DELETE `IN-260907-0001`/`CG-260907-0001` (command sudah diberikan di bagian O4), (b) merge PR #68, (c) verifikasi live pasca-deploy untuk R1 (akar masalah belum terkonfirmasi), R3 (scanner HID fisik), O1 (bunyi), O2 (timing dropdown), (d) koordinasi dengan Faisal untuk `APP_TIMEZONE`/`APP_LOCALE` di `.env` production yang sesungguhnya.

## 🔴 Insiden production (2026-09-07 09:42 WIB) — deploy PR #68 gagal, root cause & fix

**Gejala**: tepat setelah merge PR #68, production tidak bisa diakses sama sekali (login gagal untuk semua kredensial, termasuk yang baru dibuat). User menegaskan situasi ini baru terjadi setelah sebelumnya normal — dikonfirmasi lewat `gh run list --workflow=deploy.yml`: deploy yang dipicu merge PR #68 (`run 34107555874`) **failure**, 2m26s.

**Root cause (dari `gh run view 34107555874 --log-failed`)**: fix O11 di `AppServiceProvider::boot()` mendaftarkan route BARU (`Route::post(...)->name('livewire.upload-file')`) di atas route yang SUDAH didaftarkan Livewire sendiri (`SupportFileUploads::provide()`, root-relative, nama sama persis) — jalan normal tanpa cache (last-registered menang di `nameList`, itu sebabnya lolos semua test manual sebelumnya), TAPI dua objek `Route` bernama sama membuat `php artisan route:cache` menolak saat serialize:
```
LogicException: Unable to prepare route [cold-storage/livewire/upload-file] for serialization.
Another route has already been assigned name [livewire.upload-file].
```
Bug ini baru pernah kepicu di deploy ini karena `route:cache` (fix O2, di PR yang sama) baru PERTAMA KALI benar-benar dijalankan di production — sebelumnya production selalu jalan tanpa cache sama sekali, jadi duplikat nama route ini tidak pernah diuji lewat jalur yang menjaringnya.

**Kenapa dampaknya lebih parah dari "deploy gagal, balik normal"**: urutan di `deploy.sh` adalah `config:cache` (sukses) → `route:cache` (GAGAL di sini) → `view:cache` (tidak sempat jalan). Rollback trap yang ada saat itu cuma `git checkout --detach $PREVIOUS_COMMIT` — mengembalikan KODE ke commit lama, tapi **tidak** membersihkan `bootstrap/cache/`, yang sudah kadung berisi config cache hasil build dari KODE BARU. Hasilnya: production sempat berjalan dengan kombinasi kode-lama + cache-config-baru yang saling tidak konsisten — bukan benar-benar "balik ke state yang terakhir kali normal".

**Kenapa lolos sampai production**: `phpunit.xml` override `APP_URL` tanpa subpath (supaya helper testing HTTP biasa tidak ikut ke-prefix) — jadi seluruh blok `if ($basePath !== '')` di `AppServiceProvider::boot()` (termasuk route re-registration ini) **tidak pernah tereksekusi** oleh test suite otomatis manapun sebelum sesi ini. `AppServiceProviderUrlSubpathTest` yang ada juga cuma menguji `register()` (prefix Filament), bukan `boot()`.

**Fix (2 lapis, keduanya sekarang punya test regresi)**:
1. **`AppServiceProvider::boot()`** — bukan lagi mendaftarkan route baru dengan nama yang sama, tapi menimpa URI route yang SUDAH didaftarkan Livewire di tempat (`Route::setUri()`, method resmi Laravel), lewat helper baru `retargetLivewireFileRoute()`. Hasilnya cuma SATU objek `Route` per nama, aman di-cache, dan `route(...)` yang dipanggil internal Livewire tetap resolve benar karena nama route tidak berubah. Test baru: `AppServiceProviderUrlSubpathTest::test_boot_retargets_livewire_file_upload_routes_without_duplicating_the_route_name` — mensimulasikan kondisi subpath persis production lalu memanggil `Route::getRoutes()->compile()`, panggilan yang SAMA PERSIS dipakai `route:cache` (`RouteCacheCommand::buildRouteCacheFile()`) — kalau ada nama route dobel lagi di masa depan, test ini yang gagal duluan, bukan production.
2. **`deploy.sh` rollback trap** — ditambah `php artisan optimize:clear` SETELAH `git checkout --detach` kode lama, supaya deploy yang gagal separuh jalan benar-benar meninggalkan server di state lama yang konsisten (kode lama + cache bersih), bukan kode lama + cache basi dari kode baru. Test baru: `DeployScriptCachingTest::test_rollback_trap_clears_cache_left_by_a_failed_deploy_attempt`.

**Yang TIDAK terjadi (dicek eksplisit)**: bukan kehilangan data — migrasi di deploy ini melapor "Nothing to migrate" (skema sudah rata dari migrasi manual sebelumnya), dan tidak ada `DELETE`/`TRUNCATE` di jalur deploy manapun. Kalau observasi awal "semua tabel 0 baris" masih terjadi setelah fix ini di-deploy, itu kemungkinan besar SOAL TERPISAH (mis. checkout `deira` menunjuk ke Neon DB/branch yang beda dari `.env` production `faisal` yang sesungguhnya) — bukan disebabkan insiden route-cache ini, dan masih perlu diverifikasi langsung lewat `.env` production yang sebenarnya.

**Masih perlu tindakan MANUAL dari user**: (a) review & merge PR fix ini, (b) pastikan deploy berikutnya benar-benar sukses sampai `curl .../up` (health check di akhir `deploy.sh`), (c) koordinasi dengan Faisal untuk baca `/home/faisal/cold-storage/.env` — konfirmasi `DB_*` yang sesungguhnya dipakai production, supaya "semua tabel 0 baris" bisa dipastikan penyebabnya.

### ⚠️ Update: fix pertama (PR #69) TERNYATA TIDAK CUKUP — deploy gagal lagi identik, root cause sesungguhnya baru ketemu di percobaan kedua

PR #69 di-merge (commit `23a82ff`), tapi deploy berikutnya (2026-09-07 10:11 WIB, run `34110169689`) **gagal lagi dengan error PERSIS SAMA**. Root cause fix pertama (`Route::getByName()` dibungkus `$this->app->booted()`, asumsi: kalau dijalankan setelah SEMUA provider selesai boot, pasti nemu route Livewire yang sudah ada) — asumsinya SALAH, dibuktikan lewat debug langsung (`error_log` sementara di kode + vendor, dihapus lagi setelah selesai):

`Route::getByName()` baca dari `nameList`, sebuah **index terpisah** dari daftar route yang sesungguhnya — index ini cuma keisi ulang lewat `$routes->refreshNameLookups()`, dan Laravel sendiri baru memanggil itu lewat **`booted()` callback juga** (`Illuminate\Foundation\Support\Providers\RouteServiceProvider::boot()`, dipakai lewat `bootstrap/app.php`'s `withRouting()`). `bootedCallbacks` di `Illuminate\Foundation\Application` di-fire FIFO berdasar urutan REGISTER, bukan dijamin urutan tertentu — dan punya kita ternyata terdaftar LEBIH DULU dari punya Laravel. Hasilnya: `getByName()` SELALU `null` di momen closure kita jalan, padahal route Livewire sudah fisik ada di koleksi — jatuh ke fallback (daftar route baru) — dobel lagi, error sama persis.

**Kenapa test PR #69 tidak menjaring ini**: test manggil `(new AppServiceProvider($this->app))->boot()` SECARA MANUAL, SETELAH app test sudah selesai boot SEKALI secara alami (dengan `APP_URL` tanpa subpath dari `phpunit.xml`, jadi blok subpath tidak pernah aktif di boot asli itu) — di titik itu `nameList` SUDAH ke-refresh oleh siklus boot asli. Manggil `boot()` lagi secara manual cuma menguji ulang di atas state yang sudah "bersih", tidak pernah benar-benar menguji urutan `bootedCallbacks` yang sesungguhnya terjadi kalau subpath aktif SEJAK AWAL boot (kondisi production yang sebenarnya).

**Fix final (terverifikasi manual lewat `route:cache` SUNGGUHAN, bukan cuma test)**:
1. `retargetLivewireFileRoute()` tidak lagi pakai `Route::getByName()` — sekarang **iterasi langsung** semua route dan baca `$route->getName()` dari objeknya sendiri (properti biasa, langsung ke-update begitu `->name()` dipanggil, TIDAK lewat index terpisah yang bisa basi).
2. Test `AppServiceProviderUrlSubpathTest` ditulis ulang: test utama sekarang benar-benar **boot aplikasi baru dari nol** (`require bootstrap/app.php` + bootstrap console kernel, persis `RouteCacheCommand::getFreshApplication()`) dengan `APP_URL` subpath aktif **sejak awal**, bukan simulasi manggil `boot()` dua kali. Ini satu-satunya cara jujur menguji urutan `bootedCallbacks` yang sesungguhnya.
3. **Diverifikasi manual di luar test suite juga** (paling penting): `.env` lokal di-set sementara ke `APP_URL` dengan subpath, jalankan `php artisan config:cache && php artisan route:cache && php artisan view:cache` — SEBELUM fix: gagal dengan error identik production. SETELAH fix: ketiganya sukses. `.env` & cache lokal dikembalikan setelahnya.

**Pelajaran**: dua percobaan pertama SAMA-SAMA lolos test lokal tapi gagal di production, karena test-nya menyimulasikan skenario alih-alih benar-benar mereproduksi urutan boot & timing cache yang sesungguhnya. Verifikasi paling dapat diandalkan untuk kelas bug ini ternyata menjalankan command aslinya (`route:cache`) langsung, bukan cuma lewat PHPUnit.

## ✅ Konfirmasi `.env` production sesungguhnya (2026-09-07 malam) — menutup pertanyaan terbuka di atas

User dapat isi `/home/faisal/cold-storage/.env` langsung dari Faisal. Poin penting yang sekarang **terkonfirmasi**, bukan dugaan lagi:

1. **`DB_HOST`/`DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD` PERSIS SAMA** dengan checkout `deira` — dev & production memang benar-benar **satu database Neon yang sama** (klaim lama di komentar `AppServiceProvider.php` TERBUKTI BENAR). Konsekuensinya: temuan kehilangan data (§ di atas — tabel `customers`/`cages`/`products`/`inbound_orders` dst. punya sequence tinggi tapi 0 baris, pola `TRUNCATE`, sekitar 13:55 WIB 2026-09-07) **sungguhan terjadi di database production**, bukan salah alamat checkout. Restore lewat dashboard Neon (Point-in-Time Recovery) ke sebelum 13:55 WIB adalah prioritas — belum dieksekusi, user akan minta orang yang punya akses besok saat jam kerja.
2. **`APP_URL=https://intern.getcore.id/cold-storage`** (ada subpath) — mengonfirmasi bug deploy `route:cache`/route dobel nama yang diperbaiki (lihat insiden di atas) memang relevan untuk production sesungguhnya, bukan skenario hipotetis.
3. **`APP_TIMEZONE` TIDAK ADA di `.env` production** — awalnya dikira perlu ditambahkan manual (lihat catatan R5 di atas), TERNYATA TIDAK PERLU: `config/app.php` baca `env('APP_TIMEZONE', 'Asia/Jakarta')`, default-nya sudah WIB kalau env var kosong. **R5 sudah otomatis benar di production tanpa aksi tambahan apa pun.**
4. Sempat ada `.env` yang salah ditempel duluan (ternyata isinya identik dengan `.env` checkout `deira`/lokal — `APP_ENV=local`, `APP_URL=http://localhost` — bukan punya Faisal) — sudah dikoreksi dengan paste ulang yang benar. Dicatat di sini supaya kalau ada kebingungan serupa lagi, `.env` production yang SAH punya ciri: `APP_NAME="WMS Cold Storage"`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` dengan subpath `/cold-storage`.

## ✅ Verifikasi live mendalam pasca-pemulihan (2026-09-08) — jawaban atas "masih ada yang kurang dari Review-2?"

Setelah login & data demo pulih, dilakukan verifikasi LANGSUNG di browser (bukan cuma baca kode/test) terhadap seluruh item Review-2 yang sebelumnya berstatus `[~]` (belum terkonfirmasi karena tidak ada akses browser). Ditemukan **2 bug kritis baru** (bukan dari Review-2, muncul dari sesi perbaikan sebelumnya) sekaligus, keduanya sudah diperbaiki+deploy:

### 🔴 Bug baru #1 — PR #73: `x-data` scan input rusak total di production
Komentar penjelasan JS di dalam atribut `x-data="{...}"` (`barcode-scan-input.blade.php`) pakai kutip dua literal (`"suspended"`, `"diam total"`) — menutup atribut HTML lebih awal dari sudut pandang parser BROWSER. Efeknya: Alpine gagal parse total, Scan Putaway/Pick/Gate-Out (komponen shared) TIDAK BERFUNGSI SAMA SEKALI — persis regresi ke kondisi R3/O1 sebelum diperbaiki, tapi lewat mekanisme yang beda. Fix: kutip satu. Test baru mengekstrak isi atribut & pastikan nol kutip dua literal.

### 🔴 Bug baru #2 — PR #74: `@class`/`@style` bocor mentah, ditemukan LANGSUNG setelah PR #73 live (user & agent sama-sama lihat)
Komentar penjelasan yang ditambahkan untuk PR #73 menulis contoh literal `@if($status === 'error') dkk` — Blade membaca ini sebagai directive `@if` SUNGGUHAN (bukan teks komentar), membuka blok yang baru ditutup oleh `@endif` ASLI jauh di bawah, merusak parsing `@class`/`@style` di antaranya. Fix: hapus contoh literal dari komentar, ganti prosa. Test O1 lama diperkuat (tadinya false-positive, cuma cek substring, tidak cek eksklusivitas kondisional).

**Pelajaran untuk sesi berikutnya**: JANGAN PERNAH menulis contoh sintaks Blade (`@if(...)`) atau kutip dua literal di dalam komentar yang berada di dalam atribut HTML mentah (`x-data="..."` dkk) — Blade & browser memprosesnya sebagai kode sungguhan, bukan cuma teks. Kalau perlu contoh, jelaskan pakai prosa atau escape eksplisit.

### Status verifikasi item yang sebelumnya `[~]` — sekarang SEMUA terkonfirmasi via browser sungguhan:
- **R1 (Generate Invoice)**: ✅ Diklik langsung, modal muncul, invoice baru `INV-260908-0003` berhasil dibuat untuk PT Sumber Rejeki Frozen (Rp 530.000). Tuntas.
- **R3 (fokus otomatis scan)**: ✅ `document.activeElement` dikonfirmasi persis elemen scan input begitu halaman dimuat. Scan cepat (ketik+Enter tanpa jeda) diuji, cage cocok terdeteksi, alur partial pick+timbang ulang selesai mulus.
- **R5 (timezone WIB)**: ✅ Kolom "Jam" hasil pick menunjukkan `10:58:37` — persis cocok jam WIB sungguhan di layar, bukan mundur ke UTC.
- **O1 (warna+bunyi feedback)**: ✅ Border hijau (sukses) & merah (error) keduanya dikonfirmasi visual di browser sungguhan (setelah bug baru #2 di atas diperbaiki). Bunyi tidak bisa diverifikasi otomatis (butuh telinga manusia), tapi kode `ensureAudioContext()`/`beep()` terkonfirmasi terpasang & dipanggil sinkron di `submit()` (test `test_audio_context_is_warmed_up_synchronously_inside_submit_before_wire_scan`).
- **O2 (dropdown lambat)**: ✅ Dropdown "Pelanggan" di form Outbound Order dikonfirmasi tampil SEKETIKA (semua opsi sudah ada di DOM begitu diklik, tanpa jeda) — dramatis dari laporan awal 8-15 detik.
- **O10 (hak akses per role)**: ✅ **Diverifikasi PENUH untuk PERTAMA KALINYA** (reviewer sebelumnya eksplisit tidak bisa, cuma punya login Supervisor) — login sebagai `forklift@demo.local` (cuma lihat Home+Scan Putaway+Scan Pick), `gate@demo.local` (cuma Home+Scan Gate-Out), `admin@demo.local` (semua KECUALI Tarif/User/Pengaturan) — SEMUA sidebar terfilter benar DAN akses langsung lewat URL (`/admin/users`, `/admin/rate-cards`) mengembalikan **403 Forbidden** untuk role yang tidak berhak, bukan cuma disembunyikan dari menu.

### Temuan minor baru (belum diperbaiki, follow-up terpisah)
Saat transisi step di Scan Pick (dari scan cage → confirm-dus), console menunjukkan `TypeError: Cannot read properties of undefined (reading 'focus')` — `setTimeout` yang dijadwalkan dari step SEBELUM transisi (fokus ulang ke `$refs.scanInput`) masih sempat jalan setelah DOM component berganti struktur (step baru tidak punya elemen itu lagi). Tidak menghalangi fungsi (scan tetap berhasil diproses benar), cuma noise di console. Perlu dicek: apakah `setTimeout` itu harus dibatalkan (`clearTimeout`) saat step berganti, atau elemen target di-guard dengan optional chaining (`$refs.scanInput?.focus()`).

## ✅ PR #82 → PR #83 (2026-09-08): fix rotasi label sumbu-X chart, lalu fix regresi yang ditimbulkannya sendiri

User lapor (screenshot "Total Invoice — 12 Bulan Terakhir"): label bulan di sumbu-X numpuk tidak kebaca begitu periode "1 Tahun" dipilih (12 label), cuma rapi di periode dengan sedikit label (mis. "7 Hari"). Root cause: `ticks.maxRotation: 0` di opsi Chart.js MEMAKSA label selalu horizontal, `autoSkip` saja tidak cukup untuk 12 label bulan sekaligus di lebar chart yang sempit.

**PR #82**: pola identik ter-copy-paste ke 5 widget chart dashboard Home (`GoodsFlowChartWidget`, `PutawayInflowChartWidget`, `RevenueChartWidget`, `InboundTrendChartWidget`, `OutboundTrendChartWidget`) — semua diperbaiki bersamaan (`maxRotation: 45, minRotation: 0`, biar Chart.js boleh memiringkan label kalau perlu, tetap 0° di periode dengan sedikit label). Merge + deploy sukses.

**🔴 Regresi baru, ditemukan LANGSUNG setelah PR #82 live** (dicek manual di browser pasca-deploy, chart "Arus Barang" di Home bocor teks JS mentah ke halaman alih-alih render grafik): komentar penjelasan yang ditambahkan bersamaan fix `maxRotation` di atas menulis `"1 Tahun"` pakai **kutip dua literal** di dalam heredoc `RawJs::make(<<<'JS' ... JS)` milik `getOptions()`, di kelima file. Filament merender `getOptions()` lewat `@js(...)` **di dalam atribut HTML** `x-data="chart({...options: @js($this->getOptions())...})"` (`vendor/filament/widgets/resources/views/chart.blade.php`) — `RawJs` sengaja bypass JSON-encoding supaya bisa emit callback JS literal, konsekuensinya kutip dua di manapun di string RawJs (termasuk di komentar `//`) menutup atribut `x-data` lebih awal dari sudut pandang parser HTML BROWSER, merusak inisialisasi Chart.js total. **Persis kelas bug yang sama** yang sudah ditemukan & diperbaiki 2x sebelumnya di `barcode-scan-input.blade.php` sesi ini (lihat catatan PR #73/#74 di atas) — kali ini muncul lagi di tempat berbeda (ChartWidget, bukan komponen Livewire custom) karena pola bahayanya belum sempat digeneralisasi ke test permanen sebelum insiden ini.

**PR #83**: hilangkan kutip dua dari komentar di kelima file (kontennya sama, cuma tanpa tanda kutip). Test baru `test_no_chart_widget_getoptions_contains_literal_double_quotes` di `ChartWidgetXAxisRotationTest` — **auto-discover SEMUA subclass `ChartWidget`** di app (scan `app/Filament/Widgets/*.php` + `ReflectionClass`, bukan daftar hardcoded 5), assert `getOptions()` tidak pernah mengandung kutip dua literal. Widget chart baru yang ditambahkan nanti otomatis ikut terlindungi tanpa perlu update test manual. Full suite 447 test lulus. Merge + deploy sukses, diverifikasi live: kelima chart ("Arus Barang", "Tren Inbound", "Tren Outbound", "Cage Masuk", "Total Invoice") render benar di periode 1 Tahun — 12 label bulan miring 45°, tidak numpuk, tidak ada teks JS bocor.

**Pelajaran (sudah 3x kejadian sepanjang proyek ini, pola sama persis)**: JANGAN PERNAH menulis kutip dua literal di dalam komentar (`//` atau `/* */`) yang berada di dalam string yang akan dirender mentah ke atribut HTML (`x-data="..."`, atau apa pun lewat `RawJs`/`HtmlString` yang bypass escaping). Berlaku untuk komponen Livewire custom MAUPUN ChartWidget bawaan Filament — keduanya sama-sama rentan karena sama-sama pakai pola `x-data="...@js(...)..."`.

## ✅ Review 3 (`Review 3_Cold Storage.pdf`, 2026-09-08/09) — Tahap 1, 2, 3 selesai (PR #85–#100)

Review eksternal ketiga, 18 menu/7 tab laporan/25 URL diuji, siklus penuh inbound → outbound → invoice. Dikerjakan bertahap sesuai triase `Tahap 1` (wajib sebelum demo) → `Tahap 2` (wajib sebelum go-live gudang) → `Tahap 3` (kerapian & kelengkapan) di dokumen aslinya. Setiap fix = 1 PR terpisah, 1 test regresi baru per temuan, full suite dijalankan sebelum tiap merge.

### Tahap 1 — wajib sebelum demo (PR #87, #88)
- **P6** — banner "DRAFT — belum dikonfirmasi ke pemilik proyek" di Laporan Inbound (menyebut `prd.md` di layar klien) dihapus.
- **K4** — Laporan Jatuh Tempo Periode dulu tetap menjadwalkan cage yang sudah `OUT` (barang sudah keluar gudang) — sekarang dikecualikan.
- **P5** — sidebar kehilangan status aktif di halaman tab laporan (Piutang/Inbound/Jatuh Tempo Periode/Pick List) — `getNavigationItems()` override supaya induk tetap tersorot.
- **S1 + S2** — data uji developer ("PT Uji" + tarifnya, user "Verifikasi Sementara") dihapus dari production.
- **P10** — data seed invoice sebelumnya semua `Draft` (Laporan Piutang tidak bisa didemokan) — diubah jadi campuran `Terbit`/`Lunas`.

### Tahap 2 — wajib sebelum go-live gudang (PR #89–#93)
- **K3** — sidebar drawer menutupi seluruh layar HP di kunjungan pertama (kunci `isOpen` dipakai bersama desktop+mobile) — pre-seed `localStorage.isOpen='false'` di bawah breakpoint `lg` sebelum Alpine baca.
- **P8** — pesan salah saat cage PARTIAL di-scan dobel di gate-out ("belum siap" padahal sudah gate-out) — dibedakan dari cage PICKED.
- **P9** — scan pertama di Scan Putaway bisa hilang tanpa jejak kalau terjadi <1,9 detik setelah halaman dibuka (Livewire belum terpasang) — buffer+replay keystroke lewat `startEarlyKeyCapture()`.
- **P3** — kolom aksi tabel (Pick List, Cetak Surat Jalan, dst) jatuh di luar layar tanpa tanda apa pun di layar lebar — dibuat sticky kanan + shadow indicator, global di semua tabel.
- **P2** — Umur Piutang bisa negatif (dihitung dari akhir periode, bukan jatuh tempo) — tambah kolom `jatuh_tempo` di invoice + `umurPiutangHari()` tidak pernah negatif.
- **K2** (QR vs Code128) — keputusan hardware, di luar cakupan kode, tidak dikerjakan di sesi ini (perlu keputusan pemilik sebelum beli scanner).
- **K1** (performa `php artisan serve` single-threaded) — didiagnosis & dikomunikasikan (butuh php-fpm+nginx atau Laravel Octane), di luar akses infra sesi ini — perlu diteruskan ke pengelola server.

### Tahap 3 — kerapian & kelengkapan (PR #94–#100)
- **S12, S13, S14** (#94) — placeholder default di 4 field Margin Cetak; menu "Identitas Perusahaan" → "Pengaturan" (isinya 3 seksi, bukan cuma identitas); dropdown Jenis Palet tampilkan tare langsung di daftar pilihan.
- **S4, S10, S11** (#95) — `ActivityLogger::label()` menerjemahkan kode aksi mentah (`inbound.buat_order` dst) di Log Aktivitas & Aktivitas Terbaru; notifikasi export "diexport"/"diimport" → "diekspor"/"diimpor"; halaman 404 custom berbahasa Indonesia dengan tautan Home.
- **S9** (#96) — modal Export/Import kolom panjang bikin tombol Ekspor/Batal jatuh di luar layar — `stickyModalFooter()` global lewat `configureUsing()`. **P4** (modal transparan saat transisi) diinvestigasi, disimpulkan gejala K1 (latensi server), tidak ada fix kode aman tambahan yang ditemukan.
- **S15** (#98) — Scan Gate-Out tidak punya daftar antrian (beda dari Scan Putaway/Pick) — tambah tabel "Siap Gate-Out (n)" dari `Pick::whereNotNull('picked_at')->whereNull('gateout_at')`.
- **S5, S7, S8** (#97) — nama pelanggan terpotong di label cage ("PT Sumber Rej...") — font diperkecil + limit 13→24 karakter; label invoice "Periode:" → "Periode Transaksi:" (yang tercetak sebenarnya rentang generate, bukan periode ditagih); widget "Total Berat per Pelanggan" diperjelas jadi "...di Rak..." + deskripsi cakupan (STORED/PARTIAL/PICKED, tidak termasuk PENDING/menunggu putaway).
- **S6** (#99) — PDF label 978 KB/sticker — `font-family: 'DejaVu Sans'` (default dompdf, embed regular+bold, ratusan KB) diganti `Helvetica` (font Base14 PDF, tidak perlu di-embed) — turun ke ~102 KB (~90%), tampilan identik.
- **S3** (#100) — pemisah desimal tidak konsisten (koma vs titik, jumlah desimal variable) — root cause: `TextColumn`/`TextEntry` Filament yang `->numeric()` tanpa argumen eksplisit ikut `config('app.locale')` (`id` → koma + buang trailing zero), sementara nilai Rupiah & PDF/widget kg lain sudah konsisten titik+2 desimal lewat `number_format()` mentah. Fix: `Table::$defaultNumberLocale`/`Infolist::$defaultNumberLocale = 'en'` (satu titik kontrol global, `AppServiceProvider::forceConsistentDecimalFormatting()`) + `->numeric(2)` eksplisit di tiap kolom kg/qty. Kotak input `type="number"` (Berat Kotor) tetap bisa tampil koma sesuai locale browser — itu perilaku HTML5 native, bukan bug data, sengaja tidak diubah (butuh ganti ke `type="text"`+masking JS, UX jauh lebih besar dari cakupan temuan Kecil).

### Status akhir (semua item Review 3)
| Kategori | Status |
|---|---|
| Kritis (K1–K4) | K2 & K1 butuh keputusan/akses di luar kode (didokumentasikan, diteruskan ke user/pengelola server); K3, K4 selesai+teruji |
| Penting (P1–P10) | Semua selesai kecuali **P7** (Identitas Perusahaan — data kosong, ditahan atas instruksi user sampai data perusahaan tersedia) dan **P9** (kode sudah diperbaiki, masih perlu verifikasi ulang pakai scanner HID fisik sungguhan, tidak bisa dilakukan dari sesi ini) |
| Kecil (S1–S15) | Semua selesai+teruji |
| Gap vs Spec (G9) | Diputuskan: tetap pakai Rate Card terpisah, tidak ubah spec (keputusan user) |

Full suite akhir setelah seluruh Tahap 3 di-merge: **508 passed (1538 assertions)**.

## ✅ Revisi P0 Item 4 (2026-09-22): Master Pricing Type — `RateCardMethod` enum jadi master data admin-extensible

Bagian dari 4 revisi P0 yang diminta pemilik project (skema/kontrak bersama A & B, semua sudah dikonfirmasi eksplisit sebelum dikerjakan — lihat `.claude/plans/harmonic-sprouting-ember.md` untuk rencana lengkap 4 item & urutan pengerjaan). Item 4 dikerjakan lebih dulu (refactor-only, rendah risiko) karena Item 3 (billing bulan kalender) bergantung padanya — belum dikerjakan di sesi ini.

**Perubahan**: `rate_cards.metode` (enum tetap `App\RateCardMethod`, 3 nilai hardcode) diganti `pricing_type_id` — FK ke tabel baru `pricing_types` (`nama`, `unit`, `billing_basis`, `qty_basis`, `minimum_hari`). Admin sekarang bisa tambah jenis tarif sendiri lewat Resource baru "Jenis Tarif" (menu ke-19, di luar 18 layar asli prd.md §8 — disengaja, lihat `SidebarStructureTest`). `billing_basis` (`period_based`/`per_event_per_day`) & `qty_basis` (`flat`/`net_kg`) TETAP dibatasi 2 nilai masing-masing — itu diskriminator mesin hitung di `InvoiceGenerationService`, bukan formula bebas; cuma ada 2 mesin hitung nyata di kode. `RateCardMethod` enum **dihapus total** (bukan dipertahankan sebagai alias) — semua pemakai (6 file produksi + 1 seeder + 9 test) diganti.

**Migrasi 3 pricing type lama** (Per Palet/Periode 30 Hari, Per Kg/Hari, Per Kg/Periode 30 Hari) diseed langsung di migration `create_pricing_types_table` (bukan seeder terpisah) — jamin konsisten di semua environment (dev/test/staging/prod) tanpa perlu ingat jalankan seeder manual. Migration kedua (`add_pricing_type_id_to_rate_cards_table`) backfill `rate_cards` lama by name-match, lalu drop kolom `metode` — staged (nullable dulu, NOT NULL setelah backfill) supaya aman dijalankan di database yang sudah ada data riil nanti, bukan cuma database kosong. **Kolom `minimum_hari` disiapkan di skema tapi logikanya SENGAJA belum diimplementasikan** — catatan revisi asli item 4 menyebut ini "prasyarat item 9/10", tapi item 9/10 di daftar yang sama ternyata FEFO & Tanda Terima (tidak cocok) — kemungkinan rujukan silang dari draft lama, ditahan sampai speknya jelas.

**Invoice::metode** tetap kolom string biasa (snapshot beku saat generate, sudah begitu sejak awal — lihat entri Master Tarif screen 7 di atas & Review #1 3.3) — sekarang diisi langsung dari `PricingType::nama`, bukan `RateCardMethod::label()`. Efek samping bagus: `InvoiceResource` table column tidak perlu `formatStateUsing()` manual lagi (raw value == label yang sudah manusiawi).

Dikerjakan di git worktree terpisah (`feat/master-pricing-type`, branch dari `origin/main`) — **BUKAN** langsung di `/home/faisal/cold-storage` yang di-serve pm2 production, supaya tidak ada window waktu production menyajikan kode WIP (insiden kelas ini sudah pernah terjadi, lihat catatan Fase 0 soal working copy vs pm2 di atas). Full suite: **513 passed (1566 assertions)**, naik dari 509 baseline (+4 test baru `PricingTypeResourceTest`, jumlah lain tetap sama — rewrite fixture, bukan tambah/kurang assertion count net). `SidebarStructureTest` diupdate eksplisit (18→19 menu) karena penambahan menu memang disengaja, bukan regresi.

**Update**: user konfirmasi lanjut tanpa menunggu review PR #104 — Item 3 (billing bulan kalender) sudah dikerjakan di atas branch ini, lihat entri terpisah di bawah. Workstream 1 (identitas Cage permanen + barcode Code128, item 1 & 2) masih belum dikerjakan — independen, subsistem berbeda.

## ✅ Revisi P0 Item 3 (2026-09-22): Billing Bulan Kalender + Konsolidasi Invoice

Lanjutan langsung dari Item 4 di atas (dibangun di atas `pricing_type_id`/`billing_basis`), di branch yang sama (`feat/calendar-month-billing`, bercabang dari `feat/master-pricing-type` karena bergantung padanya — belum di-merge ke `main`).

**Perubahan inti**: pricing type `period_based` (dulu per_palet_periode & per_kg_periode) pindah dari siklus 30-hari-dari-`tgl_masuk`-cage ke **bulan kalender** (tgl 1 s.d. akhir bulan, `Carbon::startOfMonth()`/`endOfMonth()` — otomatis benar untuk Feb 28/29, Apr 30, Agu 31, **tidak ada hardcode angka hari**, sesuai penekanan eksplisit user saat klarifikasi). Kalau customer punya lebih dari satu pricing type `period_based` sekaligus, semua baris DIGABUNG jadi **satu invoice per customer per bulan** (`metode` invoice = label generik `"Sewa Bulanan"`, bukan nama pricing type spesifik — karena bisa campuran). Pricing type `per_event_per_day` (dulu per_kg_hari) **TIDAK berubah perilaku sama sekali** — tetap dihitung per hari dari `tgl_masuk`, tetap invoice terpisah/immediate, sesuai jawaban eksplisit user saat klarifikasi ("cuma gabung Per Palet/Periode + Per Kg/Periode, Per Kg/Hari tetap terpisah").

**Simplifikasi penting**: `BillingPeriodCalculator::periodRange()/periodNumberFor()/periodsDueAsOf()` (loop enumerasi periode 1..N) **dihapus total**, diganti `monthRange()` + `isBillableInMonth()` — jauh lebih sederhana karena tiap panggilan `generateForCustomer()` cuma menagih SATU bulan kalender (bulan yang memuat `$asOf`), bukan mengejar semua periode tertunggak sekaligus. Admin yang mau menagih bulan lampau yang terlewat tinggal isi `as_of` dengan tanggal di bulan itu (form Generate sudah mendukung tanggal bebas, tidak perlu fitur baru). `daysStored()` (dasar `per_event_per_day`) **tidak disentuh sama sekali**.

**Skema**: `billing_periods.periode_ke` (sequence relatif-cage) dihapus, unique constraint pindah dari `(cage_id, periode_ke)` ke `(cage_id, tgl_mulai)` — cukup karena `tgl_mulai` sekarang selalu batas bulan kalender. `LaporanJatuhTempoPeriode` (halaman "cek sebelum Generate") disederhanakan total mengikuti logika yang sama (`isBillableInMonth()` + anti-join `billing_periods`), kolom "Periode Ke" di tabelnya dihapus (sudah tidak relevan).

**Update dokumen aturan (bagian paling kritis, dikerjakan sebelum dianggap selesai)**: `RULES.md` §7, `CLAUDE.md` §2, `AGENTS-developer-B.md` §4/§6/§10/§12/§13 — semua sebelumnya menuliskan "30 hari dari tgl_masuk, **BUKAN** bulan kalender" sebagai aturan terkunci (bahkan ada baris eksplisit "JANGAN pakai `Carbon::startOfMonth()`") — sekarang dibalik dengan catatan tanggal keputusan, supaya agent lain di masa depan tidak "membetulkan" kode balik ke pola lama karena dokumennya masih bilang begitu. `prd.md` **sengaja tidak diubah** (dokumen spec asli versi 1.2, bukan living doc — sama seperti precedent QR/username sebelumnya, deviasi didokumentasikan di file lain, bukan menulis ulang spec asli).

**Test**: `BillingPeriodCalculatorTest` ditulis ulang total (contoh literal "5 Mei" sudah tidak berlaku) — test baru eksplisit menutup Februari non-kabisat (2026, 28 hari) DAN kabisat (2028, 29 hari), April (30), Agustus (31), sesuai penekanan user. `InvoiceGenerationServiceTest` ditulis ulang berat + 1 test BARU (`test_two_period_based_pricing_types_consolidate_into_one_monthly_invoice`) yang membuktikan perilaku konsolidasi sungguhan (2 pricing type period_based beda produk → 1 invoice, 2 baris). `InvoiceResourceTest` & `LaporanJatuhTempoPeriodeTest` disesuaikan. Full suite: **516 passed (1565 assertions)**.

**Update (2026-09-22, sore hari)**: verifikasi manual user (via browser, PR #104+#105 sudah live) menemukan 2 gap terhadap spec yang lebih baru ("PDF v1.8", tidak ada di repo ini) — lihat entri terpisah di bawah untuk detail lengkap perbaikannya. Ringkas: rumus `planCalendarMonthLines()` di atas **dirombak lagi** (bulan penuh jadi rolling dari `tgl_masuk`, bukan align kalender seperti tertulis di paragraf-paragraf sebelumnya di entri ini) — baca entri "Gap Item 3" di bawah sebagai versi TERKINI, bagian ini dipertahankan apa adanya sebagai riwayat.

**Belum dikerjakan**: Workstream 1 (identitas Cage permanen A-0001 + barcode Code128, item 1 & 2) — independen, subsistem berbeda dari billing, belum disentuh.

## ✅ Revisi P0 Item 3 — Gap 1 & Gap 2 (2026-09-22, sore hari): minimum hari + bulan penuh rolling

Verifikasi manual user (browser, langsung ke `intern.getcore.id/cold-storage` setelah PR #104+#105 live) menemukan `InvoiceGenerationService` belum sesuai 2 aturan di spec v1.8 §9.3a/§9.4 yang baru diketahui saat itu (rujukan "PDF v1.8" — bukan `prd.md` v1.2 yang jadi acuan sebelumnya, tidak ada di repo, cuma disebutkan user). Diklarifikasi 3 keputusan bisnis langsung ke user sebelum dikerjakan (basis bulan-penuh: rolling vs kalender; perlu kolom cursor tracking atau tidak; sumber tarif harian untuk sisa hari) — lihat `.claude/plans/harmonic-sprouting-ember.md` bagian "Gap Item 3" untuk rencana lengkap.

**Gap 1 (minimum hari, kecil/rendah risiko)**: `pricing_types.minimum_hari` (sudah ada kolomnya sejak Item 4, tidak pernah dipakai) sekarang diterapkan di `InvoiceGenerationService::planPerKgHariLines()` — `$hari = max($hariAktual, $pricingType->minimum_hari ?? 10)` SEBELUM dikali kg×tarif. Default 10 kalau pricing type tidak set nilai eksplisit. Contoh: keluar 3 hari setelah masuk tetap ditagih 10 hari.

**Gap 2 (bulan penuh rolling, besar/kompleks)**: "bulan penuh" untuk pricing type `period_based` **DIBALIK LAGI** dari calendar-aligned (keputusan Item 3 pagi harinya) jadi **rolling dari `tgl_masuk` cage** (mis. masuk 10 Mei → bulan 1 = 10 Mei-9 Juni) — method baru `BillingPeriodCalculator::billableMonthsAndDays()`. Sisa hari di ujung ditagih harian (tarif bulanan ÷ 30 tetap, TANPA floor minimum — itu aturan Gap 1 yang cuma berlaku di pricing type basis hari).

**Desain algoritma paling penting (baca komentar lengkap di `billableMonthsAndDays()`)**: draft PERTAMA sempat salah (bisa menagih dobel hari yang sudah tertagih harian sebelumnya kalau generate tidak persis di batas bulan anchor) — ditemukan & diperbaiki SEBELUM implementasi lewat penelusuran skenario manual, bukan lewat test yang gagal. Versi final: sebuah bulan anchor cuma boleh di-lump-sum kalau BELUM TERSENTUH SAMA SEKALI (cursor persis di hari sebelum bulan itu mulai) DAN muat penuh dalam rentang yang ditagih; kalau tidak, isi harian TAPI dibatasi sampai akhir bulan anchor yang sedang terbuka saja (tidak meloncat ke bulan berikutnya) — supaya bulan berikutnya tetap "bersih" untuk kesempatan lump-sum berikutnya. Loop mengulang sampai cursor mencapai target, jadi satu run bisa hasilkan kombinasi beberapa bulan + remainder sekaligus. Test `test_billable_months_and_days_across_multiple_runs_never_double_bills_or_skips` membuktikan invarian ini lewat 3 run generate yang tidak beraturan (tidak pas di batas bulan), total hari yang tertagih dicocokkan persis ke rentang penuh.

**Konsekuensi struktural yang didokumentasikan (bukan bug, disadari saat desain)**: karena "Generate Invoice Bulanan" tetap dipicu di batas BULAN KALENDER (Item 3), sementara bulan anchor di sini rolling dari `tgl_masuk` cage (nyaris tidak pernah pas sama kecuali cage masuk tanggal 1), dalam praktiknya biasanya cuma bulan PERTAMA yang kena lump-sum bersih — bulan-bulan berikutnya untuk cage yang sama umumnya jatuh sebagai beberapa segmen remainder harian (total tetap benar & tidak dobel/terlewat, cuma presentasinya multi-baris harian). Didokumentasikan di komentar `billableMonthsAndDays()` untuk keputusan lanjutan kalau ke depan perlu diubah (mis. generate per-cage-anchor, bukan per-kalender).

**✅ Ambiguitas ±1 hari di baris remainder — SUDAH DIKONFIRMASI user, tidak ada perubahan kode (update 2026-09-23)**: cara hitung hari sisa pakai `diffInDays(cursor, effectiveEnd)` di mana `cursor` = hari TERAKHIR bulan sebelumnya (inklusif) — utk cage masuk 10 Jan, keluar 15 Feb (bulan 1 = 10Jan-9Feb), ini menghasilkan "6 hari sisa" (10-15 Feb). Sempat ragu apakah acceptance checklist v1.8 literal maksudnya "5 hari" (elapsed-days sejak 10 Feb, 0-indexed) — SENGAJA tidak ditebak sendiri karena beririsan uang riil, ditanyakan langsung ke user. **User jawab: "6 hari sudah benar, lanjut merge dan deploy"** — jadi `diffInDays(cursor, effectiveEnd)` di `BillingPeriodCalculator.php` (baris ~154) TETAP seperti semula, tidak pernah diubah untuk isu ini. Dicek ulang 2026-09-23 (user tanya lagi) — kode masih persis sama, konfirmasi masih berlaku.

**Skema**: `cages.tgl_tertagih_sampai` (date, nullable) — cursor "sudah ditagih sampai tanggal berapa" per cage, migration baru dengan **backfill**: cage yang sudah punya baris `billing_periods` dari algoritma calendar-aligned lama (demo BNS/CGS) di-set ke `MAX(tgl_selesai)` supaya transisi tidak menagih ulang. `LaporanJatuhTempoPeriode` (halaman cek-sebelum-generate) ikut diperbaiki — check "sudah ditagih" yang lama (`whereDate('tgl_mulai', $monthStart)`) sudah TIDAK VALID lagi begitu `tgl_mulai` tidak selalu align kalender (nyaris tidak pernah cocok), diganti bandingkan cursor langsung, pola sama dengan `InvoiceGenerationService`.

**Bug ditemukan & diperbaiki SAAT verifikasi test (bukan waktu implementasi)**: `monthRange()['end']` pakai `Carbon::endOfMonth()` (jam 23:59:59), sementara semua kolom tanggal lain (`tgl_masuk`, `tgl_tertagih_sampai`) selalu jam 00:00:00 (DATE cast) — perbandingan `lessThanOrEqualTo`/`equalTo` antara keduanya meleset karena komponen jam beda, menyebabkan 2 test `LaporanJatuhTempoPeriodeTest` gagal (cage yang seharusnya dikecualikan malah muncul). Fix: `monthRange()['end']` dinormalisasi ke `startOfDay()`.

**Test**: `BillingPeriodCalculatorTest` +6 test baru untuk `billableMonthsAndDays()` (termasuk invarian anti-dobel-tagih lintas run, dan test panjang bulan variatif membuktikan tidak ada hardcode 30 hari). `InvoiceGenerationServiceTest` — semua skenario period_based ditulis ulang mengikuti angka baru (bulan+remainder), +3 test baru untuk Gap 1 (floor default 10, tidak floor kalau sudah >=10, custom minimum_hari per pricing type). Full suite: **525 passed (1589 assertions)**, naik dari 516.

**Status akhir (update 2026-09-23)**: ambiguitas ±1 hari sudah dikonfirmasi user (lihat catatan di atas, "6 hari sudah benar") — tidak ada perubahan kode. PR sudah di-merge & live di production sejak sesi hari itu juga. Workstream 1 (identitas Cage + barcode) dikerjakan & selesai di sesi terpisah setelahnya (lihat bagian "Revisi P0 Item 1 & 2" di bawah).

## 🚧 Revisi P0 Item 1 & 2 (2026-09-22): Identitas Cage Permanen (`cage_assets`) + Barcode Code128 — ALUR PRODUKSI SELESAI, TEST BELUM

Workstream 1 dari rencana revisi P0 (`.claude/plans/harmonic-sprouting-ember.md`), dikerjakan di worktree terpisah `feat/cage-asset-identity` (belum di-merge ke `main`). Scope ternyata jauh lebih besar dari estimasi awal (41 file menyentuh `cage_id`/`barcode`, bukan ~15 yang diperkirakan) — user diberi tahu, dan secara eksplisit memilih: **"Prioritaskan alur produksi dulu, test menyusul"**. Status di bawah ini mencerminkan keputusan itu.

**Item 1 (identitas permanen)**: tabel baru `cage_assets (id, kode, barcode, pallet_type_id, nomor_lama, timestamps)` — kode format `{letter_prefix}-{4 digit}` (mis. `A-0001`), huruf = jenis palet (dikonfirmasi user, exclude I/O/Q karena tertukar 1/0). `pallet_types` dapat kolom `letter_prefix`. `cages.cage_id`/`cages.barcode` **dihapus**, diganti FK `cage_asset_id` — `cages` sekarang murni "1 baris = 1 siklus isi", asetnya dipakai ulang lintas banyak siklus inbound→outbound (beda dari sebelumnya yang generate ulang tiap inbound). Model `Cage` menyediakan accessor baca-saja `getCageIdAttribute()`/`getBarcodeAttribute()` (proxy ke `cageAsset`) supaya blast radius perubahan di puluhan call-site lama minim — tapi kolomnya sungguhan sudah tidak ada di DB.

**Item 2 (barcode Code128)**: label sekarang dicetak dari `CageAsset` (`CageAssetLabelController`, route `cage-assets.{id}.label` + batch), pakai `BarcodeService::toSvgDataUri()` (Code128) — balik dari QR (deviasi Fase 1 yang butuh scanner 2D) ke Code128 sesuai `prd.md` asli (kompatibel scanner HID 1D). `CageLabelController`/`label-cage.blade.php` lama **dihapus total** (bukan dipertahankan), diganti `CageAssetLabelController`/`label-cage-asset.blade.php` (lebih sederhana — cuma brand, barcode, kode besar, jenis palet+tare, karena sekarang label aset permanen bukan label per-inbound).

**Service baru**: `CageAssetIdGenerator` (`generate()` + `generateBatch()` transaksi+lock untuk generate-massal), `CageLookupService` (`findAsset()`/`resolveActiveCage()`/`isAvailable()` — satu tempat dipakai ulang di Penimbangan, ScanPutaway, ScanPick, GateOutService, `CageResource` global search, hindari duplikasi lookup 2-step di banyak tempat).

**Alur berubah**: Penimbangan sekarang **scan/pilih Cage Asset yang tersedia** dulu (bukan pilih jenis palet manual) — tare & jenis palet otomatis terisi dari asetnya, ditolak dengan pesan jelas kalau asset sudah terisi (race-safe via `lockForUpdate()` + re-check `isAvailable()` dalam transaction). `CageAssetResource` (Filament, Master Data) baru — CRUD aset + action "Generate Massal" (pilih jenis palet+jumlah → cetak batch label sekaligus).

**Status verifikasi (update 2026-09-22, malam)**: production code SUDAH di-commit & di-deploy ke production (`main`, live di `intern.getcore.id/cold-storage`), DB demo di-reseed sesuai skema baru. **Full test suite (permanen) sekarang 100% hijau: 521 passed, 0 failed, 0 risky.** Ke-49 kegagalan dari ~15 file test lama (referensi literal ke kolom `cage_id`/`barcode` yang sudah pindah ke `cage_assets`) sudah diperbaiki satu-satu — pola perbaikannya konsisten: buat `CageAsset` dulu (kode/barcode literal sama seperti sebelumnya, supaya assertion tidak perlu berubah), lalu `Cage::create(['cage_asset_id' => $asset->id, ...])` menggantikan `'cage_id'/'barcode'` langsung. File yang diperbaiki: `ActivityLogTest`, `LogAktivitasTest`, `TimezoneConfigTest`, `DecimalFormatConsistencyTest`, `LaporanMovementLogTest`, `ScanPutawayTest`, `ScanPickTest`, `ScanGateOutTest`, `GateOutServiceTest`, `PenimbanganTest` (ditulis ulang sebagian besar — flow-nya sendiri berubah total dari "pilih jenis palet" ke "scan Cage Asset"), `CageResourceTest`, `RoleAccessTest`, `InvoiceResourceTest`, `BarcodeScanInputComponentTest`, `OutboundOrderStatusSyncTest`, `GlobalSearchTest`, `SidebarStructureTest` (angka 19→20 menu, "Cage Asset" masuk grup Master Data).

**2 bug produksi NYATA ketemu & diperbaiki lewat proses ini** (bukan cuma test fixture — ini kenapa "test menyusul" tetap penting dikerjakan, bukan basa-basi):
1. `GateOutService::execute()` — query resolve cage sempat difilter `whereNotIn('status', [OUT])`, akibatnya scan KEDUA pada cage yang baru saja gate-out (statusnya sudah OUT) tidak ketemu barisnya sama sekali → pesan salah "barcode tidak ditemukan" alih-alih "sudah gate-out sebelumnya". Fix: hapus filter status, ambil cage TERBARU untuk asset itu (aktif atau baru OUT), baru cek status-nya di bawah (di `app/Services/GateOutService.php`).
2. Tiga halaman Laporan (`LaporanMovementLog`, `LaporanStockByLocation`, `LaporanAgingStock`) & 1 relation manager (`CagesRelationManager`) masih punya `->searchable()`/`Cage::pluck()` langsung ke kolom `cage_id` yang sudah tidak ada di DB — akan lempar SQL error kalau user benar-benar ketik di kotak search filter "Cage" itu. Fix: `->searchable(query: ...)` custom via `whereHas('cageAsset', ...)`, plus eager-load `cageAsset` ditambahkan ke `reportQuery()` masing-masing (N+1 juga sempat balik, ketauan dari `test_query_count_does_not_scale_with_number_of_movements`).

**Coverage yang tadinya cuma ada di smoke test SEMENTARA** (`tests/Feature/SmokeCheckTest.php`, sudah **dihapus** sesuai docblock-nya) dipindah jadi test permanen: `tests/Feature/CageAssetResourceTest.php` (baru — generate massal, sequence per huruf reset per jenis palet) dan `PenimbanganTest::test_scanning_an_already_filled_cage_asset_is_rejected` (baru).

**Belum dikerjakan**:
- `tests/Feature/CageLabelControllerTest.php` — sudah **dihapus** (test untuk controller yang sudah dihapus, bukan diperbaiki).
- Commit/push untuk branch `feat/cage-asset-identity` sudah dilakukan (merge langsung ke `main` atas instruksi eksplisit user, tanpa PR review — beda dari pola Item 3/4 sebelumnya).
- Verifikasi manual di browser sungguhan oleh user — production sudah live & data demo sudah di-reseed, tapi klik langsung oleh user belum dikonfirmasi ke sesi ini.

**⚠️ Bug produksi ke-3 ketemu (2026-09-22 malam, laporan user langsung)**: klik "Generate Massal" (Jenis Palet A, jumlah 5) → error 500. Root cause dari log production: `CageAssetIdGenerator::generateBatch()` memanggil `lockForUpdate()->count()` — **PostgreSQL menolak kombinasi `FOR UPDATE` dengan fungsi agregat** ("FOR UPDATE is not allowed with aggregate functions"), sementara SQLite (dipakai test suite lokal) diam-diam mengizinkannya — itu kenapa 521 test tetap hijau tapi baru crash di production Postgres/Neon. **Fix**: kunci baris `pallet_types`-nya sendiri sebagai mutex (serialize concurrent `generateBatch()` untuk jenis palet yang sama), baru `COUNT` biasa tanpa lock. Diverifikasi ulang LANGSUNG ke Postgres production (skenario persis laporan user, dalam transaction yang di-rollback) — berhasil generate `A-0005` s.d. `A-0009`. Di-deploy terpisah (commit `3aaac1d`).

## §10 — Migrasi Nomor Cage Lama (Excel 001-019) — 2026-09-23

Item #10 dari daftar revisi lanjutan (dikerjakan setelah user analisis status #9-#16). Prinsip yang sama dengan `CreateCageAsset`/Generate Massal dipertahankan ketat: **kode & barcode SELALU digenerate sistem, TIDAK PERNAH dari CSV** — CSV cuma menyuplai `nomor_lama` (traceability) + nama jenis palet.

**Klarifikasi ke user sebelum implementasi (2 keputusan, sudah dijawab)**:
1. Kolom CSV: `nomor_lama` + `jenis_palet` (dicocokkan ke Master Jenis Palet by nama) — bukan 1 jenis palet dipilih sekali di awal untuk semua baris, karena 19 cage lama bisa campuran beberapa jenis palet.
2. Re-upload CSV dengan `nomor_lama` yang sama → **upsert** (update record yang sudah ada), bukan bikin duplikat.

**Desain (`app/Filament/Imports/CageAssetImporter.php`, baru)**:
- `resolveRecord()`: `CageAsset::firstOrNew(['nomor_lama' => ...])` — nomor_lama jadi kunci upsert.
- Kolom `jenis_palet` pakai `->relationship(name: 'palletType', resolveUsing: 'nama')` MURNI untuk validasi otomatis Filament ("jenis palet tidak ditemukan" kalau nama tidak match) — pengisian `pallet_type_id` sesungguhnya lewat `fillRecordUsing()` custom yang **skip kalau record sudah ada** (`$record->exists`).
- `beforeSave()`: generate `kode`/`barcode` via `CageAssetIdGenerator::generate()` — **hanya untuk record baru**. Record yang sudah ada (nomor_lama match) tidak disentuh kode/jenis-palet-nya sama sekali, walau CSV baris itu berisi jenis palet berbeda dari sebelumnya — mencegah kode ("A-0003") jadi tidak nyambung dengan jenis palet yang berubah diam-diam. Koreksi jenis palet aset yang sudah ada tetap lewat form Edit (yang juga sudah `disabledOn('edit')` untuk field itu — konsisten).
- Header action baru "Import Nomor Lama" (`Tables\Actions\ImportAction`) di `CageAssetResource`, di samping "Generate Massal" dan "Create". Reuse tabel `imports`/`exports`/`failed_import_rows` yang sudah dipublish (tidak perlu migration baru).

**Test** (`tests/Feature/CageAssetImporterTest.php`, 5 test, pola sama `LocationImporterTest`): baris baru → kode digenerate benar; beberapa baris → sequence berurutan per huruf; re-import nomor_lama sama (bahkan dengan jenis palet BEDA di CSV kedua) → tidak duplikat, kode & jenis palet asli tidak berubah; jenis palet tidak ditemukan → gagal validasi jelas; jenis palet belum ada `letter_prefix` → gagal jelas, tidak ada baris cage_asset setengah jadi tersimpan. Full suite: **526 passed** (naik dari 521).

## §15 — Biaya Transaksi Otomatis (Plug In & Overtime) — 2026-09-23

Item #15 dari daftar revisi lanjutan. **Biaya Inbound/Outbound TERNYATA sudah ada** (Handling Masuk/Keluar, `rate_cards.biaya_handling`, dari Review 2 O8) — dikonfirmasi ke user, TIDAK diubah sama sekali (termasuk perilaku "skip baris kalau tarif 0" TETAP dipertahankan setelah user melihat konsekuensi nyata pilihan sebaliknya: baris Rp 0 akan muncul PER MOVEMENT, bukan per order, berpotensi puluhan baris tambahan per invoice — user balik pilih opsi rekomendasi awal). Yang benar-benar baru cuma **Plug In & Overtime**, dua kategori yang sebelumnya tidak ada sama sekali di skema manapun.

**3 klarifikasi ke user sebelum implementasi (semua dijawab, semua pilih rekomendasi)**:
1. Biaya Inbound/Outbound = Handling Masuk/Keluar yang sudah ada — tidak perlu struktur baru (lalu direvisi lagi khusus soal tampilan Rp 0, lihat di atas).
2. Trigger Plug In/Overtime: **checkbox di form Inbound Order & Outbound Order** (bukan manual invoice line, bukan otomatis tanpa penanda).
3. Satuan: **flat qty=1 per order** (bukan input jumlah jam/hari).

**Desain**:
- `customers.biaya_plugin`/`biaya_overtime` (baru, decimal default 0) — tarif FLAT per customer, SENGAJA bukan di `rate_cards` (tidak terkait produk/pricing type sama sekali, beda konsep dari biaya_handling).
- `inbound_orders`/`outbound_orders` dapat 4 kolom baru: `pakai_plugin`, `pakai_overtime` (boolean, checkbox form), `plugin_invoice_line_id`, `overtime_invoice_line_id` (penanda idempotensi, pola sama persis `stock_movements.handling_invoice_line_id`).
- `InvoiceGenerationService::planPlugInOvertimeLines()` (baru) — scan InboundOrder & OutboundOrder customer yang checkbox-nya true & belum ditagih, 1 baris flat per order per jenis biaya. **Invoice SENDIRI** ("Biaya Transaksi"), independen dari pricing type/billing_basis manapun (tidak digabung ke "Sewa Bulanan" atau invoice per_event_per_day).
- **Beda sengaja dari Handling**: baris Plug In/Overtime SELALU muncul begitu checkbox tercentang, WALAU tarifnya Rp 0 — karena ini menandai kejadian spesifik yang eksplisit dicatat operator (bukan biaya implisit tiap movement), jadi tidak ada risiko banjir baris seperti Handling.

**Test**: `InvoiceGenerationServiceTest` +5 test baru (invoice terpisah dibuat, plug in & overtime independen inbound/outbound, tidak ditagih kalau checkbox kosong, baris tetap muncul walau Rp 0, idempoten lintas generate ulang) — sekalian **fix helper `makeCage()` di file ini** yang diam-diam sudah membuat cage dengan `cage_asset_id = null` sejak migrasi Item 1 (literal `'cage_id'/'barcode'` di array yang di-mass-assign, keduanya sudah tidak fillable, jadi diabaikan diam-diam -- tidak pernah gagal test karena tidak ada assertion yang bergantung pada nilai `cage_id`, tapi tetap gap nyata, sekarang diperbaiki dengan pola `CageAsset::create()` yang sama seperti file test lain). `OutboundOrderResourceTest` +1 test (checkbox benar-benar tersimpan lewat form Filament sungguhan, bukan cuma `Model::create()` langsung). Full suite: **532 passed** (naik dari 526).

## §16 — Export Invoice ke Excel untuk e-Faktur — 2026-09-23

Item #16, item terakhir dari daftar revisi lanjutan §9-16 — semuanya sudah selesai setelah ini.

**Desain**: `App\Filament\Exports\EFakturInvoiceExporter` (baru) — **exporter TERPISAH** dari `InvoiceExporter` yang sudah ada (itu punya Laporan Piutang, kolomnya beda total: No. Invoice/Pelanggan/Periode/Total/Umur Piutang — dua-duanya sengaja tidak digabung, tujuannya beda). Kolom persis sesuai permintaan: **NPWP** (`customer.npwp`), **DPP**, **PPN**, **No. Invoice**, **Tanggal**.

Dua keputusan desain yang TIDAK diklarifikasi ke user (cukup jelas dari data/konvensi yang sudah ada, tidak perlu tebak-tebak soal uang):
1. **DPP = `subtotal - diskon`**, bukan `subtotal` mentah — karena `Invoice::recalculateTotals()` sudah menetapkan PPN dihitung SETELAH diskon (`total = subtotal - diskon + ppn`), jadi basis pajak yang benar memang sudah memperhitungkan diskon.
2. **Tanggal = `created_at`** (kapan invoice digenerate), bukan `periode_awal`/`periode_akhir` — kolom itu representasi rentang TRANSAKSI yang ditagih, bukan tanggal fakturnya sendiri (lihat komentar "Periode Transaksi" yang sudah ada di `InvoiceResource`).

Header action baru "Export e-Faktur" di `InvoiceResource` (tabel Invoice, bukan halaman Laporan terpisah) — **invoice `draft` dikecualikan TANPA SYARAT** lewat `->modifyQueryUsing()` di action-nya sendiri (bukan cuma lewat filter status opsional yang bisa lupa di-set) — draft belum benar-benar diterbitkan, tidak boleh ikut ke pelaporan pajak.

**Test** (`tests/Feature/EFakturInvoiceExporterTest.php`, 4 test baru, Exporter di-invoke langsung `__invoke()` seperti pola Importer): DPP = subtotal−diskon terbukti benar (bukan subtotal mentah), DPP = subtotal kalau diskon 0, invoice draft benar-benar tidak ikut ter-export (row count teruji, bukan cuma "tidak error"), tidak error kalau customer belum punya NPWP (kolom kosong, bukan crash). Full suite: **536 passed** (naik dari 532).

## §2 & §3 — Peringatan Expiry di FIFO/Pick List + Larangan Pilih Otomatis Cage Lewat Expiry — 2026-09-23

Item baru dari daftar "PRIORITAS TINGGI — ada di acceptance checklist §18" (rujukan eksternal, mirip pola "PDF v1.8" sebelumnya — tidak ada di repo). Dianalisis dulu (dikonfirmasi lewat baca kode langsung, bukan asumsi): `FifoService` & `PickList` sebelum ini **nol referensi** ke `expiry_date` sama sekali. Dikerjakan sebagai satu paket (item #2 & #3 saling bergantung erat, sesuai catatan di daftar aslinya) — item #4 (opsi FEFO per customer) & #5 (kolom Expiry berdiri sendiri) **BELUM** dikerjakan, meski #5 sebagian sudah organically ke-cover (lihat di bawah).

**Keputusan desain diambil sendiri (tidak minta klarifikasi user)** — cukup jelas dari wording daftar asli + konvensi kode yang sudah ada, risikonya rendah untuk dikoreksi belakangan:
1. **`expiry_date` NULL = "tidak pernah expired"** — kolom ini opsional sejak Penimbangan (`prd.md` tidak mewajibkan), jadi cage tanpa expiry tetap eligible auto-pick & tidak pernah memicu peringatan (bukan berarti "aman", cuma datanya tidak lengkap untuk dibandingkan/dinilai).
2. **"Sudah lewat expiry" = `expiry_date < hari ini`**, BUKAN `<=` — cage yang expire TEPAT hari ini masih boleh keluar (masih berlaku sepanjang hari itu).
3. Perbandingan "cage lain dengan expiry lebih dekat" (item #2) **cuma jalan kalau cage yang FIFO pilih sendiri punya `expiry_date`** — tanpa itu tidak ada dasar objektif untuk bilang cage lain "lebih dekat" ke "tidak ada tanggal".
4. Kandidat "alternatif lebih dekat" (item #2) **harus juga TIDAK expired** — kalau yang "lebih dekat" itu ternyata sudah kedaluwarsa sendiri, itu tanggung jawab item #3 (otomatis tidak pernah terpilih), bukan sesuatu yang ditawarkan sebagai pengganti.

**`app/Services/FifoService.php`**:
- `availableCagesFifoOrder()` — tambah filter `whereNull('expiry_date') OR expiry_date >= today()`. Ini SATU-SATUNYA titik yang perlu diubah untuk item #3 secara struktural: `generatePickList()`/`generateForLine()` memanggil method ini, jadi expired cage otomatis tidak pernah dipilih di jalur mana pun tanpa perlu sentuh logic alokasi. Kalau itu bikin stock kurang, `shortage_dus` yang sudah ada otomatis melaporkannya (tidak perlu mekanisme baru).
- `nearestExpiryAlternative(Cage $selected, int $customerId, int $productId): ?Cage` (baru, method publik) — dipanggil dari `PickList` per baris, BUKAN dari `generateForLine()` (FIFO tetap urut `tgl_masuk`, TIDAK ikut lompat ke FEFO otomatis — itu baru terjadi kalau item #4 dikerjakan & customer pilih mode FEFO).

**`app/Filament/Pages/PickList.php`**:
- Kolom baru "Expiry" (expiry cage yang terpilih, merah kalau technically expired — cuma bisa kejadian lewat override manual, auto-pick sudah tidak mungkin) — sekaligus organically meng-cover sebagian besar item #5 untuk baris Pick List (belum untuk dropdown Generate/halaman lain kalau ada).
- Kolom peringatan baru (state kosong kalau tidak ada alternatif, teks kuning "⚠ Cage X expiry lebih dekat (tanggal)" kalau ada) — panggil `nearestExpiryAlternative()` per baris. **Diketahui N+1** (satu query tambahan per baris Pick) — diterima sengaja, pick list dibatasi ukuran per Outbound Order (biasanya belasan baris, bukan ribuan), tidak sepadan kompleksitas batch-precompute untuk skala sekecil ini.
- Dropdown "Override Cage" (sudah ada sejak awal) — cage yang sudah expired **TETAP muncul sebagai opsi** (itu satu-satunya jalan resmi keluar sesuai wording item #3), tapi label-nya sekarang eksplisit "⚠ EXPIRED dd/mm/yyyy" (vs "exp dd/mm/yyyy" untuk yang masih valid) — mencegah admin salah pilih tanpa sadar konsekuensinya, TANPA menghalangi pilihan itu sendiri.
- Eager-load `cage.cageAsset` & `outboundLine.outboundOrder` ditambah ke query tabel (N+1 laten yang belum kena batch-fix Item 1 sebelumnya, ditemukan & diperbaiki sekalian saat menyentuh file ini).

**Test**: `FifoServiceTest` +8 test baru (expired dikecualikan, expire-hari-ini masih eligible, NULL masih eligible, shortage dilaporkan kalau satu-satunya stock sudah expired, 4 skenario `nearestExpiryAlternative()`) — sekalian fix `makeCage()` helper di file ini & 2 file `Cage::create()` inline (gap `cage_asset_id=null` yang sama seperti ditemukan sebelumnya, sekarang jadi kesempatan sekalian dibereskan karena file ini disentuh lagi). `PickListTest` +4 test baru (kolom expiry tampil, peringatan muncul kalau ada alternatif lebih dekat, TIDAK muncul kalau FIFO sudah pilih yang terdekat, dropdown override menandai expired jelas + override ke cage expired tetap berhasil) — helper `makeCage()` ditambahkan di file ini juga (sebelumnya inline berulang 3x, sekalian dirapikan). Full suite: **548 passed** (naik dari 536).

## §4 & §5 (lanjutan) — Opsi FEFO per Customer + Kolom Expiry — 2026-09-23

Lanjutan langsung dari §2 & §3 di atas (dikerjakan sesi yang sama, user minta lanjut ke item #4 & #5). Item #5 (kolom Expiry di Pick List) **sudah organically selesai** lewat kerjaan §2 sebelumnya — cuma dikonfirmasi ulang di sini bahwa tampilannya memang tidak bergantung mode FIFO/FEFO (tidak ada logic yang menyembunyikan kolom itu di mode manapun, sesuai kata "Harus: Wajib tampil apapun mode yang dipakai"). Fokus kerjaan baru di sini murni item #4.

**Skema baru**: `App\FifoMode` (PHP backed enum, pola sama persis `App\CageStatus` yang sudah ada — `FIFO`/`FEFO` + method `label()`). Migration `customers.fifo_mode` (string, default `'fifo'`) — default ini PENTING: semua customer existing otomatis tetap FIFO, nol perubahan perilaku tanpa admin eksplisit ubah settingnya.

**`FifoService::availableCagesFifoOrder()`** — satu-satunya titik perubahan (sama seperti pola §2/§3): lookup `Customer::find($customerId)->fifo_mode`, lalu urutan SEKUNDER (setelah prioritas PARTIAL yang tetap sama di kedua mode) jadi `orderBy('tgl_masuk')` (FIFO) atau `orderBy('expiry_date')` (FEFO). Item #2 & #3 (exclude expired, prioritas PARTIAL) **tidak terpengaruh mode ini sama sekali** — berlaku sama di kedua mode, dites eksplisit.

**⚠️ Perhatian teknis yang disengaja diperhatikan** (belajar dari insiden `lockForUpdate()`+aggregate sebelumnya): urutan NULL untuk `expiry_date` di mode FEFO **ditulis eksplisit** lewat `CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END` sebelum `orderBy('expiry_date')` — BUKAN mengandalkan default perilaku NULL-ordering tiap driver DB (Postgres production: NULLS LAST default untuk ASC; SQLite test suite: NULLS FIRST). Kalau dibiarkan implisit, test yang hijau di SQLite bisa saja berperilaku beda di production Postgres — persis kelas bug yang sudah pernah kejadian nyata. Dites eksplisit (`test_fefo_mode_sorts_cage_without_expiry_date_last`) untuk memastikan hasilnya konsisten.

**`CustomerResource`**: field baru "Urutan Pick Otomatis" (Select, default FIFO, helper text menjelaskan cage PARTIAL & expired tetap ikut aturan sama di kedua mode) + kolom badge di tabel (abu-abu untuk FIFO, kuning untuk FEFO — supaya gampang lihat sekilas customer mana yang pakai FEFO).

**Test**: `FifoServiceTest` +5 test baru (FEFO urut expiry bukan tgl_masuk, default FIFO tidak terpengaruh expiry, PARTIAL tetap didahulukan di FEFO, NULL expiry selalu di belakang biar di driver DB manapun, expired tetap dikecualikan di FEFO). `CustomerResourceTest` (file baru) +2 test (customer baru default FIFO — baik dari DB default maupun dari form Filament, bisa diubah ke FEFO lewat form Edit). Full suite: **555 passed** (naik dari 548).

**Semua item #2-5 dari daftar "PRIORITAS TINGGI" sekarang selesai.**

## 🐛 Bug produksi ke-4: error 500 di Dashboard saat scroll — 2026-09-23

Laporan user langsung setelah login & masuk Dashboard: notifikasi error 500 saat scroll ke bawah. **Bukan regresi dari kode manapun yang dikerjakan di sesi ini** — nol perubahan hari ini menyentuh `app/Filament/Pages/Dashboard.php` atau widget manapun.

**Root cause (dari log production)**: `Livewire\Exceptions\MethodNotFoundException: Public method [__lazyLoad] not found on component`. Filament menandai widget "lazy" secara default (`protected static bool $isLazy = true` lewat trait `CanBeLazy` yang dipakai base class `Filament\Widgets\Widget`) — widget di bawah lipatan layar (chart-chart di Dashboard) dirender sebagai placeholder kosong dulu, baru browser kirim panggilan resume (`$wire.__lazyLoad(...)`) begitu widget itu masuk viewport (scroll).

**Proses investigasi** (sebelum menyimpulkan fix, bukan tebakan):
1. Awalnya dicurigai cuma tab browser basi (sisa sebelum salah satu dari 5 deploy hari ini) — user konfirmasi TETAP terjadi setelah refresh penuh, teori ini gugur.
2. Diuji `RevenueChartWidget` **terisolasi** lewat `Livewire::test(..., ['lazy' => true, 'filters' => [...]])` lalu panggil `__lazyLoad` dengan payload encoded asli (diekstrak dari HTML rendernya sendiri) — **berhasil normal, tidak error**. Ini membuktikan bug-nya BUKAN di logic widget manapun secara individual.
3. Kesimpulan: indikasi kuat isu timing/race kombinasi Livewire v3.8.5 (rilis Agustus 2026, cukup baru) + Filament v3.3.54 (rilis Juni 2026) saat BEBERAPA widget lazy resume hampir bersamaan di satu halaman (log production menunjukkan 6 error meletus dalam 20 detik — pola persis banyak widget resume serentak, bukan satu widget kebetulan gagal sendirian). `composer.lock` dikonfirmasi tidak pernah diubah sepanjang sesi ini (`git log -- composer.lock` terakhir dari commit Fase 0) — jadi ini bug LATEN yang sudah ada sejak awal, baru ketauan sekarang karena baru ada yang benar-benar scroll penuh Dashboard sambil log diperhatikan.

**Fix**: `protected static bool $isLazy = false;` ditambahkan ke **ke-12 widget Dashboard** (`OperationalOverviewWidget`, `GoodsFlowChartWidget`, `CageStatusChartWidget`, `InboundTrendChartWidget`, `OccupancyChartWidget`, `OutboundTrendChartWidget`, `InvoiceStatusChartWidget`, `PutawayInflowChartWidget`, `RevenueChartWidget`, `AttentionWidget`, `StockByCustomerWidget`, `RecentActivityWidget`) — mematikan SELURUH mekanisme lazy-load (tidak ada lagi placeholder/resume sama sekali), bukan mencoba menambal race condition di kode vendor (terlalu berisiko & di luar kendali, akan tertimpa `composer install` berikutnya). Data widget Dashboard di app ini kecil (skala demo, puluhan baris per query) — manfaat performa lazy-loading (defer render sampai ke-scroll) diperkirakan minim dibanding risiko error yang sudah terbukti nyata ini.

**Test**: `AdminDashboardWidgetsTest` +1 test baru (`test_dashboard_widgets_have_lazy_loading_disabled` — assert `isLazy() === false` untuk semua widget Dashboard, mengunci fix ini supaya tidak diam-diam balik lagi kalau ada yang tambah widget baru tanpa sadar konsekuensinya).

## QTY Available Laporan Stock by Location — rumus diperbaiki — 2026-09-24

Rumus lama `stock_status === 'Normal' ? jumlah_dus_sisa : 0` mencampur status kualitas dengan ketersediaan dan mengabaikan reservasi Pick List (contoh production: B-0002 on-hand 12, dialokasikan 5, tampil 12 padahal 7). Rumus ada di **3 tempat** (kolom layar, `CageExporter` Excel, PDF `laporan-stock-by-location.blade.php`) — sekarang satu sumber: `Cage::getQtyAvailableAttribute()` + scope `withAllocatedDus()` (withSum, tanpa N+1; dipakai `LaporanStockByLocation::reportQuery()` yang juga dipakai Aging Stock).

**Rumus**: `Available = max(0, jumlah_dus_sisa − Σ dus_rencana pick yang BELUM discan)`; Hold/Damaged selalu 0. Pick yang sudah discan **tidak** dikurangkan lagi (PartialPickService sudah menurunkan `jumlah_dus_sisa` saat scan pick — dikurangi lagi = terpotong dua kali; dibuktikan dari data production A-0003). Over-alokasi tampil 0, bukan negatif. Keputusan user: On Hand tetap `jumlah_dus_sisa`, Hold/Damaged tetap 0, over-alokasi 0.

**Diketahui, belum ditangani**: `FifoService` belum memblokir cage yang sudah dijanjikan ke order lain (dua order bisa dijanjikan cage yang sama). Saran: ditangani terpisah.

**Test**: `LaporanStockByLocationTest` +6 (alokasi dikurangkan, pick discan tidak dikurangi lagi, over-alokasi 0, Hold/Damaged 0, PDF & Excel sama dengan layar) + helper `makeCage()` diperbaiki (`cage_asset_id`).

## PPN Otomatis + Format Kode Lokasi + Generate Massal Lokasi (P2-3, P2-5, P2-6) — 2026-09-24

**P2-3 PPN otomatis**: Setting baru `ppn_rate` (default 12%) + faktor DPP `dpp_numerator/dpp_denominator` (default 11/12) di halaman Pengaturan. Rumus: DPP Nilai Lain = (subtotal − diskon) × 11/12; PPN = 12% × DPP; DPP, PPN, total dibulatkan ke rupiah utuh. Nilai disnapshot per invoice saat dibuat (`ppn_auto`, `ppn_rate`, `dpp_*`, `dpp`) sehingga perubahan Setting tidak mengubah invoice lama; invoice lama (`ppn_auto=false`) tetap PPN manual. Toggle Otomatis/Manual hanya bisa diubah saat draft. Export e-Faktur memakai DPP Nilai Lain untuk invoice otomatis. PDF invoice menampilkan NPWP pelanggan/penerbit + baris DPP Nilai Lain. NPWP perusahaan di production masih kosong (perlu diisi di Pengaturan). Menjawab prd §12 #4.

**P2-5 format kode lokasi**: `<kamar>-L<level>` (mis. `4K-L1`), disusun otomatis dari Kamar + Level; kode dikunci saat edit; lokasi lama (`A-01-1`) tidak diubah dan tetap bisa diedit/di-upsert lewat import. Import CSV: kode boleh kosong (disusun otomatis), kode BARU wajib format baru. Urutan lokasi kini natural (L2 sebelum L10, kamar 4K sebelum 10K) di saran putaway & filter Okupansi (bug urutan level/kamar ikut terperbaiki). Tidak ada fitur cetak label rak di aplikasi.

**P2-6 generate massal**: aksi "Generate Massal" di daftar Lokasi (kamar + jumlah level + kapasitas default), idempoten (`insertOrIgnore` pada kode unik; lokasi existing tidak ditimpa, dilaporkan dibuat/dilewati).

**Test**: `PpnOtomatisTest`, `LokasiFormatBaruTest` (baru), `LocationImporterTest`, `MasterDataResourceCreateTest`, `InvoiceResourceTest`, `InvoiceGenerationServiceTest` diperbarui.

## Label Barcode Lokasi Rak + Rangkap Invoice (P3-8, P3-7) — 2026-09-24

**P3-8**: `LocationLabelController` (single `locations.label` + batch `locations.label-batch`, di dalam grup prefix `routes/web.php`, guard `canAccessBackOffice()`), view `pdf/label-lokasi.blade.php` (Code128 berisi kode lokasi persis — sama dengan yang dicari Scan Putaway). Ukuran dari `config('print.label_location')` (terpisah dari stiker cage; default sementara 100×60 mm sampai ukuran stiker rak fisik diputuskan; batch maks 200 label/PDF). Tombol "Cetak Label" per baris + bulk action di list Lokasi.

**P3-7 (Invoice saja)**: Setting baru `copies_invoice/tanda_terima/surat_jalan` (default 2/3/3) + `lembar_labels_*` (default "Asli,Arsip" untuk Invoice, "Arsip,Customer,Sopir" untuk Tanda Terima/Surat Jalan), diatur di Pengaturan → "Rangkap Dokumen". `Setting::lembarFor()` menghasilkan daftar lembar (label kurang → "Salinan N"). Invoice PDF mencetak satu halaman per rangkap dengan "Lembar N / label", kop diulang (partial `pdf/partials/kop`). Tanda Terima/Surat Jalan: setting sudah ada tapi belum dipakai — menunggu template final (P3-10). Belum ditangani: printer dot matrix rangkap fisik (pertanyaan terbuka prd §12) — kalau ternyata dot matrix, rangkap PDF ini mungkin tidak diperlukan.

**Test**: `LabelLokasiDanRangkapTest` (baru).

## Nomor "Code" Cage (P3-9) — 2026-09-24

> **Revisi (2026-09-24, permintaan user)**: bagian nomor palet sekarang = **kode Cage Asset** (mis. `24/9/2026.HQ-45.A-0007.4K.35`), BUKAN nomor urut per hari seperti di uraian di bawah. Token `{cage}` (alias `{no}` tetap jalan); pengaturan digit dihapus dari UI; kunci/penghitung urut per hari tidak dipakai lagi (kolom `code_tanggal/code_urut/code_no_digits` dibiarkan, kosong untuk Code baru). Code lama (`.001.`) tidak dihitung ulang. Default format di Setting diubah lewat migrasi `2026_09_24_040000` (hanya bila masih default lama).

Format `tanggal.SKU.no palet.lokasi.qty`, contoh `18/8/2026.HQ 45.001.4K.35`. Keputusan user: tanggal **dengan tahun**; dibuat **setelah putaway** (satu-satunya titik lokasi diketahui; hook di `ScanPutaway::finalizePutaway`, satu transaksi dengan status STORED); qty **dibekukan** (`jumlah_dus_awal`, tidak ikut partial pick); lokasi = **kamar saja** (`chamber`, tanpa level); nomor palet **urut per hari untuk semua customer** (berdasarkan `tgl_masuk`, reset tiap hari); **tidak** dicetak di label cage (label = identitas permanen). "HQ 45" = `products.kode` (SKU).

Implementasi: `App\Services\CageCodeGenerator` (kunci advisory Postgres per tanggal + unique `(code_tanggal, code_urut)` cegah nomor kembar), kolom `cages.nomor_code/code_tanggal/code_urut`, Setting `code_format` (template bertoken `{tgl} {sku} {no} {lokasi} {qty}`, wajib `{no}`, divalidasi), `code_date_format` (default `j/n/Y`), `code_no_digits` (default 3) di Pengaturan → "Format Nomor Code". Hanya berlaku untuk Code baru. Tampil di daftar/detail Cage, Laporan Stock by Location (layar, Excel, PDF), Tanda Terima ("belum putaway" kalau cage masih PENDING). Cage yang sudah STORED sebelum fitur ini **tidak diisi mundur** (kosong).

Belum ditangani: tare manual per cage di Penimbangan (spek langkah 2 menyebut "bisa diubah manual", sistem sekarang selalu otomatis dari jenis palet).

**Test**: `NomorCodeTest` (baru).

## Scan kamera tidak bisa baca Code128 — diperbaiki — 2026-09-24

**Bug**: kamera (live & galeri) di komponen `barcode-scan-input` (dipakai Scan Putaway/Pick/Gate-Out) hanya memakai `jsQR` = **QR saja**. Sejak revisi P0 Item 2 label kembali Code128, jadi label cage & label lokasi rak tak pernah terbaca kamera (diam, tanpa error). HID scanner & ketik manual tidak terpengaruh.

**Fix**: satu jalur `decodeCanvas()` — `BarcodeDetector` bawaan browser (`code_128` + `qr_code`, Chrome Android) → ZXing (`@zxing/library`, Code128 + QR, browser tanpa BarcodeDetector) → `jsQR` (cadangan QR). Objek native disimpan di `window` (bukan properti x-data, kena Proxy Alpine → "Illegal invocation"). Loop kamera async dengan flag `decoding` agar frame tak menumpuk. Diverifikasi di Node: konfigurasi ZXing yang sama membaca Code128 `A-0007`, `4K-L1`, `B-05-1`. **Belum diuji dengan kamera fisik** (tidak ada di lingkungan pengembangan) — perlu dicoba di Android Chrome.

## Login dengan Username (P2-4) — 2026-09-24

**Membalik keputusan sadar sebelumnya** ("login email", lihat item Master User & Login di atas) atas permintaan user, sesuai `prd.md` §4: login sekarang **username + password**. Keputusan user: email tetap ada tapi **opsional & tidak dipakai login**; login dengan email **tidak lagi bisa**; username disimpan **huruf kecil** (login tidak peka huruf besar/kecil), hanya `a-z 0-9 . _ -`, unik tanpa peduli huruf besar/kecil.

Migrasi `2026_09_24_050000`: `users.username` (unik, NOT NULL) diisi dari bagian sebelum `@` email (huruf kecil, karakter asing dibuang, bentrok diberi akhiran angka `andi`, `andi2`), `email` jadi nullable. Diuji di database sementara termasuk rollback. Akun production (dicek sebelum deploy): `test`, `admin`, `forklift`, `gate`, `cold` (dari `cold@getcore.id`), tanpa bentrok. `Login.php` mengganti field, kredensial, dan pesan error ke `username`; Master User punya field username (email opsional). Factory/seeder mengisi username.

**Test**: `LoginUsernameTest` (baru); `ColdStorageLoginRedirectTest`, `UserResourceTest` disesuaikan.

## Bagian A — Master Data (A1–A3) — 2026-09-24

**A1 Rename pricing type** (spek 9.2): "Per Palet / Periode 30 Hari" → **Storage - Pallet** (unit Pallet), "Per Kg / Hari" → **Storage - KG Daily** (unit KG, `minimum_hari` 10 bila masih NULL), "Per Kg / Periode 30 Hari" → **Storage - KG Monthly** (unit KG). Migrasi baru `2026_09_24_060000` (id tetap, idempoten, tipe buatan admin tidak disentuh; invoice lama = snapshot teks, tidak berubah). `PricingTypeResource`: `unit` jadi Select (Pallet/KG/Hour; nilai lama di luar daftar tetap tampil), helper `minimum_hari` diperbaiki (sebelumnya masih tertulis "belum aktif" padahal sudah dipakai sejak Gap 1). Seeder + 11 file test disesuaikan.

**A2 Kapasitas lokasi NULL = tidak dibatasi** (K1): kolom `kapasitas` nullable default NULL (migrasi `2026_09_24_070000`, nilai lama tidak diubah). Satu sumber kebenaran di `Location`: `isFull()`, `isUnlimited()`, `sisaKapasitas()`, `persenOkupansi()`, scope `hasRoom`/`isFull` — semua perbandingan langsung diganti (ScanPutaway ×2, LocationSuggestionService, occupancySummary/occupancyStatus, filter LocationResource, LaporanOkupansi, exporter, PDF). Lokasi tanpa batas tidak pernah "terisi"; keluar dari persen okupansi (**penyebut DAN pembilang**, agar tidak >100%); kolom tampil "Tidak dibatasi". Form Lokasi/Generate Massal/Importer: kosong = tidak dibatasi (importer: sel kosong pada lokasi yang sudah ada TIDAK menimpa kapasitas). Label status "Kosong" tidak diubah (asumsi A1 terkunci) — artinya "masih bisa menerima", bukan "tanpa isi". Test per titik: `KapasitasLokasiNullTest`.

**A3 Kondisi Cage Asset** (K2): `cage_assets.kondisi` (Baik/Rusak/Perbaikan, default Baik; enum `CageAssetKondisi`). `CageLookupService::canBeFilled()` dipakai di Penimbangan (rule form + cek ulang di transaksi setelah lock); aset Rusak/Perbaikan ditolak walau kosong. Kondisi boleh diubah saat aset berisi (isi tidak terpengaruh). Daftar Cage Asset: kolom + filter Kondisi (kolom Status Tersedia/Terisi tetap terpisah). Importer: kolom opsional `kondisi` (kosong = Baik untuk aset baru; sel berisi memperbarui aset yang sudah ada). Test: `KondisiCageAssetTest`.

## Bagian B — Inbound (B1, B2, B4; B3 dibatalkan) — 2026-09-24

**B1 Tare manual + alasan wajib** (spek 5.2, K3): Penimbangan punya field Tare (terisi dari jenis palet aset yang discan, ganti cage → kembali ke bawaan cage baru). Bila berbeda dari tare jenis palet (dibanding 2 desimal) muncul "Alasan ubah tare", wajib min 5 karakter; bila sama alasan disembunyikan & disimpan NULL. Validasi tare ≥ 0 dan < berat kotor, diulang di `create()` (sisi server). **Efek samping baik**: berat kotor ≤ tare kini ditolak untuk SEMUA kasus (sebelumnya lolos dengan net 0 karena `max(0, …)`). Migrasi `cages.tare_alasan`; detail Cage menampilkan Tare & Alasan. `PartialPickService` memakai `cage->tare_kg` sehingga tare manual otomatis ikut (dites). Test: `TareManualTest`.

**B2 Pilih lokasi di Scan Putaway** (spek 4.4/5.4): setelah cage discan tampil daftar lokasi tersedia (`LocationSuggestionService::availableLocations`: tidak blocked + `hasRoom`, termasuk kapasitas NULL, urutan natural, filter kamar) sebagai tombol besar; lokasi saran ditandai ★ dan di urutan pertama. `pickLocation()` memakai jalur validasi yang sama dengan scan (`handleLocationScan`) — blocked/penuh tertolak, lokasi selain saran wajib alasan, tap ganda idempoten. Test: `PilihLokasiPutawayTest`. Catatan: styling inline (class Tailwind sembarang tidak ada di CSS bundle; `NoDeadTailwindClassesTest` menangkap `mb-3` saat pengerjaan).

**B4 Pesan koneksi putus** (spek 11.4) di komponen scan bersama (Putaway/Pick/Gate-Out): banner merah "Koneksi terputus. Scan belum tersimpan." saat offline, atau "Belum ada respons dari server" bila tak ada konfirmasi 10 detik / request gagal. Semua jalur kirim (HID, kamera, galeri) lewat `sendScan()`; scan yang belum terkonfirmasi disimpan di variabel `pendingScan` — **sengaja bukan di kotak input** (scanner HID akan menempelkan scan berikutnya di belakang sisa nilai) — dengan tombol Kirim ulang / Abaikan; guard dobel-scan 1,5 dtk direset saat gagal; konfirmasi = event `scan-fed-back`; server tetap penjaga idempotensi. Logika JS diuji dengan simulasi Node (kirim, konfirmasi, offline, kirim ulang, timeout, reject). **Perlu uji manual di browser**: buka Scan Putaway di ponsel, mode pesawat, scan.

**B3 (token {tipe}) DIBATALKAN atas keputusan user**: `products.tipe` = "Tipe Potongan" (Fillet/Olahan/…), bukan "HQ 45"; "HQ 45" adalah SKU (`products.kode`, token `{sku}` sudah ada) dan tahun pada tanggal tetap dipertahankan.

## Paket Billing (§9) — C1: baris, diskon, dan status invoice dikunci setelah Draft — 2026-09-24

Rencana paket Billing v2 divalidasi user (lihat analisis di sesi: temuan `tgl_keluar` tidak pernah diisi aplikasi, celah NULL pada unique index C4, kebutuhan cutover data lama, KB8 "lebih awal" = pratinjau saja). **C1 selesai**: `LinesRelationManager` (Tambah/Ubah/Hapus/hapus massal) hanya visible saat invoice Draft (action tersembunyi ditolak Filament walau dipanggil langsung — dites dengan mutasi: pengaman dicabut → tes gagal); diskon `disabled` bila bukan Draft dan diabaikan di sisi simpan (`EditInvoice::mutateFormDataBeforeSave`); status: hanya maju satu langkah (draft→terbit→lunas, melompat draft→lunas ditolak), mundur (buka kembali) hanya `UserRole::canReopenInvoice()` = Supervisor, divalidasi di sisi simpan; perubahan status dicatat `invoicing.ubah_status` di log aktivitas; toggle PPN otomatis & diskon punya guard Draft di closure-nya. Belum dikunci (di luar C1): hapus invoice non-Draft (`InvoicePolicy` → Supervisor), periode/jatuh tempo. Test: `InvoiceLockTest`.

### C2 — baris invoice terstruktur (spek 9.6) — 2026-09-25

Migrasi `2026_09_25_010000` menambah 17 kolom NULLABLE di `invoice_lines` (tanggal, referensi, pallet_no, tipe, lokasi, uom, kg, code, pricing_type_id, basis, hari, cage_id, stock_movement_id, jenis_baris, periode_awal, periode_akhir, manual) — kolom lama tidak diubah, angka tagihan tidak berubah. `InvoiceGenerationService` mengisi semua jenis baris (`sewa_bulan_penuh`, `sewa_sisa_hari`, `sewa_harian`, `handling_masuk/keluar`, `plugin`, `overtime`) sebagai snapshot saat generate; baris manual ditandai `manual=true`. Baris lama di-backfill lewat penelusuran billing_periods/movement/order (yang tak bersumber = manual). `InvoiceLine::sourceCage()` memakai `cage_id` lebih dulu. Export Excel per invoice (`InvoiceLineExporter`, tombol di tab Baris Tagihan, semua status) — **14 kolom yang dipakai: Tanggal, Referensi, Pallet No, Tipe, Lokasi, UOM, KG, Code, Pricing Type, Basis, Hari, Qty, Tarif, Jumlah — disusun dari daftar field C2, BELUM dicocokkan dengan teks spek §9.6 (tidak ada di repo); mohon konfirmasi urutan/nama kolomnya.** PDF invoice tetap kolom ringkas. Test: `InvoiceLineStrukturTest`.

### C2b — `tgl_keluar` diisi saat cage OUT (gate-out) — 2026-09-25

**Bug lama ditemukan saat validasi rencana Billing**: `cages.tgl_keluar` tidak pernah diisi aplikasi (hanya seeder), padahal dipakai penagihan bulanan (`effectiveEnd`) — cage OUT terus ditagih sewa. Keputusan user: cage dianggap keluar **saat gate-out**. Sekarang satu hook di `Cage::booted()` (`updating`): saat status berubah ke OUT dan `tgl_keluar` kosong → isi hari ini (menutup gate-out cage PICKED DAN pick terakhir pada cage PARTIAL yang langsung OUT tanpa gate-out; tidak menimpa nilai yang ada; PICKED yang belum gate-out tidak terisi — masih menempati lokasi). Migrasi `2026_09_25_020000` mengisi cage OUT lama: tanggal gate-out pick → tanggal movement OUT terakhir → updated_at (idempoten). Test: `CageTglKeluarTest`. Keputusan lain dari validasi: `rate_cards.minimum` dipertahankan (per baris).

### C3 — BillingCalculator murni + fixture emas — 2026-09-25

`App\Services\Billing\*`: `BillingCalculator` (murni, tanpa DB) + DTO `CageBillingInput`/`ExitEvent`/`BillingRate`/`BillingLine` + `BillingInputFactory` (satu-satunya jembatan ke Eloquent). Mengimplementasikan R3–R6: hari inklusif; basis harian dibatasi bulan tagihan (`awal = max(awal bulan, tgl_masuk)`; satu baris per kejadian keluar dengan `hari = max(hari, minimum_hari)`; satu baris sisa tanpa minimum); basis bulanan memakai `billableMonthsAndDays()` + kursor. **Kg direkonstruksi dari riwayat** (`initialKg − keluar s.d. tanggal`), bukan `cage.net_kg` terkini; kg basis bulanan-per-kg diambil pada akhir rentang yang ditagih (BERBEDA dari kode lama yang memakai net_kg terkini — akan terlihat sebagai selisih saat C8). `rate_cards.minimum` (nominal) dipertahankan per baris keluar/bulan penuh, tidak pada baris sisa. Basis Transaction: melempar `LogicException` (C6). **Tanggal keluar movement = tanggal gate-out pick** (bukan tanggal pick); pick belum gate-out pada cage belum OUT = belum keluar (kg tetap terhitung tersimpan); cage OUT tanpa gate-out (pick terakhir PARTIAL) = `tgl_keluar`; movement tanpa rujukan pick = tanggal movement. Fixture emas spek 9.3a lolos: 480.000 + 140.000 + 160.000 + 140.000 + 168.000 = **1.088.000**, palet 016 = 40.000 + 80.000, bulan penuh 10 Mei–15 Jun = 1 bulan + 6 hari; batas bulan 28/29/30/31 dites. Dibuktikan sensitif (mengubah inklusif→eksklusif membuat tes gagal). **Belum dipakai jalur generate** (itu C8) — tidak ada perubahan perilaku production. Test: `tests/Unit/BillingCalculatorTest` (murni), `BillingInputFactoryTest`.

### C4 — ledger anti-dobel di database — 2026-09-25

`invoice_lines.ledger_key` (string, **UNIQUE**, migrasi `2026_09_25_030000` + backfill baris lama). **Koreksi dari rencana awal**: unique index gabungan `(cage_id, pricing_type_id, jenis_baris, periode_awal, stock_movement_id)` TIDAK melindungi baris tanpa movement (NULL dianggap berbeda di Postgres/SQLite) — persis baris sewa bulanan/sisa yang paling perlu dilindungi — jadi dipakai **kunci tunggal** yang dibangun `App\Services\Billing\LedgerKey`: `sewa|cage:{id}|{jenis}|{periode_awal}`, `mv:{movement}|{jenis}` (sewa harian, handling), `order:{inbound|outbound}:{id}|{plugin|overtime}`. Baris manual = kunci NULL (tak pernah bentrok). `pricing_type` sengaja TIDAK masuk kunci (satu cage = satu pricing type, R8; memasukkannya membuka celah dobel-tagih bila tipe berganti). `InvoiceGenerationService`: tiap baris di-insert dalam transaksi bersarang (savepoint); pelanggaran unique = "sudah ditagih" → baris dilewati beserta efek sampingnya (billing_period, penanda movement, kursor) dan dihitung di `skippedCount`; bila SEMUA baris terlewati, invoice kosong dibatalkan (`NothingToBill`) — bukan error 500. Mekanisme lama (kursor, billing_periods, `invoice_line_id`) tetap berjalan berdampingan. Test: `LedgerAntiDobelTest`.

### C5 — pricing type per cage + default customer (KB3, KB4, R8) — 2026-09-25

Migrasi `2026_09_25_040000`: `cages.pricing_type_id`, `customers.default_pricing_type_id` (nullable FK). **Data lama (KB4)**: cage & customer diisi otomatis hanya bila customer punya TEPAT SATU tipe storage (period_based / per_event_per_day) di rate_cards-nya (production: SRF→Storage - KG Daily, BNS→Storage - Pallet, CGS→Storage - KG Monthly — semua cage lama terisi); selain itu NULL. Cage baru mewarisi default customer (`Cage::creating`). **Penimbangan**: field "Pricing Type" per cage, default dari customer order, hanya tipe storage yang punya tarif untuk customer itu, wajib bila ada pilihan, dicek ulang di sisi simpan. **Master Customer**: field default. Detail cage menampilkan tipenya. **Mesin generate (R8, menutup bug D3)**: `findRateCard()` hanya mengembalikan rate card bertipe sama dengan pricing type efektif cage — satu cage hanya ditagih di SATU tipe (sebelumnya customer dengan 2 tipe menagih cage yang sama dua kali); override per produk tetap berlaku di dalam tipe cage. Cage tanpa tipe: dipakai aturan KB4 sebagai cadangan runtime (tepat satu tipe storage → tipe itu), selain itu TIDAK ditagih dan muncul peringatan ("N cage tidak bisa ditagih") di hasil Generate Invoice; sama untuk cage yang tipenya belum punya tarif. Test: `PricingTypePerCageTest`; satu tes lama (`two_period_based_pricing_types_consolidate…`) disesuaikan (cage kini menyebut tipenya). DemoSeeder mengisi default customer.

### C6 — basis Transaction + 4 tipe biaya (Inbound/Outbound/Plug In/Overtime) — 2026-09-26

**Skema**: `pricing_types.trigger` + 4 tipe bawaan (`Inbound - Pallet`, `Outbound - Pallet`, `Plug In - Hour`, `Overtime - Hour`; `billing_basis='transaction'`); admin bisa menambah tipe Transaction sendiri dengan memilih pemicu (form Jenis Tarif). `inbound_orders`/`outbound_orders.plugin_jam` & `overtime_jam` (decimal) menggantikan centang (KB6: order lama tercentang → 1 jam). **Tarif lama dipindah jadi rate card** (migrasi `2026_09_26_030000`, idempoten, nilai 0 tidak dibuatkan): `rate_cards.biaya_handling` → Inbound + Outbound (customer/produk yang sama), `customers.biaya_plugin/overtime` → Plug In/Overtime. Kolom lama TIDAK dihapus, hanya berhenti dibaca (form Tarif & Customer tidak lagi menampilkannya).

**Mesin generate** (`planTransactionLines`, menggantikan `planHandlingLines` & `planPlugInOvertimeLines`): **Inbound** = satu baris per cage pada Inbound Order; **Outbound** = satu baris per cage BERBEDA pada Outbound Order (KB5; dari pick yang sudah discan — partial pick berkali-kali pada cage sama dalam satu order = 1 baris); **Plug In/Overtime** = satu baris per order, qty = jam × tarif. Semua baris transaksi masuk satu invoice "Biaya Transaksi" (penggabungan penuh ke satu invoice/bulan = C8). Tarif 0 pada rate card yang ADA tetap menghasilkan baris (R7); tanpa rate card = tidak ditagih, dan Plug In/Overtime berjam > 0 tanpa tarif diberi peringatan. Override tarif per produk berlaku untuk Inbound/Outbound. **Anti-dobel**: penanda lama (`handling_invoice_line_id` pada movement, `plugin_/overtime_invoice_line_id` pada order) tetap dihormati & diisi sehingga tagihan handling/plug-in yang sudah terbit tidak ditagih ulang; plus `ledger_key` (C4). Perubahan perilaku: handling keluar dulu per EVENT pick, kini per cage per order (KB5). Perbaikan sampingan: rate card bertipe Transaction tidak lagi dianggap grup `per_event_per_day`. Bug ketemu saat tes: peringatan "jam tanpa tarif" tidak muncul bila customer belum punya rate card transaksi sama sekali (keluar dini) — diperbaiki. Test: `TransaksiBillingTest` (16); tes handling/plug-in lama dihapus/ditulis ulang.

### C7 — header invoice bulanan (R1) — 2026-09-27

Migrasi `2026_09_27_010000`: `invoices.billing_month` (tgl 1 bulan tagihan), `billing_reference` (`{kode customer}-{YYYYMM}`, KB10), `tanggal` (tanggal terbit = HARI TERAKHIR bulan tagihan, dihitung dinamis via Carbon: 28/29 Feb, 30 Apr, 31 Agu), **UNIQUE (customer_id, billing_month)**; invoice lama dibiarkan NULL (unique tidak bentrok pada NULL; tanggal lama = `created_at` lewat `Invoice::tanggalTerbit()`). `jatuh_tempo` = tanggal terbit (zero grace period; termin = C11); nomor invoice tidak diubah (K-13).

**Agar unique bisa ditegakkan, sebagian inti C8 ditarik maju**: satu run generate kini menghasilkan SATU invoice per (customer, bulan) yang memuat semua baris — sewa bulanan, sewa harian, biaya transaksi (metode "Tagihan Bulanan"; tidak lagi 1 invoice per tipe). Bulan itu sudah punya invoice **Draft** → baris baru DITAMBAHKAN (idempoten lewat ledger_key; header tidak berubah); bulan itu sudah **Terbit/Lunas** → tidak diubah (R10), generate ditolak dengan peringatan dan tidak ada efek samping (penanganan "masuk bulan berikutnya" KB7 + guard KB8/R9 + pilihan bulan + generate massal + pratinjau = C8). Dokumen & laporan memakai tanggal terbit: export e-Faktur, PDF invoice (juga menampilkan Referensi Tagihan), grafik Pendapatan (bucket per tanggal terbit; invoice bertanggal terbit di masa depan belum masuk periode berjalan); daftar invoice punya kolom Referensi Tagihan & Tanggal Terbit. Test: `InvoiceBulananHeaderTest` (13); beberapa tes lama disesuaikan (label metode, jatuh tempo, kunci kolom export).

### C8a — generate per bulan: kalkulator baru, penjaga KB8/R9, peralihan data lama — 2026-09-27

`InvoiceGenerationService` ditulis ulang di atas `BillingCalculator` (C3): perencana lama (`planCalendarMonthLines`, `planPerKgHariLines`) dihapus; `planMonth()` mengumpulkan baris PENDING (belum ada di ledger) untuk bulan tagihan — basis harian: tiap bulan dari masuknya cage s.d. bulan itu (R4, hari inklusif, minimum hari per baris keluar, sisa tanpa minimum); basis bulanan: kursor + kg dari riwayat; biaya transaksi: kejadian bertanggal ≤ akhir bulan. `generateForCustomer($customer, $asOf)` = bulan yang memuat `$asOf` (default bulan lalu). **Penjaga**: KB8 — bulan yang belum berakhir ditolak (`BillingBlocked`; hari terakhir bulan masih "belum berakhir"); R9 — bulan sebelumnya yang belum punya invoice tetapi masih punya tagihan pending harus di-generate lebih dulu (pesan menyebut bulannya; tidak ada efek samping saat ditolak). **KB7/R10**: invoice Terbit/Lunas tidak pernah diubah; item terlambat untuk bulan yang sudah ditutup otomatis ikut invoice bulan berikutnya (tetap bertanggal bulan asalnya); invoice Draft bulan itu ditambah barisnya. **`previewForCustomer()`** = pratinjau tanpa menyimpan apa pun (boleh untuk bulan berjalan; mengembalikan baris, subtotal, DPP/PPN/total perkiraan, peringatan, alasan bila generate sungguhan ditolak). Parameter `strict: false` (melewati KB8/R9) hanya untuk uji/impor, tidak pernah dipakai layar.

**Peralihan data lama**: movement OUT yang sudah ditagih rumus lama (baris sewa harian dengan `periode_awal` KOSONG = satu baris sepanjang masa simpan) tidak dibuatkan baris keluar lagi dan kg-nya TIDAK dihitung sebagai kg tersimpan pada bulan mana pun (`ExitEvent::alreadyBilled`); kursor sewa bulanan lama dihormati; kunci ledger lama kompatibel. Perubahan angka yang disengaja: basis harian kini per bulan & inklusif (mis. keluar tgl 16 dari masuk tgl 1 = 16 hari, bukan 15); kg basis bulanan-per-kg dari riwayat. Bug/keputusan: perlombaan antar proses tetap dijaga unique `ledger_key` (dites dengan "rencana basi"); penyaring pending kini menangkap duplikat lebih awal. Test: `PenagihanBulananTest` (16, penjaga terbukti sensitif dengan mutasi); ~45 tes lama disesuaikan (`strict: false`, bulan lalu di tes layar, hari inklusif). **Layar (pilihan bulan, Generate semua customer, modal Pratinjau) = C8b.** **Bug ditemukan lewat pengecekan silang di production (cage A-0003: PICKED, sudah ditagih rumus lama saat di-pick, belum gate-out)**: kejadian keluarnya dibuang karena belum gate-out sehingga penanda sudah-ditagih tak terbaca dan kg-nya ditagih lagi sebagai simpan — diperbaiki (`BillingInputFactory` selalu menyertakan movement yang ditagih rumus lama), dites.

### C8b — layar Generate: Bulan Tagihan, Generate Semua Customer, Pratinjau — 2026-09-27

Aksi "Generate Invoice Bulanan": "Tanggal Acuan" diganti pilihan **Bulan Tagihan** (bulan berjalan + 23 bulan ke belakang, default bulan lalu); penolakan aturan (bulan belum berakhir / bulan sebelumnya belum di-generate) tampil sebagai notifikasi "Generate ditolak" (bukan error). Aksi baru **"Generate Semua Customer"** (per bulan): tiap customer ber-tarif diproses sendiri-sendiri, yang ditolak/gagal tidak menghentikan yang lain; ringkasan per customer (nomor invoice, jumlah baris, total, jumlah peringatan) dalam notifikasi persisten. Aksi baru **"Pratinjau Tagihan"** (customer + bulan, boleh bulan berjalan): hasilnya panel di atas tabel (baris, subtotal, DPP, PPN, total perkiraan, peringatan, alasan bila generate sungguhan akan ditolak) — tidak menyimpan apa pun, ada tombol Tutup. Test: `InvoiceGenerateLayarTest` (7); tes lama memakai kunci form `bulan`.

### C9 — laporan, widget, seeder mengikuti invoice bulanan — 2026-09-27

**Halaman "Pratinjau Tagihan Bulan"** (kelas `LaporanJatuhTempoPeriode`, slug `billing-period-due` dan tab dipertahankan; judul/label/isi berganti): dulu daftar "cage yang belum ditagih" dihitung dari kursor terpisah, kini pratinjau per customer (SEMUA customer ber-tarif, filter bulan & customer) memakai mesin yang SAMA dengan Generate (`previewForCustomer` → `BillingCalculator`) sehingga angkanya pasti sama; status per customer: Siap di-generate / Melengkapi invoice Draft / Bulan belum berakhir / Diblokir (bulan sebelumnya) / Sudah di-generate / Tidak ada tagihan, tautan ke invoice bulan itu, peringatan (cage tanpa pricing type / tanpa tarif), rincian baris, total perkiraan; dry-run (tidak menulis apa pun). **Laporan Piutang**: kolom Referensi Tagihan & Tanggal Terbit (layar, Excel — ditambah di AKHIR supaya urutan lama tidak bergeser —, PDF; invoice lama jatuh kembali ke tanggal dibuat). Grafik Pendapatan sudah memakai tanggal terbit sejak C7; grafik Status Invoice tidak memakai tanggal (tidak berubah). **DemoSeeder**: skenario baru — Plug In 2,5 jam (SRF, Outbound Order) & Overtime 1,5 jam (BNS) dengan tarif per jam, customer DGS dengan dua tipe storage tanpa default + satu cage tanpa pricing type (peringatan di pratinjau), invoice demo memakai header bulanan; skenario harian tetap didemokan lewat SRF (belum digenerate). Test: `LaporanJatuhTempoPeriodeTest` ditulis ulang (12), +3 `LaporanPiutangTest`, +3 `DemoSeederTest`.

### C10 — penutupan paket Billing v2 — 2026-09-27

**Ringkasan paket (C1–C10)**: C1 baris/diskon/status terkunci setelah Draft · C2 baris invoice terstruktur §9.6 + export 14 kolom · C2b `tgl_keluar` diisi saat OUT (gate-out) · C3 `BillingCalculator` murni · C4 `ledger_key` anti-dobel · C5 pricing type per cage + default customer · C6 basis Transaction (Inbound/Outbound/Plug In/Overtime) · C7 header invoice bulanan (unique customer+bulan) · C8 generate per bulan (KB8/R9/KB7/R10, pratinjau, generate semua) · C9 laporan/seeder · C10 penutupan. Aturan final: `RULES.md` §7 (10 butir), ringkasan `CLAUDE.md` §2, rinci `AGENTS-developer-B.md` §4 poin 11-17. `prd.md` sengaja TIDAK diubah (spek asli).

**Fixture emas spek 9.3a lewat jalur nyata** (`FixtureEmasSpekTest`: cage + movement IN/OUT + pick/gate-out di database → Pratinjau dan Generate): Storage - KG Daily Rp 20/kg/hari, September 2026 — palet 004 = 480.000, 002 = 140.000, 009 = 160.000, 017 = 140.000, 001 = 168.000 → **Rp 1.088.000** (persis angka spek); palet 016 (dua kali keluar) = 40.000 + 80.000 (dua baris terpisah); gabungan **Rp 1.208.000**; generate dua kali tidak menggandakan; bulan penuh masuk 10 Mei/keluar 15 Juni = 1 bulan + 6 hari (sisa Rp 30.000). Lulus.

**Tidak terverifikasi**: acceptance §18 no. 18 (uji banding penuh Rp 4.404.000 terhadap sheet "Tagihan" lama) — sheet tidak tersedia; pengganti terbatas = fixture di atas. Mode Pratinjau Tagihan disediakan agar pemilik bisa mencocokkan sendiri. Nomor butir §18 no. 19–32 tidak ada di repo; skrip uji manual browser (skenario A–H) ada di `test-billing.md` — perlu dipetakan ke nomor butir spek oleh pemilik.

**Kode mati — DIBERSIHKAN (disetujui user, 2026-09-27)**: `BillingPeriodCalculator::daysStored()` & `isBillableInMonth()` dihapus beserta 7 tes khusus keduanya; kolom lama yang tak dibaca lagi (`rate_cards.biaya_handling`, `customers.biaya_plugin/biaya_overtime`, `inbound_orders`/`outbound_orders.pakai_plugin/pakai_overtime`) dikeluarkan dari `fillable`/`casts` model — **kolom di database SENGAJA dibiarkan** (migrasi destruktif = rollback tidak aman; tetap terisi hanya lewat SQL/migrasi data lama). TETAP DIPAKAI (jangan dihapus): `stock_movements.handling_invoice_line_id`, `*_orders.plugin_/overtime_invoice_line_id` (penanda anti-dobel lama), tabel `billing_periods`.

**Belum dikerjakan (menunggu jawaban)**: C11 — format nomor invoice (K-13), termin pembayaran (K-15), PPh 23 (K-14); nomor invoice masih `INV-YYMMDD-####` (tanggal generate, bukan tanggal terbit), `jatuh_tempo` = tanggal terbit.

## Branding: logo & nama PT Kent Coldstorage Jakarta — 2026-09-28

Permintaan user (mengirim gambar logo): logo sidebar diganti dan nama brand mengikuti gambar → **PT Kent Coldstorage Jakarta** (`->brandName()`, terpakai juga di judul tab & halaman login). Logo = `public/images/logo-pt-kent.png` (520×520, ±87 KB, dikonversi dari webp), dirender `resources/views/filament/brand-mark.blade.php` sebagai `<img>` di **kartu putih membulat** (logo hijau tua berlatar putih di atas sidebar navy gelap); tinggi header sidebar dilonggarkan (`h-16` bawaan terlalu pendek). Ini **membalik keputusan branding generik 2026-09-04/08** atas permintaan eksplisit user; `GenericBrandingTest` ditulis ulang untuk brand baru (dan menjaga agar sisa "Ocean Mega Persada" tidak kembali). **Belum diubah** (di luar permintaan): nama perusahaan di kop PDF/Pengaturan (`Setting::company_name`, masih diisi manual di Pengaturan) dan favicon.

## Referensi Cepat

- Detail aturan bisnis & skema tabel lengkap → `prd.md`
- Diagram alur proses → `system-flow.md`
- Siapa nunggu siapa (dependency) → `pembagian-tugas.md` §5
- Aturan generator/scaffolding, standar response JSON → `RULES.md`

## [x] Silverline dari prototipe v14 ke aplikasi live — 16 Oktober 2026

Permintaan pengguna: deploy desain Site yang sudah dipilih ke aplikasi server. Tema produksi kini memakai canvas silver, brand hijau Kent, Outfit/Inter/JetBrains Mono lokal (OFL), kontrol 18px/panel 22px/modal 26px, logo asli, dan header Workspace Terstruktur. Sidebar satu tautan per modul tetap memakai navigasi yang disaring oleh Filament; satu tombol toggle di topbar. Tujuan Master Data/Outbound/Pengaturan tersedia melalui Garis Minimal; navigasi diturunkan dari scope Page agar tidak menghilang saat request Livewire. Tab status inbound/outbound/cage/invoice membaca status asli dan memfilter query resource tanpa menulis data. Laporan tetap tabel, fungsi pencarian/filter/ekspor/kolom/pagination dan seluruh form/scan/billing tetap asli. Grafik hanya mengganti warna brand, tanpa mengganti jenis/dataset/query.

Validasi: build Vite + seluruh suite frontend lulus; suite PHP terarah (aset, tema, role, dashboard, navigasi, status, pencarian, login, laporan dan generate invoice) lulus. Browser live memeriksa 24 rute pada 1440px/390px, filter status dan sambungan panel, satu toggle, drawer/Escape, tanpa overflow halaman atau error browser/server. Pengujian PHP memakai SQLite :memory: dan path config/routes cache terpisah di /tmp, tidak menyentuh database live. Backup tampilan sebelum deploy: /tmp/kent-live-ui-backup/before-silverline.tar.gz. Tidak ada migrasi DB atau reset/seeding data. Detail token/stylesheet: DESIGN_SYSTEM.md.

## Integrasi Silverline dengan main tim — 16 Oktober 2026

- [x] Menggabungkan branch `codex/silverline-live-ui` dengan tujuh commit terbaru main, termasuk pembaruan presentasi outbound, invoice, laporan, pengaturan, master data, cage, dan log aktivitas. Query/alur tim dipertahankan; warna dan tipografi memakai baseline Silverline.
- [x] Menyatukan token brand yang sudah diperkenalkan main, menjaga seluruh import CSS halaman, mempertahankan navigasi laporan yang aksesibel, mencegah navigasi master data ganda, dan menyelaraskan sambungan tab dengan jarak grid invoice. Ringkasan cage tetap berada sebelum tab/filter tabel.
- [x] Build dan seluruh suite frontend lulus; browser memverifikasi 24 rute pada desktop 1440px dan mobile 390px memakai SQLite preview terpisah, termasuk tab status, sambungan tabel, satu toggle sidebar, navigasi tanpa duplikasi, dan Escape drawer. Tidak ada error browser/server atau overflow dokumen. Integrasi dikerjakan di worktree terpisah dari aplikasi live.
- [x] Seluruh suite PHP hasil integrasi selesai tanpa kegagalan: 1.087 lulus / 5.189 assertions; 18 tes konkurensi membutuhkan instance MySQL uji khusus dan dilewati; empat warning berasal dari probe `stream_socket_client` pada tes server lokal yang sudah ada. Durasi 221,54 detik. Pint, build Vite, dan seluruh suite frontend juga lulus.


## Cross-check main dan redeploy Silverline + optimasi — 2026-10-16 (Bersama)

- [x] Remote main diperiksa ulang sampai `f76d0787c512940d8d6802f2e147b4b44c8ee1c4`
  (merge desain Silverline dari `1fea60a`). Checkout di-fast-forward dengan
  autostash; seluruh optimasi lokal dipertahankan. Cadangan perubahan lokal:
  `/tmp/cold-silverline-review-20261016-035225/local-changes.tar.gz` dan patch.
  Sebanyak 19 file lokal di luar overlap identik byte-for-byte dengan cadangan;
  polling 60 detik dan query agregasi tetap ada pada widget yang digabung.
- [x] Build Vite, 3 suite frontend, Pint dan diff-check lulus. Tes terarah:
  95 lulus / 423 assertions. Suite penuh: 1.090 lulus / 5.213 assertions,
  4 warning probe port yang sudah ada dan 18 skip konkurensi MySQL; tanpa
  kegagalan assertion, durasi 280,04 detik. Pemeriksaan read-only PostgreSQL:
  Cage/Invoice/Inbound/Outbound dan pratinjau tagihan semuanya HTTP 200;
  billing tetap 30 query (~2,03 detik render diagnostik, di luar bootstrap).
- [x] Preview SQLite memverifikasi 14 rute × 2 viewport (1440px/390px),
  sidebar, tab status + pencarian, font lokal dan overflow: tanpa error JS
  atau respons gagal. Tes SPA menunggu navigasi selesai sebelum berpindah lagi.
  Karena CSS build menunjuk origin production, font preview dipetakan ke
  berkas build yang sama; browser production kemudian memverifikasi pemuatan
  font asli melalui jaringan tanpa pemetaan atau error CORS.
- [x] Deploy in-place selesai dengan cache config/route/view baru; health
  lokal dan URL publik HTTP 200. Browser production desktop/mobile memastikan
  aset `admin-BC1xiopc.css`, brand `#07513D`, Inter/Outfit lokal dan logo WebP
  termuat, tanpa pageerror/request gagal/overflow. Backup cache runtime:
  `/tmp/cold-master-runtime.NzHsOF`. Bukti browser di `/tmp/cold-silverline-check/`.
  Main lokal sesuai remote; optimasi sebelumnya tetap berupa perubahan lokal
  belum di-commit/push. Konfigurasi server root dan deploy.sh yang sudah ada
  tidak diterapkan/diubah dalam pekerjaan cross-check ini.


## Revisi sidebar desktop: transisi dan posisi ikon — 2026-10-16 (Bersama)

- [x] Atas konfirmasi user, buka/tutup sidebar desktop memakai transisi lebar
  220ms antara 240px dan 72px. Area konten mengikuti ukuran flex pada frame
  yang sama; logo/header, padding serta label ikut bertransisi. Preferensi
  sidebar tetap tersimpan. Reduced motion menonaktifkan transisi tambahan.
- [x] Home sebelumnya memakai padding 8px/gap 12px, sementara menu modul
  memakai padding 16px/gap 14px: ini penyebab Home terlihat lebih ke kiri.
  Semua baris sekarang 48px dengan ikon 20px dan geometri yang sama. Pada
  browser 1440px, seluruh ikon expanded tepat x=24 dan teks x=58; rail
  memiliki ikon x=26 (pusat x=36 pada sidebar 72px), termasuk menu aktif.
- [x] Build Vite + 3 suite frontend dan 25 tes navigasi/sidebar (104 assertion)
  lulus. Browser: 11 state geometri, 6 animasi yang disampel per frame di
  desktop 1024/1440/1920px, toggle cepat, preferensi setelah reload, Home dan
  Inbound aktif, reduced motion, serta drawer mobile 390px/Escape. Tidak
  ada overflow, pageerror atau respons gagal. Bukti di /tmp/cold-sidebar-review/.
- [x] Cache config/route/view dibangun ulang; health lokal dan URL publik
  HTTP 200. Aset panel admin-B9q2g84x.css. Backup cache runtime deployment:
  /tmp/cold-master-runtime.UG1mMz.

## Penyelarasan layout utama dengan prototipe v14 — 2026-10-16 (Bersama)

- [x] Referensi publik v14 diperiksa langsung pada desktop/mobile sebelum mengubah kode. Sidebar kini 240 px dengan logo 112 px, kategori Operasional/Pengelolaan sesuai izin, Pengaturan di footer. Mode ringkas mengalokasikan 120 px untuk panel mengambang 94 px dengan label di bawah ikon; menggantikan rail 72 px sebelumnya. Transisi 220 ms, reduced motion dan drawer mobile native dipertahankan.
- [x] Topbar 46 px desktop, pencarian maksimal 480 px dengan Ctrl K/⌘ K, indikator sesi, notifikasi dan avatar. Breadcrumb, judul/deskripsi dan aksi halaman diselaraskan. Home memiliki filter periode, Analisis stok dan Buat inbound sesuai hak akses; susunan mobile mengikuti referensi. Data dan aturan operasional memakai aplikasi asli.
- [x] Shortcut pencarian bertahan pada navigasi SPA dan menghormati dialog aktif. Blur scanner tidak mengambil fokus dari input/tombol/menu lain; lifecycle HID/kamera tetap.
- [x] Build Vite dan tiga suite frontend lulus. Regresi PHP dibagi tiga batch: 425 kasus (18 skip MySQL), 376 kasus dan 297 kasus. Assertion lama tentang lebar compact diperbarui dari 4.5rem menjadi 7.5rem, kemudian kedua tes AdminPanelTheme lulus. Total 1.080 kasus lulus dan 18 dilewati. Sebanyak 16 tes LocalDevelopmentServer tidak diulang karena memerlukan akses port di luar sandbox; permintaan batch kedua sempat ditolak, lalu tes lain diselesaikan di sandbox. Pint dan diff-check lulus.
- [x] Browser menguji Home dan enam modul termasuk scan, notifikasi/menu akun/pencarian setelah navigasi, expanded/compact, drawer mobile, serta animasi per frame. Responsivitas tambahan pada 360/390/768/1024/1280/1920 px, layar pendek dan reduced motion lulus; satu heading, tanpa overflow. Bukti di /tmp/cold-main-layout-review/. Preview memakai SQLite terpisah dan pemetaan font ke berkas build yang sama.
- [x] Cache config/route/view dibangun ulang; health lokal dan URL publik HTTP 200. Aset admin-Dx0jm-AD.css. Cadangan perubahan awal: /tmp/cold-main-layout-review/before.tar.gz dan before.patch; cadangan cache deployment: /tmp/cold-master-runtime.S2eEz4.
- [x] Browser production 1440/390 px memastikan CSS baru, Inter/Outfit dan logo termuat melalui origin asli: HTTP 200, tanpa error JavaScript, respons aset gagal, font gagal atau overflow. Perubahan layout dan optimasi lokal belum di-commit/push.

## Perbaikan sidebar ringkas — 2026-10-16

- Label modul dan Home tidak lagi mengikuti kondisi hide saat collapse; label tetap terlihat di bawah ikon. Tombol compact memakai aspect-ratio 1 sehingga latar aktif persegi 78 × 78 px dengan sudut membulat.
- Build Vite dan diff-check lulus. Pemeriksaan browser khusus Home/Inbound aktif memastikan tujuh label terlihat dan setiap tombol 78 × 78 px; expanded dan drawer mobile tetap menampilkan label. Bukti: /tmp/cold-main-layout-review/compact-fix-*.png.

## Kartu ringkasan dashboard terpisah — 2026-10-16

- Delapan KPI memakai kartu terpisah, gap 16 px, radius 20 px dan bayangan tipis. Desktop empat kolom, mobile dua, layar <360 px satu kolom. Sparkline dipertahankan; okupansi memiliki progress bar dari persentase asli. Expiry dengan jumlah positif memakai aksen kuning/merah lembut. Perhitungan dan query tetap.
- Build, Pint, diff-check dan 5 tes AdminDashboardWidgets (23 assertion) lulus. Browser 1440/390/320 px memastikan delapan kartu, jumlah kolom, gap, radius, progress dan tanpa overflow/error. Bukti: /tmp/cold-main-layout-review/kpi-cards-*.png.

## Periode aktif dan sudut notifikasi — 2026-10-16

- Tombol periode dashboard aktif memakai hijau Kent dan teks putih. Panel database notifications memakai radius kiri 26 px dan kanan 0; modal lain tetap.
- Build dan diff-check lulus. Browser 1440/390 px memverifikasi warna aktif #07513D/putih dan radius 26/0/0/26 px; bukti di /tmp/cold-main-layout-review/period-notification-*.png.

## Kanban Perlu Perhatian — 2026-10-16

- Section Perlu Perhatian mengikuti mockup yang disetujui: empat kolom kategori, kartu terpisah dengan kode/customer/produk, badge kondisi, tanggal dan nominal invoice; kartu tetap membuka detail asli. Kondisi kosong diberi pesan dan ikon. Tidak ada drag-and-drop atau perubahan status/query.
- Data tetap maksimal lima item per kategori, dengan badge jumlah kartu ditampilkan dan keterangan batas. Tautan footer menuju daftar Cage/Invoice. Desktop empat kolom; pada layar <1280 px papan bergeser horizontal dengan scroll snap dan fokus keyboard.
- Build dan diff-check lulus; 10 tes AttentionWidget (24 assertion) lulus. Browser 1440/1024/390 px memeriksa empat kolom, badge/kartu sesuai, scroll horizontal, kondisi kosong dan tanpa overflow dokumen/error JS; tautan detail HTTP 200. Bukti di /tmp/cold-main-layout-review/kanban-*.png.

## Batas tiga item terbaru pada Home — 2026-10-16

- Empat kolom Perlu Perhatian kini maksimal tiga record terbaru, diurutkan created_at descending lalu id descending. Keterangan dan badge mengikuti kartu ditampilkan; daftar lengkap tetap tersedia. Menggantikan batas lima dan urutan prioritas terlama sebelumnya.
- Sepuluh tes AttentionWidget (24 assertion) lulus, termasuk seleksi tiga invoice terbaru berdasarkan created_at dengan urutan ID berbeda. Diff-check lulus; perubahan hanya query widget dan keterangan section.

## Penyederhanaan visual kanban — 2026-10-16

- Teks batas tiga item dan ikon segitiga pada header dihapus. Kolom Expired merah lembut, Hold/Damaged oranye lembut, Mendekati Expiry kuning lembut, Invoice hijau lembut. Background hover tautan Buka daftar dinonaktifkan secara khusus. Batas tiga record terbaru tetap.

## Warna dipindahkan ke kartu kanban — 2026-10-16

- Kolom kembali silver netral. Kartu memakai tint kategori sangat lembut (merah/oranye/kuning/hijau) dan garis aksen atas 3 px; badge tetap tegas. Hover kartu mempertahankan tint, tautan Buka daftar tetap tanpa background hover. Perubahan hanya CSS.

- Atas permintaan user, eksperimen warna kartu dibatalkan. Kolom kembali berwarna dan kartu putih tanpa garis aksen atas. Build menghasilkan kembali aset admin-CpTZ3DSX.css yang identik dengan versi sebelumnya; diff-check lulus.

## Analitik operasional tiga kolom — 2026-10-16

- Desktop ≥1280 px memakai tiga kolom: Tren Inbound/Tren Outbound/Cage Masuk, lalu Total Invoice/Okupansi Lokasi/Status Invoice. Tablet dua, mobile satu. Header/area grafik memiliki tinggi minimum konsisten, kartu sejajar dalam setiap baris; periode dan data tetap.
- Build dan diff-check lulus. Lima tes AdminDashboardWidgets (23 assertion) lulus setelah ekspektasi urutan diperbarui. Browser 1440/1024/390 px memastikan enam kartu tersusun 3/2/1 kolom, tanpa overflow/error. Bukti: /tmp/cold-main-layout-review/analytics-*.png.

## Dua tabel terakhir Home berdampingan — 2026-10-16

- Total Berat di Rak per Pelanggan dan Aktivitas Terbaru berada dalam satu baris dua kolom pada desktop ≥1024 px, satu kolom pada mobile. Widget/query dan navigasi masing-masing tetap.
- Build, diff-check, 5 tes AdminDashboardWidgets (23 assertion) dan pemeriksaan browser 1440/1024/390 px lulus tanpa overflow. Bukti: /tmp/cold-main-layout-review/bottom-cards-*.png.

## Header kolom tabel Home — 2026-10-16

- Header kolom kedua tabel terakhir Home memakai latar hijau muda dan teks hijau Kent. Deskripsi di bawah Total Berat di Rak per Pelanggan dihapus. Query tabel tetap.

- Revisi lanjutan: header kolom kedua tabel Home memakai hijau tua Kent, teks putih dan rata tengah. Build/diff-check serta pemeriksaan warna dan alignment browser 1440/1024/390 px lulus.

## Topbar, header tabel global dan diagnosis navigasi — 2026-10-16

- Indikator Sesi aktif dihapus dari topbar. Header kolom seluruh tabel panel, termasuk tabel manual dan modal, memakai hijau tua Kent dengan teks putih. Alignment tabel lain dipertahankan; Home tetap rata tengah. Build dan diff-check lulus. Browser menavigasi SPA melalui Inbound/Outbound/Invoice/Customer/Laporan/Scan dan memeriksa header pada halaman yang memiliki tabel, tanpa error; Customer mobile tanpa overflow.
- Diagnosis read-only production memakai session array dan koneksi PostgreSQL read-only, satu sampel per halaman (bukan benchmark browser end-to-end): Home 4.004 s total, bootstrap 1.039 s, render 2.848 s, 38 query/1.977 s SQL; Inbound 2.491 s total, bootstrap 1.038 s, render 1.338 s, 4 query/0.208 s SQL; Invoice 2.155 s total, bootstrap 0.995 s, render 1.037 s, 6 query/0.344 s SQL. Total termasuk bootstrap dan setup diagnostik.
- Konfirmasi runtime: Nginx proxy semua /cold-storage/ ke 127.0.0.1:8020; PM2 menjalankan artisan serve, dengan satu child php8.3 -S. Ini berpotensi membuat request halaman, aset dan polling saling mengantre; dampak antrean belum diukur langsung. Provider menjalankan pemeriksaan schema settings dan pembacaan settings pada bootstrap. Home memiliki beberapa query berulang dengan waktu sekitar 50 ms/query. Tidak ada perubahan performa/server dalam tahap ini; rekomendasi berikutnya PHP-FPM + penyajian aset langsung Nginx, lalu pengurangan biaya bootstrap/query berulang.
- Bukti profil: /tmp/cold-silverline-check/profile-{home,inbound,invoices}.json. Browser preview SQLite menunjukkan navigasi SPA berhasil (0.48–1.43 s termasuk tunggu networkidle/150 ms), bukan angka latency production.

## Optimasi perpindahan halaman — 2026-10-16

- Pengaturan untuk konfigurasi cetak memakai file cache privat selama 300 detik, terpisah per konfigurasi database/environment. Model Setting membatalkan cache saat save/delete dan kembali setelah commit transaksi. Store terpisah memakai grup developers dan permission 02770 agar proses PHP/deploy berbagi akses. Nilai kosong ikut dicache; kegagalan boot tetap memakai fallback config seperti sebelumnya.
- Input query grafik identik dibagikan hanya selama GET Home melalui request attributes; periode, binding SQL, kolom dan koneksi masuk key. Request POST dan halaman lain membaca data baru. Query Home turun 38→34. Tidak ada cache lintas request untuk data stok/dashboard.
- Tes Pengaturan/DashboardPeriod/AdminDashboardWidgets: 26 lulus/120 assertion, termasuk cache tanpa query dan invalidasi save/delete. Pint/diff-check lulus. Browser SPA lintas enam modul dan mobile lulus. PHP-FPM belum diterapkan: sudo -n menolak karena membutuhkan password; konfigurasi server tetap.
- Profil read-only PostgreSQL: baseline Home 4.004 s, Inbound 2.491 s, Invoice 2.155 s. Home warm sesudah 3.321–3.615 s, 34 query, 0 query bootstrap; Inbound warm 1.975 s, 0 query bootstrap. Invoice saat cache perlu diisi 2.181 s (2 query bootstrap); pembacaan pertama/TTL habis tetap memerlukan DB. Ini sampel diagnostik server, bukan benchmark klik browser end-to-end.

## Penyederhanaan kontrol semua tabel — 2026-10-16

- App\Tables\KentTable (dibuat lewat artisan make:class) terikat ke Filament Table melalui container aplikasi. Kolom tidak sortable dari header, seleksi baris/bulk toolbar dan pemilih kolom dihilangkan. Urutan data bawaan tetap; visibilitas kolom bawaan tetap. Filter native dipertahankan sebagai satu tombol teks Filter dengan chevron bawah dan panel dropdown; badge filter aktif tetap tersedia. Tabel tanpa filter tidak diberi dropdown kosong.
- Tes Inbound/Outbound/Customer: 9 lulus/39 assertion. SilverlineNavigation: 5 lulus/47 assertion termasuk kontrak shared table dan penerapan filter status native. Pint/diff-check lulus.
- Browser memeriksa delapan halaman (Inbound/Outbound/Invoice/Customer/Product/Cage/Laporan/Log Aktivitas), tanpa ikon sorting, checkbox tabel atau pemilih kolom. Dropdown Filter terbuka, filter status terpasang, serta panel mobile muat dalam viewport. Customer/Product tidak memiliki filter dan tidak menampilkan dropdown kosong. Bukti: /tmp/cold-main-layout-review/table-controls-mobile.png.

## Contoh drawer detail dari baris Inbound — 2026-10-16

- Hanya tabel Inbound Order memakai klik baris untuk membuka drawer kanan dengan sudut kiri membulat, header/footer sticky dan detail baca saja (ringkasan, dokumen, layanan, waktu). Kolom tombol Ubah/tiga titik dihapus; sel tetap tombol native yang dapat diakses keyboard.
- Footer berisi Ubah (halaman edit asli), Cetak Tanda Terima (URL dan peringatan identitas asli), Hapus sesuai policy dengan konfirmasi dan GuardedDelete. Aksi didaftarkan melalui helper recordOnlyActions pada KentTable, tanpa merender kolom aksi; tabel lain tetap.
- Build/Pint/diff-check dan delapan tes Inbound (78 assertion) lulus, termasuk drawer terbuka, izin footer Admin, serta penghapusan Supervisor melalui konfirmasi pada SQLite uji.
- Browser 1440/390 px memverifikasi kolom aksi hilang, klik sel/Enter membuka detail record yang benar, link Ubah benar, footer tindakan, Escape, dan geometri tanpa overflow. Drawer desktop 672 px, mobile selebar layar; radius kiri 26 px/kanan 0. Bukti: /tmp/cold-main-layout-review/inbound-drawer-*.png.
- Revisi lebar drawer Inbound: maksimum desktop diperkecil dari 672 ke 512 px (lg), mobile tetap mengikuti layar. Pemeriksaan browser desktop/mobile, PHP lint dan diff-check lulus.
- Footer drawer Inbound dirapikan menjadi satu baris tanpa wrap; tombol memakai ukuran ringkas. Pada layar <360 px ikon tombol disembunyikan agar label tetap muat.

## Drawer untuk tabel lainnya — 2026-10-16

- KentTable kini menyediakan drawer per baris untuk resource, laporan, widget dan relation manager. Tombol baris tidak dirender; tindakan baris asli dipindahkan ke footer dengan izin/visibility/konfirmasi asli. Aksi header seperti generate massal, impor/ekspor tetap di toolbar. Detail tambahan dimuat saat dibuka; format tanggal, nominal, badge, serta kolom opsional dipertahankan. Alamat pelanggan, layanan outbound dan rincian nominal invoice ditambahkan secara eksplisit tanpa membaca atribut sensitif model.
- ViewAction khusus Cage dan Log Aktivitas dipakai ulang, sehingga schema/metadata asli tetap tersedia. Link halaman detail penuh dipertahankan jika sebelumnya tersedia. Drawer kanan maksimal 512 px, footer/header sticky, sudut kiri membulat, keyboard/Escape native. Inbound mempertahankan implementasi contoh dan footer satu barisnya.
- Tujuh tabel HTML pada enam view scan/penimbangan/pratinjau memakai komponen table-row-details, digenerate lewat make:view. Detail diambil dari teks baris yang sudah terlihat dan dirender dengan x-text. Baris punya tabindex/Enter/Space; kontrol/link yang diklik tetap menjalankan perilaku aslinya. Tidak ada observer DOM atau operasi stok baru.
- Tes TableDetailDrawerTest digenerate lewat make:test. Batch akhir: 44 tes proteksi invoice/scan/transaksi lulus; 34 tes Cage/widget/audit/drawer/outbound lulus; 21 tes invoice/drawer lulus (batch overlap). Mencakup hak Admin/Supervisor, blocked delete FK, penghapusan sah, record berganti, header action tidak bocor ke footer dan detail baca saja. Ekspektasi UI lama untuk menu dan deskripsi yang sudah dihapus sebelumnya diselaraskan dengan desain saat ini. Pint, build dan diff-check lulus.
- Browser memverifikasi transaksi dan delapan master data, Cage/audit, tujuh laporan, widget Home, relasi Cage/Invoice, serta drawer mobile. Tabel bawah layar ditunggu setelah komponen Alpine dimuat saat scroll. Komponen HTML diuji dengan fixture DOM pada halaman scan tanpa transaksi: klik/Enter/Escape, fokus modal dan teks berbahaya tetap teks. Relasi riwayat movement kosong pada preview diverifikasi lewat tes server. Bukti: /tmp/cold-main-layout-review/drawer-*.png.

## [x] Sidebar live disamakan dengan Site v14 — 16 Oktober 2026

Atas permintaan pengguna setelah pull main, proporsi sidebar mengikuti pengukuran langsung Site publik v14: posisi/ukuran logo, menu Home grid, ikon outline modul, kategori, jarak menu, highlight aktif, serta rail melayang 94 px dengan menu 64 px. Lebar kolom tetap 240 px/120 px; logo asli dipertahankan. Hak akses, tautan modul, footer Pengaturan, drawer mobile, dan kontrol tunggal di topbar tetap memakai Filament. Build + tiga suite frontend lulus; 128 tes PHP terkait navigasi, role, dan aset lulus (407 assertions). Browser membandingkan posisi/ukuran seluruh menu dengan Site v14 pada state terbuka/ciut, lalu memverifikasi pilihan tersimpan, menu aktif setelah SPA, scroll rail pada viewport pendek, drawer 390/360 px, Escape/backdrop/klik navigasi, dan reduced motion tanpa pageerror.

## [x] Semua layar scan — Antrean & Detail — 16 Oktober 2026

Pilihan eksplisit pengguna adalah konsep 2. Tiga layar scan memakai komponen Blade `scan-workbench` dan pola CSS bersama: antrean kiri, proses kanan, satu permukaan seamless, judul langkah aktif terintegrasi. Pada tablet/HP antrean bisa dibuka-tutup. Antrean pengambilan/gate-out tetap tabel dengan metadata lengkap dalam kolom ringkas; identitas customer/order tetap tidak ditampilkan pada antrean driver. Riwayat sesi dan drawer baris dipertahankan. Shared barcode input mendapat tombol Lanjut (fungsi submit yang sama dengan Enter) serta Cara lain untuk kamera/galeri. Tidak mengubah service, state machine, kebijakan role, atau data stok.

Validasi: build Vite berhasil; tiga suite frontend lulus termasuk lifecycle scanner; 161 tes PHP lulus (639 assertions), mencakup scan, lokasi/override, partial pick, gate-out, presentasi, role dan aset. PHP memakai SQLite in-memory dan lokasi APP_CONFIG_CACHE/APP_ROUTES_CACHE terpisah untuk menghindari konfigurasi production yang dicache. Browser live memeriksa ketiga halaman pada 1440/1024/390/320 px: posisi antrean/detail, buka-tutup antrean, kamera/galeri, klik Lanjut dan Enter, serta disabled ketika menunggu konfirmasi; tanpa overflow atau error browser/server. Pengujian kirim scan di browser dicegat di memori sehingga tidak mengubah stok. Bukti: `/tmp/kent-design-qa/workbench-scan-*-{1440,390}.png`.

## PostgreSQL lokal dan verifikasi sistem — 19 Oktober 2026

- Neon menolak koneksi karena kuota. PostgreSQL 16.15 dipasang sebagai cluster 16/main di loopback port 5434; cluster 14/5432 dan layanan di 5433 dipertahankan. Backup pemilik project direstore ke cold_storage_local: 31 tabel dan 65 migration sesuai kode. Environment server dan cache runtime diperbarui, proses web/queue dimuat ulang, lalu koneksi database live dan HTTP publik 200 diverifikasi.
- Backup custom archive harian terpasang pada 02.00 WIB dengan direktori privat dan retensi berdasarkan umur berkas (-mtime +7). Backup pertama berhasil dibuat dan daftar archive diperiksa. Salinan di luar server belum dikonfigurasi. Disk tersisa sekitar 3,6 GiB; tidak ada penghapusan log historis. Konfigurasi sebelum migrasi disimpan privat untuk pemulihan.
- Pada database QA terpisah: 56 pemeriksaan halaman, 10 drawer, empat login/role, desktop/mobile, barcode tidak dikenal dan alur peletakan-pick-gate-out lulus. Status OUT, saldo dus 0 dan timestamp transaksi diverifikasi di PostgreSQL. Delapan grafik dimuat, tanpa overflow/error JavaScript; login publik desktop/mobile tanpa aset/font gagal. Transaksi dan password live tidak diubah oleh pengujian.
- Tiga suite frontend lulus. Suite PHP SQLite menghasilkan 1.104 lulus/6 gagal/18 dilewati; lima kegagalan port sandbox lulus saat pengulangan sehingga total 1.109 tes lulus. Satu tes lama StickyActionsColumnTest belum sesuai migrasi kolom aksi ke drawer; belum diubah. Delapan belas tes konkurensi MySQL dilewati; pengulangan server lokal menghasilkan empat warning probe koneksi. Bukti QA lokal: /tmp/cold-qa-20261019/.
- Panduan operasional: [PostgreSQL lokal, deployment dan backup](docs/deployment-local-postgresql.md). Kredensial, environment, dump dan cache rahasia tidak masuk repository. PHP-FPM belum diterapkan. Pembaruan repository ini hanya dokumentasi.

## [x] Revisi lokasi lantai dan kepastian gate-out/billing — 19 Oktober 2026

- Permintaan pemilik mencakup poin 1 dan 2: lokasi kamar–baris–kolom, level otomatis, peta kamar, pindah lokasi, peringatan gate-out terlambat, tanggal/jam keluar aktual dan pemblokiran invoice yang belum pasti. Ketentuan baru didokumentasikan pada prd.md, RULES.md dan system-flow.md; offline PDA tetap di luar perubahan ini.
- Empat migration digenerate melalui Artisan. Lokasi baru memakai kode seperti 4K-03-05, generator grid, CSV, label dan laporan memakai baris/kolom. Kolom level lama dipertahankan untuk kompatibilitas. Koordinat lama tidak ditebak: tindakan Petakan Lokasi Lama mengisi posisi yang diperiksa dan menyimpan kode lama sebagai alias scan. Data barcode dan relasi cage tetap terjaga.
- Posisi tumpukan cage ditetapkan saat putaway/pindah, bukan dipilih manual. Peta kamar membuka drawer tumpukan dari paling atas. Cage terambil (PICKED) tidak lagi dihitung sebagai tumpukan fisik. Perpindahan menolak cage tertutup, dialokasikan, sumber yang berubah, serta tujuan sama/penuh/blocked/belum dipetakan; alasan, petugas, waktu dan posisi asal/tujuan tersimpan dalam cage_location_movements. Berat/dus, tanggal masuk dan identitas aset tidak diubah. Konfirmasi pick pada titik yang sudah dipetakan memeriksa ulang akses tumpukan di bawah lock lokasi.
- Semua pengambilan terakhir, termasuk sisa partial, menjadi PICKED sebelum gate-out. Order selesai hanya setelah seluruh pick dikonfirmasi keluar. Ambang peringatan default 120 menit dapat diubah di Pengaturan → Operasional. Konfirmasi keberangkatan saat ini tetap tersedia untuk petugas gate; pencatatan terlambat dengan tanggal/jam asli hanya Supervisor, wajib alasan, tidak boleh sebelum picked_at atau di masa depan. gateout_at dipakai billing, gateout_recorded_at menyimpan waktu input.
- Generate/preview diblokir per pelanggan/periode jika ada pick belum gate-out, termasuk jalur strict:false. Generate memegang lock customer yang sama dengan mutasi stok. Bila sudah ada tagihan sewa yang terdampak, waktu keluar tetap disimpan dan pick diberi penanda review; nominal/status invoice lama tidak disentuh. Generate berikutnya menunggu Supervisor membuka invoice terkait dan mencatat hasil tinjauan/referensi koreksi. Actor, waktu dan catatan review diaudit.
- Backup dibuat sebelum migration production. Empat migration berhasil pada PostgreSQL QA dan server lokal. Tidak ada pemetaan koordinat nyata atau pengisian tanggal keluar A-0003 pada data live: keduanya memerlukan fakta operasional yang diperiksa petugas. Pengujian perubahan data menggunakan PostgreSQL QA terpisah.
- Validasi: 53 tes penerimaan lulus (188 assertion), mencakup kasus A-0003 keluar 26 September: tagihan harian berhenti pada 26 September dan tidak berlanjut ke Oktober. Batch sebelumnya 64 tes terkait lulus (458 assertion). Suite lengkap menghasilkan 1.128 lulus/1 ekspektasi preview lama gagal/18 tes MySQL dilewati/4 warning probe server; ekspektasi tersebut disesuaikan agar preview diblokir sebelum gate-out dan kasusnya lulus dalam batch penerimaan. Tes lama sticky action juga diselaraskan dengan drawer. Tidak menjumlahkan assertion batch yang overlap.
- Browser PostgreSQL QA: 12 pemeriksaan alur berhasil, termasuk generator grid, level dua cage, larangan memindahkan cage bawah, perpindahan cage teratas, waktu keluar A-0003 dengan review invoice lama, desktop/mobile 390/320 px, akses forklift, pemetaan dari drawer, barcode lama dan pencatatan hasil review. Tidak ada pageerror/overflow. Tes dua proses PostgreSQL, pelanggan berbeda dan satu titik kapasitas satu: satu tersimpan pada level 1, satu ditolak location-full; tidak melebihi kapasitas. Build Vite, tiga suite frontend, Pint dan diff-check lulus. Bukti lokal: /tmp/cold-client-revisions/.

### Revisi layout halaman scan — 19 Oktober 2026

- Konfirmasi Peletakan, Konfirmasi Pengambilan, dan Konfirmasi Keluar Gudang memakai layout bersama: lebar antrean desktop dibatasi 352 px, panel tugas berdiri sendiri, dan pada tablet/HP tugas tampil sebelum antrean yang dapat dibuka-tutup.
- Grid/input dibatasi lebar layar, tombol mobile tersusun penuh, satuan dus/kg dan jam antrean tidak pecah baris. Form waktu keluar memiliki kelompok tombol yang responsif. Peringatan dan tinjauan tagihan tetap tersedia di bawah area kerja scan.
- Fokus scanner tetap otomatis dengan preventScroll agar halaman tidak melompat. Tidak mengubah metode scan, aturan konfirmasi, stok, billing, atau skema database.
- Validasi: build Vite dan tes lifecycle scanner lulus; browser QA memeriksa 3 halaman pada lebar 320/390/1440 px (9 kombinasi), membuka pilihan lokasi, konfirmasi jumlah, dan form waktu keluar tanpa menyimpan mutasi stok. Tidak ada pageerror atau panel/input terpotong. Lebar 1024 px juga diperiksa pada iterasi layout sebelumnya. Bukti: /tmp/cold-scan-layout/.
- Build dan cache Blade server diperbarui; URL publik merespons HTTP 200. Belum commit/push.

### Revisi akses Admin tahap 1 — 19 Oktober 2026

- Hak hapus seluruh akun oleh Admin dicabut di UserPolicy; daftar Users/Log Aktivitas tetap dapat dibaca. Supervisor tetap mengelola akun dan tidak dapat menghapus dirinya sendiri.
- Penerbitan Draft → Terbit hanya Supervisor. Opsi status Draft untuk Admin dikunci; validasi transisi saat penyimpanan tetap menolak status yang tidak berhak. Generate Draft oleh Admin tetap berjalan.
- Baris tagihan menjadi baca-saja untuk Admin: tambah/edit/hapus/bulk termasuk tarif dan nominal hanya Supervisor pada Draft. InvoiceLinePolicy dan pemeriksaan status terbaru melindungi request langsung serta form yang terbuka sebelum invoice diterbitkan. Perhitungan otomatis saat generate tidak dibatasi policy pengeditan manual.
- Fokus tahap ini hanya rekomendasi 1. Hak pelunasan, diskon/PPN, backdate, sesi/PIN PDA dan laporan kendala belum diubah.
- Validasi: 44 tes fitur terkait lulus (491 assertion), mencakup aksi langsung, status palsu, generate Draft Admin, proteksi akun, akses Supervisor dan penguncian invoice. Pint dan diff-check lulus. Tidak ada perubahan skema/database atau aset frontend; cache Blade server diperbarui. Belum commit/push.

### Revisi akses waktu keluar tahap 2 — 19 Oktober 2026

- Admin dan Supervisor dapat membuka Catat Waktu Keluar di Konfirmasi Keluar Gudang untuk pengambilan yang belum dikonfirmasi keluar. Gate tetap hanya mengonfirmasi waktu sekarang; Forklift tidak mendapat akses pencatatan waktu keluar.
- Form dan layanan backend memakai izin canRecordActualGateOut yang sama. Alasan 5–1000 karakter wajib; waktu sebelum pengambilan/di masa depan ditolak. Tanggal/jam asli, waktu pencatatan, petugas dan alasan tetap disimpan terpisah; activity log tetap mencatat pelaku.
- Peninjauan invoice lama tetap khusus Supervisor dan nominal invoice tidak ditimpa otomatis. Tidak mengubah data transaksi live, skema database, atau alur PDA.
- Validasi: 13 tes PendingGateOutBillingTest lulus (58 assertion), termasuk input Admin, alasan kosong/whitespace, tanggal tidak sah, request backdate Gate/Forklift, konfirmasi sekarang Gate, idempotensi dan pengaman billing. Pint/diff-check lulus. Cache Blade server diperbarui. Belum commit/push.

### Revisi sesi shift PDA tahap 3 — 19 Oktober 2026

- Sesi akun Forklift aktif menggunakan jendela idle 16 jam (PDA_SESSION_LIFETIME=960); Admin/Supervisor/Gate tetap SESSION_LIFETIME=120. Driver database memakai PdaDatabaseSessionHandler agar cookie, pembacaan sesi dan garbage collection konsisten per role. Pembersihan dari request biasa tidak menghapus sesi PDA yang masih valid. Logout, penonaktifan dan perubahan role tetap berlaku.
- Jam monotonic PDA mengikuti jendela server (default 16 jam). Tidak mengubah jam perangkat. Reload offline tetap membutuhkan penyelarasan online sebelum membuat pengambilan baru; snapshot/antrean lama tetap terbaca.
- Login kembali dari PDA menyimpan tujuan workspace tetap, memakai login Filament yang sama, dan kembali ke Mode PDA. Antrean IndexedDB tidak dihapus pada 401/419 dan hanya tersinkron oleh akun pemilik awal. Tidak menambah PIN atau alur pergantian operator.
- Validasi: 27 tes fitur sesi/PDA/status akun lulus (151 assertion); tes JS jam/antrean, Pint, diff-check dan build Vite lulus. Browser PostgreSQL QA memakai dua tugas dummy: cookie Forklift 16 jam; antrean terkirim setelah last_activity sesi dimundurkan 8 jam; sesi yang dimundurkan 17 jam meminta login ulang, mempertahankan antrean lalu kembali ke PDA dan menyinkronkan otomatis dengan akun sama. Kedua tugas menghasilkan tepat satu movement keluar dan actor asli; tidak ada pageerror. Bukti: /tmp/cold-pda-shift-browser.log dan /tmp/cold-pda-shift-result.png.
- Tidak ada migration atau mutasi transaksi production. Cache config/rute/view server diperbarui; konfigurasi aktif standard=120/PDA=960 dengan handler baru, rute login PDA terdaftar, URL publik HTTP 200. Belum commit/push.

### Revisi operator dan laporan kendala PDA tahap 4–5 — 19 Oktober 2026

- Supervisor mengatur PIN personal 6 digit pada Users untuk akun Forklift. PIN disimpan sebagai hash, tidak diserialisasikan/di-flash, dan tidak ada PIN production default. Login PIN memakai username, akun aktif, pembatasan 5 percobaan per akun/IP/menit serta batas rute 60/IP/menit; password tetap tersedia. Login mempertahankan sesi shift tahap 3.
- Mode PDA menampilkan operator dan Ganti Operator. Pergantian harus online, tanpa form terbuka, tanpa antrean lokal, dan tanpa tugas yang masih dikunci pada operator/perangkat tersebut. Server logout/rotasi sesi lalu kembali ke login PIN. Event menyimpan user_id; pengguna baru tidak bisa mengirim kiriman pengguna lama, termasuk snapshot yang hilang. Snapshot dibersihkan sesudah handover, antrean tidak dihapus.
- Lapor Kendala memakai claim dan antrean offline yang sama, alasan 5–1000 karakter serta pernyataan barang belum diambil. Waktu UTC browser dinormalisasi ke zona aplikasi. Laporan menyimpan ID event/payload tetap, operator, perangkat, cage/order saat kejadian dan waktu; receipt tetap dapat dikirim ulang setelah pick terselesaikan dihapus saat regenerasi. Laporan tidak mengurangi stok.
- Sesudah laporan diterima, claim dilepas dan tugas ditahan. Admin/Supervisor meninjau Kendala PDA pada tabel/kartu Pick List, memilih Ganti Cage atau Selesaikan Kendala dengan catatan. Forklift tetap tidak dapat override/menyelesaikan laporan. Regenerasi tidak menghapus kendala belum selesai. Log aktivitas memuat laporan dan penanganan.
- Backup production sebelum schema: /tmp/cold-pda-operator-before-20261019-211737.dump (0600). Dua migration menambah users.pda_pin nullable dan pick_issues; berhasil di production serta PostgreSQL QA. Tidak mengisi PIN atau mengubah transaksi production.
- Validasi: 148 tes fitur terkait lulus (868 assertion), mencakup sesi, akun, laporan, FIFO/override dan partial pick. Tambahan pemeriksaan normalisasi waktu UTC lulus dalam 10 tes operator (98 assertion); tes rate limit terfokus lulus (13 assertion). Tes JS antrean/jam/identitas, Pint, diff-check dan build Vite lulus. Browser QA gabungan membuktikan PIN personal, penolakan pergantian saat tugas/kiriman tersisa, laporan offline, pemulihan antrean setelah sesi dimundurkan 17 jam dan login PIN akun sama, pergantian operator, penolakan replay operator lain, serta override Admin yang menyelesaikan laporan tanpa movement stok. Kartu mobile Admin menampilkan laporan tanpa overflow. Tidak ada pageerror. Bukti: /tmp/cold-pda-operator-browser-final.log dan /tmp/cold-pda-operator-admin-browser.log.
- Poin 3–5 disatukan untuk commit sesuai permintaan pemilik. Cache config/rute/view server diperbarui; login utama dan login PIN publik HTTP 200. PIN operator production perlu diisi Supervisor melalui Pengaturan → Users. Belum push.

### Peta Kamar 3D — 20 Oktober 2026

- Peta Kamar memakai viewer Three.js yang dimuat hanya pada halaman peta, dengan kontrol putar, zoom, reset, layar penuh, dan pilihan 2D. Render berjalan saat tampilan berubah, tanpa loop animasi terus-menerus; geometry/material/texture dan kontrol dilepas saat navigasi Livewire.
- Bentuk enam kamar, ante room, dan loading dock mengikuti denah lantai 1 yang diberikan pengguna (132 × 42 m relatif). Tinggi bangunan dan ukuran cage skematis. Nomor kamar 1–6/1K–6K dikenali secara eksplisit. Kode kamar lain ditampilkan terpisah, tidak ditebak hubungannya dengan denah.
- Lokasi, status, kapasitas, jumlah cage dan level tumpukan berasal dari database. Maksimum 12 cage ditampilkan per tumpukan untuk pratinjau; seluruh identitas cage tersedia pada drawer. Tidak menyisipkan harga ke payload untuk Forklift. Pemilihan lokasi tersedia lewat raycast 3D, grid 2D, dan daftar lokasi yang dapat digunakan dengan keyboard.
- Data produksi masih memakai kamar A, B, TEST dan lokasi lama tanpa koordinat: tetap tersedia dalam daftar/detail. Bentuk denah tidak otomatis diisi cage dummy. Memerlukan pemetaan kamar dan koordinat fisik sebelum posisi cage nyata dapat ditampilkan pada enam kamar tersebut. Fixture cage 3D hanya dibuat di database QA terpisah.
- Verifikasi: 11 feature tests / 49 assertions lulus; build Vite lulus; uji browser desktop dan HP 390px lulus untuk enam kamar, koordinat, tumpukan nyata, pemilihan langsung 3D, drawer, mode 2D, status blocked, dan navigasi Livewire tanpa renderer ganda maupun page error. Pemeriksaan posisi grid/pengecualian koordinat lama lulus.
- Cek tambahan browser: layar 320px tanpa overflow, refresh Livewire mempertahankan pilihan kamar/viewer, serta fallback otomatis saat WebGL tidak tersedia tetap dapat membuka drawer cage; semua lulus tanpa page error.

### Pemetaan data lokasi ke denah — 20 Oktober 2026

- Atas arahan pengguna, alias A → Kamar 1, B → Kamar 2, C → Kamar 3 dikenali viewer. Data TEST diganti C. Lokasi lama A/B diberi koordinat simulasi berurutan di baris 01; koordinat yang sudah ada dipertahankan. Kode baru A/B/C–baris–kolom, barcode sebelumnya tersimpan di legacy_kode. Identitas lokasi, relasi cage, level cage, kapasitas, status, dan stok tetap.
- Command `php artisan locations:map-existing-rooms` memberi pratinjau; `--apply` menerapkan atomik, idempotent, menolak bentrok koordinat/barcode, dan mencatat location.map. Tidak memetakan kamar lain secara otomatis.
- Diterapkan ke database lokal setelah backup `/tmp/cold-room-mapping-before-20261020-114412.dump`: 13 lokasi diperbarui, satu lokasi A sudah terpetakan. Hasil 14/14 berkoordinat: A=5, B=5, C=4. Hash seluruh record cages sebelum/sesudah sama. Ini menggantikan catatan sebelumnya tentang data A/B/TEST yang belum bisa ditempatkan pada denah.
- Verifikasi: 13 feature tests/63 assertions lulus termasuk barcode lama, idempotensi, rollback bentrok dan cage/stok tidak berubah; uji alias dan build Vite lulus.
- Deploy selesai (HTTP 200). Browser publik memverifikasi seluruh 14 lokasi tampil pada peta, pilihan A/B/C memberi 5/5/4 lokasi di Kamar 1/2/3, tidak ada peringatan koordinat hilang, drawer dapat dibuka, dan tidak ada page error. Sesi verifikasi sementara telah dibersihkan.

### Kejelasan visual Peta Kamar — 20 Oktober 2026

- Petak kosong memakai warna biru abu, garis tepi tegas dan motif garis putus-putus; legendanya memakai kotak dengan garis yang sama. Lokasi terisi tetap memperlihatkan cage dan warna status aktual.
- Kode lokasi menjadi label yang bisa diklik pada 3D. Pada overview HP label disembunyikan agar tidak sesak; tombol ringkasan kamar dan petunjuk mengarahkan pengguna untuk memilih kamar agar kode terlihat. Label yang berdekatan diatur dengan jarak dan garis penunjuk ke titik asal.
- Ringkasan menunjukkan total lokasi, terisi, dan kosong sesuai kamar aktif. Tombol kamar memuat angka yang sama per kamar. Kamar tanpa data sekarang bertuliskan Belum ada lokasi, dibedakan dari koordinat yang belum diisi.
- Sidebar detail dan drawer memakai istilah urutan tumpukan serta penjelasan Tumpukan 1 / Level 1 berada di lantai. Data lokasi/cage dan aturan operasional tidak diubah.
- Build Vite dan 13 feature tests / 63 assertions lulus. Uji browser QA memeriksa label yang dapat diklik, lokasi kosong, ringkasan aktual, penjelasan tumpukan, drawer dan mode 2D.
- Uji akhir browser pada 320px lulus: label tidak saling beririsan, tidak ada overflow horizontal atau page error. Lokasi kosong dan terisi tetap dapat dipilih lewat label.

### Awalan nomor lokasi dan penghapusan lokasi Kamar 4 — 20 Oktober 2026

- Atas instruksi pengguna, kamar A/B/C menjadi 1/2/3 dan kode mengikuti format angka murni `1-01-01`, `2-01-01`, `3-01-01`, konsisten dengan lokasi `4-01-01` yang dibuat pengguna. Nomor ID, koordinat, kapasitas dan status lokasi bertahan.
- Command `locations:number-rooms --delete-room-four` menyediakan pratinjau; `--apply` menerapkan perubahan atomik. Menghapus lokasi kamar 4/4K hanya jika tidak direferensikan cage apa pun (termasuk historis) maupun riwayat perpindahan, menolak bentrok kode, serta mencatat log perubahan/penghapusan.
- Barcode paling lama tetap di legacy_kode; `Location::findByBarcode` dan Scan Putaway juga mengenali kode antara A/B/C–baris–kolom setelah penomoran. Contoh A-L1, A-01-01, 1-01-01 menunjuk ID yang sama. TEST-01-01, C-01-01, 3-01-01 juga tetap dikenali.
- Database produksi dibackup ke `/tmp/cold-number-rooms-before-20261020-121654.dump`, kemudian 14 lokasi dinomori dan 16 lokasi kosong Kamar 4 (ID 75–90) dihapus. Hasil kamar 1=5, 2=5, 3=4, tanpa koordinat kosong. Hash seluruh record cages sebelum/sesudah sama. Bangun kamar 4 tetap menjadi bagian denah dengan keterangan belum ada lokasi.
- 15 feature tests / 80 assertions lulus, termasuk kompatibilitas barcode, idempotensi, cage tidak berubah, dan penolakan penghapusan lokasi dengan cage historis. Tidak perlu build ulang frontend karena perubahan hanya PHP/data.

### Hapus daftar lokasi di bawah peta — 20 Oktober 2026

- Section Daftar lokasi dihapus atas permintaan pengguna. Pemilihan lokasi melalui kode/petak peta 3D atau grid 2D; drawer detail tetap tersedia. JS dan CSS khusus daftar serta petunjuk yang merujuk daftar dibersihkan. Tidak mengubah data maupun aturan operasional.
- Build Vite dan pemeriksaan syntax/diff lulus.
- Browser QA lulus: section daftar tidak ada, label lokasi 3D dapat dipilih, drawer dan mode 2D tetap bekerja, serta tampilan 320px tanpa overflow/page error.

### Tab desktop Peta Kamar dan Pindah Lokasi — 20 Oktober 2026

- Kedua halaman memakai modifier navigasi khusus yang melepas batas lebar lama 44rem pada desktop ≥1024px. Baris tab menggunakan seluruh lebar konten, label tetap lengkap, dan dapat membungkus jika ruang desktop lebih sempit sehingga tidak memotong Pindah Lokasi atau memerlukan scroll horizontal.
- Perilaku tab HP dan halaman lain tetap memakai gaya sebelumnya. Build Vite dan diff check lulus.
- Browser QA lulus pada kedua halaman: 1440px (nav 1260px) dan 1024px (nav 844px) menampilkan semua tab satu baris penuh, tanpa overflow/tab terpotong. Pada 390px perilaku scroll tab lama tetap bekerja tanpa overflow halaman.
- Koreksi arahan pengguna: tab desktop tidak dibagi rata atau direntangkan. Item memakai `flex: 0 0 auto`, mengikuti panjang teks dengan jarak normal seperti tab Inbound lainnya; container tetap tidak dibatasi 44rem agar judul terakhir tidak terpotong.

### Drag peta dan visual isometrik berwarna — 20 Oktober 2026

- Acuan visual dari video pengguna: gaya isometrik cerah dengan dinding tegas, lantai terang, warna aksen dan bayangan. Enam kamar memakai warna lantai berbeda, dinding biru teal, aksen area loading kuning, tepi geometri membulat, pencahayaan hangat serta pepohonan dekoratif sesuai denah. Warna petak tetap mengikuti status stok, bukan warna kamar; bentuk dan data cage tidak diubah.
- Klik kiri tahan/geser melakukan pan mengikuti arah mouse pada bidang layar. Klik kanan tahan melakukan rotasi, scroll/cubit untuk zoom; satu jari pada layar sentuh melakukan pan. Gesture drag tidak membuka detail lokasi; klik singkat tetap memilih. Petunjuk dan cursor mengikuti perilaku baru.
- Damping memberi perlambatan halus dan mengikuti preferensi reduced motion. Render dilanjutkan hanya selama kontrol berubah lalu berhenti saat diam; reset membuang sisa inertia supaya kembali tepat. Build dan diff/syntax checks lulus.
- Browser QA lulus: drag kiri mengubah proyeksi titik ke kanan/bawah mengikuti pointer tanpa mengubah azimuth/polar dan tanpa memilih lokasi; drag kanan mengubah sudut; damping selesai dan frame render kembali berhenti. Drawer cage, binding pan satu jari, viewport 390px tanpa overflow, serta navigasi ulang dengan satu renderer dan tanpa page error lulus. Warna lantai dipertegas setelah tinjauan visual dan petunjuk HP disingkat.

### Sudut awal peta menghadap depan — 20 Oktober 2026

- Sudut kamera awal/reset berada tepat di depan gudang (offset X=0), tetap sedikit dari atas agar lantai dan cage terbaca. Berlaku saat membuka tab, memilih kamar dan reset; tidak menambah rotasi otomatis atau timer idle. Kontrol pan/rotasi manual tetap sama.

### Data demo tumpukan tiga level — 20 Oktober 2026

- Permintaan pengguna: contoh data untuk memperlihatkan bentuk cage sesuai level. `RoomMapLevelDemoSeeder` menambah customer/SKU/palet berpenanda DEMO, satu inbound demo, satu lokasi baru di Kamar 1 berkapasitas 3, serta 3 cage melalui CreateInboundCage dan FloorLocationService (termasuk ledger IN dan audit). Level ditentukan layanan normal, tidak diisi paksa pada renderer.
- Seeder idempotent memakai ASN `DEMO-PETA-LEVEL`, tidak mengubah kapasitas/isi lokasi lama. Lulus pada database QA: level [1,2,3], satu lokasi, pengulangan tidak menambah duplikat dan hash cage lama tetap sama.
- Diterapkan ke database website setelah backup `/tmp/cold-level-demo-before-20261020-133222.dump`: lokasi `1-02-01`, Z-0001 pada Level 1, Z-0002 pada Level 2, Z-0003 pada Level 3. Customer `DEMO-PETA`, SKU `DEMO-LEVEL`, masing-masing 10 dus/100 kg; jumlah cage lama tidak berubah. Tidak mengubah tarif atau invoice. Data langsung tersedia tanpa build/deploy ulang.
- Browser publik lulus: lokasi 1-02-01 memiliki tiga instance cage dengan posisi Y berbeda, panel mengurutkan Tumpukan 3→2→1 dan drawer menampilkan ketiga identitas cage. Tidak ada page error; sesi verifikasi sementara telah dibersihkan.

### Hapus tombol ringkasan per kamar — 20 Oktober 2026

- Tombol kartu Kamar 1/2/3 di atas peta dihapus sesuai permintaan pengguna karena pemilihan kamar sudah tersedia melalui dropdown. Markup, pembentuk tombol di JS, dan CSS khusus tombol dibersihkan. Ringkasan total lokasi aktif tetap ada.

### Legenda di bawah Detail Lokasi — 20 Oktober 2026

- Legenda status beserta petunjuk/keterangan dipindahkan dari bawah kanvas ke kartu terpisah tepat di bawah Detail Lokasi dalam kolom samping. Pada HP urutannya tetap peta → detail → legenda. Tidak mengubah fungsi peta atau data.

### Rangka cage, highlight pilihan dan fokus kamera — 20 Oktober 2026

- Cage memakai geometri rangka besi dengan kaki, alas palet, tiang sudut dan panel kawat tiga dimensi; isi berwarna status dibuat terpisah. Geometri digabung dan instancing tetap dipakai, tanpa aset eksternal maupun perubahan data stok/level.
- Lokasi terpilih ditandai bracket lantai dan outline volume tumpukan; rangka cage berubah hijau, label dan kartu Detail Lokasi mendapat penegasan yang sama. Warna isi/petak tetap menunjukkan status lokasi. Pilihan di grid 2D juga diberi outline.
- Memilih kamar memfokuskan kamera ke titik-titik lokasi yang tersedia. Klik lokasi di overview membuka kamar terkait dan mendekat ke cage dengan transisi 300ms; label bangunan disembunyikan selama fokus lokasi agar tidak menutup cage. Reset tetap menghadap depan. Gesture pengguna membatalkan transisi, preferensi reduced motion dihormati, dan polling data tidak menggerakkan kamera.
- Build, syntax dan diff checks lulus. Browser QA desktop/390px lulus: sudut depan, zoom kamar/lokasi, geometri rangka/kaki, tiga instance cage pada ketinggian berbeda, highlight terhubung, refresh kamera stabil, drawer, reset depan, pemilihan 2D, tanpa overflow/page error. Screenshot `/tmp/cold-room-cage-focus.png` dan `/tmp/cold-room-cage-mobile.png`.

### Label peta tidak menutupi cage — 20 Oktober 2026

- Label menampilkan kode ringkas; status muncul pada lokasi terpilih/fokus keyboard, tooltip native dan Detail Lokasi. Posisi callout memperhitungkan proyeksi volume cage, nama kamar, petunjuk kontrol dan label lainnya. Pilihan/fokus keyboard diprioritaskan, garis penunjuk berakhir di tepi label, dan batas viewport dijaga.
- Jika area terlalu padat, kode diringkas/disembunyikan dengan petunjuk memperbesar peta; petak lokasi tetap dapat dipilih. Overview HP tetap mengarahkan pengguna memilih kamar melalui dropdown. Tidak mengubah data, model cage, jalur gudang maupun halaman Pindah Lokasi.
- Build/syntax/diff lulus. Verifikasi helper mencakup batas 320px, cage/control avoidance, label berdekatan dan area tanpa ruang. Browser QA desktop/320px/rotasi kamera/fokus keyboard lulus tanpa label menutupi geometri cage aktual, kontrol, label lain, atau keluar viewport; drawer dan grid 2D tetap berjalan tanpa page error. Screenshot `/tmp/cold-room-labels-desktop.png`, `/tmp/cold-room-labels-mobile.png`.

### Bentuk wadah mengikuti Jenis Palet — 20 Oktober 2026

- Payload peta mengambil Jenis Palet dari Cage Asset permanen setiap cage (bukan menebak dari kode asset atau jenis pada siklus stok). Pallet Kayu Standar tampil sebagai papan/rangka cokelat, Pallet Plastik Food Grade sebagai dek plastik berkaki abu-abu kebiruan, dan cage besi/demo sebagai jeruji perak. Nama jenis yang belum dikenali memakai model netral; tidak ada perubahan data produksi/skema.
- Instancing dikelompokkan berdasarkan bentuk material. Muatan dibuat netral dan skematis; warna petak tetap khusus status lokasi. Sorotan pilihan memakai outline/bracket hijau tanpa mengganti warna material. Detail tumpukan dan drawer menampilkan kode asset serta Jenis Palet aktual. Legenda menjelaskan material dan warna skematis.
- Pengujian workflow lokasi lulus 16 tes/83 assertion, termasuk jenis asset per level, tipe siklus stok yang berbeda, fallback netral dan payload tanpa harga. Build lulus. Browser QA memverifikasi tiga bentuk/material berbeda, level aktual, desktop/390px, drawer dan 2D tanpa page error. Screenshot `/tmp/cold-room-types-desktop.png` dan `/tmp/cold-room-types-mobile.png`.

### Ringkas label level di Detail Lokasi — 20 Oktober 2026

- Pratinjau tumpukan pada kartu Detail Lokasi hanya menampilkan `Level 1`, `Level 2`, dan seterusnya. Kode asset/nama Jenis Palet serta paragraf penjelasan bawah dihapus dari pratinjau; informasi lengkap tetap tersedia di drawer detail. Urutan level tetap dari atas ke bawah.

### Klik cage per level membuka drawer khusus — 20 Oktober 2026

- Instance rangka dan muatan 3D membawa ID siklus cage sehingga klik memilih cage pada level yang benar, lalu membuka drawer khusus. Tombol ringkas `Level N` juga membuka cage yang bersangkutan untuk cage bawah yang tertutup, keyboard, HP dan mode 2D. Klik label/petak tetap memilih lokasi; tombol Lihat Detail Cage tetap membuka seluruh isi lokasi. Drag/pinch tetap dibedakan dari klik.
- Drawer satu cage berisi kode asset, lokasi/level aktual, Jenis Palet, status, pelanggan, produk, lot, sisa stok, tanggal masuk dan expiry tanpa tarif/tagihan. Server memvalidasi hak akses serta hubungan cage dengan lokasi yang masih ditempatinya; cage yang sudah berpindah tidak dibuka berdasarkan level lama. Tidak mengubah data stok atau alur Pindah Lokasi.
- Workflow lokasi lulus 18 tes/94 assertion. Syntax/build/diff lulus. Browser QA memverifikasi klik fisik cage atas, tombol cage bawah, pergantian drawer cage/lokasi, drag tanpa membuka drawer, sentuhan HP 390px serta mode 2D tanpa overflow/page error.

### Pencarian kode cage/lokasi pada Peta Kamar — 20 Oktober 2026

- Kolom Cari cage atau lokasi mencari seluruh kamar dari payload peta yang sudah dimuat, tanpa request tambahan saat mengetik. Kode parsial dan huruf besar/kecil didukung; kode persis diprioritaskan, maksimal 8 hasil dengan petunjuk mempersempit pencarian. Mencakup lokasi kosong dan cage yang sedang menempati lokasi, bukan histori cage keluar.
- Pilih lokasi membuka kamar terkait lalu memfokuskan dan menyorot petaknya. Pilih cage melakukan hal yang sama sekaligus membuka drawer cage aktual melalui validasi server yang sudah ada. Mendukung 3D, mode 2D, sentuhan HP, Enter, navigasi panah, Escape, hapus pencarian dan hasil kosong. Polling memperbarui hasil yang masih terbuka.
- Pemeriksaan helper lulus untuk ranking kode persis, normalisasi huruf/spasi, level cage, lokasi kosong lintas kamar, query kosong dan tidak ditemukan. Build/syntax/diff lulus. Browser QA desktop/390px lulus: pemilihan lokasi/cage lintas kamar, keyboard, hasil kosong, Escape/clear, sentuhan HP dan mode 2D tanpa overflow/page error. Screenshot `/tmp/cold-room-search-mobile.png`.

### Sorotan per cage, transisi pilihan dan kedalaman tumpukan — 20 Oktober 2026

- Cage yang dipilih dari klik model, pencarian atau tombol Level mendapatkan outline hijau khusus pada level aktual, bukan seluruh volume tumpukan. Tombol level aktif ditandai hijau/aria-pressed; warna material tetap dipertahankan. Pilihan lokasi tetap mempunyai bracket lantai dan outline keseluruhan; memilih detail lokasi mengembalikan sorotan lokasi.
- Outline, posisi bracket dan ukurannya bertransisi 220ms dengan easing; pilihan pertama fade-in. Animasi hanya merender sampai selesai dan menghormati prefers-reduced-motion. Polling mempertahankan cage terpilih berdasarkan ID, lalu menghapus pilihan cage jika sudah tidak ada di lokasi tersebut.
- Skala vertikal model diatur agar antarlevel mempunyai pemisah visual tipis, cage dasar tetap di lantai dan nomor level tetap aktual. Bayangan kontak memakai satu batch instancing; pencahayaan ambient/directional diseimbangkan, area shadow difokuskan ke kamar aktif dengan resolusi tetap 1024 agar detail jeruji/kaki lebih jelas tanpa menaikkan ukuran shadow map.
- Build/syntax/diff lulus. Browser QA desktop/390px memverifikasi outline tepat pada pusat/tinggi cage Level 1/2/3, tombol aktif, transisi cage/lokasi, jarak antarlevel, contact shadow, polling, reduced motion, renderer berhenti saat diam, drawer, sentuhan HP dan mode 2D tanpa overflow/page error. Screenshot `/tmp/cold-room-polish-desktop.png` dan `/tmp/cold-room-polish-mobile.png`.

### Tembok lebih tinggi dan permukaan objek lebih halus — 20 Oktober 2026

- Tembok belakang/samping dinaikkan secara skematis dari 2,3 menjadi 5,6 unit; trim dan label kamar mengikuti tinggi baru. Sisi depan/kanan memakai cutaway 1,2 unit agar isi kamar tetap terlihat pada sudut awal.
- Bevel arsitektur diperhalus menjadi 3 segmen. Rangka cage/palet memakai bevel kecil dengan normal melengkung, tetap digabung dan di-instancing per jenis. Roughness/metalness disesuaikan untuk hasil material yang lebih lembut. Tekstur petak dinaikkan dari 128px menjadi 512px dengan anisotropic filtering sesuai kemampuan GPU (maksimal 8).
- Build/syntax/diff lulus. Browser QA desktop/390px memverifikasi 12 tembok tinggi di 6 kamar, tekstur 512px, geometri bevel, klik cage 3D tetap membuka drawer yang tepat, renderer berhenti saat diam dan mode 2D berjalan tanpa overflow/page error. Tampilan overview dan detail diperiksa melalui `/tmp/cold-room-walls-overview.png`, `/tmp/cold-room-walls-detail.png` dan `/tmp/cold-room-walls-mobile.png`.

### Denah 2D tampak atas sesuai mockup — 20 Oktober 2026

- Grid daftar diganti denah SVG enam kamar memakai footprint PLAN yang sama dengan 3D, beserta Ante Room/Loading Dock. Petak memakai baris–kolom aktual, kode lokasi, jumlah/kapasitas serta warna status. Ruang nama kamar disisihkan dari petak agar label tidak bertabrakan; font judul tetap proporsional terhadap viewport. Tidak menambahkan posisi pintu atau jalur fisik yang belum dikonfirmasi.
- Pilih kamar melalui dropdown/nama kamar untuk fokus. Petak bisa diklik atau dipilih dengan keyboard untuk detail lokasi dan level cage. Pencarian lintas kamar membuka denah kamar terkait dan drawer cage yang sudah ada. Refresh data mempertahankan viewBox/zoom selama kamar tidak berubah.
- Toolbar zoom/reset/fullscreen bekerja pada kedua mode. Denah mendukung drag, scroll dan pinch dua jari, membedakan drag/pinch dari klik, serta tetap berfungsi saat WebGL tidak tersedia. Observer/listener dibersihkan saat navigasi. Keterangan khusus model 3D disembunyikan di mode 2D.
- Build/syntax/diff lulus. Browser QA desktop/390px lulus untuk enam kamar, petak aktual, detail cage, zoom/reset/pan, pencarian lintas kamar, polling, pergantian 2D–3D, tap dan keyboard tanpa overflow/page error. Browser tambahan dengan WebGL dinonaktifkan lulus fallback 2D, font judul, pinch dua jari sungguhan melalui CDP tanpa salah pilih, dan keyboard. Screenshot akhir `/tmp/cold-room-2d-final-overview.png`, `/tmp/cold-room-2d-final-room.png`, `/tmp/cold-room-2d-final-mobile.png`.

### Mode 2D kartu kamar dan matriks lokasi — 20 Oktober 2026

- Atas permintaan pengguna, denah bangunan pada 2D diganti overview kartu kamar. Setiap kartu menampilkan jumlah lokasi/cage, pratinjau status dan bar persentase lokasi terisi. Kamar fisik 1–6 tetap tersedia, dan chamber tambahan pada data tetap dapat diakses tanpa disembunyikan.
- Pilih kamar membuka matriks dengan header baris/kolom aktual. Petak menampilkan status, kode, jumlah/kapasitas, bar kapasitas dan indikator jumlah level dengan kedalaman visual ringan. Kombinasi baris–kolom yang belum menjadi lokasi ditampilkan berbeda dari lokasi kosong. Ada tombol Semua kamar dan empty state untuk kamar tanpa lokasi/koordinat.
- Pencarian, pilihan level dan drawer tetap terhubung. Kontrol +/- mengubah ukuran petak/kartu, reset mengembalikan ukuran dan scroll; matriks bisa digeser di layar kecil. Pemilihan, ukuran dan scroll dipertahankan saat refresh data, listener dibersihkan saat navigasi. Keterangan denah/objek 3D disembunyikan pada 2D; tampilan 3D tetap memakai implementasi yang ada.
- Build/syntax/diff lulus. Browser QA desktop/390px lulus untuk kartu/angka okupansi aktual, matriks koordinat dan slot tanpa lokasi, indikator stok/level, drawer, perubahan ukuran dan reset tanpa kehilangan pilihan, kamar kosong, pencarian lintas kamar, scroll dan tap HP, polling, keyboard, perpindahan 2D–3D tanpa overflow/page error. Screenshot `/tmp/cold-room-cards-desktop.png`, `/tmp/cold-room-matrix-desktop.png`, `/tmp/cold-room-matrix-mobile.png`.

### Selaraskan desain mode 2D dengan project — 20 Oktober 2026

- Aksen khusus per kamar dihapus dari 2D. Kartu memakai token panel/line/brand/selected yang sama dengan project, radius 22px, padding 24px (20px di HP), heading/angka Outfit dan teks Inter. Bar keterisian memakai hijau brand seperti KPI dashboard; pratinjau status tetap berwarna sesuai makna.
- Petak lokasi memakai permukaan netral dan border/radius 18px tanpa bayangan bertingkat. Warna status dibatasi pada badge/dot; petak terpilih memakai mint dan border hijau. Kode memakai JetBrains Mono, ukuran teks dan jarak dirapikan. Tombol Semua kamar memakai kelas tombol Filament gray yang sudah distilisasi project.
- Pesan fallback WebGL pada 2D ditempatkan dalam alur konten agar tidak menutupi judul/kartu. Layout kartu → matriks, koordinat, kapasitas, pencarian, level dan drawer dipertahankan; palet warna model 3D tidak diubah.
- Build/syntax/diff lulus. Browser QA desktop/390px lulus untuk warna aksen seragam, heading Outfit, radius dan permukaan tanpa shadow, badge status berbeda, tombol standar, pilihan petak dan drawer cage, navigasi/tap HP tanpa overflow/page error.

### Kembali ke denah 2D dengan desain project — 20 Oktober 2026

- Pengguna menyampaikan client memilih denah. Overview kartu/matriks diganti kembali SVG tampak atas enam kamar sesuai PLAN, lengkap Ante Room/Loading Dock dan petak menurut koordinat aktual. Struktur bangunan tetap skematis tanpa menambahkan pintu fisik yang belum dikonfirmasi.
- Desain memakai panel netral, latar muted, heading Outfit, teks Inter dan kode JetBrains Mono. Kamar/petak terpilih memakai mint dan border hijau brand; status berupa titik warna dan kapasitas berupa bar hijau sehingga warna kamar tidak kembali beragam. Ukuran dan posisi label mengikuti ukuran petak agar titik, kode dan jumlah tidak bertabrakan.
- Klik petak/nama kamar, pencarian lintas kamar, drawer/level, zoom/reset, pan, pinch dua jari dan keyboard tetap bekerja. ViewBox dipertahankan saat polling; listener/observer dibersihkan saat navigasi. Pesan fallback tetap berada dalam alur konten. Model dan palet 3D dipertahankan.
- Build/syntax/diff lulus. Browser QA desktop/390px lulus untuk denah 6 kamar, panel netral, pemilihan/drawer, zoom/pan/reset, pencarian, polling, tap HP dan pergantian 2D–3D. Browser tanpa WebGL lulus pemeriksaan label tanpa overlap, ukuran judul, pinch dua jari, keyboard dan layout HP tanpa page error/overflow. Screenshot `/tmp/cold-room-plan-final-overview.png`, `/tmp/cold-room-plan-final-room.png`, `/tmp/cold-room-plan-final-mobile.png`.

### Samakan latar denah 2D dengan 3D — 20 Oktober 2026

- Latar area denah 2D memakai `#f2f5fa`, sama dengan clear color dan latar stage peta 3D. Warna permukaan kamar serta status dipertahankan.

### Warna lantai kamar 2D sama dengan 3D — 20 Oktober 2026

- Koreksi maksud pengguna: bukan hanya latar luar, tetapi lantai setiap kamar. Denah memakai ROOM_COLORS yang sama persis dengan model 3D (biru, hijau, ungu, amber, teal, pink untuk kamar 1–6). Font, petak netral, badge status dan border tetap mengikuti desain project. Pemilihan kamar hanya mempertegas border tanpa mengganti warna lantainya.
- Build/syntax/diff lulus. Browser QA memeriksa keenam warna aktual CSS sesuai palet 3D dan memastikan pilihan lokasi tidak mengganti warna lantai; screenshot `/tmp/cold-room-floor-colors.png`.

## [x] Warna teks dan tipografi disamakan dengan Site v14 — 20 Oktober 2026

- Atas permintaan pengguna, font dan warna diukur dari browser pada Site v14 dan dibandingkan dengan render aplikasi server. Judul halaman tetap Outfit 600 (32/40); angka KPI memakai Outfit 500 (32/40, tracking -0.025em), judul kartu Outfit 500 (22/30), judul Analitik 24/32. Label KPI memakai Inter 400 (14/20), keterangan Inter 400 (13/20), dan judul kategori kanban Inter 500 (15/22).
- Warna angka/judul #203735, label #4B6260, dan keterangan #607674 menggantikan warna Slate/status bawaan pada teks netral. Navigasi aktif dan breadcrumb diselaraskan. Warna ikon/badge status serta header tabel putih dipertahankan. Detail pengukuran dicatat di DESIGN_SYSTEM.md.
- Build Vite dan empat suite frontend lulus; 15 tes PHP terkait aset/dashboard/tema/navigasi lulus (94 assertion) pada SQLite in-memory terpisah. Browser memverifikasi delapan KPI pada lebar 1440/390/320 px, termasuk font lokal, warna, ukuran, ketebalan dan tracking; Inbound/Cage juga diperiksa pada 1440/390 px. Tidak ada overflow atau pageerror. Render untuk browser memakai sesi sementara dan transaksi database yang di-rollback; pemeriksaan tidak mengubah transaksi gudang.
- Aset `admin-BaoVoZoR.css` diterapkan ke server port 8100 lewat pembaruan manifest atomik; aset lama tetap tersedia. CSS yang diambil dari URL publik identik SHA-256 dengan hasil build, login HTTP 200, dan pemeriksaan browser diulang menggunakan CSS/font langsung dari origin live. Backup stylesheet/dokumen/manifest sebelum perubahan: `/tmp/kent-typography-backup/`; bukti browser: `/tmp/kent-typography-{reference,before,after-1440,after-390,after-320}.png` dan `/tmp/kent-typography-qa.json`. Tidak ada migrasi database.

## [x] Dataset dummy menyeluruh di database server — 20 Oktober 2026

- Permintaan pengguna: seluruh modul menampilkan data dari database. `ShowcaseSeeder` dan `ShowcaseSeederTest` dibuat melalui generator Artisan. Dataset bersifat tambahan, memakai pelanggan `[DEMO]`/kode `DMO-`, kamar `DMO1`–`DMO3`, jenis palet demo dengan prefix barcode yang belum dipakai, dan tarif khusus demo. Akun/password/PIN/role, pengaturan dan seluruh baris bisnis lama dipertahankan.
- Tersimpan di PostgreSQL live: 6 pelanggan, 24 produk, 48 lokasi, 1 jenis palet, 7 jenis tarif, 30 rate card, 165 aset, 162 siklus cage, 168 inbound, 114 outbound, 108 pick, 30 invoice/396 baris, 48 periode billing, 264 movement stok, 6 perpindahan lokasi, dan 2 laporan kendala PDA (satu diselesaikan). Invoice mencakup lima bulan selesai dan Draft/Terbit/Lunas. Ada stok normal/Hold/Damaged/expired/mendekati expiry, tumpukan penuh/sebagian/kosong/blocked, partial pick, dan antrean pada ketiga layar scan. Tiga pelanggan demo menyisakan gate-out; tiga lainnya mempunyai pratinjau tagihan yang dapat dihitung.
- Putaway, FIFO, partial pick, gate-out, perpindahan lokasi, kendala PDA dan invoice menggunakan service aplikasi. Clock skenario dipulihkan setelah setiap operasi; actor scan/pick tercatat. Satu transaksi dan marker `demo.showcase.v1` mencegah data setengah jadi/duplikasi; PostgreSQL memakai advisory transaction lock. Seeder ulang tidak mereset perubahan petugas pada data demo. Petunjuk ada di README.md.
- Dua tes integrasi lulus / 866 assertion: saldo dus/berat sesuai movement, relasi/status/tagihan dan kapasitas valid, data serta kredensial lama utuh, seeding ulang identik, rollback menyeluruh saat gagal, serta pemulihan clock/auth. QA PostgreSQL memakai restore backup terpisah, memeriksa preservasi data lama dan idempotensi; database QA dibersihkan. Pint dan diff-check lulus.
- Backup terverifikasi sebelum pengisian: `storage/app/private/backups/coldstorage-2026-10-20_132449-WIB.sql.gz`. Pemeriksaan preservasi baris lama juga dilakukan dalam transaksi pengisian live; laporan/hash privat: `storage/app/private/backups/showcase-v1-report.json`. Seluruh 29 halaman utama/laporan dirender HTTP 200 melalui sesi sementara dan transaksi rollback; browser desktop 1440/mobile 390 memverifikasi delapan KPI operasional terisi dan grafik tampil tanpa overflow/pageerror/respons gagal. Bukti di `/tmp/cold-showcase-pages/`, `/tmp/cold-showcase-inspect.json`, dan `/tmp/cold-showcase-dashboard-{1440,390}.png`. URL publik HTTP 200.
- Angka setelah pengisian (termasuk data lama): stok tersimpan 70 cage, okupansi 47,8%, mendekati expiry 12, expired 6, inbound 7 hari 48 dan outbound 42; berat masuk/keluar 9.900/5.400 kg. Pratinjau DMO-04 mempunyai 102 baris. Grafik invoice memakai tanggal terbit akhir bulan; 7 hari terakhir pada tanggal ini memang nol, sedangkan periode 30 hari mempunyai nilai Rp23.234.150. Tanggal invoice tidak dipalsukan atau digeser demi grafik.

## [x] Notifikasi menjadi pop-up di bawah lonceng — 20 Oktober 2026

- Atas permintaan pengguna, view database-notifications Filament dioverride melalui `artisan make:view`. Wadah memakai dropdown native `bottom-end`, mengikuti lonceng dengan Floating UI dan menyesuaikan posisi pada HP. Tidak ada modal/drawer/backdrop notifikasi. Panel maksimal 384 px dengan daftar yang scroll di dalamnya; header, aksi dan pagination tetap terlihat. Aturan radius drawer notifikasi lama dihapus.
- Rendering item, polling, broadcast, sanitasi, tautan unduhan, badge belum dibersihkan, mark-all-as-read dan clear tetap milik komponen Livewire Filament. Trigger adalah tombol dengan aria-controls/expanded; Escape/klik luar menutup panel, tombol tutup mengembalikan fokus. Event navigasi SPA menutup panel. Escape hanya memakai penutupan bawaan Floating UI agar transisi tidak dijalankan dua kali.
- Empat suite frontend/build Vite dan delapan tes notifikasi/badge lulus (23 assertion), termasuk isolasi notifikasi antar pengguna, baca/clear dan empty state. QA browser memakai SQLite terpisah dengan 55 notifikasi: 1440×1000, 1024×768, 390×844, 320×640, dan 1440×520; posisi, scroll, Escape/fokus, klik luar, badge setelah dibaca, tautan/navigasi, clear/empty state lulus tanpa pageerror.
- Aset `admin-DxS4GzOu.css`, view popup dan trigger diterapkan ke server port 8100; cache Blade diperbarui. URL publik HTTP 200; pemeriksaan desktop/mobile diulang dengan CSS/font langsung dari origin live, termasuk tombol tutup/fokus dan tanpa drawer/error browser. Render pemeriksaan live memakai sesi sementara dan transaksi rollback; notifikasi pengguna tidak dibaca/dihapus oleh pengujian. Backup trigger/manifest: `/tmp/cold-popup-backup/`; bukti di `/tmp/cold-popup-*.png` dan `/tmp/cold-popup-{browser,live-browser}.log`.

## Penyederhanaan ringkasan Home — 20 Oktober 2026

- [x] Subjudul menjadi `Ringkasan operasional cold storage.` tanpa akhiran
  rentang waktu. Tombol Analisis stok di header dihapus; filter periode
  dan tombol Buat inbound tetap berjalan.
- [x] Selisih empat KPI menampilkan ikon tren sebelum angka, misalnya
  `↗ +2,205 kg`, tanpa keterangan periode pembanding. Selisih nol tampil
  `0`/`0 kg`; perhitungan tetap mengikuti periode dari database.
- [x] 29 tes dashboard/navigasi lulus (177 assertion), Pint lulus.
  Template diterapkan dan cache view diperbarui. Render live HTTP 200
  diverifikasi di Chromium lebar 1440 dan 390 px: posisi ikon, teks,
  tombol, tanpa overflow atau error browser. Tidak ada perubahan database.

## [x] Kartu Home memakai opsi Grid ringkas — 20 Oktober 2026

- Pengguna memilih mockup pertama. Delapan kartu terpisah dipertahankan;
  padding menjadi 16 px (HP 14 px), radius 16 px, gap kartu 12 px dan
  gap isi 8 px. Angka Outfit 500 berukuran 28/34 (HP 26/32), label
  Inter 13/18 dan keterangan Inter 12/18; warna v14 dipertahankan.
- Sparkline beserta query bucket yang hanya dipakai kartu dihapus dari
  OperationalOverviewWidget. Grafik utama dan filter periode tetap berfungsi.
  Bar okupansi 48 × 4 px berada di samping keterangan. Label stok/status
  diringkas seperti mockup; satuan kg lebih kecil, nol desimal yang tidak
  perlu disembunyikan dan pecahan hingga dua desimal tetap ditampilkan.
  Keterangan selisih 0 kini tetap dirender (filled, bukan pemeriksaan truthy).
- 29 tes dashboard/periode/navigasi lulus (175 assertion), Pint dan build Vite
  serta empat suite frontend lulus. Browser QA dan render baca-saja data live
  diperiksa pada 1440/1024/768/390/320 px: delapan KPI, bar okupansi, font/warna,
  tanpa sparkline, overflow, nilai terpotong atau error browser.
- Tinggi kartu desktop turun dari 184–187 px menjadi 122 px; tinggi area
  delapan kartu turun dari 387 menjadi 256 px (sekitar 34% lebih pendek).
  Aset admin-choKqapo.css dan template sudah diterapkan; cache view diperbarui.
  Hash CSS dari URL publik identik dengan hasil build dan URL aplikasi HTTP 200.
  Tidak ada perubahan database. Backup sebelum deploy: /tmp/cold-compact-grid-backup/.
  Bukti pemeriksaan: /tmp/cold-compact-{stage,live}-qa.json dan tangkapan layar terkait.

## [x] Komposisi Home enam KPI dan grafik gabungan — 20 Oktober 2026

- Sesuai susunan pengguna: enam KPI; Aktivitas Gudang di kiri dan Okupansi
  Kapasitas + Status Invoice di kanan; Status Cage di kiri dan Arus Barang
  di kanan; Perlu Perhatian terakhir. Grafik tren terpisah, Total Invoice,
  tabel stok per pelanggan dan aktivitas terbaru tidak lagi dipasang di Home.
  Komponen/laporan lama tetap tersedia pada modulnya.
- WarehouseActivityChartWidget dan WarehouseSummaryWidget dibuat melalui
  generator Filament; DashboardCompositionTest melalui generator Artisan.
  Aktivitas memakai dua bar order dan dua line cage/pick, tooltip putaway
  dari status sekarang per tanggal masuk. Arus Barang menambah line selisih
  kg per bucket, termasuk nilai negatif, tanpa menyebutnya saldo stok.
  Filter periode native Livewire mengubah kedua grafik; tiga snapshot
  (cage, kapasitas, status invoice) tetap membaca kondisi saat ini.
- Kapasitas slot mengecualikan lokasi blokir/tanpa batas dari penyebut dan
  pembilang. Rincian lokasi memakai Location::occupancySummary(). Status
  Invoice berupa bar bertumpuk jumlah Draft/Terbit/Lunas seluruh periode.
  Donut cage memakai plugin native Filament Chart.js untuk angka tengah;
  klik legend menyorot status tanpa menyembunyikan potongan atau mengubah
  proporsi. Tidak menambah runtime chart/dependency baru.
- Enam KPI adalah cage tersimpan, okupansi, inbound, outbound, berat masuk
  dan keluar. Expiry/expired tetap di Perlu Perhatian; badge menunjukkan
  jumlah total database dan teks 3 dari N saat daftar dibatasi tiga record.
- 51 tes fitur lulus (242 assertion), Pint lulus, build Vite dan empat suite
  frontend lulus. Browser QA pada SQLite terpisah menguji periode Hari Ini,
  7 Hari, 1 Tahun, snapshot tidak berubah saat filter, fokus donut, rincian
  lokasi dan seleksi status invoice. Tampilan QA dan render database live
  diuji pada 1440/1024/768/390/320 px tanpa overflow atau error browser.
- Cache Blade diperbarui. Aset admin-CiI7RdeS.css dan dashboard-charts-Cia4ShYM.js
  diterapkan lewat manifest atomik; hash dari URL publik cocok dengan build.
  URL aplikasi HTTP 200. Pemeriksaan live memakai render dalam transaksi
  rollback dan browser hanya membaca aset/berinteraksi lokal. Tidak ada
  migration atau perubahan data production. Server QA port 18100 dihentikan.
  Backup: /tmp/cold-dashboard-layout-backup/. Bukti: /tmp/cold-dashboard-layout-
  {browser-result,live-result}.json dan tangkapan layar QA/live terkait.

### 20 Oktober 2026 — Accordion pengambilan menunggu gate-out

- Pengingat “Pengambilan belum dikonfirmasi keluar gudang” dipindah ke satu
  baris accordion amber di atas enam KPI. Tertutup awal, judul memakai total
  database; detail menampilkan maksimal lima pengambilan tertua dan tautan
  konfirmasi keluar. Tidak ada pengingat duplikat di Perlu Perhatian.
- Ambang PendingGateOutService dan aturan billing tetap digunakan. Widget
  menyegarkan data setiap 60 detik, menyembunyikan baris bila kosong, dan
  hanya tersedia bagi role back-office. Tidak ada migration/perubahan data.
- 41 tes fitur lulus (197 assertion), Pint dan empat suite frontend/build
  lulus. Browser QA memverifikasi keyboard, fokus, refresh Livewire dan
  filter periode. QA dan render live diuji pada 1440/1024/390/320 px tanpa
  overflow/error browser. Render live memakai transaksi rollback.
- Deployed asset admin-BBt--9wr.css; hash publik cocok, URL aplikasi HTTP
  200, cache Blade diperbarui. Listener QA 18100 dihentikan setelah dicek
  path dan command-nya. Backup: /tmp/cold-gateout-accordion-backup/.
  Bukti: /tmp/cold-gateout-{qa,live}-results.json dan screenshot terkait.

## [x] Kanban Kolom beralas tepat di bawah enam KPI — 20 Oktober 2026

- Menerapkan pilihan mockup ketiga: empat kolom Stok Expired, Cage Hold /
  Damaged, Mendekati Expiry, Invoice Belum Lunas dengan alas netral, jumlah
  total pada header, dan kartu kecil tanpa panel putih pembungkus. Dashboard
  berurutan alert, enam KPI, kanban, lalu dua baris grafik.
- Dua kartu terlihat awal per kolom; kartu ketiga dapat dibuka-tutup melalui
  tombol native/Alpine. Keterangan jumlah ikut berubah. Tautan detail dan
  daftar lengkap tetap menuju resource asli; data/query dan aturan bisnis
  tidak berubah. Peringatan peninjauan tagihan tetap tersedia.
- Responsif: empat kolom desktop mulai 1024 px, dua kolom 360–1023 px,
  satu kolom di bawah 360 px. Tidak memakai scroll horizontal.
- 28 tes fitur lulus (139 assertion), Pint lulus, build Vite dan empat
  suite frontend lulus. Browser QA dan render live diverifikasi pada
  1440/1024/768/390/320 px: posisi setelah KPI, tanpa panel luar/overflow,
  toggle keyboard, jumlah database, tautan detail dan filter periode QA.
- Deployed admin-Dk4GUj65.css melalui manifest atomik, cache Blade diperbarui,
  URL aplikasi HTTP 200 dan hash aset publik cocok. Pemeriksaan live memakai
  render transaksi rollback dan browser baca saja. Tidak ada migration
  atau perubahan data production. Listener QA 18100 dihentikan setelah
  path dan command-nya dipastikan.
- Backup: /tmp/cold-kanban-lanes-backup/. Bukti browser:
  /tmp/cold-kanban-lanes-{qa,live}-results.json dan screenshot terkait.

## [x] Bar membulat, line melengkung dan header card tanpa garis — 20 Oktober 2026

- Empat seri bar pada Aktivitas Gudang/Arus Barang memakai sudut atas
  membulat 9 px, dasar rata, tanpa stroke. Tiga seri line memakai interpolasi
  kubik monoton; titik data tetap terlihat dan kurva tidak melewati ekstrem
  antar-titik. Perhitungan dan filter data tidak berubah.
- Garis pemisah di bawah header seluruh section card Home dihilangkan
  melalui .fi-section-content-ctn; grid di dalam grafik dipertahankan.
- 28 tes fitur terkait lolos. Satu tes request awal berbenturan dengan
  penggantian manifest saat build; seluruh AdminDashboardWidgetsTest
  dijalankan kembali setelah build dan lolos. Pint, Vite dan empat suite
  frontend lolos. Browser QA menguji periode 7 hari/tahun/hari ini;
  QA dan render live lolos pada desktop 1440 px dan HP 390 px dengan
  empat seri bar membulat, tiga line melengkung, tanpa overflow/error.
- Aset admin-BY4Y2TtZ.css diterapkan lewat manifest atomik, cache Blade
  diperbarui, URL aplikasi HTTP 200 dan hash publik cocok. Render live
  menggunakan transaksi rollback; tidak ada perubahan database. Listener
  QA 18100 dihentikan setelah path dan command diverifikasi.
- Backup: /tmp/cold-chart-curves-backup/. Bukti:
  /tmp/cold-chart-curves-{qa,live}-results.json dan screenshot terkait.

## [x] Kanban dua kartu seragam dan tautan View More — 20 Oktober 2026

- Menghapus teks jumlah di atas kartu serta toggle record ketiga. Empat
  kolom memuat maksimal dua record terbaru dan satu tautan di bawahnya
  dengan format jumlah/total View More →, memakai count database penuh.
- CSS grid menyamakan tinggi seluruh kolom dan kedua baris kartu, termasuk
  kartu invoice, dengan footer sejajar. Teks tetap membungkus di HP.
- View More menuju kategori yang sesuai: filter Perlu Perhatian pada Daftar
  Cage untuk expired/Hold–Damaged/mendekati expiry, dan status Terbit untuk
  invoice belum lunas. Filter mengikuti kriteria widget, termasuk batas
  expiry dan pengecualian OUT. Hak akses dan detail record dipertahankan.
- 38 tes fitur lolos (201 assertion), Pint dan empat suite frontend/build
  lolos. Browser QA benar-benar menavigasi ke empat daftar dengan filter
  yang sesuai. QA dan render live lolos pada 1440/1024/768/390/320 px:
  seluruh kartu/kolom sama tinggi, dua record, footer tunggal, tanpa overflow
  atau error browser. Data kosong tetap memiliki tautan 0/0 View More.
- Deployed admin-CyBgnx8D.css dengan manifest atomik, cache Blade diperbarui,
  hash aset publik cocok dan aplikasi HTTP 200. Render live dalam transaksi
  rollback; tidak ada migration atau perubahan data production. Listener
  QA 18100 dihentikan setelah path dan command dipastikan.
- Backup: /tmp/cold-kanban-two-backup/. Bukti:
  /tmp/cold-kanban-two-{qa,live}-results.json dan screenshot terkait.

## [x] Penyelarasan card ringkasan dan hapus rincian lokasi — 20 Oktober 2026

- Menghapus accordion Rincian lokasi dari Okupansi Kapasitas di Home.
  Dua card kanan memiliki tinggi yang sama dan jarak 24 px; tinggi tumpukan
  mengikuti grafik Aktivitas Gudang agar tepi atas/bawah sejajar di desktop.
- Lebar kiri/kanan sama. Tipografi header mengikuti grafik; padding sisi
  24 px desktop dan 16 px HP. Pilihan status invoice dan filter periode
  tetap berfungsi. Query, jumlah kapasitas dan data invoice tidak berubah.
- 9 tes fitur lolos (47 assertion), build Vite dan empat suite frontend
  lolos. Browser QA memeriksa periode 30 hari dan interaksi status invoice.
  QA serta render live lolos pada 1440/1024/768/390/320 px: card kanan sama
  tinggi, tepi sejajar pada desktop, padding konsisten, tanpa overflow/error.
- Deployed admin-Dc7F-c6O.css melalui manifest atomik; cache Blade diperbarui,
  hash aset publik cocok dan aplikasi HTTP 200. Render live dalam transaksi
  rollback; tidak ada migration/perubahan data production. Listener QA 18100
  dihentikan setelah path dan command dipastikan.
- Backup: /tmp/cold-summary-alignment-backup/. Bukti:
  /tmp/cold-summary-alignment-{qa,live}-results.json dan screenshot terkait.

## [x] Inventory Home 30/50/20 dengan Activity database — 20 Oktober 2026

- Sesuai mockup yang dipilih: Status Cage 30%, Arus Barang 50%, Activity
  20% mulai desktop 1280 px, dengan card sama tinggi. Native grid tablet
  768–1279 px memakai dua kolom grafik dan Activity penuh di bawah;
  HP ditumpuk sesuai urutan. Baris operasional/kanban sebelumnya dipertahankan.
- ActivityTimelineWidget dan test dibuat melalui generator Filament/Artisan.
  Empat log terbaru membaca activity_logs, urut waktu lalu ID, eager-load
  petugas dan batch-resolve referensi asli melalui daftar model yang tetap.
  Sumber hilang memakai fallback Catatan #ID; marker internal seeder tidak
  ditampilkan. Detail native memuat petugas/waktu, polling 60 detik memakai
  wire:ignore.self agar detail tetap terbuka. Tautan menuju Log Aktivitas.
  Akses hanya back-office, sama dengan halaman log; tidak ikut filter grafik.
- Donut lebih ringkas dengan legend vertikal HTML pada plugin Chart.js
  Filament yang sudah ada. Tombol keyboard memfokuskan status tanpa mengubah
  proporsi, total, atau menyembunyikan potongan. Tidak ada dependency baru.
- 30 tes fitur terkait lolos; tes timeline dijalankan ulang setelah menambah
  pengecualian marker seeder dan lolos. Pint, build Vite dan empat suite
  frontend lolos. Browser QA memverifikasi periode tahun/7 hari, refresh
  timeline, detail tetap terbuka, legend focus dan tautan Log Aktivitas.
  QA/live lolos pada 1440/1280/1024/768/390/320 px tanpa overflow/error;
  rasio desktop dan tinggi ketiga card diverifikasi lewat bounding box.
- Deployed admin-BCBJ_fXl.css dan dashboard-charts-tn1ry-oA.js melalui manifest
  atomik. Cache Blade diperbarui; kedua hash aset publik cocok, aplikasi
  HTTP 200. Render live dalam transaksi rollback dan browser baca saja;
  tidak ada migration/perubahan data production. Listener QA 18100 dihentikan.
- Backup: /tmp/cold-inventory-activity-backup/. Bukti:
  /tmp/cold-inventory-activity-{qa,live}-results.json dan screenshot terkait.

## [x] Default Home 7 Hari tanpa mewarisi sesi — 20 Oktober 2026

- Home tidak lagi menyimpan/memulihkan pilihan filter di sesi Filament.
  URL dasar mulai pada 7 Hari walau sesi lama berisi 30 Hari/1 Tahun.
  Pengguna tetap dapat mengganti periode pada halaman yang sedang terbuka;
  parameter periode eksplisit pada URL tetap mengikuti native Filament.
- 18 tes fitur lolos (87 assertion), termasuk regresi sesi lama dan membuka
  ulang Home setelah memilih 1 Tahun. Pint dan diff check lolos. Render
  live HTTP 200 dalam transaksi rollback; snapshot filter terverifikasi 7d.
  Cache Blade diperbarui, tanpa perubahan data production atau aset frontend.
- Backup: /tmp/cold-default-week-backup/. Bukti render:
  /tmp/cold-default-week-live.html.

## [x] Inbound Order compact dengan filter langsung — 20 Oktober 2026

- Menghapus petunjuk klik baris dan garis pemisahnya. Satu toolbar di atas
  tabel berisi search, tanggal inbound (tepat satu tanggal), status, Reset.
  Status tabs digantikan dropdown agar tidak duplikat. Navigasi modul tetap.
- Partial filter dibuat melalui generator make:view. Kontrol mengikat state
  search/filter tabel native, defer dinonaktifkan; kombinasi filter memakai
  query native. Reset native menghapus search/tanggal/status dan pagination.
  Tanggal tidak valid diabaikan agar tidak menyebabkan error database.
- Tabel memakai baris sekitar 44 px, padding isi 8 px dan teks 13/20; header
  dan pagination dipadatkan. Desktop satu baris kontrol, tablet dua kolom,
  HP satu kolom agar tanggal tidak terpotong. Tabel HP bisa digulir horizontal.
  Semua perubahan CSS scoped pada daftar Inbound; KentTable bersama tidak
  diubah. Drawer detail, tindakan, otorisasi dan alur operasional dipertahankan.
- 34 tes fitur lolos (473 assertion), Pint serta build Vite/empat suite
  frontend lolos. Browser QA menguji filter gabungan, hasil kosong, reset,
  status terpisah dan membuka/menutup drawer. QA dan render live lolos pada
  1440/1024/768/390/320 px: toolbar benar, tabel rapat, tanpa overflow halaman
  atau error browser. Pengguliran internal tabel HP tetap tersedia.
- Deployed admin-DBx2H1-A.css melalui manifest atomik, cache Blade diperbarui,
  hash publik cocok dan halaman HTTP 200. Render live dalam transaksi rollback;
  tidak ada migration/perubahan data production. Listener QA 18100 dihentikan
  setelah path/command dipastikan.
- Backup: /tmp/cold-inbound-compact-backup/. Bukti:
  /tmp/cold-inbound-compact-{qa,live}-results.json dan screenshot terkait.

## [x] Pulihkan status tabs Inbound, hapus dropdown status — 20 Oktober 2026

- Koreksi sesuai referensi pengguna: tabs kembali menyatu dengan tabel,
  Semua / Perlu ditimbang / Putaway / Selesai. Badge membaca jumlah DB;
  label memetakan status asli draft/proses/selesai tanpa mengubah lifecycle.
- Menghapus dropdown status dari toolbar dan filter backend-nya. Toolbar
  tinggal search, tanggal, Reset. Reset membersihkan search/tanggal dan
  mengembalikan tab Semua/pagination. Tabel tetap rapat, petunjuk/garis
  sebelumnya tetap dihapus, navigasi modul dan drawer detail dipertahankan.
- 35 tes fitur lolos (485 assertion), Pint, build Vite dan empat suite
  frontend lolos. Browser QA memverifikasi tabs, search/tanggal, hasil kosong,
  reset Semua dan drawer. QA/live lolos pada 1440/1024/768/390/320 px tanpa
  overflow halaman/error browser. Counts dan hasil tab diuji dengan fixture DB.
- Deployed admin-DHoQ3cBA.css melalui manifest atomik, cache Blade diperbarui,
  hash aset publik cocok dan halaman HTTP 200. Render live memakai transaksi
  rollback; tidak ada migration/perubahan data production. QA 18100 dihentikan
  sesudah path dan command dipastikan.
- Backup: /tmp/cold-inbound-tabs-backup/. Bukti:
  /tmp/cold-inbound-tabs-{qa,live}-results.json dan screenshot terkait.

## [x] Header kolom Inbound polos dengan teks hijau tebal — 20 Oktober 2026

- Mengganti bidang hijau pada header tabel Inbound Order dengan latar Surface,
  judul kolom hijau brand bobot 600, dan garis horizontal 1 px di atas/bawah.
  Padding header dan baris rapat tetap. Status tabs serta search/tanggal/Reset
  tidak diubah. Tema header bersama kini menerima variabel warna dengan
  fallback lama; hanya tabel daftar Inbound mengisi variabel tersebut.
- Build Vite dan empat suite frontend lolos. Browser QA dan render live pada
  1440/390 px memverifikasi computed background/warna/font/border, baris rapat
  dan tanpa overflow. Render live HTTP 200 dalam transaksi rollback, tanpa
  perubahan database. Tidak perlu perubahan PHP/Blade atau cache view.
- Deployed admin-Bc0VZmgS.css dengan manifest atomik; hash publik cocok.
  Backup: /tmp/cold-inbound-header-backup/. Bukti:
  /tmp/cold-inbound-header-{qa,live}-results.json dan screenshot terkait.

## [x] Header Inbound hijau muda dan judul rata tengah — 20 Oktober 2026

- Header tabel Inbound memakai token Selected yang sama dengan menu Inbound
  aktif di sidebar. Judul kolom hijau tebal rata tengah horizontal/vertikal;
  garis atas/bawah, baris rapat, tabs dan filter sebelumnya dipertahankan.
  Isi data tabel tidak diubah perataannya. CSS scoped pada daftar Inbound.
- Build Vite dan empat suite frontend lolos. Browser QA/live 1440/390 px
  memverifikasi warna Selected, teks hijau bobot 600, text-align dan flex
  justify-content center, border serta tinggi baris tanpa overflow/error.
- Deployed admin-CUPZuppn.css melalui manifest atomik; hash aset publik cocok,
  render live HTTP 200 dalam transaksi rollback. Tanpa perubahan database,
  PHP/Blade atau cache view. Backup: /tmp/cold-inbound-header-centered-backup/.
  Bukti: /tmp/cold-inbound-header-centered-{qa,live}-results.json dan screenshot.

## [x] Isi tabel Inbound rata tengah kecuali Pelanggan — 20 Oktober 2026

- Menggunakan alignment native Filament untuk memusatkan isi semua kolom
  Inbound Order; Pelanggan eksplisit rata kiri. Header tetap rata tengah
  dengan warna Selected dan teks hijau tebal sesuai perubahan sebelumnya.
- Pint dan 8 tes daftar Inbound lolos (59 assertion). Render live HTTP 200
  dalam transaksi rollback; browser 1440/390 px memverifikasi tujuh kolom
  rata tengah dan Pelanggan flex-start, tanpa overflow/error. Tidak ada
  perubahan aset frontend, database atau cache view.
- Backup: /tmp/cold-inbound-cell-alignment-backup/. Bukti:
  /tmp/cold-inbound-cell-alignment-live-results.json.

## [x] Pagination Inbound konsep Nomor ringan — 20 Oktober 2026

- Dropdown jumlah baris di kiri tanpa /halaman, lalu rentang tebal dan total
  hasil; navigasi nomor ringan berada paling kanan, halaman aktif Selected.
  State dan query tetap memakai paginator serta wire:model native Filament.
- Memakai cabang khusus Inbound pada override pagination yang sudah ada;
  markup tabel modul lain tetap dipertahankan. Native pagination item menjaga
  keyboard/fokus, tombol batas dinonaktifkan; HP membungkus tanpa overflow.
- Delapan tes daftar Inbound lolos (59 assertion), build frontend dan empat
  suite JS lolos. Browser QA menguji next/last, perubahan jumlah baris,
  halaman tunggal, hasil kosong, search/reset, dan halaman tengah; layout
  desktop/HP/target sentuh pada 1440/1024/768/390/320 px tanpa error. Daftar
  Customer memverifikasi fallback pagination tetap tampil.
- Backup: /tmp/cold-inbound-pagination-backup/. Bukti pengujian:
  /tmp/cold-inbound-pagination-qa-results.json.
- Verifikasi setelah deploy: render live HTTP 200 dalam transaksi rollback,
  CSS publik HTTP 200 dengan hash sesuai build, serta layout desktop/HP/
  target sentuh tanpa overflow atau error browser. Server QA sudah dihentikan.

## [x] Gaya tabel bersama seluruh modul — 20 Oktober 2026

- Mempromosikan gaya Inbound menjadi standar seluruh tabel panel: header
  Selected, judul brand tebal rata tengah, garis tipis, isi 13/20 px dan
  padding rapat. Alignment native melalui KentTable: seluruh isi rata tengah
  kecuali nama pelanggan, termasuk relasi laporan dan master pelanggan.
- Pagination ringkas dipindahkan ke partial bersama; override memilihnya
  untuk seluruh HasTable dengan paginator total. Kompatibilitas partial lama
  dipertahankan. State tetap native, tidak mengubah query/total data; kontrol
  non-tabel/simple/cursor tetap memakai markup yang sesuai.
- Pencarian toolbar native merentang di kiri, filter di kanan dan kontrol
  rapat. Filter, ekspor, status tabs, agregat, format nilai, drawer dan izin
  setiap modul dipertahankan. Header/kepadatan tabel operasional manual dan
  pratinjau invoice mengikuti tema; templat PDF tidak disentuh.
- Pint, 132 tes fitur (727 assertion), build Vite dan empat suite frontend
  lolos. Browser QA memverifikasi 20 halaman (Inbound/Outbound/Invoice,
  Master Data/Users/Cage, tujuh laporan dan Log Aktivitas), warna/ukuran/perataan,
  pagination serta layout 1440/390/320 px tanpa overflow/error. Tindakan
  dropdown, next/prev, filter dan drawer diuji pada empat modul perwakilan.
- Backup: /tmp/cold-shared-table-style-backup/. Bukti: /tmp/cold-shared-table-
  tests.log dan /tmp/cold-shared-table-qa-results.json.
- Verifikasi deploy: 20 render live HTTP 200 dengan transaksi rollback;
  pemeriksaan browser seluruh halaman pada desktop/HP lolos tanpa error atau
  overflow. CSS publik admin-CIv0kVqK.css HTTP 200 dan hash sesuai build.
  Bukti: /tmp/cold-shared-table-live-results.json. Server QA dihentikan;
  tidak ada migration atau perubahan data bisnis production.

## [x] Menu utama Cage dan Warehouse — 20 Oktober 2026

- Daftar Cage menjadi menu Cage tersendiri; Peta Kamar menjadi menu Warehouse.
  Urutan operasional: Inbound, Cage, Warehouse, Outbound, Laporan, Invoicing.
  Pindah Lokasi berada pada tab Warehouse; Inbound hanya Order/Penimbangan
  dan Konfirmasi Peletakan. Detail Cage tidak lagi memuat tab Inbound.
- Memakai navigasi native Resource/Page, kategori sidebar dan ikon native.
  Breadcrumb dan highlight menu mengikuti modul baru; Warehouse tetap aktif
  pada Pindah Lokasi, Inbound tidak aktif bersamaan dengan Cage. Rute, query,
  drawer, tindakan operasional dan izin role tetap mengikuti aplikasi.
- Pint dan 74 tes fitur lolos (539 assertion), mencakup struktur/urutan/menu
  aktif, tab aksesibel, pembatasan empat role, alur cage serta peta/lokasi.
  Fixture struktur Users diselaraskan dengan Pengaturan yang sudah berlaku
  sebelum task ini. Komponen Warehouse dibuat lewat artisan make:view.
- Browser QA memverifikasi empat halaman, breadcrumb, menu aktif tunggal,
  tab sesuai modul, SPA link, Detail Cage, dan drawer HP pada 1440/1024/
  390/320 px tanpa overflow/error. Tidak ada perubahan aset frontend.
- Backup: /tmp/cold-cage-warehouse-navigation-backup/. Bukti tes dan browser:
  /tmp/cold-cage-warehouse-navigation-tests.log serta
  /tmp/cold-cage-warehouse-qa-results.json.
- Deploy selesai dengan cache Blade diperbarui. Keempat halaman live
  HTTP 200 dalam transaksi rollback; browser memverifikasi menu aktif,
  breadcrumb, tab serta layout desktop/HP tanpa error. Bukti:
  /tmp/cold-cage-warehouse-live-results.json. Server QA dihentikan;
  tidak ada perubahan database atau rute URL.

## [x] Keterangan singkat di bawah judul seluruh halaman — 20 Oktober 2026

- Audit seluruh Page dan Resource Page panel; melengkapi getSubheading pada
  delapan halaman yang belum memiliki penjelasan: daftar/buat/edit Inbound,
  Peta Kamar, Pindah Lokasi, Penimbangan, Pengambilan dan Keluar Gudang.
  Halaman lain mempertahankan deskripsi yang sudah sesuai. InboundHub hanya
  redirect; tidak ada pemetaan teks hardcoded pada view header bersama.
- Tetap memakai header native bersama, Inter 14/22 px, Muted, margin 8 px.
  Header HP memberi judul/keterangan lebar penuh dan tombol baris berikutnya
  agar kata tidak terdesak pada 320 px; desktop tetap tombol di kanan.
- Pint, 30 tes fitur (272 assertion), build Vite dan empat suite frontend
  lolos. Browser QA memverifikasi 13 halaman termasuk form create/edit,
  warehouse, scan, daftar, laporan dan Home pada 1440/390/320 px: satu
  deskripsi di bawah judul, warna/font seragam, tanpa teks terpotong,
  overflow halaman atau error browser. Tidak ada perubahan alur bisnis.
- Backup: /tmp/cold-page-subheadings-backup/. Bukti tes dan browser:
  /tmp/cold-page-subheadings-tests.log dan
  /tmp/cold-page-subheadings-qa-results.json.
- Deploy terverifikasi: 13 render live HTTP 200 dengan transaksi rollback;
  pemeriksaan browser desktop/HP lolos untuk posisi, warna/font, pembungkusan
  teks dan satu keterangan per header. CSS admin-Orkkqfb1.css HTTP 200 dan
  hash sesuai build. Bukti: /tmp/cold-page-subheadings-live-results.json.
  Server QA dihentikan; tidak ada perubahan database atau cache view.

## [x] Hapus teks tambahan daftar Cage — 20 Oktober 2026

- Menghapus petunjuk cakupan di bawah kartu ringkasan serta heading
  Isi cage & status penyimpanan dan deskripsi siklus isi di tabel.
  Keterangan utama di bawah H1 tetap; status tabs, filter, jumlah dan
  query tabel tidak diubah.
- Pint dan 13 tes CageResource lolos (71 assertion). Backup:
  /tmp/cold-cage-copy-cleanup-backup/. Tidak ada perubahan aset frontend.
- Deploy terverifikasi: render live HTTP 200 dalam transaksi rollback,
  ketiga teks dan header tabel tidak lagi tampil; keterangan H1, enam kartu,
  tabs, tabel dan pagination tetap ada. Browser 1440/390/320 px tanpa
  overflow/error. Cache Blade diperbarui; tidak ada perubahan data bisnis.

## [x] Integrasi selektif Peta Kamar dari d202d43 — 20 Oktober 2026

- Fetch origin/main; mengambil RoomMap, enam modul JS peta, CSS peta,
  helper bentuk PalletType serta dependensi Three.js 0.186.1. Menjaga menu
  Warehouse, tab dan subheading lokal. Tidak merge seluruh commit agar
  halaman lain tetap sesuai hasil perubahan sebelumnya.
- CSS peta dipisah menjadi aset entry room-map; stylesheet admin bersama
  dan aset dashboard tetap identik. UI baru memuat denah enam kamar 3D,
  mode 2D, pencarian cage/lokasi, pilihan kamar, zoom/reset/fullscreen,
  pemilihan lokasi dan drawer cage sesuai level aktual. Renderer dilepas
  ketika pindah menu SPA, dengan fallback 2D bila WebGL tidak tersedia.
- Data tetap database existing. Audit read-only: A/B masing-masing lima
  lokasi belum berkoordinat; DMO1/2/3 masing-masing 16 lokasi berkoordinat.
  Peta menandai lokasi belum dipetakan; tidak menjalankan command pemetaan,
  penomoran/penghapusan lokasi, seeder, atau perubahan workflow scan dari
  commit sumber. Tidak mengubah data bisnis maupun menebak posisi fisik.
- Pint, 57 tes fitur (389 assertion), build Vite dan empat suite frontend
  lolos. Browser QA menguji WebGL 3D, pilihan kamar/label, zoom/reset,
  pencarian cage, drawer lokasi/cage, 2D, SPA keluar/kembali dengan satu
  renderer, fallback tanpa WebGL dan layout 1440/1024/768/390/320 px tanpa
  overflow/error. Gaya tabel Cage tetap sama setelah berpindah menu.
- Backup: /tmp/cold-room-map-d202d43-backup/. Bukti:
  /tmp/cold-room-map-d202d43-tests.log dan
  /tmp/cold-room-map-d202d43-qa-results.json.
- Deploy terverifikasi: halaman live HTTP 200 dengan transaksi rollback;
  browser live lulus render 3D/2D, pencarian, pilihan kamar, label, zoom/reset
  dan responsif. Seluruh aset peta publik HTTP 200 dengan hash sesuai build;
  setiap entry manifest sebelum integrasi tetap identik. Cache Blade
  diperbarui dan server QA dihentikan. Bukti:
  /tmp/cold-room-map-d202d43-live-results.json.


## [x] Dummy database untuk denah Peta Kamar — 20 Oktober 2026

- Menambahkan RoomMapDemoSeeder secara eksplisit atas permintaan pengguna:
  23 titik lantai baru pada kamar 1–4; 7 terisi, 16 kosong, 9 cage dan
  150 dus/1.500 kg bersih. Termasuk tiga cage besi pada level 1/2/3 di
  1-01-01 serta palet kayu dan plastik. Customer, SKU, supplier, ASN dan
  lot ditandai DEMO PETA; jenis palet memakai prefix baru yang belum dipakai.
- Dataset additive dan atomic, advisory lock PostgreSQL serta ASN tetap
  mencegah duplikasi. Benturan customer/ASN/koordinat membatalkan transaksi.
  Penimbangan dan penempatan memakai CreateInboundCage/FloorLocationService,
  sehingga ledger IN, tare, level, status order dan audit tetap konsisten.
  Tidak memetakan ulang atau mengubah data A/B maupun dataset DMO existing.
- Pint dan 20 tes terarah lolos (1.024 assertion), termasuk integritas stok,
  pemulihan autentikasi, rollback saat kegagalan, benturan koordinat/ASN dan
  eksekusi ulang tanpa duplikasi. Tidak ada perubahan UI atau aset frontend.
- Backup PostgreSQL sebelum seeding: /tmp/cold-room-map-demo-before.dump
  (161.630 byte, daftar pg_restore valid). Snapshot hash existing:
  /tmp/cold-room-map-demo-before.json. Setelah seeding semua record lama
  pada 11 tabel yang diperiksa identik. Penambahan: 1 customer, 1 SKU,
  23 lokasi, 3 jenis palet, 9 aset/cage, 1 inbound, 9 movement IN dan 19 audit.
- Live render HTTP 200; browser read-only memastikan 3D siap tanpa error,
  label terlihat pada kamar 1–4, bentuk wood/plastic/metal, tiga level pada
  detail 1-01-01 dan mode 2D menampilkan enam lokasi kamar 1. Bukti:
  /tmp/cold-room-map-demo-browser-results.json,
  /tmp/cold-room-map-demo-overview.png dan /tmp/cold-room-map-demo-stack.png.


## [x] Tampilan awal Warehouse dan zoom default — 20 Oktober 2026

- Memindahkan aset RoomMap dari akhir body ke stack styles di head.
  Link CSS blocking=render mencegah konten tanpa gaya saat navigasi SPA;
  seluruh ikon peta juga diberi ukuran intrinsik 20 px. Instansi Vite
  diklon untuk menjaga atribut pemuatan halaman lain.
- Kamera awal/Reset membingkai bangunan dengan margin 3%, tanpa memasukkan
  perluasan area depan z=42 ke perhitungan batas. Pilihan kamar, fokus cage,
  pan, zoom dan mode 2D tetap memakai alur sebelumnya.
- Build Vite, empat suite frontend dan 57 tes PHP (389 assertion) lolos.
  Browser QA menguji klik Warehouse dari Cage dengan CSS ditunda 1,8 detik
  dan Three.js 1 detik: maksimum ikon pada frame awal 20 px; stylesheet
  berada di head. Reset kembali ke zoom default, kunjungan SPA ulang
  menyisakan satu canvas, dan direct reload memakai gaya sebelum tampil.
  Alur pencarian, drawer lokasi/cage, pilihan kamar, 2D serta fallback
  WebGL dan responsif 1600/1024/768/390/320 px lolos tanpa error/overflow.
- Deploy hanya JS/Blade peta dan entry manifest room-map. Entry lain tetap
  identik; stylesheet admin dan data database tidak berubah. Aset baru:
  room-map-CIFJhgF7.js; CSS peta tetap room-map-CBZ9Yd0v.css.
- Live render map/Cage HTTP 200 dengan rollback; browser live read-only
  mengulang pengujian koneksi lambat, zoom/Reset, navigasi dan responsif
  tanpa error. Backup: /tmp/cold-room-map-initial-view-backup/.
  Bukti: /tmp/cold-room-map-initial-view-qa-results.json,
  /tmp/cold-room-map-initial-view-live-results.json dan
  /tmp/cold-room-map-initial-view-live.png.


## [x] Lebar kolom Cage dan perapian label data contoh — 20 Oktober 2026

- Kolom Code minimum 240 px dan Pelanggan 220 px memakai width serta
  extraCellAttributes native Filament. Wrap, Code rata tengah, Pelanggan
  rata kiri, pencarian dan drawer tetap sama. Tidak mengganti kartu ringkasan.
- PolishSampleDataSeeder merapikan hanya dua dataset contoh yang terbukti
  melalui marker Showcase dan relasi ASN/customer Peta. Nama/keterangan
  pelanggan, produk, palet, tarif, pemasok, tujuan serta catatan dibersihkan
  dari tag DEMO. Pelanggan Peta menjadi PT Sentra Pangan Sejahtera, SKU
  FLT-001 dan lot LOT-tanggal-urutan. Code sembilan cage Peta diperbarui
  konsisten dengan SKU; seeder menolak perubahan bila sudah memiliki
  invoice_line. Code historis dataset lain dan identitas teknis tetap utuh.
- Cleanup atomic, advisory lock dan row lock pelanggan, marker idempotensi,
  pemulihan auth serta audit melalui ActivityLogger. Tidak mengubah barcode,
  lokasi, status, tanggal masuk/keluar, stok, berat, tarif, nominal invoice,
  ledger_key atau relasi FK. Seeder asal tetap no-op saat diulang.
- Pint dan 16 tes terarah lolos (746 assertion); pengujian cleanup 3 tes
  diulang setelah row-lock dengan 675 assertion. Menutup preservasi data
  asli, stok/tagihan, idempotensi, penolakan record tanpa provenance dan
  rollback penuh ketika Code sudah ditagih. Browser QA menguji lebar,
  pencarian Sentra (9 cage), drawer dan 1600/1024/390/320 px tanpa overflow.
- Backup database /tmp/cold-cage-labels-before.dump (161.281 byte), snapshot
  /tmp/cold-cage-labels-before.json dan rencana hasil dry-run rollback
  /tmp/cold-cage-labels-plan.json. Verifikasi live cocok dengan rencana:
  391 record teks pada 10 tabel diperbarui dan satu audit ditambahkan;
  tidak menambah/menghapus record bisnis. Seluruh field terlindungi dan
  audit lama identik, selain last_activity_at user yang berubah normal
  selama akses server. Data lama di luar dataset contoh tetap utuh.
- Deploy Cage/ActivityLogger serta seeder dan test; tidak mengubah aset
  frontend. Render live HTTP 200, browser read-only memastikan lebar
  Code 240/Pelanggan 220 px di empat ukuran tanpa error. Backup source:
  /tmp/cold-cage-width-labels-backup/. Bukti:
  /tmp/cold-cage-width-labels-qa-results.json dan
  /tmp/cold-cage-width-labels-live-results.json.


## [x] Peta 2D selektif dan kartu Cage pilihan pertama — 20 Oktober 2026

- Fetch origin/main 99ce98e; mengambil hanya room-map-2d.js serta CSS denah
  dan penghubung select/mode dari room-map.js. Tidak merge seluruh branch
  atau menimpa silverline, navigasi, pemuatan aset di head, ukuran ikon,
  sudut/zoom 3D maupun perubahan tabel yang sudah disepakati.
- Mode 2D kini denah enam kamar dengan Ante Room/Loading Dock, 23 titik
  lantai bernomor pada kamar 1–4 dan sembilan cage yang sudah tersimpan
  di database. Tujuh titik terisi termasuk contoh tiga level. Data dan
  label natural dari cleanup sebelumnya dipakai langsung; tidak menambah
  record duplikat, tidak menampilkan penanda contoh dan tidak hardcode
  jumlah/kapasitas/status di renderer. Database produksi tidak dimutasi.
- Cage memakai enam kartu ringkas 100 px, angka/ikon, pilihan aktif,
  enam kolom desktop dan tiga kolom HP. Kartu mengendalikan activeTab
  native, tab status duplikat dihapus. Ringkasan mengikuti search/filter
  lintas seluruh halaman, terpisah dari status kartu aktif. URL status,
  reset pagination, pencarian, drawer dan lebar kolom dipertahankan.
- Pint, build Vite, empat suite frontend dan 71 tes PHP lulus (488
  assertion). Tes baru memeriksa filter status, reset halaman, peer counts,
  penggabungan search serta deep link status. Browser QA menguji klik dan
  keyboard kartu, hasil kosong, search/drawer, grid enam kamar/23 titik,
  pemilihan level, zoom/pan/reset, kamar di luar denah, pencarian cage,
  3D/2D, SPA keluar/kembali, WebGL fallback dan responsif hingga 320 px.
- Deploy hanya tujuh source/test dan entry aset admin/room-map. Aset:
  admin-C0wRKxWt.css, room-map-BtCIRnUE.js dan room-map-7etn9uay.css;
  entry manifest lain tetap identik. Perbandingan stylesheet sumber
  memastikan hanya cage-activity.css dan room-map.css yang berbeda.
- Live render map/Cage/filter PENDING HTTP 200 dalam transaksi rollback.
  Browser live read-only mengonfirmasi kartu 180/7/68/7/4/94, filter PENDING
  menampilkan tujuh baris dengan angka peer tetap utuh, denah 23 titik/
  sembilan cage dan tiga level, seluruh aset publik berhasil dimuat dan
  layout 1600/1024/768/390/320 px tanpa error/overflow. Kamera 3D tetap
  [0,94.42425868643545,86.31406510977929], target [0,4,0]. Verifikasi data
  pascadeploy masih cocok dengan snapshot bisnis sebelumnya.
- Backup: /tmp/cold-map-2d-cage-cards-backup/. Bukti:
  /tmp/cold-map-2d-cage-cards-qa-results.json dan
  /tmp/cold-map-2d-cage-cards-live-results.json. Tangkapan layar:
  /tmp/cold-map-2d-live.png dan /tmp/cold-cage-cards-live.png.


## [x] Paket Git perubahan UI 20 Oktober 2026

- Snapshot seluruh 83 file source/test/dokumentasi yang berubah dibuat pada
  8afe722. File environment, backup/dump database, aset build dan file
  runtime tetap dikecualikan dari Git.
- Integrasi dengan origin/main 99ce98e disiapkan pada checkout terpisah.
  UI Warehouse/Cage dan entry Vite yang sudah live dipertahankan identik;
  perintah pemetaan, kompatibilitas barcode dan tes terbaru main tetap ada.
  Konflik PROGRESS, stylesheet, entry peta, view dan tes diselesaikan tanpa
  mengubah source ataupun data server live.
- Pint pada 47 file PHP berubah, build Vite dan empat suite frontend lulus.
  Suite PHP integrasi: 1.218 lulus, 4 gagal, 4 warning, 18 skipped (7.771
  assertion). Empat kegagalan direproduksi pada main bersih: dua assertion
  fokus scanner BarcodeScanInputComponentTest, ekspektasi akses Admin lama
  pada LogAktivitasTest, dan audit NoDeadTailwindClassesTest yang tidak
  membaca stylesheet lokal halaman PDA. Source produk tidak diubah untuk
  memaksakan assertion lama ini. Hasil penuh dicatat pada deskripsi PR draft.
- Bukti pengujian: /tmp/coldstorage-ui-push-full-tests.log dan
  /tmp/coldstorage-ui-push-baseline-tests.log. Aset admin/peta hasil build
  integrasi sama hash-nya dengan aset yang sudah diverifikasi live.


## [x] Bubble jumlah Inbound hijau lembut — 21 Oktober 2026

- Mengikuti pilihan pengguna pada mockup: hanya bubble angka Semua, Perlu
  ditimbang, Putaway dan Selesai pada daftar Inbound memakai latar #d6e9df
  dengan teks #064635. Selector dibatasi ke kent-inbound-orders; bentuk,
  ukuran, posisi tab, angka, filter dan badge status tabel tetap.
- Build stylesheet admin terpisah lulus tanpa memerlukan dependency Three.js
  lokal yang belum tersedia. Selain satu aturan warna baru, CSS hasil build
  identik dengan stylesheet sebelumnya. Manifest lokal hanya mengganti entry
  admin.css; aset lama dan entry JS/peta lainnya dipertahankan.
- Empat suite frontend dan diff-check lulus. Browser pada markup Inbound
  tersimpan memeriksa empat bubble di 1440/1024/390/320 px: warna sesuai,
  geometri sebelum/sesudah identik, badge tabel tetap, dan keempat keadaan
  tab aktif mempertahankan warna bubble, tanpa error JavaScript. Pemeriksaan
  tidak mengakses database. Bukti: /tmp/cold-bubble-qa-results.json dan
  /tmp/cold-bubble-inbound-after.png. Belum commit/push/deploy ke server remote.

## [x] Tambah Inbound melalui Modal ringkas — 21 Oktober 2026

- Mengikuti pilihan konsep pertama pengguna. Tombol header daftar menjadi
  ikon plus + Inbound Order dan membuka CreateAction Filament di tengah,
  tanpa URL halaman tambah atau redirect setelah simpan. Form tetap memakai
  schema resource yang sama, dengan tata letak modal dua kolom/pelanggan
  penuh; halaman lama dan form edit tetap memakai tata letak sebelumnya.
- Layanan tambahan selalu terbuka dan tidak collapsible. Plug In/Overtime
  langsung dapat diisi, default nol, batas minimum dan step tetap. Header
  serta Batal/Simpan tetap terlihat saat form digulir. Gaya modal dibatasi
  ke kent-inbound-create-modal; bubble hijau lembut sebelumnya dipertahankan.
- Hak akses native CreateAction, nomor order otomatis, dan audit
  inbound.buat_order dipertahankan. Pembuatan order dan audit dibungkus satu
  transaksi; Admin/Supervisor menyimpan seluruh sembilan field. Validasi
  yang gagal mempertahankan modal dan tidak membuat order maupun audit.
- 145 tes terkait lulus (628 assertion), termasuk tiga tes modal baru;
  sesudah penyempurnaan header/footer, tiga tes tersebut diulang dan lulus
  (80 assertion). Empat suite frontend, build CSS admin, Pint/diff-check
  lulus. Manifest lokal hanya mengganti admin.css; entry lain tetap.
- Browser aplikasi nyata memakai SQLite QA terpisah: buka modal tanpa
  pindah URL, validasi, pilih pelanggan, simpan seluruh field, audit actor,
  daftar bertambah tepat satu, Batal/Escape dan buka ulang lulus. Lebar
  1440/1024/768/390/320 px tanpa overflow, error JS atau respons 5xx; layanan
  tambahan tidak perlu dibuka, footer tetap di viewport. Tidak memakai
  database operasional. Bukti: /tmp/cold-inbound-modal-browser-results.json,
  /tmp/cold-inbound-create-modal-{1440,390}.png. Server QA dihentikan setelah
  pemeriksaan. Belum commit/push/deploy ke server remote.


## [x] Kepadatan modal tambah Inbound sesuai mockup — 21 Oktober 2026

- Merapatkan hanya kent-inbound-create-modal: lebar desktop 672 → 600 px,
  tinggi terukur 806 → 641 px (sekitar 20,5% lebih pendek), gap grid
  24 → 14 px, input 46 → 40 px dan font input 16 → 13 px. Label 12/18,
  judul 22/28, radius input 11 px; padding header/content/footer diperkecil.
- Layanan tambahan tetap langsung terbuka. Header/footer sticky dan urutan
  Batal/Simpan dipertahankan. Input HP/perangkat sentuh tetap 44 px dengan
  teks 16 px; gap HP 12 px. Ukuran/style pencarian tabel sebelum/sesudah
  identik. Tidak mengubah schema form, validasi, penyimpanan atau database.
- Build CSS admin, empat suite frontend dan diff-check lulus. Browser QA
  aplikasi nyata pada 1440/1024/768/390/320 px membuktikan dropdown pelanggan
  berfungsi, kedua layanan tetap terlihat, footer di viewport, Batal/Escape
  bekerja dan tidak ada overflow/error JS. Database SQLite QA terpisah;
  tidak membuat order saat pemeriksaan kepadatan. Server QA dihentikan.
- Manifest lokal hanya memperbarui stylesheet admin; entry lain dan aset
  lama dipertahankan. Bukti ukuran/before-after: /tmp/cold-inbound-density-
  {before,after}.json dan .png; tampilan HP: /tmp/cold-inbound-density-mobile.png.
  Backup manifest/CSS sebelumnya: /tmp/cold-inbound-density-backup/.
  Belum commit/push/deploy ke server remote.


## [x] Standar form ringkas seluruh aplikasi — 21 Oktober 2026

- Atas permintaan pengguna, kepadatan modal Inbound diterapkan melalui
  token --wms-form-* dan patterns/forms.css yang diimpor terakhir. Form
  halaman, modal, drawer, repeater dan tab Pengaturan memakai input desktop
  40 px, font 13/20, label 12/18, helper 11/16, radius 11 px dan gap 14 px.
  HP/perangkat sentuh memakai input 44 px/font 16; gap HP 12 px. Aturan
  khusus modal Inbound kini hanya menyimpan presentasi/struktur uniknya.
- Kontrol manual scan, perpindahan, peninjauan gate-out, pratinjau tagihan
  dan peta mengikuti standar. Login PIN/workspace PDA memakai partial Blade
  bersama yang dibuat melalui Artisan; checkbox/radio tetap 18 px dengan
  target label 44 px. Binding, validasi, alur simpan, role, upload, autosize,
  antrean/idempotensi PDA serta aturan stok/tagihan tidak diubah.
- Build CSS admin dan empat suite frontend lulus; pengujian grafik import
  diperbarui menjadi 23 modul. 81 tes fitur terkait lulus (567 assertion).
  Pint dan diff-check lulus. Manifest lokal hanya memperbarui admin.css;
  entry JS/peta lain serta aset lama tetap tersedia.
- Browser QA dengan SQLite terpisah menyelesaikan 64 pemeriksaan/261 field:
  login, seluruh 10 halaman create resource, lima tab Pengaturan, modal
  Inbound/Generate Massal/Generate Invoice, drawer Tambah Cage, ketiga layar
  scan, perpindahan, pratinjau billing, login PIN dan capture/laporan PDA.
  Lebar desktop/390/320 px memverifikasi font dan radius seragam, tanpa
  overflow/error JavaScript/respons 5xx. PIN login benar-benar diuji; capture
  PDA hanya dibuka untuk inspeksi dan tidak disubmit. Data bisnis tidak
  dibuat/diubah saat penyisiran. Database operasional tidak dipakai.
- Bukti: /tmp/cold-global-forms-browser-results.json dan tangkapan layar
  /tmp/cold-global-forms-{customers-create,outbound-orders-create,settings}.png.
  Backup manifest/CSS: /tmp/cold-global-forms-backup/. Server QA dihentikan.
  Belum commit/push/deploy ke server remote.


## [x] Warna pill Status lebih terlihat — 21 Oktober 2026

- Kolom status tabel memakai token semantik untuk latar amber Proses,
  abu kehijauan Draft dan hijau Selesai yang lebih tegas. Selector dibatasi
  pada badge kolom status; bubble jumlah tab tetap hijau lembut sebelumnya.
  Ukuran, font, bentuk dan logika status tidak berubah.
- Build CSS admin, empat suite frontend dan diff-check lulus. Browser QA
  SQLite terpisah pada 1440/390/320 px memverifikasi warna, tidak ada
  overflow/error JavaScript, dimensi pill identik dan bubble tab tidak
  berubah. Kontras teks 5,92–6,24:1. Data contoh status hanya ditambahkan
  di database QA; database operasional tidak dipakai.
- Bukti: /tmp/cold-status-pills-{before,after}.json dan .png serta
  /tmp/cold-status-pills-mobile.png. Manifest lokal hanya memperbarui
  admin.css, backup /tmp/cold-status-pills-backup/. Server QA dihentikan
  setelah pemeriksaan. Belum commit/push/deploy ke server remote.


## [x] Drawer Inbound Kartu lembut dan alur tanpa pindah halaman — 21 Oktober 2026

- Menerapkan pilihan Kartu lembut: Ringkasan selalu terbuka; Pengiriman,
  Layanan tambahan, Cage dan Catatan waktu menjadi empat kartu berikon
  yang awalnya tertutup. Drawer 620 px, label 12 px/nilai 13 px, kartu
  radius 13 px/header 60 px, header/footer sticky serta target HP 44 px.
- EditAction tetap memakai otorisasi dan field resource yang sama, tetapi
  membuka drawer; Simpan dan Batal kembali ke detail tanpa redirect.
  Validasi membuka section yang memiliki error. Status otomatis dari
  cage tetap terkunci. Modal tambah sebelumnya tetap menampilkan layanan
  tambahan langsung; layanan pada drawer edit kini dapat dilipat sesuai
  pilihan pengguna terbaru.
- Workspace penimbangan yang ada dimuat dalam kartu Cage. Tambah Cage,
  detail cage dan label di konteks ini memakai drawer; tautan halaman
  Inbound pada detail cage dihilangkan khusus konteks drawer. Jalur legacy
  dan daftar Cage tetap memiliki perilaku sebelumnya. Pembaruan cage
  menyegarkan ringkasan/status/jumlah pada drawer induk.
- Tanda terima dan label mempunyai pratinjau drawer menggunakan template
  cetak asli, tombol Cetak browser dan Unduh PDF tanpa navigasi SPA.
  Logo filesystem disematkan untuk browser; jumlah salinan, berat inbound
  dan peringatan identitas perusahaan tetap dipertahankan. Tidak mengubah
  route PDF, skema database, layanan stok, aturan tare atau hak akses.
- 146 tes fitur terkait lulus (819 assertion), termasuk edit Admin dan
  Supervisor, validasi/batal, status cage otomatis, otorisasi, penimbangan,
  detail/label serta route PDF. Tes pratinjau diulang setelah menambah
  verifikasi logo dan lulus (12 assertion). Empat suite frontend, build
  CSS admin, Pint dan diff-check lulus.
- Browser aplikasi nyata dengan SQLite QA terpisah menguji buka/tutup
  empat kartu, edit/simpan/batal, validasi layanan dalam kartu tertutup,
  pembuatan cage dan refresh jumlah, detail cage/label, pratinjau tanda
  terima, pemanggilan cetak serta unduh PDF. URL daftar tetap; pada
  1440/1024/768/390/320 px tidak ada overflow/error JS/5xx dan footer
  terlihat. Tombol cetak diperiksa dengan stub print browser; dialog
  printer fisik tidak dijalankan. Database operasional tidak digunakan.
- Bukti /tmp/cold-drawer-soft-browser-results.json dan tangkapan layar
  /tmp/cold-drawer-soft-{desktop,mobile,receipt}.png. Manifest hanya
  mengganti admin.css; backup /tmp/cold-drawer-soft-backup/. Server QA
  dihentikan setelah pengujian. Belum commit/push/deploy ke server remote.


## [x] Drawer Inbound melayang — 21 Oktober 2026

- Drawer detail, edit, penimbangan, detail cage dan pratinjau dokumen pada
  alur Inbound kini berjarak 16 px dari atas/kanan/bawah desktop dan 8 px
  di HP. Keempat sudut membulat (22/18 px), ditambah bayangan lembut.
  Tinggi/lebar menghitung ruang tepi dengan 100dvh; isi tetap dapat
  digulir dan header/footer sticky berada di dalam drawer.
- Perubahan dibatasi pada CSS drawer Inbound. Susunan Kartu lembut,
  schema form, data, route, role dan logika simpan/cetak tetap.
- Build CSS admin, empat suite frontend serta diff-check lulus. Browser
  aplikasi nyata dengan SQLite QA terpisah menyelesaikan 35 pemeriksaan
  pada 1440/1024/768/390/320 px (termasuk tinggi 568 px): detail, edit,
  scroll form panjang, tanda terima, Tambah Cage, detail cage dan label.
  Semua jarak/sudut sesuai; header/footer terlihat, tanpa overflow,
  error JavaScript atau 5xx. Drawer bertumpuk dapat kembali ke order
  dan Escape menutup drawer. Tidak menyimpan perubahan/data QA baru.
- Bukti /tmp/cold-floating-drawer-browser-results.json dan tangkapan
  layar /tmp/cold-floating-drawer-{1440,390}.png. Manifest lokal hanya
  memperbarui admin.css; backup /tmp/cold-floating-drawer-backup/.
  Server QA dihentikan. Belum commit/push/deploy ke server remote.


## [x] Integrasi main terbaru sambil mempertahankan UI live — 21 Oktober 2026

- Fetch origin/main c7d8a25 dan integrasi pada checkout terpisah. Memasukkan
  validasi cage/penimbangan, akses tumpukan saat pindah, waktu gate-out,
  kapasitas dan koordinat lokasi, penguatan antrean PDA, serta tombol
  kembali peta 3D dan default 2D HP. Perintah pemetaan/penomoran lokasi
  dan seeder ikut sebagai source tanpa dijalankan pada database live.
  Tidak ada migration maupun perubahan dependency lockfile.
- Konflik PROGRESS dan InboundPresentationTest digabung dengan menjaga
  kedua sisi. Bubble hijau lembut, pill status, modal tambah, form rapat,
  Kartu lembut serta drawer melayang tetap. Source UI hari ini identik
  dengan snapshot, kecuali perbaikan ikon dropdown native upstream pada
  silverline.css. Dokumentasi default peta diselaraskan. HEAD maju ke
  c7d8a25; UI lokal tetap di working tree, tanpa commit atau push baru.
- Candidate: 235 tes PHP lulus, 1 skipped (2.145 assertion), empat suite
  frontend serta build seluruh entry Vite lulus. Dependency PHP/JS yang
  ada dipakai read-only dengan autoload QA eksplisit ke candidate;
  Three.js versi/integrity lockfile dipakai sementara khusus build.
  Browser melewati 35 pemeriksaan drawer pada 1440–320 px serta peta
  3D/tombol kembali/HP 2D, tanpa overflow/error JavaScript/5xx.
- Deploy 30 source/test/dokumentasi (termasuk tiga file baru); aset lama
  dipertahankan, manifest diperbarui atomik. Empat entry lain identik
  hash-nya; admin.css hanya bertambah deklarasi ikon. Route/view cache
  dibangun ulang; hanya PM2 cold-storage dan cold-storage-queue direstart.
  Environment/config produksi tetap. Live /up/login HTTP 200 dan render
  berautentikasi Inbound/Cage/Warehouse/Lokasi dalam transaksi rollback
  HTTP 200. HTTP aset admin/peta/PDA cocok dengan build.
- Snapshot read-only sebelum/sesudah deploy dan smoke membuktikan 22
  tabel/1.960 record bisnis identik. Tidak menjalankan migration/seeder
  atau penomoran ulang live. Backup dan bukti ada di
  /tmp/cold-repo-integration-20261021/: local-before.patch/.tar.gz,
  source-deploy-before.tar.gz, assets-before.tar.gz, promotion-plan.json,
  preservation-report.json, related-tests-verified.log, frontend.log,
  build.log, drawers-browser.log, map-browser.log, business-*.json dan
  live-verification.json. Server QA dihentikan; artefak paket/build
  sementara dibersihkan setelah publikasi. Disk server hampir penuh dan
  sempat ENOSPC; PROGRESS dipulihkan penuh dari candidate terverifikasi
  sebelum mencatat hasil akhir. Tidak membersihkan log/data project lain.


## [x] Pembaruan rotasi peta 3D live — 21 Oktober 2026

- Fetch dan fast-forward ke origin/main 13b8c12: hanya dua baris pada
  resources/js/room-map.js, membatasi OrbitControls ke azimuth ±90°.
  Kamera menampilkan depan dan samping tanpa berputar ke belakang.
- Build khusus entry peta dengan Three.js sesuai lockfile; aset baru
  room-map-CO2qH7ck.js dipublikasikan melalui manifest atomik. Entry
  manifest lain, CSS peta, dan semua source UI lokal hari ini tetap identik.
  Aset lama dipertahankan; tidak perlu restart proses atau perubahan DB.
- Empat suite frontend dan git diff --check lulus. Browser menguji tujuh
  sudut kamera termasuk di luar batas, tombol kembali, 3D desktop serta
  2D HP 390 px; tanpa overflow/error JavaScript. Live /up/login/aset
  HTTP 200, byte aset cocok dengan build; render berautentikasi Inbound,
  Cage, Warehouse dan Lokasi HTTP 200 dalam transaksi rollback.
- Backup source/manifest, hash preservasi dan bukti build/browser/live
  disimpan di /tmp/cold-map-rotation-20261021/. Server QA dihentikan;
  dependency build sementara dibersihkan. Tidak commit/push perubahan lokal.


## [x] Penuntasan 17 revisi handover dan aktivasi HTTPS IP — 21 Oktober 2026

- Pemilik mengizinkan seluruh kekurangan dibereskan, pemetaan lokasi
  ditentukan implementor, kapasitas awal dalam rentang 10–12, dan akses
  tetap melalui IP/port lama. Tidak commit/push perubahan lokal.
- 81 lokasi dinormalisasi: 0 tanpa koordinat, 0 kode nonangka, seluruhnya
  kapasitas awal 10. Titik numerik lama tetap; A/B dipetakan ke 1/2, grid
  DMO1–DMO3 ditambahkan pada baris kosong Kamar 1–3 tanpa bentrok. Semua
  barcode lama tetap menemukan ID yang sama. Cage/referensi/stok tidak
  dipindah; eksekusi ulang menghasilkan 0 perubahan. Command pratinjau
  locations:normalize-warehouse tersedia dan default tidak menulis.
- Migration order_date_corrections menambah riwayat tanggal. Trait model
  menolak koreksi mundur tanpa alasan atau oleh role selain Admin/
  Supervisor aktif, mengunci order, dan menyimpan koreksi+audit dalam
  transaksi. Form Inbound/Outbound meneruskan alasan; termasuk drawer
  Inbound. Log Aktivitas menampilkan tanggal lama/baru, alasan dan aktor.
  Opsi pelanggan pada drawer dimuat statis agar request Choices tidak
  tertinggal sesudah validasi/tutup drawer; UI searchable dipertahankan.
- pda:initialize-pins hanya mengisi PIN kosong pada Forklift aktif, tanpa
  menyentuh PIN/password lama. Satu akun diinisialisasi; file penyerahan
  privat storage/app/private/pda-pins-20261021.txt bermode 0600, tidak
  dipublikasikan ke web/git. Pembuatan Forklift melalui form mewajibkan PIN.
- Sertifikat IP Let’s Encrypt terbit memakai runtime Certbot 5.4 khusus
  project. HTTPS tepercaya aktif di IP 151.245.85.180 port 8100; URL HTTP
  lama 308 ke HTTPS. PHP hanya mendengarkan 127.0.0.1:18100 di belakang
  nginx. APP_URL menjadi HTTPS dan SESSION_SECURE_COOKIE=true; nilai
  environment lainnya dipertahankan. PM2 cold-storage dan queue online.
- Timer coldstorage-ip-cert-renew berjalan setiap enam jam, hook menguji
  dan reload nginx. Simulasi pembaruan sertifikat berhasil. Contoh nginx,
  unit systemd dan PM2 disimpan di deploy/. Sertifikat/key/config ACME
  berada di storage/app/private; tidak mengubah sertifikat host lain.
- PDA meminta persistensi storage jika browser mendukung dan menampilkan
  arahan HTTPS jika konteks tidak aman. Build hanya entry PDA, manifest
  lain (termasuk admin.css dan room-map) identik; aset lama dipertahankan.
- 277 tes PHP lulus (1.422 assertion), empat suite frontend dan build PDA
  lulus. Sesudah stabilisasi dropdown, 31 tes form diulang dan lulus
  (374 assertion). Browser QA membuktikan login PIN, scan offline, antrean
  pulih setelah browser restart, receipt sengaja diputus lalu retry tanpa
  duplikasi, alasan wajib, serta edit tetap pada drawer melayang tanpa
  error JS. Tes lama format kamar/log diselaraskan dengan aturan upstream.
- Browser live memverifikasi redirect HTTPS dengan pemeriksaan sertifikat
  normal, secure context/Service Worker/randomUUID tersedia, login PIN,
  jam server, worker offline aktif, peta HP 2D tanpa overflow, dan akses
  invoice Forklift 403. Pengaman koreksi/audit diuji pada PostgreSQL dalam
  transaksi rollback. Inbound/Cage/Warehouse/Lokasi HTTP 200.
- Hash sebelum/sesudah membuktikan 15 tabel bisnis transaksi identik dan
  558 source lain utuh. Hanya metadata lokasi, PIN operator, migration dan
  log administratif yang berubah. Warna bubble/pill, form rapat, modal
  tambah dan drawer melayang yang disetujui hari ini tetap.
- Backup database-before.dump (0600), source-before.tar.gz, manifest dan
  environment/config privat sebelum deploy, rencana pemetaan serta semua
  bukti disimpan di /tmp/cold-handover-fixes-20261021/. Disk bersama sempat
  penuh: cache npm sementara dan dependency duplikat release QA lama
  dibersihkan; log Laravel September diarsipkan gzip sebelum rotasi,
  tanpa menghapus transaksi. Server QA dihentikan setelah verifikasi.


## [x] Samakan seluruh drawer dengan Inbound dan publikasi kode hari ini — 21 Oktober 2026

- Permintaan pemilik: drawer Inbound menjadi patokan semua drawer, lalu
  seluruh perubahan hari ini dipush ke Git. Aturan visual disatukan pada
  resources/css/wms/patterns/drawers.css; termasuk wrapper, jarak tepi,
  radius, ukuran, font, placeholder, kartu, pill dan footer. KentTable,
  tabel manual dan detail Warehouse menyatakan ukuran 2xl yang sama.
- Build khusus admin.css dan empat suite frontend lulus. 44 tes PHP
  terkait drawer, Inbound, lokasi/peta, tema serta aset lulus (397
  assertion). Sebanyak 40 pemeriksaan browser untuk 10 jenis drawer pada
  1440/768/390/320 px lulus: dimensi, gap, font, footer dan overflow;
  tanpa error JavaScript. Browser live juga menguji login PIN, worker
  PDA, peta 2D HP, drawer cage Warehouse dan penolakan invoice Forklift.
- Source terkait dipromosikan; manifest hanya mengganti admin.css, aset
  lama dipertahankan. Cache Blade diperbarui. Inbound/Cage/Warehouse/
  Lokasi live HTTP 200. Tidak ada migration atau perubahan data bisnis
  pada penyamaan style ini. Backup/bukti: /tmp/cold-drawers-unify-20261021/.
- Seluruh source/UI/perbaikan handover hari ini disiapkan pada branch
  codex/handover-3-ui-2026-10-21, berdasarkan origin/main 13b8c12. Runtime
  environment, sertifikat, PIN asli, database dan artefak build tetap
  privat dan tidak dimasukkan ke commit.

## [x] Detail dan Ubah langsung di drawer — 21 Oktober 2026

- Permintaan pemilik: tidak membuka halaman detail tersendiri. Tombol
  Halaman detail dihapus dari KentTable dan tabel manual. Ubah pada
  resource membuka form pada drawer dengan schema, policy dan validasi
  resource yang sama. Style melayang Inbound dan aset hari ini tetap.
- Tautan Cage/Invoice/Inbound pada laporan, dashboard, Pick List, scan
  putaway, peninjauan gate-out dan baris invoice membuka drawer bersama.
  Riwayat pergerakan cage dan baris tagihan tersedia di dalam drawer;
  perubahan baris invoice menyegarkan ringkasan nominal. Forklift hanya
  menerima informasi stok operasional tanpa tarif atau akses invoice.
- URL View/Edit lama dialihkan ke daftar dengan record yang sama langsung
  terbuka dalam drawer. Drawer bookmark dipasang sebelum render, lalu
  dibuka setelah modal Alpine tabel siap, agar tidak berlomba dengan
  lazy loading. Halaman lama tidak dirender melalui URL tersebut.
- Simpan Outbound tetap memakai OutboundOrderEditService, dengan snapshot
  repeater sebelum Filament memuat ulang relasi; autosave repeater drawer
  dinonaktifkan. Pengambilan terkonfirmasi tetap mengunci struktur, dan
  perubahan pending membatalkan alokasi lama tanpa mengubah stok fisik.
  Transisi invoice dan audit status tetap mengikuti hak akses.
- 113 tes PHP lulus (985 assertion), termasuk simpan drawer, stale form
  Outbound, akses role, relasi dan redirect lama. Enam alur browser QA
  desktop/HP lulus tanpa error JavaScript. Live memverifikasi redirect
  dan drawer HTTP 200 pada Customer, Cage, Inbound, Outbound dan Invoice
  dalam transaksi rollback. Hash 15 tabel bisnis sebelum/sesudah identik.
- Source dipromosikan, cache route/Blade diperbarui. Tidak ada perubahan
  migration, data transaksi atau manifest aset pada revisi ini. Backup
  source/cache route dan bukti QA ada di /tmp/cold-detail-drawers-20261021/.
  Dependency vendor duplikat pada tiga salinan QA lama diganti symlink
  ke dependency project yang identik untuk memulihkan ruang disk; source
  backup, database dan dependency live dipertahankan.

## [x] Warna status dan hierarki kartu perhatian sesuai mockup — 21 Oktober 2026

- Pemilik menyetujui mockup: alas empat kolom tetap hijau lembut, pill
  Expired/Damaged merah, Hold amber, Segera expiry oranye dan Belum lunas
  biru dengan teks semibold serta border halus. Judul/kode/pelanggan dan
  nominal diberi hierarki bobot; nominal tetap hijau gelap.
- Tanggal expired/tempo lewat merah, expiry/tempo dalam tujuh hari oranye.
  Tanggal masuk tetap netral. Tanggal memakai elemen time dengan datetime
  ISO; status dan tanggal tetap dibaca dari data, tanpa perubahan query.
- 21 tes terkait lulus (126 assertion), empat suite frontend lulus.
  Browser pada 1440/768/390/320 px memverifikasi warna aktual, bobot teks,
  tidak ada overflow, dan kartu tetap membuka drawer tanpa navigasi/error
  JavaScript. Tes widget lama diperbarui mengikuti alur drawer yang sudah
  disetujui, menggantikan ekspektasi tautan halaman detail.
- Build hanya admin.css; entry aset lain identik, aset lama dipertahankan.
  Cache Blade diperbarui. Tidak ada perubahan data bisnis/migration.
  Backup source/manifest, screenshot dan bukti QA disimpan pada
  /tmp/cold-attention-colors-20261021/.

## [x] Terapkan palet grafik Forest & Clay vibrant — 21 Oktober 2026

- Pemilik memilih opsi 3 dari Site preview. Grafik Aktivitas Gudang dan
  Arus Barang kini memakai batang masuk hijau #259465, keluar terracotta
  #D8663E, garis cage #074E37, pick #9D3B21 dan selisih #315F4D.
- Titik garis menetapkan pointBackgroundColor/pointBorderColor secara
  eksplisit agar warna bawaan primary Filament tidak membuat legenda
  semua seri tampak hijau. Status cage memakai amber, hijau hutan,
  terracotta, dan jade; status invoice abu netral, amber, hijau hutan.
  Ringkasan invoice Home dan doughnut Invoicing memakai palet yang sama.
- 31 tes terkait lulus (132 assertion), empat suite frontend lulus.
  Browser memeriksa tiga grafik Chart.js asli, warna titik/legenda,
  ringkasan invoice, interaksi status serta empat ukuran layar tanpa
  overflow atau error JavaScript. Grafik di bawah layar digulir agar
  inisialisasi chart yang menunggu visibilitas ikut diuji.
- Hanya admin.css dibangun ulang; entry aset lain identik dan aset lama
  dipertahankan. Source dipromosikan dan cache Blade diperbarui. Query,
  angka, filter periode, layout, serta warna kartu perhatian sebelumnya
  tetap. Tidak ada migration atau perubahan data bisnis. Backup/bukti:
  /tmp/kent-palette3-apply-20261021/.

## [x] Pengingat gate-out memakai tabel rapat — 21 Oktober 2026

- Pilihan pemilik: konsep 1, dengan warna amber/teks/border dan tautan
  hijau yang sudah live. Isi dibagi menjadi Cage, Pelanggan, Order,
  Diambil; padding header, baris dan footer dipadatkan. Pada HP data
  mengalir dua kolom tanpa scroll horizontal.
- Default tertutup, klik/Escape, jumlah total, lima pengambilan tertua,
  polling, peringatan invoice dan tujuan tautan tetap menggunakan alur lama.
- 12 tes terkait lulus (63 assertion). Browser QA SQLite terisolasi
  memeriksa ukuran 1440/768/390/320, buka/tutup dan Escape tanpa overflow
  atau error JavaScript. Hanya admin.css dibangun, cache Blade diperbarui;
  tidak ada perubahan data bisnis. Bukti/backup: /tmp/cold-gateout-compact-20261021/.

## [x] Rapikan pengingat gate-out dan preview peletakan — 21 Oktober 2026

- Header kolom pengingat Home disembunyikan secara visual; label semantik
  tetap tersedia. Setiap waktu diambil memiliki panah menuju menu
  Konfirmasi Keluar Gudang. Warna peringatan live dipertahankan.
- Tiga tes widget lulus (15 assertion), CSS admin dibangun dan Blade dicache.
- Mockup terpisah berisi tiga konsep Konfirmasi Peletakan desktop/mobile:
  langkah terpandu, meja kerja, kartu tugas. Kamera/input manual serta foto
  unggahan/contoh tersedia sebagai simulasi; foto bukti ditandai usulan
  tambahan. Enam alur konsep × ukuran lolos browser QA. Belum mengubah
  alur peletakan produksi; menunggu pilihan pemilik.

## [x] Peletakan desktop konsep 2 / mobile gabungan 2+3 — 21 Oktober 2026

- Desain preview disetujui pemilik: antrean desktop di kiri dan area kerja
  di kanan; mobile memakai header hijau dengan kartu mengambang dan
  antrean tertutup yang dapat dibuka. Jarak/input/lokasi lebih ringkas.
- Opsi kamera serta galeri langsung terlihat pada Peletakan melalui prop
  fallbackExpanded; default halaman scanner lain tetap tertutup. Decoder,
  lifecycle kamera, scan HID/manual, simpan lokasi saran, alasan override,
  antrean offline dan riwayat tetap memakai implementasi lama. Tombol kode
  cage di antrean memanggil scan yang sama, tanpa melewati validasi.
- 24 tes terkait lulus (93 assertion); empat suite frontend lulus.
  Dua assertion lama yang masih meminta URL detail disesuaikan dengan
  drawer yang sudah diterapkan sebelumnya. Asset graph mencakup stylesheet
  baru yang dibatasi pada Peletakan.
- Browser aplikasi QA SQLite memeriksa 1440/900/768/390/320, scan cage,
  lokasi, opsi kamera/galeri, posisi antrean desktop dan toggle mobile,
  tanpa overflow/error JavaScript. Build hanya admin.css, cache Blade
  diperbarui. Tidak ada migration atau perubahan data bisnis live.
  Backup/screenshot: /tmp/kent-putaway-live-20261021/.

## [x] Riwayat peletakan bertahan setelah navigasi — 21 Oktober 2026

- Penyebab: recentPutaways sebelumnya Collection pada instance Livewire,
  selalu kosong pada mount baru. Kini computed history membaca 50 log
  putaway.scan terakhir milik akun login, terurut waktu/id terbaru.
- Peletakan baru menyimpan snapshot kode cage, lokasi, serta alasan dalam
  metadata log pada transaksi peletakan yang sama. Riwayat tidak berubah
  ketika cage dipindahkan kemudian. Log lama tetap tampil; lokasi yang
  dulu tidak direkam diberi tanda —, tanpa menebak lokasi historis.
- Judul menjadi Riwayat Peletakan Saya, lengkap tanggal/jam dan drawer
  cage. Riwayat pengguna lain tidak ikut ditampilkan.
- 52 tes terkait lulus (265 assertion), termasuk mount baru, snapshot
  setelah cage berpindah, isolasi akun, dan log legacy. Browser SQLite QA
  membuat peletakan, berpindah Home, kembali, lalu reload: catatan tetap
  terlihat tanpa error JS. Smoke render live 200.
- Database dicadangkan; migration nullable metadata saja dijalankan,
  tanpa mengubah status/lokasi cage live. Cache Blade diperbarui.
  Backup/bukti: /tmp/kent-putaway-history-20261021/.

## [x] Daftar Cage mengikuti style Inbound — 21 Oktober 2026

- Kartu statistik diganti tab status dengan bubble hijau lembut memakai
  komponen tab Inbound yang sama. Jumlah mengikuti pencarian/filter,
  independen dari status terpilih; pagination dan drawer tetap.
- Toolbar langsung berurutan: pencarian, lokasi, level tumpukan,
  kalender tanggal masuk, Reset. Pilihan lokasi dari master lokasi dan
  level dari nilai stack_position yang tercatat. Filter lama untuk link
  perhatian/customer/inbound tetap didukung; Reset membersihkan semuanya,
  pencarian dan status lalu kembali ke halaman pertama.
- Desktop satu baris; tablet/mobile menyesuaikan lebar. Kalender mobile
  mendapat lebar penuh agar tanggal tidak terpotong. Toolbar filter popup
  bawaan disembunyikan, gaya tabel/warna tetap mengikuti Inbound.
- 16 tes CageResource lulus (120 assertion), termasuk kombinasi filter,
  tanggal invalid, Reset dan status. Empat suite frontend lulus. Browser
  1440/900/768/390/320 memeriksa enam tab, urutan filter, pencarian/tanggal,
  Reset tanpa overflow atau error JS. Hanya admin.css dibangun; cache
  Blade diperbarui. Tidak ada migration/perubahan data bisnis.
  Bukti/backup: /tmp/kent-cage-list-20261021/.

## [x] Avatar memakai satu inisial nama — 21 Oktober 2026

- Inisial topbar sebelumnya mengambil huruf pertama dari dua kata,
  sehingga nama seperti Supervisor (Admin) menghasilkan S(. Kini cukup
  satu karakter pertama nama, uppercase dan mendukung Unicode.
- Nama/role dropdown serta avatar foto tetap. Empat contoh nama dicek,
  termasuk spasi awal dan huruf beraksen; cache Blade diperbarui.

## [x] Sidebar terbuka lebih sempit — 22 Oktober 2026

- Lebar expanded desktop/mobile turun 240px → 208px (13rem). Logo
  menjadi 88px, ruang brand dan jarak menu disesuaikan. Rail tertutup
  tetap 94px, toggle dan navigasi tetap menggunakan state Filament.
- Browser QA memeriksa lebar 208px pada viewport 1440/1024/390,
  buka/tutup dan rail 94px tanpa overflow. Empat suite frontend lulus.
  Hanya admin.css dibangun, cache Blade diperbarui. Tidak ada migration
  atau perubahan data bisnis. Bukti/backup: /tmp/kent-sidebar-compact-20261022/.

## [x] Deploy drawer Inbound gabungan 2+3 — 22 Oktober 2026

- Pilihan pemilik dari Site: header hijau lembut dengan status di samping
  nomor order, ringkasan pelanggan dan tiga fakta ringkas. Bagian bawah
  berupa accordion ber-preview dengan border tipis, gutter 14px/10px,
  dokumen terbuka awal; layanan, cage dan waktu tertutup.
- Footer: Cetak kuning, Ubah hijau, trash merah tanpa label panjang.
  Konfirmasi dan proteksi GuardedDelete, otorisasi, alur edit serta cetak
  tetap memakai action yang sama. Field detail dua kolom termasuk mobile.
- 27 tes terkait lulus (360 assertion); empat suite frontend lulus.
  Browser QA SQLite pada 1440/768/390/320 memeriksa render heading,
  ringkasan, posisi drawer di dalam viewport, warna tombol dan konfirmasi
  hapus tanpa mengeksekusi penghapusan; tidak ada error JavaScript.
- Build hanya admin.css, cache Blade diperbarui. Tidak ada migration atau
  perubahan data bisnis live. Backup/bukti: /tmp/kent-drawer-live-20261022/.

## [x] Koreksi gutter dan isi Cage drawer agar sesuai mockup — 22 Oktober 2026

- Padding form generik sebelumnya lebih spesifik dari aturan drawer.
  Override kini memakai scope modal dan hybrid: gutter isi 10px, header
  14px, section content 10px dan jarak accordion 8px.
- RelationManager saat inDrawer memakai tiga kolom Cage/SKU+dus, Lokasi,
  Status. Judul besar Hasil Penimbangan dan uraian total dihapus hanya
  dari drawer. Tambah Cage tetap tersedia lebih kecil; klik baris tetap
  membuka detail dan cetak label. Pagination aktif bila lebih dari 10 cage.
- Lebar minimum tabel halaman penuh dihapus pada tabel cage di drawer;
  kolom memakai lebar proporsional agar ketiganya terbaca di mobile.
- 14 tes terkait lulus (208 assertion), empat suite frontend lulus.
  Browser memeriksa 1440/390/320: gutter computed 10px, tiga kolom,
  tanpa judul/pagination berulang untuk order kecil, tombol Tambah Cage,
  tidak ada error JS. Pembulatan layout 320px ditoleransi sampai 1px.
  Build hanya admin.css, cache Blade diperbarui; data bisnis tidak diubah.
  Bukti/backup: /tmp/kent-drawer-density-20261022/.

## [x] Cage dalam order: preview minimal, tambah hanya mode edit — 22 Oktober 2026

- Preview mengganti RelationManager tabel dengan daftar tanpa header kolom,
  tombol tambah, atau pagination. Setiap baris menampilkan kode/SKU/dus,
  lokasi dan status; klik membuka drawer detail cage yang terotorisasi.
- Edit memiliki bagian Cage dalam order dengan tombol Tambah Cage.
  Action terdaftar sebagai anak action edit pada drawer induk, memakai
  InboundCageForm serta CreateInboundCage yang sama. Context edit dan hak
  canEdit diperiksa sebelum action tampil/dijalankan. Save cage kembali
  ke edit; event memperbarui ringkasan order. Form induk tidak bersarang
  dengan komponen Livewire RelationManager baru.
- 27 tes lulus (304 assertion), termasuk preview tanpa akses tambah,
  penambahan nyata pada SQLite lalu kembali ke edit, berat bersih,
  dan regression CageResource. Empat suite frontend lulus.
- Browser QA 1440/390/320 memeriksa preview list-only, drawer detail cage,
  edit, tombol tambah dan form asli. Build admin.css dan cache Blade
  diperbarui; tidak ada migration atau perubahan data bisnis live.
  Backup/bukti: /tmp/kent-cage-modes-live-20261022/.

## [x] Format cage lebih rapat: SKU · dus · lokasi — 22 Oktober 2026

- Baris atas tetap kode cage; baris bawah menjadi SKU · jumlah dus masuk ·
  lokasi (lokasi ditebalkan). Status tetap di sisi paling kanan. Padding
  baris turun 13px → 9px dan gap antarteks 4px → 2px. Berlaku preview/edit.
- Sesuai arahan terakhir bahwa detail cage tidak perlu dibuka dari sini,
  baris menjadi informasi statis. Tambah Cage tetap hanya pada edit.
- Browser QA 1440/390/320 memeriksa format, tanpa overflow/error JS,
  preview tanpa aksi tambah dan form Tambah Cage pada edit tetap terbuka.
  Empat suite frontend lulus. Hanya CSS admin/Blade diperbarui; data bisnis
  tidak diubah. Bukti/backup: /tmp/kent-cage-inline-20261022/.

## [x] Drawer tanda terima: header hijau dan footer berwarna — 22 Oktober 2026

- Header hijau lembut mengikuti drawer inbound. Unduh (biru), Cetak
  (oranye), Kembali (hijau) dipindahkan ke satu footer tetap, tanpa tombol
  duplikat di atas dokumen. Preview label cage tetap memakai kontrol lama.
- PDF dan isi cetak tetap sama; Kembali membuka kembali drawer order.
- 14 tes / 200 assertions lulus pada SQLite terisolasi; empat suite frontend
  lulus. Browser 1440/390/320 memeriksa header, urutan footer, fungsi cetak,
  kembali ke order dan tanpa overflow. Asset admin dan cache Blade diperbarui.
- Backup dan bukti: /tmp/kent-receipt-drawer-20261022/.

## [x] Kolom Tujuan outbound rata kiri — 22 Oktober 2026

- Isi tujuan rata kiri; bagian kota sebelum pemisah ditampilkan tebal,
  contoh Surabaya - Modern Trade. Deskripsi tetap normal dan bisa wrap.
  Teks di-escape sebelum markup tebal agar input tetap aman.
- OutboundPresentationTest: 4 tes / 31 assertions pada SQLite terisolasi.
  Tidak ada perubahan data bisnis atau format dokumen cetak.

## [x] Pick List langsung menampilkan antrean order — 22 Oktober 2026

- Antrean berpaginasi langsung terisi saat dibuka, dengan tab Semua,
  Perlu Alokasi, Siap Diambil, Sedang Diambil, Selesai; pencarian order/
  pelanggan, tanggal kirim dan Reset. Filter tetap tersimpan saat drawer
  ditutup. Jumlah dus rencana memakai konversi kg/ton yang dibulatkan ke dus.
- Order dibuka lewat floating drawer dengan header hijau, ringkasan dan
  daftar cage ringkas. Rincian FIFO/expiry/berat, peringatan, Ganti Cage dan
  penanganan kendala PDA tetap tersedia. Link ?outboundOrderId tetap membuka
  order terkait. Generate/Perbarui Alokasi memakai FifoService asli.
- Tahap antrean dihitung dari cakupan tiap baris SKU, actual dus untuk pick
  terkonfirmasi, klaim PDA dan progres pick. Kekurangan pada satu SKU tidak
  tertutup kelebihan SKU lain; cage yang dipakai beberapa baris dihitung sekali.
  Selesai di sini berarti pengambilan lengkap, bukan konfirmasi keluar gudang.
- 162 tes / 356 assertions lulus pada SQLite terisolasi (FIFO, PDA, role,
  presentasi, pagination/filter, lifecycle antrean dan shortage). Browser QA
  1440/390/320: antrean, drawer, kembali, cari/reset tanpa error JS/overflow;
  Generate nyata dan form Ganti Cage diuji hanya pada data SQLite QA.
- PostgreSQL live melalui GET read-only berhasil menampilkan antrean (200).
  CSS admin/Blade diperbarui; tanpa migration/perubahan data bisnis live.
  Backup dan bukti: /tmp/kent-pick-queue-20261022/.

## [x] Desain pilihan Forklift diterapkan ke workspace PDA — 22 Oktober 2026

- Hanya role Forklift pada /cold-storage/pda/workspace memakai view baru:
  header ringkas, kartu tugas bertumpuk kiri/kanan, daftar tugas berikutnya,
  dan navigasi bawah berlabel Pengambilan/Peletakan/Pindah lokasi/Peta/Antrean.
  Admin/Supervisor tetap memakai view PDA lama; back office tidak berubah.
- Tugas, penguncian PDA, server clock, IndexedDB kent-pda-v1, ID event dan
  sinkronisasi tetap memakai engine/service asli. Tidak ada reset antrean,
  migration atau perubahan data bisnis live. Peletakan/Pindah Lokasi membuka
  alur online asli; peta snapshot dan antrean dapat dibaca offline.
- Form scan → dus/timbang sisa → tinjauan memakai validasi asli. ZXing 0.21.3
  dibundel lokal untuk QR/barcode kamera/galeri; tidak tergantung CDN. Kamera
  dihentikan saat ditutup/halaman ditinggalkan. Guard mencegah perpindahan
  navigasi ketika form belum selesai. Laporan kendala tetap antre offline.
- Service worker memasukkan dependency dinamis, CSS, font dan gambar shell
  ke precache serta mengubah versi saat view berubah. API/login tidak dicache.
- 126 tes / 318 assertions lulus pada SQLite terisolasi (offline, sesi, role,
  kepemilikan/kendala dan view khusus Forklift); empat suite frontend lulus.
- Browser QA: decode QR nyata dari gambar, mismatch ditolak, timbang sisa
  wajib, antrean pengambilan bertahan reload offline lalu tersinkron online,
  laporan kendala offline/online, guard form dan peta; 390/320/768 tanpa
  overflow/error JS. Semua aksi bisnis uji hanya pada SQLite QA.
- Live HTTPS: Forklift memuat UI, snapshot, service worker dan peta tanpa
  error JS/overflow. Cek PostgreSQL read-only memverifikasi view khusus role.
  Bukti/backup: /tmp/kent-pda-deploy-20261022/.

### 2026-10-22 — Approved compact Forklift header deployed
- Replaced Forklift header with Kent green band: logo, PT Kent Cold Storage / Forklift, notification bell and profile avatar. Connection and queue indicators hidden from header; existing bottom queue navigation and offline engine IDs retained.
- Added accessible profile and notification popovers with Escape/outside dismissal. Profile shows authenticated operator username/name/device; notifications derive from actual tasks and pending local events, with per-user read state.
- Built and published PDA-only assets; refreshed Blade cache. Isolated PDA/role checks: 126 tests, 318 assertions passed. Frontend: all four suites passed. QA and live browser checks passed at 320/390/768px, including profile data, notifications, no horizontal overflow or JS errors; no live warehouse mutations submitted.

### 2026-10-22 — Reverse PDA header rounding
- Made green header straight and rounded the white content sheet's upper corners instead, consistently across workspace panes.
- Published rebuilt PDA assets and refreshed Blade cache. Live browser checks passed for profile/notifications and 320/390/768px without overflow or JS errors.

### 2026-10-22 — Remove green bottom strip on Forklift workspace
- Restored neutral white workspace background through bottom navigation area; green remains in header and controls, with white sheet's rounded upper corners preserved.
- Published PDA asset rebuild. Live browser checks passed at 320/390/768px with functioning popovers and no overflow or JS errors.

### 2026-10-22 — White bottom navigation with green active action
- Corrected the navigation tray itself to white, muted inactive labels/icons and Kent green fill only on the active action. Labels remain below icons.
- Published rebuilt assets; live responsive browser checks passed at 320/390/768px without JS errors or horizontal overflow.

### 2026-10-22 — Kent green navigation with glass active menu
- Set bottom navigation background to Kent green. Active menu uses the scan button's translucent white surface, subtle border and 7px backdrop blur; labels stay below icons.
- Published PDA assets and passed live browser checks at 320/390/768px without overflow or JS errors.

### 2026-10-22 — Match Forklift typography to admin/SPV
- Confirmed admin panel uses Inter. Replaced Forklift display font with existing local Inter throughout and enlarged “Siap ambil tugas?” from 22px to 28px (26px on narrow phones), with semibold emphasis.
- Published PDA assets; live browser checks passed at 320/390/768px with functioning profile/notifications, no overflow or JS errors.

### 2026-10-22 — Sticky Forklift header
- Kept header pinned to viewport top during scrolling, preserving the white rounded sheet edge. Anchored notification/profile popovers to viewport so they remain usable after scrolling.
- Published PDA assets; live browser checks passed for responsive widths, header top position after scrolling and profile opening after scrolling, without JS errors or overflow.

### 2026-10-22 — Consistent Forklift PDA menus
- Added dedicated Forklift-only online Peletakan and Pindah Lokasi pages inside the existing PDA shell, with the same sticky Kent header, profile/notifications, Inter typography and glass active navigation. Bottom links now open these pages rather than the admin shell; map and offline queue remain in the existing workspace.
- Reused ScanPutaway and MoveCage business operations through small Livewire presentation subclasses. Both pages use the shared HID/camera/gallery scanner; putaway keeps location suggestions, override reasons, pending cages and persisted operator history. Move keeps top-of-stack validation, destination/reason validation and movement history.
- Authenticated online pages use no-store and are excluded from service-worker shell caching. Component boot checks revalidate active Forklift role on Livewire updates. Admin/SPV views are unchanged.
- Validation: isolated SQLite PDA, roles, putaway and floor movement suites passed (170 tests, 548 assertions); all four frontend suites passed. QA browser exercised real scan validation; live read-only browser verified both menus, active navigation, sticky header/profile, scanner controls, map/queue navigation and 320/390/768px layouts without overflow or JS errors. Published assets and refreshed route/view caches.

### 2026-10-22 — Remove wrong-tab flash during PDA navigation
- Loaded workspace CSS from the document head rather than waiting for the dynamic UI module. Online menu HTML now hides Pengambilan and marks the actual destination active before initialization.
- Applied cached-shell hash destinations before first paint, preventing the home pane from briefly appearing when returning to Peta or Antrean.
- Refreshed live Blade cache. Live browser checks passed for normal navigation/header/scanner/profile at 320/390/768px. Cold-load checks with PDA JavaScript blocked confirmed styled destination-only content and correct active state for Peletakan, Pindah Lokasi, Peta and Antrean. No live warehouse action submitted.

### 2026-10-22 — Remove shared header horizontal seam
- Extended the sticky header's white curved edge by 2px to cover the compositor seam where it meets the white content sheet across all PDA tabs.
- Rebuilt/published PDA assets. Live responsive menu/header/navigation checks passed; inspected the resulting screenshot and confirmed the edge is continuous without a horizontal divider.

### 2026-10-22 — Deploy approved camera-first Peletakan
- Applied approved queue layout with Menunggu/Riwayat pill switch, visible pending cages and compact saved history. Replaced initial scan form with dashed camera tile; manual/HID input is collapsed by default.
- Added opt-in shared barcode scanner presentation: tapping opens the real camera directly, with flash capability detection and gallery decoding inside the full-screen scanner. Successful server confirmation closes the camera; error/pending states remain visible. Streams stop on close, page hide and backgrounding. Existing admin/SPV scanner presentation remains default.
- Reused existing QR/Code128 decoding and backend scan/override/location validation. No migrations or changes to warehouse business rules.
- Validation: isolated SQLite putaway/PDA suites passed (37 tests, 155 assertions); frontend suites passed including added supported/unsupported torch checks. QA browser verified real gallery QR decoding, server validation, camera stream lifecycle, switch/manual fallback and 320/390/768px fit. Live read-only camera/menu check passed without warehouse mutations. Published PDA assets and refreshed Blade cache.

### 2026-10-22 — Match Pindah Lokasi to camera-first Peletakan
- Applied the same direct camera tile, hidden manual/HID input and in-scanner flash/gallery controls to Pindah Lokasi. Replaced history accordion with Perpindahan/Riwayat pill switch and retained destination/reason form and existing movement rules.
- Isolated SQLite PDA/movement checks passed (39 tests, 245 assertions). QA browser validated camera stream lifecycle, gallery QR decode/error handling, manual fallback, switch and responsive widths. Live read-only camera/menu check passed without submitting movements. Refreshed Blade cache.

### 2026-10-22 — Deploy Forklift Denah Lorong room map
- Replaced the Forklift all-room tile wall with one selected room and row, row navigation arrows, and two-bank schematic showing at most eight locations per page. Long rows paginate; unassigned legacy rows remain accessible. Colors identify occupied, empty, full and blocked locations.
- Location taps open a compact bottom sheet with actual snapshot cage codes, SKUs, stack levels and top cage. Layout is explicitly a schematic of location order, not an invented surveyed warehouse floorplan. Admin/SPV generic PDA map remains unchanged.
- Preserved private snapshot/IndexedDB behavior. Fixed service-worker whitelist matching to strip tab fragments so offline reload of workspace#map uses the same cached shell while API/private online pages remain uncached.
- Validation: all five frontend suites passed, including new room/row isolation, natural sorting, legacy location, occupancy and offline fragment-cache checks. Isolated SQLite PDA feature checks passed (18 tests, 102 assertions). QA and live read-only browsers passed room/row navigation, eight-location limit, cage details, 320/390/768px fit and offline reload/detail opening. Published PDA assets and refreshed Blade cache; no warehouse mutations submitted.

### 2026-10-22 — Vibrant room digits in location codes
- Increased shared room accent saturation for location-code first segments: blue #006fe6, green #008a36, purple #7c25d9, orange #c76000, teal #008f83 and pink #d12772. Updated unknown-room fallback consistently in PHP/JS; preserved soft floor fills and red row / black column segments.
- Published full rebuilt assets and refreshed Blade cache. PHP location formatting checks passed (3 tests, 37 assertions); all 42 frontend checks passed. Live browser verified computed room digit colors in the cage table with no JS/server errors and no business mutations.

### 2026-10-22 — Align room-map controls in the map viewport
- Moved zoom in/out, reset and fullscreen into the map's top overlay aligned with the left back button. Converted the separate all-rooms text action into the fifth icon button in the right group.
- Left back appears only for row/location focus, avoiding a duplicate all-rooms action. Added its dynamic accessible label; on narrow screens its icon remains while all five right actions stay aligned without overlap.
- Published rebuilt assets and refreshed Blade cache. Frontend suites passed. QA and live browser checks verified alignment, exactly five right controls, all-rooms navigation, zoom/reset/fullscreen and 320/390px layout with no JS errors.

### 2026-10-22 — Simplify and balance room-map filter bar
- Hid the search and room labels visually while preserving their accessible label associations. Centered search, picker, totals and mode switch; balanced top/bottom spacing at desktop and mobile widths.
- Published rebuilt assets and refreshed Blade cache. Live browser verified hidden labels, equal vertical padding and no horizontal overflow at 1440/768/390/320px; existing map navigation and view controls passed without JS errors.

### 2026-10-22 — Deploy approved compact desktop putaway workspace
- Replaced tall pending-cage cards with compact selectable rows and highlighted the active cage. Added a mint header showing Cage → Lokasi → Konfirmasi and kept camera/gallery as secondary actions beside the primary scanner/manual flow.
- Replaced the location tile wall with chamber/row/column selection drawn from available locations. Selection still uses the existing server validation and final save path, including required override reasons and capacity/concurrency checks. Added a guarded restart action and a physical-check checkbox before the desktop confirmation button.
- Scoped presentation to the back-office putaway view; PDA views and shared camera decoder remain unchanged. Published rebuilt assets, refreshed Blade cache and restarted the web process.
- Validation: isolated SQLite peletakan/scanner checks passed (49 tests, 219 assertions); role/PDA checks passed (112 tests, 250 assertions); all seven frontend suites passed. Browser QA exercised camera, chamber/row/column changes, override reason, final save and responsive fit down to 320px. Live verification uses no warehouse save actions.

### 2026-10-22 — Center putaway history table
- Centered every history body cell to match the existing centered column headings. Rebuilt and published assets; live browser checked computed alignment for all headers and cells.

### 2026-10-22 — Remove duplicate room-map header action
- Removed the Pindah Lokasi header action from Peta Kamar; retained the existing warehouse tab and its role-based access. PHP syntax check and live browser verification passed.

### 2026-10-22 — Deploy refined location sidebar
- Applied approved mint header, compact vertical stack, distinct level colors (1 blue, 2 orange, 3 purple), and white selected-cage/detail surfaces outlined in the selected level color. Kept top-to-bottom ordering without a redundant Paling atas label on level buttons.
- Placed PDA/map-management links side by side as outlined buttons and defaulted the selection to the highest actual cage. Preserved real cage drawer actions, role-based links, occupancy and map controls.
- Rebuilt/published assets and refreshed Blade cache. All seven frontend suites passed. Live browser verified three distinct level colors, matching borders and white fills, level selection/detail navigation, footer alignment and 320/390px fit without JS errors or warehouse data mutations.

### 2026-10-22 — Polish location-panel header and actions
- Bolded DETAIL LOKASI and centered the location code and description. Matched the cage-detail button fill to the mint header; made both footer buttons dark green with bold white text and removed their arrows.
- Published rebuilt assets and refreshed Blade cache. Live browser verified computed alignment, weights, matching mint fills, dark-green footer buttons, no footer icons, cage-detail navigation and mobile fit.

### 2026-10-22 — Deploy compact two-column map cage drawer
- Applied selected concept one to the room-map cage drawer: maximum width 460px, content-driven height, mint header with localized status/stock-condition pills, location/level and stock summary, and compact two-column identity/date fields. Scoped geometry changes to this drawer only.
- Preserved existing read-only cage data and stale-cage fallback. Published rebuilt assets and refreshed Blade cache. All seven frontend suites passed; live browser verified 460px width, approximately 600px content height, full field groups, two-column fit at 320/390px, and footer close behavior without JS errors or warehouse mutations.

### 2026-10-22 — Movement history table and filters
- Replaced desktop movement history cards with a mint-header table: date, Cage ID, level change, source→destination location, reason, operator and time. Added case-insensitive cage/location/reason search, operator/date filters, reset and 20-row pagination.
- Kept the original PDA history collection and movement business flow intact. New audit queries retain operator visibility restrictions; invalid date filters yield no results rather than a database error.
- Validation: isolated SQLite floor/PDA tests passed (36 tests, 284 assertions), including filter/reset/visibility coverage; case-insensitive search check passed separately. Frontend checks passed. Live browser verified populated table, search/no-results, operator/date/reset and 320/390px fit without submitting movements. Published assets, refreshed Blade cache and restarted the web process.

### 2026-10-22 — Simplify outbound destination text
- Removed the redundant destination tooltip and bold city formatting; kept destination left aligned, wrapped and searchable. Refreshed Blade cache/restarted web. PHP syntax and live browser checks confirmed regular text with no tooltip markup.

### 2026-10-22 — Deploy approved compact outbound form
- Applied concept one: mint heading, compact customer/date/status/shipping fields, visible SKU rows with wider product selection and inline delete controls, followed by collapsed optional Plug In/Overtime fields. Removed redundant modal/section descriptions and service helper paragraphs.
- Retained required fields, customer-specific products, service duration validation, date-correction controls, locked confirmed-pick fields and transactional edit/create services.
- Validation: isolated SQLite outbound create/presentation/edit-guard tests passed (39 tests, 180 assertions); frontend suites passed. Live read-only browser checked modal width, removed descriptions, SKU addition, service expand/edit, cancellation and 320/390px fit without JS errors or creating orders. Published assets and refreshed Blade cache/restarted web.

### 2026-10-22 — Join outbound status tabs with table
- Matched inbound's status-tab/table wrapper spacing so the active tab joins the search/table surface without a gap. Matched count badges to inbound mint.
- Published assets/refreshed Blade cache. Live browser verified zero gap at desktop/mobile and working Draft tab switching without overflow.

### 2026-10-22 — Fix slow Pick List queue loading
- Profiled live read-only queue queries: status counts took ~1,123ms; EXPLAIN showed ~1,002ms in PostgreSQL JIT compilation of repeated correlated subqueries.
- Replaced correlated pick/line calculations with grouped aggregate joins, preserving per-line coverage, dus rounding, actual-vs-planned quantities, stage classification and uncached live results. Counts now take ~9ms; queue page query ~8ms. Aggregate values matched across all 118 live orders.
- Isolated SQLite Pick List suite passed (17 tests, 79 assertions), including partial coverage, mixed units, claims and filters/pagination. Restarted web; live browser tab opened with rows in ~354ms including browser/network, and verified stage filter/details/close without changing allocations.

### 2026-10-22 — Fix deployment-time 502 and gateway error handling
- Nginx recorded a prematurely closed POST /livewire/update at 22:51:14, matching the PM2 web restart timestamp exactly. Replaced single-process artisan serve with dedicated PHP 8.3 FPM pool coldstorage (4 workers, unprivileged coldstorage-web user, Unix socket), using Nginx FastCGI. Retired only the old cold-storage web PM2 entry; queue remains unchanged. Enabled FPM on boot.
- Added source read and storage/cache write/default ACLs for the dedicated user without changing environment contents. Enabled FPM OPcache timestamp validation. Repeated reload testing exposed default worker shutdown timing; set global process_control_timeout=60s. Three subsequent 20-request authenticated reload tests all returned 200. Normal code deploys now leave web running; deploy helper reloads FPM only when RELOAD_PHP_FPM=1 is explicitly requested.
- Handle Livewire 502/503/504 with a dismissible message that preserves current inputs and never auto-replays business requests; successful later requests clear it. Existing 419 recovery remains intact.
- Validation: 14 recovery unit tests passed and frontend suites passed. Live injected-502 tests verified safe notice, no raw HTML error modal, no replay, dismissal and recovery. Admin reports/invoices/cages/putaway/move rendered normally; health and static assets returned 200. Runtime configuration and deployment instructions updated; GitHub CI/CD remains disabled.

## 2026-10-22 — Consistent Pick List typography
- Matched Pick List status tabs to Inbound/Outbound: Inter 14px, weight 500, 20px line height; normalized queue text to the shared 13px/20px table rhythm and order-number weight to 700.
- Built and deployed frontend assets without restarting PHP-FPM. Live computed styles match Outbound tabs; stage filtering, order drawer and close passed, with no allocations changed (tab ready 350ms).

## 2026-10-22 — Seven-column Pick List queue
- Split the queue into Order, Pelanggan, Tujuan, Cage, Dus, Progres and Status. Only the order number is bold green; destination and other data use normal text. Kept progress bars and status pills, and display the complete destination.
- Added contained horizontal scrolling on narrow screens so all seven columns remain available. Built/deployed assets and cached Blade without service restart.
- Live checks passed: seven headers/cells, font weights, status pills, no page overflow at 1440/390/320px, stage filter and drawer open/close. No transaction data changed.

## 2026-10-23 — Denser Pick List table
- Reduced row minimum height from 64px to 48px, vertical padding from 12px to 8px, header padding to 9px, column gaps to 12px and progress spacing to 4px; retained readable fonts and all seven columns.
- Built and deployed CSS without restarting services. Live checks passed for compact row height, desktop/mobile overflow containment, column typography, stage filters and drawer open/close; no transactions changed.

## 2026-10-23 — Match outbound confirmations to putaway
- Applied the approved putaway visual layout to Scan Pick and Scan Gate Out: mint step strip with distinct current/completed stages, integrated white detail panel, 35% bounded queue, matching headings, spacing, rounded scanner actions and expanded manual scanner controls.
- Kept existing Livewire actions, quantities, reweigh/expiry checks, actual gate-out permissions and save flow. Shared scanner implementation remains unchanged.
- Frontend build and all seven frontend test suites passed. Live comparison of putaway/pick/gate-out verified mint headers, visible manual input, and no page overflow at 1440/390/320px with no JavaScript errors. Deployed assets and cached views without service restart or warehouse transactions.

## 2026-10-23 — Outbound detail drawer spacing and Pick List action
- Added 18px separation above the customer summary below the drawer header. Scoped override takes precedence over inherited hybrid drawer padding.
- Changed Pick List actions to blue (#2563eb), keeping their existing destination. Build, PHP syntax and live computed spacing/button color/link checks passed; deployed without service restart.

## 2026-10-23 — Green add-product button
- Kept Tambah produk beneath the product list, separate from whole-order save actions, and styled its shared create/edit repeater action in brand green with white text.
- Build and PHP syntax passed. Live create form checks passed for action styling, adding SKU rows, optional services and 320/390px layouts; no order saved. Deployed without service restart.

## 2026-10-23 — Approved Pick List compact allocation cards
- Applied concept one: 480px maximum drawer, compact order summary, bordered allocation cards, always-visible stock/expiry/weight facts and FIFO reason. Replaced the standalone Ganti Cage button with an integrated Ubah pilihan cage action.
- Existing override form, validation, permissions, warnings, issue resolution and allocation actions are unchanged; no invented inventory fields.
- Built/deployed assets and cached Blade without restarting services. Live checks passed for 480px width, visible details, 1440/390/320px drawer fit, and opening the original replacement form with no JavaScript errors or saved warehouse changes.

## 2026-10-23 — Seamless report dropdown filters
- Hidden visual labels for dropdown filters across all seven reports; supplied descriptive Semua pelanggan/produk/lokasi/kamar/status/cage/tipe/order outbound placeholders. Kept accessible input labels, date-range labels and all filter query behavior unchanged.
- PHP syntax and diff checks passed. Live checks passed across stock/location, aging, inbound, outbound, movement, occupancy and receivables reports for placeholders and visually hidden dropdown labels (after searchable controls initialize). PHP changes are live without restart.

## 2026-10-23 — Approved compact outbound operational queues
- Applied Daftar ringkas to Scan Pick and Scan Gate Out using a shared queue component. Rows show cage/SKU and location or verification state, with planned dus or picked time aligned right; a single local selected detail appears below the list.
- Preserved expiry/condition details, explicit expired warnings, original queue ordering/counts, and role-gated Catat Waktu Keluar action. No scan or confirmation business rules changed.
- Built/deployed assets and cached views without restart. All seven frontend suites passed; live checks passed for single selected detail, desktop/390/320px containment, and opening the actual exit form. No warehouse transactions saved.

## 2026-10-23 — Pick List column alignment
- Centered every queue column heading and only Order, Cage, Dus and Status body cells; customer, destination and progress stay left aligned.
- Frontend build and live computed alignment checks passed for all seven headers and cells. Assets deployed without restart.

## 2026-10-23 — Single report calendar control
- Combined existing date-range fields into one Kalender dropdown in report toolbars. Dari/Sampai segmented buttons switch the visible date input; selected bounds remain summarized inside and an active count appears on the trigger.
- Retained original Filament date state paths/query rules and reset behavior, with accessible labels. Reports without date fields and Invoice toolbar are unchanged.
- Built/deployed assets and cached Blade without restart. Live checks passed on stock/location, inbound, outbound and movement reports for calendar opening, boundary switching and close; date-filter update/reset and 390/320px layouts passed without JS errors.

## 2026-10-23 — Outbound report identifiers and vehicle filter
- Bold outbound order numbers and bold brand-green cage numbers in the report table.
- Replaced outbound-order selector with searchable distinct nonempty vehicle numbers. Filters picks through the related outbound order's exact vehicle number, preserving other filters and exports.
- PHP syntax, build and live checks passed for order/cage styling, selecting a vehicle and verifying every returned row's vehicle, plus reset. Deployed without service restart.

## 2026-10-23 — Match date control to neighboring filters
- Replaced the Kalender pill with an input-style dd/mm/yy control and right-aligned calendar icon. Matched dropdown height (40px desktop/44px touch), 12px corners and normal text; selected dates display in day/month/year format.
- Kept the existing Dari/Sampai dropdown and original date-filter bindings. Build, cached views and live checks passed on all four date-filtered reports, including exact control geometry, selecting/resetting dates and mobile fit. Deployed without restart.

## 2026-10-23 — Production report analytics, approved 20/40/40 layout
- Implemented all seven report tabs with two compact stacked KPIs (20%), a distribution bar chart (40%) and a line comparison/trend chart (40%). Preserved operational tables, exports, filters, date dropdown and period controls.
- Added ReportAnalyticsService with bounded SQL group aggregates from the complete filtered table query (not paginated records): room stock, customer inbound weight, outbound product dus and distinct orders, age buckets/weighted ages, movement types, and customer receivables. Time buckets track the applicable report period/date bounds and fill zero intervals.
- Stock/aging time charts show inbound dates of currently held inventory; receivables time chart shows issued dates of still-unpaid invoices. Occupancy compares current occupied vs bounded capacity per room, excludes blocked/unlimited locations from percentages and uses weighted aggregation for additional rooms. No historical snapshots are invented.
- Kept original getReportSummary API for existing totals, and added regression coverage for all-page/filter/period consistency, vehicle-filtered distinct outbound orders and real occupancy capacities. Updated existing layout and aging-period tests to the approved design/current period semantics.
- Validation: isolated SQLite report suite 79 tests / 373 assertions passed; all seven frontend suites passed. Live PostgreSQL browser checks passed on all seven tabs for 20/40/40 geometry, search/empty/reset, period changes and 390/320px layout with no JS errors. Existing date-picker regression checks passed on all four date-filtered reports. Built assets and cached Blade deployed without restarting PHP-FPM; no warehouse/financial data changed.

## 2026-10-23 — Interactive report chart tooltips
- Added Home-style dark floating tooltips to every report bar and line interval, showing full labels and exact values/units. Occupancy shows both occupied and capacity values together.
- Supports pointer hover, keyboard focus/Escape and mobile tap; keeps tooltip within viewport and clears stale details on filter updates/navigation/scroll. Delegated handlers survive Livewire renders; content is created as safe text nodes.
- Frontend build/all seven suites passed. Live checks passed for bar/line values, keyboard, hover leave, filter cleanup, occupancy detail, mobile tap/clamping and Home with no JS errors. Assets and cached Blade deployed without service restart.

## 2026-10-23 — Compact report charts and orange tracks
- Reduced chart minimum height 220→190px, line canvas 165→135px, bar top gap 22→14px and row gaps 14→12px; mobile minimum height 210→180px. Replaced muted bar remainders with orange #f5a623, retaining green actual values.
- Build and live checks passed for compact card height, computed orange color, functioning tooltip and 390/320px layout. CSS deployed without restarting services.

## 2026-10-23 — Separate invoice billing month column
- Moved the billing month/year from the invoice-number description into its own sortable Bulan / Tahun column immediately beside No. Invoice. Historical invoices retain a clear Tagihan historis placeholder.
- PHP syntax and live checks passed for separate cells and localized month text (September 2026). PHP update deployed without restart; no invoice data changed.

## 2026-10-23 — Bold invoice totals
- Set Total column text to bold, preserving currency formatting and amounts. PHP syntax and live computed font-weight (700) checks passed; deployed without service restart.

## 2026-10-23 — Seamless invoice filter toolbar
- Visually hidden Pelanggan/Status/Piutang dropdown labels, keeping accessible names. Placeholder text now reads Semua pelanggan, Semua status and Semua invoice, matching report filters.
- PHP syntax and live toolbar/filter status/reset checks passed. No invoice values or query rules changed; PHP deployed without restart.

## 2026-10-23 — Green e-Faktur export action
- Changed the e-Faktur header button to primary green, matching Invoice. PHP syntax and live matching background/white-text checks passed. No export ran and no invoice data changed.

## 2026-10-23 — Approved billing review table with Inbound-style drawer
- Replaced tall customer preview cards with concept-one compact table: customer/code, status, new line count, new estimated total, concise notes and Lihat rincian. Added customer/code search, readiness tabs and a compact overview while preserving month/customer filters and the existing preview calculator.
- Added a locked selected customer and validated drawer-opening action restricted to visible, rate-backed previews. Filtering clears stale selection. Drawer follows Inbound floating 560px geometry, mint header, sticky footer, totals and shared responsive billing-line details.
- Separated existing invoice references/amounts from new estimates. Deduplicated blocker/warning text, and correctly surfaces gate-out blockers as Tertahan instead of no-charge/ready status. No generation/calculation rules changed. Existing invoice action opens the established invoice drawer; eligible new previews link to the existing creation workflow without creating anything automatically.
- Validation: 15 preview tests / 45 assertions and 27 generation/gate-out tests / 107 assertions passed in isolated SQLite; all seven frontend suites passed. Live checks passed for review table, 560px mint drawer, unique notices, search/reset/status filters, close and body/drawer fit at desktop/390/320px. Actual page content and long table scroll stay bounded; no invoices or billing cursors modified.
- Built assets and cached Blade deployed without restarting PHP-FPM.

## 2026-10-23 — Billing preview concept three: clickable summary cards
- Moved three compact cards above the month/search/customer/reset toolbar: new estimate, ready customers and customers needing review. Review card uses the established warning palette; selected cards visibly filter the table. Existing-invoice status remains available.
- Kept summary totals/counts scoped to month/customer/search, independently of the selected readiness status, so switching cards preserves the comparison. Calculations and invoice generation remain unchanged.
- Validation: isolated preview suite passed (15 tests / 45 assertions), PHP syntax, Vite build and diff checks passed. Live browser checks passed for three cards, status actions, stable counts, search/reset and body fit at 1440/390/320px. Assets and Blade cache deployed without a PHP restart; no invoices created.

## 2026-10-23 — Billing toolbar consistency
- Removed the preview-mode and new-lines-only captions. Added explicit downward chevrons to the month/customer native dropdowns, preserving accessible labels and keyboard interaction.
- Matched Reset height, radius and typography to toolbar fields (40px desktop, 44px mobile).
- Vite build and live browser checks passed: captions absent, both chevrons present, all toolbar controls have matching heights and fit at 1440/390/320px. Blade/assets deployed without restart.

## 2026-10-23 — Rounded billing search focus
- Removed the inner rectangular input focus outline/ring; focus now highlights the existing rounded search container border.
- Vite build and live focused computed-style checks passed (no inner outline or shadow); search/reset remained functional. Assets deployed without restart.

## 2026-10-23 — Remove billing table heading
- Removed “Daftar pelanggan” above the preview table, retaining the customer count at the right.
- Blade cache compiled successfully and diff whitespace checks passed; deployed without restart.

## 2026-10-23 — Joined billing readiness tabs and toolbar
- Matched the inventory reference: rounded active readiness tabs connect directly to the shared filter/table surface; each status has a mint count badge scoped to month/customer/search.
- Moved filters inside the table panel and removed the redundant customer-count heading strip. Existing summary cards and billing logic remain intact.
- Vite build, Blade compilation and live browser checks passed: four counts, joined geometry, status/search/reset behavior and 1440/390/320px fit. Deployed without restart.

## 2026-10-23 — Open billing details from the whole row
- Removed the Lihat rincian action column and made customer rows open the existing validated detail drawer on click, Enter or Space. Added hover and keyboard-focus cues; empty state spans the remaining five columns.
- Vite build, Blade compilation and live checks passed: five columns, no detail buttons, and row click/Enter/Space all open the drawer. Assets deployed without restart; no billing data modified.

## 2026-10-23 — Stronger billing status pills
- Applied shared WMS red/blue/gray/green status surface and text tokens to preview-table and detail-drawer badges so fills remain clearly visible, matching standard tables.
- Vite build and live computed-color checks passed for current red/blue/gray statuses. Assets deployed without restart; no data changes.

## 2026-10-23 — Proportionate billing detail sidebar
- Reduced customer billing drawer width from 560px to 460px. Tightened header/body/footer spacing and typography, removed stacked margins between metadata/notices/totals, and aligned the final total in a single row.
- Uses existing responsive billing-line cards within the narrow drawer, keeping descriptions and financial values readable. Empty state is compact; status palettes and billing calculations unchanged.
- Vite build and live checks passed for two customer previews, 460px maximum width, 12px content gaps, close action, and drawer fit at 1440/390/320px. Assets deployed without restart.

## 2026-10-23 — Consistent plus labels on top-right create buttons
- Replaced Tambah with + on customer, product, pallet type, pricing type, rate and user header create buttons, matching existing + Lokasi/+ Cage actions. Updated their empty-state button references accordingly.
- PHP syntax checks and live checks for all six header labels passed. No records created and no action behavior changed; deployed without restart.

## 2026-10-23 — Align master detail drawers with operational drawers
- Compared the shared Inbound/Outbound floating drawer styles and applied a scoped master-data detail variant: 480px maximum width, mint header, compact heading/body/footer and two-column fields. Names/addresses span the full width; timestamps use Dibuat/Diperbarui labels.
- Applies to master-data list detail drawers, preserving rich operational drawers and all existing authorized edit/delete actions.
- PHP syntax and isolated drawer-navigation tests passed (5 tests / 41 assertions). Live open/close and overflow checks passed for Customers, Products, Pallet Types, Pricing Types and Rate Cards at 1440/390/320px. Built assets deployed without restart; no records changed.

## 2026-10-23 — Reuse existing detail drawer styling in all reports
- Report row detail drawers now reuse the exact compact master-detail variant already approved in preceding menus: mint header, 480px width, existing footer controls and two-column generated field layout. No new visual style or report calculations introduced; existing operational-record links retain their established drawers.
- PHP syntax and isolated drawer-navigation suite passed (5 tests / 41 assertions). Live row open/close and 1440/390/320px drawer overflow checks passed across all seven report tabs. Outbound verification used a non-link cell because its order link intentionally opens the existing operational drawer.
- PHP change deployed without process restart; no report or operational data modified.

## 2026-10-23 — Invoice charge cards from approved mockup
- Replaced wide invoice-line relation tables with a single-column native card grid: description and amount above cage, quantity/unit, duration, tariff and period dates in two columns. Removed duplicate table heading and draft helper paragraph; retained a concise locked-invoice notice.
- Existing Excel export and authorized draft-only manual create/edit/delete actions remain native Filament actions; manual-create label now uses plus icon + Baris Manual. Source cage remains clickable through the established detail drawer.
- Updated structured-period display assertions for cards. Isolated invoice structure/lock suites passed (17 tests / 190 assertions), covering persisted periods, exports and locked direct-action rejection. Vite build, Blade compilation and live cards/export-control checks passed; drawer fits 1440/390/320px. No live invoice changes or exports executed; deployed without restart.

## 2026-10-23 — Colored report drawer footer buttons
- Detail source-record actions in stock/aging drawers now use the established blue info button; shared table detail drawer Tutup uses primary green.
- PHP syntax and live computed-color/action checks passed in stock and aging reports; close behavior verified. Deployed without restart or data changes.

## 2026-10-23 — Balance invoice summary sections
- Made Ringkasan invoice and Rincian nominal headings semibold and reduced their section headers to 44px with 12px content padding, compact field gaps and tighter label/value spacing. Scoped to these two invoice sections, preserving existing drawer styling.
- PHP syntax, Vite build and live computed-style/layout checks passed for both headings, compact headers and 1440/390/320px drawer fit. Deployed without restart or data changes.

## 2026-10-23 — Fix actual invoice card grid and duplicate invoice navigation
- Corrected invoice relation rendering to use Filament Stack layout: contentGrid alone still produced a wide one-column table around the card. Cards now render outside any table, so descriptions and financial details wrap inside the drawer.
- Details expand per charge, with five charges per page by default, reducing vertical scanning. Native export and authorized create/edit/delete actions retained; financial values unchanged.
- Lihat Invoice in receivables now opens the existing invoice print/document route in a new tab, retaining the established company-identity confirmation, instead of dispatching another identical record drawer.
- Isolated structure/lock suites passed (17 tests / 195 assertions, including the grid-render regression assertion); live DOM checks confirmed no table ancestor, details expansion, card/drawer fit at 1440/390/320px and the invoice document URL/target. Built assets and Blade deployed without restart; no live billing writes.

## 2026-10-23 — Approved invoice concept one: continue inside the same drawer
- Split invoice infolists into summary and charge steps inside the same drawer. Tagihan footer action opens the charges; Kembali ke ringkasan restores the summary and resets scroll. Report footer keeps Lihat Invoice / Tagihan / Tutup; existing authorized edit actions remain available where previously present.
- Removed charge pagination, retaining compact expandable per-line calculations and all native export/draft adjustment permissions. The document action stays separate from drawer navigation and retains company-identity confirmation.
- Isolated structure, lock and record-navigation suites passed (22 tests / 236 assertions). Live checks passed from receivables and invoice lists: summary/charges/back, no pagination, close and 1440/390/320px fit. PHP syntax, Vite build and Blade compilation passed. Deployed without restart or billing writes.

## 2026-10-23 — Approved create-invoice concept two: live split preview
- Replaced the oversized two-step wizard with a compact 760px mint-header modal: customer/month fields on the left, immediate dry-run preview on the right; stacks on mobile. Removed repeated introductory copy and large step controls.
- Selection changes clear/recompute preview; empty/blocked/no-line states disable Buat Draft. Preview keeps unique blockers/warnings, expandable actual line details, subtotal/DPP/PPN/total, and the existing recalculation/locking generation path.
- Updated preview tests for immediate flow and added actual Livewire change/clear coverage. Isolated generation-screen tests passed (10 tests / 86 assertions), covering unfinished-month/prior-month blocking, read-only preview and generation recalculation. Live real-combobox/customer/month checks and 1440/390/320px modal fit passed; no live invoices created. Vite/Blade deployed without restart.

## 2026-10-23 — Invoice drawer mint header and distinct footer actions
- Added a scoped 480px mint-header invoice detail variant to list/report/shared record drawers. Print/document uses warning yellow, edit primary green, charges info blue. Removed footer Tutup for invoices (header close remains) and added a compact red trash action with existing delete authorization, server-side policy recheck and native confirmation.
- Table deletion uses GuardedDelete for friendly foreign-key failures; no policy or billing rules relaxed.
- Isolated drawer/lock tests passed (14 tests / 136 assertions), including Supervisor/Admin delete visibility and confirmation. Live checks passed for mint header, no Tutup, colored actions, trash confirmation only, and 1440/390/320px fit. No invoices deleted; assets deployed without restart.

## 2026-10-23 — Compact invoice editing with click-to-open help
- Moved invoice form section descriptions and field helper paragraphs into labeled information-icon actions. Clicking an icon opens the original context (including record-specific tax/status help); no permanent explanatory paragraphs clutter the form.
- Invoice edit drawers now reuse the same mint header, width and compact spacing as invoice detail, with tighter section headers/content. Existing live draft adjustments, status permissions and save behavior unchanged.
- PHP syntax, Vite build and isolated drawer/lock suites passed (14 tests / 136 assertions). Live checks passed for matching mint headers, absent permanent helper/description elements, click-to-open due-date explanation and 1440/390/320px fit. No live edits saved; assets deployed without restart.

## 2026-10-23 — Remove invoice trash hover label
- Suppressed the native title tooltip on invoice trash actions in table/shared drawers, retaining the accessible Hapus invoice label and existing confirmation behavior.
- PHP syntax and live title/tooltip/hover checks passed; deployed without restart or data changes.

## 2026-10-23 — Match invoice trash to Inbound button
- Switched invoice trash from iconButton to Inbound's hidden-label button pattern. Kept the white trash icon visible and suppressed only its spinner, while preserving request disabling and confirmation.
- PHP syntax, Vite and live checks passed for button variant, no hover title, steady icon/hidden spinner and confirmation opening. No invoice deleted; assets deployed without restart.

## 2026-10-23 — Approved edit concept one, deployed without Git push
- Invoice drawer edit now uses a compact form: Ubah Invoice heading with invoice number beneath, single read-only customer/method identity and status badge, plain two-column period/payment/status and nominal/PPN groups. Removed repeated identity inputs and stacked section cards while preserving existing field components and business callbacks.
- Group explanations use click-to-open information icons. Existing field help, status permissions, draft restrictions and save flow remain intact. Non-invoice edit drawers unchanged.
- PHP syntax, Vite build, Blade cache and isolated drawer/lock tests passed (14 tests / 136 assertions). Live checks passed for one identity, no section cards, info interaction, mint header and 1440/390/320px fit; no live edits saved.
- Deployed assets without process restart. Per explicit user instruction, changes remain uncommitted and have not been pushed; push is deferred until the user requests it at the end.

## 2026-10-23 — Approved full Rincian Tagihan tab
- Added the third Invoicing tab with an invoice-specific URL, compact customer/status/financial context and full-width persisted charge table. Source cage links, full periods, qty/unit, days, tariff and amount remain visible. Invoice selector uses clean URL navigation to avoid nested component remount/search races; Invoicing remains active in the sidebar.
- Drawer Tagihan actions link to the selected invoice on the new page. Removed duplicate charge managers from summary drawers and the unused back-navigation view. Existing print/confirmation behavior retained.
- Full-table mode reuses native invoice-scoped export, authorized draft-only manual/edit/delete actions and recalculation. Source relationships eager-loaded; pagination stays on the full page.
- Isolated invoice detail/structure/lock/navigation suites passed (28 tests / 280 assertions), including URL selection, invoice isolation, manual recalculation and access guards. Live selected-invoice navigation, switching, search and 1440/390/320px body fit passed without production billing writes. Assets, views and component/route caches deployed without process restart.
- Remote push was rejected by automatic approval review because it bundles the earlier deferred compact invoice edit changes with the new tab. Deployment is complete; awaiting explicit approval to push the combined commit to main.

## 2026-10-26 — Selective Gate/Security deployment
- [x] Fetched origin/main at c5ebff4 and applied only the Gate/Security update from 5d7774a, using the final merged versions of its shared progress component and stylesheet imports. Forklift/PDA changes from 580da3e remain excluded.
- [x] Deployed mobile Gate navigation, camera/gallery scanning, queue wait warnings and server-time confirmation receipts. Rebuilt the Gate/admin stylesheet and Blade cache; preserved every other existing asset manifest entry. No migrations, seeding, environment changes or process restarts.
- [x] Isolated verification passed: 184 PHP tests / 711 assertions covering Gate, role access, shared scanning and invoice/drawer regressions; frontend suites and Vite build passed. One unrelated Forklift presentation assertion also fails with the original Friday shared components, so its test and implementation were left unchanged.
- [x] Normal-login browser verification passed on the live server: Gate tabs/profile/connectivity and 320/390/1440px layouts, plus the invoice list and Friday full charge tab at 320/390/1440px. No live stock or invoice transactions were submitted. The health endpoint returned HTTP 200.
- [x] Compared hashes before and after deployment: all 731 previously tracked files outside the selected update were identical before this additive log entry. Friday invoice work is preserved. Deployment backup, selected-file manifest and verification logs are in /tmp/coldstorage-gate-20261026. No GitHub push performed.

## 2026-10-26 — Consistent information popovers
- [x] Replaced invoice field/section help and cage section help modals with one shared information popover, also used by invoice group headings and room-map guidance. Existing explanations, including record-dependent PPN/status text and map-mode guidance, are retained.
- [x] Popovers open beside their icons in the browser top layer, fit within the viewport, follow scrolling/resizing, support light dismissal and keyboard operation, and allow only one open at a time. Escape closes the explanation while preserving the parent drawer. Help clicks do not send Livewire requests.
- [x] Vite build and frontend suites passed. Isolated regression verification passed: 85 PHP tests / 735 assertions across invoices, locks, charge lines, drawers, cage management and Gate. Two unrelated InvoiceResourceTest cases also fail against the original source (outdated cage column expectation and incomplete preview mock); their tests and behavior remain unchanged.
- [x] QA and normal-login live browser checks passed for all 12 help icons (7 invoice, 4 cage, 1 map) at 1440/390/320px, including placement, single-open behavior, accessible expanded state and Escape preserving drawers. No business data was saved during live verification.
- [x] Deployed Blade cache and the rebuilt admin/map assets without restarting services or changing database/environment configuration. Unrelated tracked source files match the baseline. Backup and verification artifacts: /tmp/coldstorage-info-20261026.
- [x] GitHub publication is authorized by the user for this change. The deployment workflow was verified disabled_manually before publication. The publish integration preserves the Forklift/PDA changes already on origin/main while the live checkout retains its selective Gate deployment.

## 2026-10-26 — Steady trash icon in report cage drawers
- [x] Fixed the cage footer rule that displayed every SVG, including Filament's loading spinner. Only the trash icon is forced visible; the spinner stays hidden even when Livewire sets inline loading styles. Button disabling, permissions and delete confirmation remain unchanged.
- [x] Vite build and frontend suites passed. Browser preview and live verification passed in Stock by Location, Aging Stock and Cage drawers at 1440/390/320px: one visible trash icon at rest and during a simulated pending state, no visible spinner, disabled behavior preserved and no page overflow. No delete action was submitted.
- [x] Deployed only the stylesheet source and rebuilt admin CSS manifest entry, without service restarts or database changes. Backup and browser artifacts: /tmp/coldstorage-trash-20261026.

## 2026-10-26 — Rincian Tagihan header and table layout
- [x] Added a short page description and grouped page actions as Eksport, Print, then + Baris Manual. Export and manual creation open the existing invoice-scoped table actions; printing retains the existing company-identity confirmation. Role and Draft checks are revalidated when opening manual creation.
- [x] Moved search into the first table-header cell above the cage links, followed by Layanan, Periode awal, Periode akhir, Qty, Tarif, Jumlah and icon-only edit/delete actions. Layanan separates the pricing/service name from its original description and reference; duration remains below Qty. The search header remains available when no records match.
- [x] Existing embedded charge views retain their controls. The full-page table uses per-row editing/deletion without the leading bulk-selection column to preserve the requested column order. Search remains scoped to the selected invoice and also matches service names.
- [x] Vite/frontend verification and 36 PHP tests / 331 assertions passed, covering invoice isolation, manual-line recalculation, invoice locks, allowed header actions, role checks, and recovering from empty search results. QA and live normal-login browser checks passed at 1440/1024/390/320px, including dialogs, column order, search clearing, icon actions and locked invoices. No live business data was saved.
- [x] Deployed source, admin CSS and Blade cache without database/environment changes or service restarts. Unrelated tracked source and asset manifest entries were preserved. Backups, screenshots and logs: /tmp/coldstorage-charges-20261026.

## 2026-10-26 — Report-style filter toolbar for Rincian Tagihan
- [x] Replaced the search input inside the green column header with the same separate white filter toolbar used by Reports. The toolbar order is search, Layanan, Periode awal, Periode akhir, Qty, Tarif, Jumlah, Reset. Green column headings remain below it, beginning with Cage. Removed the obsolete header-search partial.
- [x] Added invoice-scoped service options, inclusive start/end date bounds and exact numeric filters. Shared service display helpers keep dropdown labels consistent with table rows. Zero qty/tariff and negative amounts work; Reset clears search and all filters. Header actions, invoice totals, source links and edit/delete locks retain their behavior.
- [x] Vite/frontend verification and 37 PHP tests / 359 assertions passed. QA and live normal-login browser checks passed at 1440/1024/390/320px for toolbar placement, service and qty filtering, Reset, search recovery, action dialogs and locked invoices. No live business data was saved.
- [x] Deployed source, admin CSS and Blade cache without database/environment changes or restarts. Unrelated source and asset manifest entries were preserved. Backups, screenshots and verification logs: /tmp/coldstorage-charge-filters-20261026.

## 2026-10-26 — Portal login terpisah untuk empat role

- [x] Pintu masuk Supervisor/Owner `/cold-storage/supervisor` dan Admin `/cold-storage/admin` memakai username/password; Forklift `/cold-storage/forklift` dan Gate/Security `/cold-storage/gate` memakai username/PIN 6 digit. Form memeriksa akun aktif dan role tujuan, menerima username huruf besar/kecil serta spasi tepi, membatasi percobaan, dan tidak mem-flash password/PIN.
- [x] Forklift menampilkan form login atau workspace pada URL yang sama. Login lama PDA menuju portal tersebut; Home back office pindah ke `/cold-storage/admin/home`, link Home dan redirect overview lama diperbarui. Login password kompatibel mengarahkan pengguna sesuai role, Gate langsung ke konfirmasi keluar gudang, dan logout kembali ke portal role masing-masing.
- [x] Portal menampilkan akun yang masih aktif beserta tombol ganti akun. Ganti dari Gate/Admin/Supervisor mengakhiri dan merotasi sesi secara eksplisit. Forklift tetap menggunakan Ganti Operator dengan pemeriksaan form, antrean lokal, dan claim perangkat yang sudah ada. Tidak menghapus atau memindahkan antrean maupun data bisnis.
- [x] PIN Gate dapat dikelola Supervisor melalui Users. Empat akun yang diminta pemilik telah dikonfigurasi pada database aktif dan diverifikasi tanpa mengganti ID/riwayat; perubahan kredensial dicatat melalui ActivityLogger. Nilai kredensial dan backup hash tidak ditulis ke dokumentasi/git.
- [x] Worker PDA mencakup portal Forklift dengan scope `/cold-storage/`, tetapi hanya menangani URL shell/aset dalam whitelist. Respons login/ganti akun tidak pernah menggantikan cache shell offline. IndexedDB dan kepemilikan antrean dipertahankan.
- [x] 268 tes PHP / 1.287 assertion lulus, termasuk login, akses role, Gate, sesi shift/expired, handover, Users, navigasi Home, branding dan aset. Build Vite, tujuh suite frontend, Pint dan git diff --check lulus. Pengujian worker juga memastikan login/portal role lain tidak dicache.
- [x] Chromium QA dan HTTPS live berhasil untuk keempat akun dengan username kecil, besar, dan campuran (12 login per environment), tampilan HP tanpa overflow/error JS, pergantian Gate ke Forklift dalam browser yang sama, perlindungan handover Forklift, serta reload offline URL Forklift dan pemulihan koneksi. Rute/Blade cache server sudah diperbarui, server QA dihentikan; tidak ada transaksi bisnis uji yang disimpan.
- Bukti pengujian: `/tmp/coldstorage-role-verified-tests.log`, `/tmp/coldstorage-role-home-tests.log`, `/tmp/coldstorage-role-frontend-final.log`, `/tmp/coldstorage-role-browser-qa.log`, `/tmp/coldstorage-role-browser-live.log`, dan screenshot `/tmp/coldstorage-role-browser/`. Tidak commit/push.

## 2026-10-27 — Deploy team operational simplification with existing role portals

- Integrated origin/main at 18b8e56 with the server's existing four-role portals, password/PIN login, operator handover and canonical Forklift offline shell. Kept upstream stricter cache validation and loading-dock behavior.
- Resolved login destination overlap and retained current Home URL. Navigation regression expectations now follow Kerja/Data and Cage under Warehouse; pending-cage reprint tests select history explicitly.
- Before promotion: isolated core tests passed (144 tests / 1,281 assertions), 250 other regression cases passed, and all 16 updated navigation cases passed. Seven frontend suites and Vite build passed.
- All three schema migrations passed against an isolated PostgreSQL clone. Browser checks passed on 22 authenticated staging screens for all four roles, including mobile work pages and Gate read-only mode.
- Deployment backs up source/assets/runtime cache and the database. Keeps existing credentials, permanent cage identities, historical two-stage transactions and invoices. New workflows use planned label destinations, optional cartons and one loading-dock finalization.
- Deployment evidence and rollback backup: /tmp/coldstorage-deploy-team-20261027/. Live verification results are recorded there after promotion. No GitHub push.

- Live deployment completed: all three migrations applied; four-role login and 22 authenticated browser screens passed. Source-read ACLs for coldstorage-web were explicitly restored after a portal smoke check caught Permission denied on the deployed UserRole file. Final portal checks pass without a PHP-FPM restart.
- Fifteen business-table snapshots retain identical original-column checksums and row counts. The existing sole admin account has the designated operational-master creation permission; the change is recorded in Activity Log. Preview server is stopped after verification.

## 2026-10-27 — Rename operational module tabs

- Inbound and Outbound tabs now read Proses and Daftar Transaksi. Routes, tab state and role permissions are retained. Updated the existing inbound label assertions; 16 navigation tests / 283 assertions passed.
- Refreshed live Blade cache; desktop/mobile label and navigation checks are recorded in /tmp/coldstorage-tab-labels-20261027/.


## 2026-10-27 — Perbaikan 419 pada Inbound/Outbound (live)

- Penyebab yang direproduksi: cache Filament `bootstrap/cache/filament/panels/admin.php` belum mendaftarkan InboundWork, OutboundWork, dan halaman baru lain. GET halaman tampil, tetapi request Livewire ditolak dengan `LivewireReleaseTokenMismatchException` (419). Penanganan lama keliru menyebut semua 419 sebagai sesi berakhir.
- Cache komponen live diregenerasi dengan `php artisan filament:cache-components`. Deploy script sekarang membangun ulang cache komponen sebelum route cache; rollback juga membersihkan cache komponen.
- Release mismatch mendapat respons terstruktur `X-WMS-Recovery: reload` dan pesan muat ulang, tanpa meminta login. Proteksi release dan CSRF tetap aktif.
- Untuk token CSRF lama, GET `/cold-storage/session-status` memeriksa akun aktif (no-store). Token diperbarui hanya jika ID akun sama. Simpan/cetak/scan tidak dikirim ulang otomatis. Pergantian akun meminta muat ulang secara manual.
- Sesi benar-benar habis: login dibuka di tab baru sesuai role; kembali ke tab asal memeriksa sesi lagi sehingga isian yang belum disimpan tetap ada. Gangguan koneksi ditampilkan sebagai gagal memeriksa sesi, bukan klaim logout.
- Notifikasi sesi ditempatkan dalam alur halaman di atas konten, di luar komponen Livewire, sehingga tidak menutupi tombol simpan pada desktop/mobile.
- Validasi: 31 PHPUnit tests / 338 assertions, build Vite, frontend suites dan tes tambahan release mismatch lulus. Browser live Admin/SPV: Inbound/Outbound dengan token lama lalu request baca ulang berhasil; desktop 1440px/mobile 390px tanpa overlap atau overflow; login ulang mempertahankan isian; beda akun dan release lama meminta muat ulang; tidak ada JavaScript error. Verifikasi baca-saja menunjukkan checksum 15 tabel bisnis tetap sama.
- Bukti dan backup privat: `/tmp/coldstorage-session-fix-20261027/` (browser-result.json, screenshots, source/cache backups, snapshots). Hanya bundle session-recovery yang dipromosikan; aset lama dipertahankan untuk tab yang masih terbuka. Tidak ada commit/push pada perbaikan ini.


## 2026-10-28 — Inbound: input kiri, preview label dan simpan/cetak kanan (live; belum push)

- Implementasi layout yang disetujui dari mockup: kiri berurutan Customer & barang, Cage & timbangan, Lokasi tujuan. Kanan menampilkan preview label dari customer/SKU/aset/tare/lokasi asli beserta tombol Simpan & Cetak. Berat/dus/lot pada preview mengikuti isian; barcode memakai BarcodeService yang sama dengan label cetak.
- Pilihan lokasi langsung di dalam kotak, tanpa popup atau peta yang harus digeser. User sudah mengonfirmasi memakai struktur live Kamar → Baris → Kolom/petak; level tumpukan tetap ditentukan saat petugas melakukan peletakan. Perubahan kamar menyaring baris dan petak; petak penuh/diblokir tidak dapat dipilih. Kapasitas tetap dihitung dalam slot cage termasuk reservasi inbound, bukan kg. Saran otomatis dan tombol Pakai saran tetap tersedia.
- Nomor lot dan validasi tare tetap wajib sesuai aturan yang ada. Tarif, status stok, expiry, koreksi tare, serta detail supplier/container/jasa tetap tersedia di Detail tambahan. Input cage menunggu customer/SKU siap dan input berat menunggu lookup tare agar data tidak tertimpa respons yang masih berjalan.
- Alur simpan tetap menggunakan InboundIntakeService: label diminta setelah transaksi tersimpan, customer/SKU dipertahankan, form cage berikutnya dikosongkan. Status tetap PENDING/menunggu peletakan; peta Warehouse mengikuti lokasi aktual setelah konfirmasi petugas.
- Validasi: 74 PHPUnit tests / 820 assertions lulus; sesudah tambahan sinkronisasi selector saat hydrate, 21 InboundWork tests / 179 assertions lulus. Build Vite dan 7 frontend suites lulus. Browser staging Admin/SPV memverifikasi input asli, cascade lokasi, barcode/net weight, simpan, callback cetak, cage berikutnya, serta validasi berat salah. Browser live Admin/SPV di 1440/1280/1024/768/390px memverifikasi preview dan lokasi tanpa overflow/JS/HTTP error; aksi simpan/buat/hapus diblokir dalam pengujian live.
- Deploy hanya source terkait Inbound dan entry Vite inbound-work (JS/CSS); entry lain dan aset lama dipertahankan. Cache Filament, route dan Blade diperbarui. Tidak ada migrasi atau perubahan aturan stok. Checksum 15 tabel bisnis sebelum/sesudah identik. Belum commit/push, sesuai permintaan user.
- Backup source, manifest, hasil tes, screenshot, snapshot, dan catatan file deploy tersimpan privat di `/tmp/coldstorage-ui-20261028/`. Staging memakai SQLite terpisah; server lokal dihentikan setelah verifikasi dan konfigurasi staging dikembalikan.


### 28 Oktober 2026 — Tombol ekspor di header Inbound
- Daftar Transaksi Inbound: tombol Input Inbound diganti Ekspor CSV di header halaman, tombol ekspor di header tabel dihapus agar hanya ada satu. Perubahan hanya pada InboundData; Outbound dan Warehouse tetap menggunakan aksi sebelumnya.
- Aksi header memakai exportCsv yang sudah ada, termasuk pencarian, filter, urutan, pemeriksaan akses, dan format CSV.
- Validasi: 27 tests / 376 assertions lulus di candidate dengan SQLite in-memory. Test ekspor terfilter memanggil aksi header baru dan memeriksa isi unduhan.
- Source dipromosikan ke server live, ACL PHP-FPM dan cache komponen Filament diperbarui. Tidak ada push Git. Bukti dan backup: /tmp/coldstorage-csv-header-20261028.


### 28 Oktober 2026 — Toolbar filter Daftar Transaksi Inbound
- Urutan desktop: Search bar | Status cage | Periode | Reset (ikon) | Kolom. Tidak ada ringkasan/chip filter aktif atau tombol Filter tambahan. Mobile menyesuaikan lebar layar.
- Status menggunakan lifecycle cage yang sudah ada. Periode: semua tanggal, hari ini, 7 hari terakhir, bulan ini, atau rentang sendiri; validasi tanggal juga di server. Reset menghapus pencarian dan seluruh filter. Pemilih Kolom tetap berfungsi dan ekspor CSV memakai hasil filter.
- Pengaturan ini hanya pada InboundData. KentTable.withColumnPicker menerima boolean opsional (default true) agar dropdown kolom dapat dipindahkan ke toolbar khusus tanpa duplikasi.
- Validasi: 43 tests / 474 assertions, 7 frontend tests, browser Admin dan Supervisor (status, periode cepat/custom, reset, CSV, kolom; 1440/1024/768/390 px) lulus di SQLite terisolasi. Build berhasil. Stylesheet publik HTTP 200 dan cocok byte-for-byte dengan aset deployment.
- Source dan aset admin CSS dipromosikan, manifest entry lainnya dipertahankan; cache komponen/Blade serta ACL PHP-FPM diperbarui. Preview lokal dihentikan. Tidak ada push Git. Backup/bukti: /tmp/coldstorage-inbound-filters-20261028.

- 28 Oktober 2026: teks penjelasan "Satu baris per siklus cage…" di Daftar Transaksi Inbound dihapus sesuai permintaan. Blade cache diperbarui; tanpa push Git.

- 28 Oktober 2026: label pilihan default filter status Inbound menjadi "Semua status cage". View live dan candidate cocok; cache Blade diperbarui; belum push Git.

- 28 Oktober 2026: dropdown Periode di Daftar Transaksi Inbound diganti satu kolom tanggal dd/mm/yy dengan ikon kalender, langsung memfilter tanggal penerimaan yang dipilih. Menu preset/rentang tanggal dan helper khusus periode Inbound dihapus. Reset mengosongkan tanggal/pencarian/status; CSV mengikuti filter tanggal. Kalender Filament mendukung state tanggal maupun datetime internal. Validasi: 28 tests / 397 assertions, browser Admin/SPV (pilih tanggal via ikon/kolom, hasil kosong tanggal lain, ekspor, reset, kolom, desktop/mobile) dan Vite build lulus. Source/CSS/cache Blade live diperbarui; CSS publik HTTP 200 dan sama dengan aset lokal. Bukti: /tmp/coldstorage-inbound-date-20261028. Belum push Git.

- 28 Oktober 2026: Daftar Transaksi Inbound ditambah tab Semua / Draft / Proses / Selesai dengan badge jumlah order (satu order berisi beberapa cage dihitung sekali), memakai gaya tab status yang sama dengan Invoice dan menyatu dengan panel tabel. Tab mengisi filter order_status yang sudah ada; pencarian/status cage/tanggal dan CSV tetap mengikuti kombinasi filter. Reset mengembalikan tab Semua. Tidak mengubah status/transaksi bisnis. Validasi: 29 tests / 434 assertions; browser Admin/SPV desktop/mobile termasuk semua tab, CSV, reset dan keselarasan tab/tabel lulus. Source PHP/Blade dipromosikan, cache view dan ACL diperbarui; preview dihentikan. Bukti: /tmp/coldstorage-order-tabs-20261028. Belum push Git.

- 28 Oktober 2026: Daftar Transaksi Inbound memakai konsep Aksi sejajar. Header kolom menjadi Aksi; tiga tombol selalu ada: Lanjut (Draft/Proses) atau Koreksi (Selesai), Label, dan Tanda Terima. Label tanpa cage/aset tampil disabled abu-abu, tanpa href; dokumen lain mengikuti ketersediaan order. Label intake dan label aset legacy mempertahankan route masing-masing. Tidak mengubah alur/cetak/status bisnis.
- Kolom Aksi Inbound menonaktifkan pembungkus klik baris Filament agar tombol disabled tidak menjadi tombol bertumpuk di DOM atau membuka drawer. Tombol sejajar, ringkas; tabel tetap dapat digeser horizontal pada mobile. Outbound/Warehouse mempertahankan aksi sebelumnya.
- Validasi: 41 tests / 606 assertions; build + 7 frontend suites; browser Admin/SPV memeriksa tiga tombol per baris, keadaan kosong, klik disabled tidak membuka baris, label intake popup, PDF label aset dan tanda terima, navigasi koreksi, serta 1440/1024/768/390 px. Seluruhnya lulus di preview SQLite terisolasi.
- Source Blade/PHP/CSS dan hanya entry admin CSS dipromosikan; cache Blade serta ACL PHP-FPM diperbarui. Aset publik HTTP 200 dan identik dengan file deployment. Preview dihentikan. Backup/bukti: /tmp/coldstorage-inbound-actions-20261028. Git belum dipush.

- 28 Oktober 2026: default pemilih Kolom Inbound diubah menjadi semua 24 kolom dicentang/terlihat. Key preferensi diberi versi agar sesi lama mulai dengan default baru saat halaman dimuat ulang; perubahan pilihan berikutnya tetap disimpan oleh Filament. Hanya InboundData berubah. Validasi: 29 tests / 434 assertions, browser Admin/SPV memastikan semua dicentang serta hide/show SKU bertahan setelah reload. PHP dipromosikan ke live, ACL PHP-FPM diperbarui, preview dihentikan; tidak ada build aset atau push Git. Bukti: /tmp/coldstorage-all-columns-20261028.

- 28 Oktober 2026: nama kolom tanggal Inbound menjadi "Tanggal Penerimaan" melalui field labels bersama, sehingga header tabel, pemilih Kolom, dan header ekspor CSV konsisten. Label tanggal Outbound/Stok tetap. Validasi PHP lint dan pemetaan ketiga jenis tabel lulus; file live/candidate cocok, ACL PHP-FPM diperbarui. Belum push Git.

- 28 Oktober 2026: Customer & barang pada form Inbound memakai konsep Sejajar ringkas: customer 5/12 dan SKU 7/12 (mobile bertumpuk), ikon field, tombol tambah (+) bulat di samping label, daftar pilihan rapat tanpa centang dan tanpa kontrol kosongkan. Komponen Select/aksi create Filament tetap dipakai; pencarian, lingkup SKU per customer, izin master, pencegahan duplikasi, saran lokasi, serta cetak tidak diubah.
- Form utama memakai novalidate agar pesan wajib isi/validasi tampil lewat validasi server di form, bukan balon native browser. Validasi server tetap berlaku.
- Validasi: 62 tests / 640 assertions, build + 7 frontend suites lulus. Browser Admin/SPV di preview SQLite memeriksa posisi/lingkaran tombol tambah, dropdown tanpa centang/clear, form tambah, desktop/mobile (1440/1280/1024/768/390), simpan + cetak satu cage dan konteks customer/SKU bertahan, serta berat tidak valid menampilkan error inline.
- Tiga source file dan hanya entry inbound-work JS/CSS dipromosikan ke live; aset lama dipertahankan, entry manifest lain tidak berubah. Cache Blade dan ACL PHP-FPM diperbarui. CSS/JS publik HTTP 200 dan identik dengan aset deployment. Preview dihentikan. Backup/bukti: /tmp/coldstorage-customer-ui-20261028. Tidak ada push Git.

- 28 Oktober 2026: judul bagian "1. Customer & barang" diperbesar dari 15px menjadi 17px dan memakai hijau Kent (#07513d), khusus bagian Customer & barang. Build dan 7 frontend checks lulus; browser preview memastikan computed style 17px/rgb(7,81,61). Source dan hanya manifest entry inbound-work beserta aset terkait dipromosikan ke live; aset publik identik dengan lokal. Bukti: /tmp/coldstorage-title-20261028. Belum push Git.

- 28 Oktober 2026: judul "2. Cage & timbangan" dan "3. Lokasi tujuan" disamakan dengan bagian 1: 17px dan hijau Kent (#07513d). CSS hanya menarget ketiga bagian bernomor. Build berhasil, browser preview memastikan ketiga judul identik, aset publik cocok byte-for-byte. Hanya CSS dan manifest entry inbound-work/aset terkait dipromosikan; belum push Git. Bukti: /tmp/coldstorage-all-titles-20261028.

- 28 Oktober 2026: bagian 2 Cage & timbangan memakai pilihan Timbang berurutan: barcode cage di atas, lalu berat kotor − tare = berat bersih; koreksi tare inline dilipat dan alasan perubahan tetap wajib. Field/validasi scan, tare, berat dan layanan intake lama dipakai kembali. Berat bersih dan tare ditampilkan melalui partial Blade hasil make:view, mengikuti state Livewire.
- Lot, dus opsional, expiry dan status dipisah ke bagian 3 Detail barang dengan susunan dua kolom dasar; pengiriman/penagihan tetap dilipat. Lokasi tujuan menjadi nomor 4. Preview label, simpan dan cetak tetap mengikuti rangkaian yang sama. Pilihan desain detail barang berikutnya hanya dalam mockup.
- Validasi: 45 PHP tests / 436 assertions dan build + 7 frontend checks lulus. Browser Admin/SPV memeriksa perhitungan, koreksi tare, alasan wajib, pemisahan field, layar 1440/1280/1024/768/390/320; simpan-cetak berhasil di SQLite terisolasi dan konteks customer/SKU tetap. Tiga konsep Detail barang juga lolos interaksi dan layout mobile.
- Source dan hanya entry inbound-work JS/CSS dipromosikan; cache Blade dan ACL PHP-FPM diperbarui, CSS/JS publik identik dengan lokal. Preview dihentikan. Tidak push Git. Backup/bukti: /tmp/coldstorage-sequential-weight-20261028. Mockup: konsep-detail-barang.html di direktori visualisasi thread.

- 28 Oktober 2026: bagian 3 Detail barang memakai pilihan Satu baris: lot, dus, kedaluwarsa, status sejajar; Pengiriman (supplier/container/ASN) dan Penagihan & layanan (tarif/plug in/overtime) langsung terlihat tanpa accordion. Tujuh isian opsional diberi hint Opsional. Grid mengikuti lebar kartu: 4/3 kolom pada desktop, 2/1 saat sempit. Field Filament, aturan wajib tarif sesuai customer, default tarif, validasi, serta read-only metadata order tersimpan dipertahankan.
- Validasi: 45 tests / 437 assertions dan build + 7 frontend checks lulus. Browser Admin/SPV memastikan seluruh isian terlihat, hint opsional, layout 1440/1280/1024/768/390/320, default/ganti tarif, lot/tarif wajib, serta simpan-cetak untuk isian lengkap dan opsional kosong. Pemeriksaan SQLite memastikan dus, expiry, berat, supplier/container/ASN, jam layanan, dan tarif terpilih tersimpan sesuai input.
- Source dan hanya entry inbound-work JS/CSS dipromosikan ke live; akses PHP-FPM diperbarui, aset publik identik dengan lokal. Preview dihentikan. Backup/bukti: /tmp/coldstorage-detail-inline-20261028. Tidak push Git.

- 28 Oktober 2026: garis horizontal pemisah Pengiriman serta Penagihan & layanan pada Detail barang dihapus. Kedua judul diberi highlight mint mengikuti token --wms-selected (#dceae5), teks hijau Kent; highlight mengikuti lebar teks. Build lulus, browser memastikan border-top 0px dan warna kedua heading benar, layout mobile tanpa overflow. Hanya CSS dan entry inbound-work/aset terkait dipromosikan; aset publik identik dengan lokal. Preview dihentikan, belum push Git. Bukti: /tmp/coldstorage-mint-subheadings-20261028.

- 28 Oktober 2026: tare pada bagian 2 kini berupa satu input yang selalu terlihat di tengah baris Berat kotor − Tare = Berat bersih. Placeholder tare duplikat dan accordion Koreksi tare dihapus. Input tare otomatis dari scan, dapat diedit langsung; kalkulasi preview mengikuti perubahan. Alasan perubahan tare selalu terlihat, disabled/abu-abu bila nilai masih bawaan; aktivasi mengikuti predicate wajib alasan yang sama dari InboundCageForm. Validasi, minimal alasan 5 karakter, pengisian ulang saat scan dan audit penyimpanan dipertahankan.
- Validasi: 45 tests / 438 assertions, build + 7 frontend checks lulus. Browser Admin/SPV memeriksa tare tunggal, alasan selalu terlihat, aktif/nonaktif sesuai koreksi, rescan cage berbeda mengisi tare dan membersihkan alasan, berat tidak valid, alasan wajib, responsive 1440/1280/1024/768/390/320, simpan-cetak dan reset. Data preview tersimpan cocok (tare normal 20/net 300 tanpa alasan; koreksi 25/net 295 dengan alasan).
- Source dan hanya manifest entry inbound-work/aset terkait dipromosikan; akses PHP-FPM diperbarui, aset publik identik dengan lokal. Preview dihentikan; tidak push Git. Backup/bukti: /tmp/coldstorage-visible-tare-20261028.

- 28 Oktober 2026: Lokasi tujuan mengikuti mockup Saran di atas + petak. Saran otomatis dalam panel mint, tombol Pakai saran pill tanpa ikon; pilihan kamar langsung terlihat, lalu klik petak baris-kolom tanpa popup/pan/konfirmasi tambahan. Full/diblokir disabled dengan pola berbeda; petak tidak dipetakan tidak dibuat sebagai lokasi. Sisa slot berupa pill kuning di kanan, tanpa teks Sesuai saran atau helper peletakan yang diminta dihapus.
- Data lokasi menggunakan locationData, saran lama dan chooseLocation; hitungan kapasitas tetap mencakup STORED/PARTIAL dan reservasi PENDING. Browse kamar mengosongkan tujuan sampai petak dipilih, dengan validasi kamar yang sah; API dropdown lama dipertahankan untuk kompatibilitas. Pilihan petak/saran membersihkan error lokasi lama. Grid 8–10 kolom dari data live menjadi baris petak yang membungkus pada layar sempit, tanpa scroll horizontal. Posisi aktual belum dikonfirmasi saat admin menyimpan.
- Validasi: 45 tests / 452 assertions dan build + 7 frontend checks lulus. Browser Admin/SPV memeriksa pemilihan kamar/petak, kembali ke saran, reservasi penuh, blocked, kapasitas unlimited, grid 10 kolom dan baris sparse, draft/reload, pill kapasitas, desktop/mobile 1440/1280/1024/768/390/320. Simpan-cetak di SQLite terisolasi berhasil; HTML label berisi tujuan 4-02-10, data cage tetap PENDING dengan location_id null dan planned_location_id sesuai pilihan.
- Empat source file dan hanya entry inbound-work JS/CSS dipromosikan. Cache Blade dan ACL PHP-FPM diperbarui; aset publik identik dengan lokal. Preview dihentikan; tidak push Git. Backup/bukti: /tmp/coldstorage-location-grid-20261028.

- 28 Oktober 2026: Detail barang disusun sesuai mockup kanan-kiri: Pengiriman di kiri (Supplier, No. container, No. ASN), Penagihan & layanan di kanan (Jenis tarif, Plug in, Overtime), masing-masing tiga isian vertikal. Empat isian utama tetap di atas. Heading mint tanpa garis pemisah, semua isian langsung terlihat. Grid memakai shared row tracks sehingga pasangan baris sejajar walau helper tarif lebih panjang; pada lebar konten <=500px kedua kelompok bertumpuk.
- Validasi: 45 tests / 452 assertions serta build + 7 frontend checks lulus. Browser Admin/SPV memeriksa 10 isian dan hint opsional, default/pilihan tarif, pengisian, kesejajaran tiga pasangan baris, desktop/mobile 1440/1280/1024/768/390/320 tanpa overflow. Validasi dan metadata readonly setelah order tersimpan tetap memakai aturan sebelumnya.
- Hanya InboundWork.php, CSS inbound-work, manifest entry inbound-work dan aset terkait dipromosikan. ACL PHP-FPM diperbarui, aset publik identik dengan lokal, route live merespons redirect login sebagaimana mestinya. Preview dihentikan; tidak push Git. Backup/bukti: /tmp/coldstorage-detail-sides-live-20261028.

- 28 Oktober 2026: navigasi Warehouse diubah menjadi Peta Kamar → Pindah Lokasi → Detail Cage. Daftar Cage diganti label/title Detail Cage dan referensi tombol kembali serta pesan invoice disamakan. Klik sidebar Warehouse membuka Peta Kamar untuk semua role yang diizinkan; daftar/riwayat cage dan akses backoffice tetap di URL yang sama. Role forklift tetap tidak mendapat tab Detail Cage.
- Validasi: CageResourceTest, SidebarStructureTest, OperationalDataStructureTest lulus (63 tests / 489 assertions). Browser Admin/SPV memastikan link sidebar ke peta, urutan tiga tab, navigasi setiap tab, aria-current, title Detail Cage, serta tampilan desktop/mobile. Perubahan hanya PHP/Blade/tests; aset frontend tidak dibangun atau diganti. Source dipromosikan, cache Blade dan ACL PHP-FPM diperbarui; ketiga route publik merespons redirect login (302). Preview dihentikan; tidak push Git. Backup/bukti: /tmp/coldstorage-warehouse-tabs-20261028.

- 28 Oktober 2026: perbaikan tinggi panel Warehouse/Peta Kamar. Sebelumnya panel kanan mengikuti isi: pada viewport 1440px, peta ~786px sedangkan detail 1 level ~617px dan 5 level ~841px. Pada desktop >=1200px grid kini stretch; sidebar relatif dengan panel detail mengisi tinggi peta secara absolut. Header/footer tetap, isi detail memakai flex min-height:0 dan overflow-y:auto; tumpukan panjang menggulir di area isi tanpa mengubah tinggi kedua panel. Mobile tetap bertumpuk dengan tinggi natural.
- Validasi: build dan 7 frontend suites lulus. Browser Admin/SPV mengecek 0/1/5/12 level, 2D/3D pada 1920/1440/1280/1200/1199/768/390/320px, tepi atas-bawah sejajar, tinggi peta/tombol Kelola Lokasi stabil, semua level/detail dapat digulir dan difokuskan, tanpa overflow horizontal, serta masuk/keluar fullscreen. Pengujian dengan bundle JS live juga lulus (satu proses browser terhenti saat login supervisor; supervisor diuji ulang pada browser baru dan lulus). Data uji hanya simulasi DOM, tanpa mutasi data live.
- Hanya CSS sumber dan stylesheet hasil build room-map dipromosikan. Manifest entry room-map ditambah CSS; JS serta seluruh dependency dan entry lain dipertahankan. ACL PHP-FPM diperbarui; aset CSS publik identik dengan lokal, route live 302 ke login. Preview dihentikan; tidak push Git. Backup/bukti: /tmp/coldstorage-room-panel-alignment-20261028.

- 28 Oktober 2026: Pindah Lokasi mengikuti mockup tiga langkah sejajar. (1) Scan/ketik nomor cage lalu Enter/tombol cari, hasil berisi customer/barang/lokasi asal. (2) Kamar dan petak visual langsung terlihat, alasan perpindahan beserta pilihan cepat ada di sini. (3) Ringkasan cage, asal dan tujuan/level otomatis dengan tombol Konfirmasi Pindah. Semua kolom terlihat sebelum pencarian; konten sempit/mobile bertumpuk. Riwayat dan filter lama dipertahankan.
- Pilihan petak memperlihatkan lokasi asal, penuh (termasuk reservasi PENDING) dan blocked sebagai disabled; kapasitas null tetap unlimited. Preview level memakai maksimum stack_position/jumlah cage aktual +1, sesuai FloorLocationService. Penetapan kamar/baris/kolom tetap divalidasi server dan transaksi service lama tetap menjaga top cage, alokasi pick, kapasitas serta jejak perpindahan. Lookup cageId/resolvedBarcode dikunci, perubahan nomor membatalkan lookup dan tombol konfirmasi langsung nonaktif di browser; perlu cari/scan ulang sebelum menyimpan. Tidak ada perubahan schema/data bisnis live.
- Validasi: FloorLocationWorkflowTest + SidebarStructureTest lulus (59 tests / 349 assertions), build + 7 frontend suites lulus. Browser Admin/SPV memeriksa ketiga kolom sejak awal, alasan di langkah 2, scan Enter dan cari manual, cage tertutup/tidak ditemukan, petak asal/full/blocked/unlimited, level tujuan otomatis, penggantian barcode, responsif 1440/1280/1024/768/390/320, simpan dan reset. Transaksi SQLite terisolasi menghasilkan level 6 dan 7 di tujuan serta movement log; cage identity, berat/dus dan tanggal masuk tetap sama.
- Empat file scoped dan hanya manifest entry admin CSS/aset terkait dipromosikan; entry/aset lain termasuk perbaikan tinggi panel peta tetap dipertahankan. Cache Blade serta ACL PHP-FPM diperbarui, stylesheet publik identik dengan lokal, route Pindah Lokasi live 302 ke login. Preview dihentikan; tidak push Git. Backup/bukti: /tmp/coldstorage-move-deploy-20261028.

- 28 Oktober 2026: setiap baris petak tujuan Pindah Lokasi menjadi accordion native details/summary dengan chevron. Awalnya semua tertutup, hanya satu baris terbuka dalam satu waktu; klik/Enter pada judul menampilkan petak. Key berbasis kamar/baris dan wire:ignore.self mempertahankan status buka/tutup saat Livewire memperbarui pilihan atau alasan. Pilihan petak/ringkasan tetap ada ketika baris ditutup; pergantian kamar memulai baris baru dalam keadaan tertutup. Status asal/full/blocked tetap disabled.
- Validasi: FloorLocationWorkflowTest lulus (29 tests / 233 assertions), build + 7 frontend suites lulus. Browser Admin/SPV memeriksa kondisi awal tertutup, klik/keyboard Enter, hanya satu baris terbuka, pemilihan petak dan alasan mempertahankan baris terbuka, penutupan manual tetap saat refresh, pemilihan kamar, serta layout 1440/1280/1024/768/390/320 tanpa overflow. Tidak ada transaksi/data live yang diubah untuk pengujian ini.
- Hanya template Pindah Lokasi dan CSS silverline serta entry admin CSS/aset terkait dipromosikan. Cache Blade dan ACL PHP-FPM diperbarui; stylesheet publik identik dengan lokal dan route live 302 ke login. Preview dihentikan; tidak push Git. Backup/bukti: /tmp/coldstorage-move-accordion-20261028.

- 28 Oktober 2026: placeholder Pilih petak dan ruang kosong ringkasan tujuan pada Pindah Lokasi dihapus. Sebelum ada pilihan, daftar baris/legenda langsung lanjut ke Alasan perpindahan; setelah dipilih, kode tujuan dan kapasitas tetap ditampilkan. Hanya template berubah, aset frontend tidak dibangun/diganti. FloorLocationWorkflowTest 29 tests / 233 assertions lulus; cache Blade dan ACL PHP-FPM diperbarui, route live 302 ke login. Tidak push Git. Backup/bukti: /tmp/coldstorage-move-remove-placeholder-20261028.

- 28 Oktober 2026: tombol alasan cepat Penataan ulang dan Akses pengambilan di Pindah Lokasi dihapus sesuai permintaan. Label langsung diikuti textarea alasan manual dengan jarak 8px; aturan wajib/minimal 5 karakter tetap. Hanya template diubah, tanpa rebuild aset. Pemeriksaan sumber dan kompilasi seluruh Blade lulus; cache/ACL diperbarui, route live 302 ke login. Tidak push Git. Backup: /tmp/coldstorage-move-remove-quick-reasons-20261028.

- 28 Oktober 2026: kolom nomor cage Pindah Lokasi menampilkan kartu saran otomatis setelah mengetik (debounce 250ms), berdasarkan awalan kode cage secara literal dan tidak peka huruf besar/kecil. Ketik D menampilkan D…, ketikan lebih lengkap mempersempit hasil. Maksimal 6 kartu ditampilkan, dengan petunjuk memperjelas nomor jika masih ada hasil lain. Saat query berubah kartu lama disembunyikan dan wrapper diberi key sesuai query agar hasil baru dirender dengan benar. Klik/Enter pada kartu memilih cage melalui lookup server yang sama; scan + Enter/tombol cari tetap bekerja.
- Saran hanya siklus STORED/PARTIAL dengan lokasi. Cage tertutup atau memiliki pick belum selesai ditampilkan disabled dengan alasan. Pemilihan kartu server memeriksa ulang prefix, batas hasil, akses dan kondisi cage; final move tetap lewat FloorLocationService. Query prefix SUBSTR/LOWER menjaga %, underscore dan masukan lain sebagai literal, bukan wildcard. Tidak ada hasil/ketikan kosong memiliki state tersendiri; perubahan nomor tetap membatalkan lookup/konfirmasi lama.
- Validasi: FloorLocationWorkflowTest + SidebarStructureTest 61 tests / 385 assertions dan build + 7 frontend suites lulus. Browser Admin/SPV menguji hasil tanpa Enter, D ke d-8608, literal D%, PENDING/OUT dikecualikan, kartu tertutup/alokasi disabled, pilih kartu via keyboard, scan Enter, desktop/mobile 1440/1280/1024/768/390/320, reset dan simpan pada SQLite terisolasi. Data tujuan/movement log benar; identitas cage, berat/dus dan tanggal masuk tetap.
- Empat file scoped dan hanya entry admin CSS/aset terkait dipromosikan; cache Blade/ACL PHP-FPM diperbarui, CSS publik identik dengan lokal dan route live 302 ke login. Preview dihentikan; tidak push Git. Backup/bukti: /tmp/coldstorage-move-cage-suggestions-20261028.

- 28 Oktober 2026: saran cage Pindah Lokasi dibatasi 3 kartu teratas, tetap berurutan menurut kode. Query mengambil 4 kandidat hanya untuk mendeteksi hasil lanjutan; action pemilihan dibatasi ke 3 kartu yang ditampilkan. Pengguna dapat memperjelas nomor untuk hasil lain. Tes batas hasil memastikan kartu ke-4 tidak dirender/tidak dapat dipilih sebelum query dipersempit. FloorLocationWorkflowTest 31 tests / 271 assertions lulus. PHP/Blade/tests dipromosikan, cache/ACL diperbarui; aset frontend tetap, route live 302 ke login. Tidak push Git. Bukti: /tmp/coldstorage-move-three-results-20261028.

- 28 Oktober 2026: area tujuan Pindah Lokasi dipadatkan: gap accordion 12→2px, tinggi summary desktop 38→32px (jarak pusat baris 34px), jarak pilihan kamar/grid serta ringkasan/alasan diperkecil. Target sentuh coarse tetap minimal 44px. Legenda Tersedia/Penuh/Diblokir dihapus. Kode tujuan terpilih dibungkus pill transparan dengan border hijau Kent 1px dan radius penuh, kapasitas kuning tetap; warna komponen kode lokasi dipertahankan.
- Validasi: build + 7 frontend suites lulus; browser Admin/SPV memeriksa pitch/jarak baris, legenda tidak ada, border/background/padding/radius pill, pemilihan dan penutupan accordion, alasan/konfirmasi, serta 1440/1280/1024/768/390/320 tanpa overflow. Hanya template dan CSS serta entry admin CSS/aset terkait dipromosikan; cache/ACL diperbarui, CSS publik identik dengan lokal, route live 302 ke login. Preview dihentikan; tidak push Git. Bukti: /tmp/coldstorage-move-compact-target-20261028.

- 28 Oktober 2026: label Alasan perpindahan diberi keterangan Min. 5 karakter di sisi kanan (11px, warna muted), mengikuti validasi existing min:5. Header flex baseline/space-between dan textarea aria-describedby menghubungkan petunjuk. Hanya template berubah; aset tidak dibangun/diganti. Sumber diverifikasi dan kompilasi cache Blade lulus; ACL diperbarui, route live 302 ke login. Tidak push Git. Backup: /tmp/coldstorage-move-reason-min-hint-20261028.

- 28 Oktober 2026: kotak putih luar Pindah Lokasi dihapus; tiga card utama berdiri langsung di latar halaman dengan lebar sama dan tinggi tetap (desktop 560px, layar sempit bertumpuk 520px). Pencarian kosong, hasil tunggal/banyak dan pemilihan cage tidak mengubah ukuran card. Isi tujuan panjang menggulir di dalam card.
- Kartu hasil cage dipadatkan dengan kode/level, customer/barang dan lokasi. Area hasil setinggi 280px memperlihatkan sekitar 2–3 kartu; batas tiga teratas dihapus. Pencarian memuat 20 hasil awal dan menambah 20 saat scroll mendekati bawah; seluruh hasil tetap dapat diakses. Limit terkunci server, pemilihan hanya kandidat yang sudah dimuat dan masih valid, permintaan prefix lama diabaikan, query baru mengulang dari batch awal. Scan/Enter dan aturan perpindahan sebelumnya dipertahankan.
- Validasi: FloorLocationWorkflowTest + SidebarStructureTest 61 tests / 394 assertions, build dan 7 frontend suites lulus. Browser Admin/SPV memeriksa card independen/ukuran stabil, 25 hasil sampai kartu terakhir lewat scroll, hasil tunggal, pemilihan, tujuan panjang dan responsive 1440/1280/1024/768/390/320 tanpa overflow. Tidak ada transaksi atau data bisnis live yang diubah untuk pengujian.
- Empat file scoped serta hanya manifest entry admin CSS/aset terkait dipromosikan; seluruh entry lain termasuk panel peta dipertahankan. Cache Blade dan ACL PHP-FPM diperbarui, aset CSS publik identik dengan lokal, route live 302 ke login. Preview dihentikan; tidak push Git. Backup/bukti: /tmp/coldstorage-move-independent-cards-20261028.

- 29 Oktober 2026: panel detail Peta Kamar dipadatkan. Padding/margin berlebih pada status, jumlah cage dan judul urutan dihapus; header, jarak antarlevel, kartu cage terpilih dan tombol detail dibuat lebih rapat. Kartu level desktop minimal 36px, sentuhan coarse tetap 44px. Stack tidak lagi memiliki scrollbar tersendiri; hingga lima level beserta detail/tombol muat tanpa scroll internal pada desktop yang diuji. Tumpukan lebih panjang tetap dapat digulir dalam isi panel agar semua level dapat diakses dan tinggi panel/peta tetap sejajar.
- Validasi: build + 7 frontend suites lulus. Browser Admin/SPV memeriksa 0/1/5/12 level, mode 2D/3D di 1920/1440/1280/1200/1199/768/390/320px, tanpa overflow horizontal, lima level tidak overflow di desktop, fokus semua level/tombol, panel/footer stabil dan fullscreen. Hanya simulasi DOM pada preview terisolasi, tanpa mutasi bisnis live.
- Hanya source CSS room-map serta stylesheet pada manifest entry room-map dipromosikan; seluruh JS/dependency dan entry aset lain dipertahankan. ACL PHP-FPM diperbarui; CSS publik identik dengan lokal, route live 302 ke login. Preview dihentikan; tidak push Git. Bukti/backup: /tmp/coldstorage-room-compact-spacing-20261029.

- 29 Oktober 2026: koreksi pemadatan Peta Kamar sesuai klarifikasi user. Pemadatan menyeluruh sebelumnya dibatalkan: header, ukuran/gap level, kartu terpilih, font, tombol dan aturan overflow kembali identik dengan baseline sebelum perubahan. Hanya ruang vertikal di atas/bawah baris Terisi/jumlah cage dipotong setengah: content padding-top 20→10px, summary padding-block 18→9px, summary margin-bottom 22→11px. Jarak visual atas 38→19px dan bawah 40→20px. Padding horizontal/bawah content tetap semula; mobile hanya padding-top ikut 10px.
- Validasi: build + 7 frontend suites lulus. Browser Admin/SPV pada 1440/1200/390px, 2D/3D, 0/1/5/12 level memastikan ukuran header/level/kartu dan gap lama kembali, hanya jarak status setengah, panel sejajar/footer stabil, seluruh level/tombol dapat diakses, mobile tanpa overflow, fullscreen tetap bekerja. Pemeriksaan pengukuran diulang dari scrollTop 0 untuk menghindari posisi scroll sisa skenario sebelumnya. Tidak ada mutasi bisnis live.
- Hanya source CSS room-map dan stylesheet manifest entry room-map dipromosikan; JS dan seluruh entry lain dipertahankan. ACL diperbarui, CSS publik identik dengan lokal, route live 302 ke login. Preview dihentikan; tidak push Git. Bukti/backup: /tmp/coldstorage-room-summary-only-20261029.

- 29 Oktober 2026: Daftar Transaksi Outbound disamakan dengan Daftar Transaksi Inbound. Tab Semua/Draft/Proses/Selesai menyatu dengan tabel, badge menghitung order sekali walau memiliki banyak SKU/pengambilan. Toolbar memakai partial dan CSS Inbound yang sama: pencarian, Status Tugas, kalender satu tanggal outbound (tanggal order), Reset dan Kolom. Ekspor CSV dipindah ke header halaman; dropdown filter/grouping dan catatan di atas tabel dihilangkan. Semua 27 kolom outbound aktif secara default dengan key preferensi baru; perubahan pilihan berikutnya tetap tersimpan dan terpisah dari Inbound.
- Kolom Aksi Outbound mengikuti tombol sejajar Inbound: Lanjut untuk Draft/Proses atau Koreksi untuk Selesai, serta Surat Jalan. Bentuk/warna/ikon/ukuran memakai komponen dan CSS Inbound existing; pembungkus klik baris dinonaktifkan pada kolom Aksi. Route kerja/PDF, data pengambilan dan aturan transaksi tetap memakai implementasi sebelumnya. Header tabel, nomor order sticky, badge status dan pagination menggunakan pola shared yang sama. Tidak ada perubahan CSS/bundle, skema maupun data bisnis live.
- Validasi: InboundPresentationTest, OutboundPresentationTest, OperationalDataStructureTest dan OutboundDispatchTest lulus (54 tests / 556 assertions); Pint, lint PHP dan pemeriksaan whitespace lulus. Browser Admin/Supervisor pada preview SQLite terisolasi membandingkan computed style toolbar/table/header/input/tab/pagination dengan Inbound, semua kolom/default/persistensi reload, tombol aksi sejajar, route Lanjut/Koreksi, PDF Surat Jalan, tab/filter/search/CSV/reset, kalender dan viewport 1440/1024/768/390/320 tanpa overflow halaman; semuanya lulus tanpa error JS/HTTP. Preview dihentikan setelah verifikasi. Tidak push Git. Backup/bukti: /tmp/coldstorage-outbound-list-20261029.

- 29 Oktober 2026: Proses Outbound mengikuti mockup yang disetujui, dengan preview di kanan. Empat bagian di kiri: Customer & barang (Customer/SKU sejajar 5:7), Permintaan pengeluaran (jumlah/satuan/total dan tambah barang), Detail pengiriman (Pengiriman/Layanan tambahan berdampingan), serta Tugas Forklift. Preview 310px desktop/280px tablet, gap 22/18px, radius card 12px dan breakpoint tumpuk mengikuti Inbound. Preview menampilkan customer, SKU, jumlah per satuan terpisah, kendaraan, tujuan dan tanggal order; simpan/PDF tersedia di area preview. Form layanan selalu terbuka; helper serta field wajib/opsional dipertahankan.
- Pemilih SKU utama hanya tampilan untuk product_id baris pertama: sinkron saat isi/edit/muat order/hapus baris pertama, tidak dikirim sebagai field domain tambahan. Baris/ID, unit dus/kg/ton, validasi stok, alokasi FIFO/FEFO, idempotensi, kunci PDA serta aturan legacy tetap melalui service sebelumnya. Jumlah menunggu pergantian SKU selesai sebelum dapat diketik. Kandidat cage modal penanganan menjadi opsi lokal yang searchable selama modal terbuka, sehingga penutupan modal tidak memicu request dropdown yang sudah dilepas; service tetap memvalidasi ulang saat penggantian.
- Validasi final: OutboundDispatchTest, OutboundPresentationTest, OperationalDataStructureTest, LoadingDockTest dan InboundPresentationTest lulus (73 tests / 670 assertions), build, 7 frontend suites, Pint dan lint PHP lulus. Browser Admin/SPV di SQLite terisolasi menguji multi-SKU/dus+kg, preview, stok kurang, simpan/alokasi, PDF, buka/tutup modal tugas, reset dan 1440/1280/1024/768/390/320; tanpa error JS/HTTP. Satu putaran suite bertepatan dengan pembersihan manifest oleh build di staging; seluruh suite diulang setelah build selesai dan lulus.
- Enam file scoped serta hanya entry admin CSS/aset terkait dipromosikan; semua entry manifest lain dipertahankan. Tiga template Blade dikompilasi dan ACL PHP-FPM diperbarui. Browser URL publik Admin/SPV memverifikasi preview kanan, SKU/jumlah nyata tanpa menyimpan transaksi, CSS publik identik dengan hash lokal, order lama terkunci, route Outbound Data/Inbound/Home, dan desktop/mobile tanpa error JS/HTTP. Sesi pemeriksaan sementara dihapus, preview dihentikan. Tidak push Git. Backup/bukti: /tmp/coldstorage-outbound-process-20261029.

- 29 Oktober 2026: sinkronisasi origin/main sampai c242af1 (dua commit Gilang pada 28 Oktober) dengan prioritas eksplisit menjaga seluruh revisi live milik user. Source/aset sebelumnya dibackup ke /tmp/coldstorage-pull-preserve-20261029/approved-source-before.tar.gz dan snapshot lokal ebc7b66. Penggabungan dilakukan di worktree codex/preserve-approved-ui-20261029; konflik dan perubahan semantik pada form/tab/filter/kolom/tombol Inbound–Outbound dipertahankan dari snapshot user, termasuk Data baca-saja dan koreksi melalui Work. Hook ekspor duplikat serta registrasi aksi mutasi Data dari upstream tidak diaktifkan. Penyesuaian Warehouse, tiga card Pindah Lokasi/scroll cage, dan jarak status peta semalam tetap.
- Tambahan yang sesuai dari tim: rincian Master Data/log aktivitas di tabel, aksi master seragam, rincian reservasi stok dan dukungan endpoint preview dokumen cetak; perbaikan penentuan form edit dipertahankan. Tidak ada perubahan migration, dependency atau konfigurasi/credential produksi. Bukti perbandingan: 50 file revisi source identik byte-per-byte; CSS inbound mempertahankan seluruh isi lama dan hanya menambah style document preview dengan class terpisah.
- Validasi: build + 7 frontend suites lulus. Run 342 backend tests mencatat 341 lulus; satu tes lama masih menuntut modal detail log yang sengaja dihapus upstream. Tes tersebut disesuaikan untuk memeriksa rincian tabel dan log asli tetap utuh, lalu seluruh 10 tes LogAktivitas lulus (99 assertions). Browser Admin/SPV memeriksa form inbound, input/tarif/optional/layout kanan-kiri, tiga card Pindah Lokasi dan seluruh 25 hasil scroll, panel peta 2D/3D/level/fullscreen, tab/filter/default kolom/CSV/reset/tombol Data inbound-outbound, form outbound, Master Data/log desktop/mobile, serta HTML tanda terima. Hak akses tarif Admin tetap 403. Semua pengujian memakai SQLite/preview terisolasi, tanpa mutasi bisnis live.
- Aset rencana promosi terbatas pada entry admin CSS dan dashboard-charts JS; bundle peta/inbound/PDA/session serta entry lain dipertahankan dan peta diuji ulang dengan komposisi manifest tersebut. Tidak push Git. Worktree aktif untuk integrasi berikutnya: /home/coldstorage/tmp/preserve-approved-ui-20261029; worktree team-pull-20261027 adalah salinan lama.

- Promosi sinkronisasi selesai: 37 file source/tests/dokumentasi dan dua aset terkait diterapkan; seluruh entry/bundle lain tetap. Cache Blade serta ACL PHP-FPM diperbarui; kedua aset publik identik dengan lokal, portal Admin/SPV/Forklift/Gate dan /up merespons HTTP 200. Tidak menjalankan migrasi, mengubah konfigurasi/credential, atau menulis transaksi produksi.
- Git live kini memakai branch lokal codex/live-approved-ui-20261029 pada merge fbde661 (parent snapshot ebc7b66 dan origin/main c242af1), tertinggal 0/ahead 2 lokal; branch lama codex/server-deploy-20261022 tetap pada commit semula. Perubahan HEAD/index dilakukan setelah semua source diverifikasi identik, tanpa menulis ulang working files. sites/ dan work/ lokal dipertahankan. Preview dihentikan. Tidak push GitHub. Detail keputusan, hash perlindungan, backup dan hasil uji: /tmp/coldstorage-pull-preserve-20261029.

- 29 Oktober 2026: persiapan push seluruh revisi aplikasi untuk handover Gilang. Catatan docs/handover-2026-10-29.md ditambahkan beserta salinan PDF final docs/revisions/Revisi 27 Okt 2026.pdf (100.364 byte, identik dengan output final). Folder work/ (audit/render/data sementara) dan sites/ (checkout prototype terpisah) diabaikan agar bukan bagian source aplikasi. Kode seluruh revisi berada di commit snapshot ebc7b66 dan merge fbde661; origin/main tetap c242af1 saat pengecekan sebelum push.
- Status pengujian luas: percobaan 1.519 tes dihentikan setelah menemukan kegagalan (progress terakhir lengkap 793/1519); tidak dinyatakan lulus penuh. Lima kegagalan launcher disebabkan sandbox dan pemeriksaan ulang LocalDevelopmentServerTest di host lulus. Cek ulang AdminPanelTheme/Attention mencatat lebar sidebar 15rem vs source 13rem serta lima fixture customer berulang yang ditolak validasi nama unik. Lebar sidebar dan validasi tersebut sudah sama pada origin/main sebelum revisi ini. Kegagalan lain pada percobaan luas belum ditriase; rincian dan perintah dilampirkan di handover. Pengujian terkait 342 kasus beserta koreksi/rerun LogAktivitas, 7 frontend suites dan browser revisi tetap sebagaimana laporan sebelumnya. Tidak mengubah UI/aturan bisnis untuk meloloskan tes lama.
- Workflow Deploy WMS Cold Storage (id 341019817) diverifikasi melalui API berstatus disabled_manually. Push ini tidak mengaktifkan workflow atau memicu redeploy. Tidak ada perubahan source aplikasi saat persiapan handover.

- 29 Oktober 2026: pop-up global gangguan server 502/503/504 dihapus sesuai permintaan pemilik. Pencarian/filter yang gagal tidak menampilkan overlay atau membawa pesan lama saat SPA berpindah menu. Untuk simpan/konfirmasi, hanya teks inline 12px dekat tombol: Hasil belum terkonfirmasi. Periksa data sebelum mencoba lagi. Status ini tidak mengklaim transaksi pasti gagal, dan tidak mengirim ulang transaksi otomatis. Pemberitahuan sesi/autentikasi 419 tetap memakai pemulihan sebelumnya.
- Hook membedakan pemanggilan mutasi dari pembacaan, membaca payload JSON string sesuai Livewire yang terpasang, mengikat pesan ke komponen/tombol asal dan mengabaikan hasil gagal lama sesudah aksi lebih baru atau halaman dilepas. Pesan inline dibersihkan saat navigasi dan percobaan aksi berikutnya; pop-up gateway dan flag global unavailable lama dihapus.
- Validasi: build + 7 frontend suites lulus; ExpiredSessionRecoveryTest + RolePortalTest 28 tests / 319 assertions lulus. Browser Admin/SPV desktop 1440px dan mobile 390px menyimulasikan 502 pada pencarian dan 503 pada simpan Inbound/Outbound; tidak ada pop-up/modal error, hanya teks singkat untuk simpan, isian supplier tetap, jumlah permintaan persis satu per klik tanpa replay, pesan hilang saat navigasi. Semua kegagalan disimulasikan di preview SQLite; tidak menyimpan transaksi live. Backup/bukti: /tmp/coldstorage-inline-feedback-20261029.

- 2 November 2026: revisi lanjutan Forklift/Gate. Tugas Forklift menampilkan nama operator pemegangnya pada daftar, tugas berikutnya, ringkasan dan pesan penolakan; token kunci tetap hanya dikirim ke perangkat/pengguna pemilik. Home tanpa tugas memakai pesan ringkas, menyembunyikan kartu hero dan bagian tugas berikutnya; banner antrean hasil tetap terpisah. Nama operator panjang dapat membungkus tanpa melebarkan halaman.
- Pesan kosong Gate desktop/mobile mengikuti periode 3d/7d/1m dan tab status. Pencarian tanpa hasil menggunakan pesan pencarian tersendiri. Tidak mengubah filter, polling atau proses stok.
- Validasi: PdaOfflineTest, PdaOperatorAndIssueTest dan GateMonitorTest lulus (47 tes / 432 assertions); build, 8 suite frontend, lint PHP dan diff check lulus. Browser publik menguji Forklift kosong/terkunci dengan nama panjang pada 390/320px melalui respons API simulasi, serta pesan pencarian kosong Gate desktop/mobile; tanpa overflow, error JS atau request mutasi transaksi. Dua entry manifest PDA beserta tiga aset terkait diperbarui dan cache Blade dibangun; entry lain dipertahankan. Sesi pemeriksaan sementara dibersihkan.

- 4 November 2026: login disatukan di /cold-storage/login sesuai persetujuan pemilik. Form memakai Username dan satu input Password / PIN; password atau PIN enam digit yang tersimpan pada akun aktif diterima, termasuk PIN dengan nol di depan. Role menentukan workspace otomatis dan menimpa tujuan login lama. Pembatasan percobaan Filament, remember-me, rotasi sesi dan durasi sesi Forklift dipertahankan. Login PIN tidak menimpa hash password maupun PIN akun.
- URL masuk per role, login panel lama dan tautan login/menu PDA milik guest mengarah ke login umum. Endpoint POST login lama hanya mengarahkan ke form umum. Logout panel, ganti akun, dan handover Forklift kembali ke /cold-storage/login; tugas terkunci serta antrean offline tidak dihapus. Tidak mengubah kredensial akun, hak akses role atau transaksi.
- Validasi: 94 tes / 736 assertions pada RolePortal, LoginUsername, ColdStorageLoginRedirect, PdaOperatorAndIssue, PdaSession, ExpiredSessionRecovery dan PdaOffline lulus; 8 suite frontend, Pint, lint dan diff check lulus. Browser preview SQLite menguji password/PIN keempat role, username uppercase/spasi, desktop 1440px/mobile 390/320px, tujuan workspace, tombol logout dan pesan kredensial salah. Aset dengan base URL produksi dipetakan ke server preview untuk pemeriksaan modul PDA. Browser publik memverifikasi enam URL masuk lama menuju login umum serta tombol logout keempat role; sesi verifikasi sementara dibersihkan.
- 4 November 2026: placeholder Password / PIN dihapus agar konsisten dengan Username. Pemeriksaan gabungan sebelum commit/push lulus 160 tes / 1.332 assertions; seluruh revisi source dikemas dalam tiga commit sesuai cakupan fitur.

- 20 November 2026: atas permintaan pemilik, server /home/coldstorage diperbarui fast-forward dari 1493582 ke origin/main 3d79fa1 (31 commit) melalui deploy/scripts/deploy.sh. Backup PostgreSQL sebelum deploy terverifikasi di /tmp/coldstorage-before-deploy-20261120-012506.dump (0600). Build, 25 migration, cache dan restart cold-storage-queue berhasil; PHP-FPM tetap aktif. Endpoint /up, login publik dan seluruh 10 aset lokal pada login HTTP 200; koneksi database berhasil, antrean pending 0. Pengujian frontend: 13 dari 14 suite lulus; asset-foundation gagal pada ekspektasi jumlah import CSS 29 vs aktual 30 dan token runtime --wms-label-paper-width. Kegagalan source upstream dicatat tanpa revisi di luar cakupan deploy. npm melaporkan 6 vulnerability (4 high, 2 critical). Tidak commit/push; file workspace lokal dipertahankan.

- 20 November 2026: implementasi dan deploy mockup tabel padat Tugas Forklift yang disetujui pemilik. Order/Cage terpisah; enam header rata tengah; keterangan kendala/alur dan waktu klaim WIB tampil langsung; status pill merah/kuning/biru. Judul menampilkan total seluruh tugas, ringkasan kanan atas menghitung status eksklusif pada lima baris yang ditampilkan (kendala lebih dahulu), tanpa teks seluruh tanggal/petunjuk klik. Tautan order dan menu seluruh tugas dipertahankan. CSS memakai token bersama dan hanya membatasi bagian ringkasan Forklift; logika operasional tetap. Build dan view:cache berhasil, tiga tes terkait lulus; render fixture SQLite diperiksa pada 1440/390px (baris 44px, header terpusat, gulir tabel di HP). Login dan /up HTTP 200; CSS publik identik dengan hasil build. Pemeriksaan otomatis menolak pembuatan sesi Supervisor sementara; tidak dibuat sesi live, validasi tampilan menggunakan fixture pengujian. Tidak commit/push. Backup tampilan/CSS/manifest sebelum perubahan: /tmp/coldstorage-forklift-ui-before.
- Penyesuaian lanjutan 20 November 2026: ukuran font Tugas Forklift disamakan dengan tabel aplikasi (isi/header 13px, judul 16px, status/waktu/footer 12px) memakai token bersama; lebar minimum tabel disesuaikan agar teks tetap terbaca dengan gulir lokal di HP. Build berhasil dan CSS baru terverifikasi identik melalui HTTP publik. Pemeriksaan render data uji pada desktop/mobile memverifikasi ukuran font dan tidak ada overflow halaman. Jarak baris tetap padat; tidak mengubah data atau perilaku tugas.
- Revisi lanjutan: seluruh sel baris Tugas Forklift kini meneruskan klik ke tautan order yang sama (outbound ke Outbound Work; peletakan ke halaman peletakan). Tautan asli tetap mendukung keyboard dan klik langsung; pemilihan teks tidak memicu navigasi. Judul Forklift memakai deklarasi tipografi yang sama dengan heading Activity (Outfit 22px/30px, weight 500). Build/view:cache dan pemeriksaan CSS publik lulus. Browser pada fixture SQLite memverifikasi lima sel baris outbound masing-masing memicu satu navigasi, Enter pada tautan bekerja, serta font judul identik dengan Activity. Tidak commit/push.

- 20 November 2026: Home memakai dua kartu berukuran sama: Activity berupa timeline vertikal lima aktivitas terbaru dan Pergerakan hari ini dengan pilihan barang masuk/keluar serta rincian pelanggan. Footer “Terbaru ke terlama”, “Penerimaan selesai hari ini”, dan label WIB dihapus; waktu tetap Asia/Jakarta. Grid menyamakan lebar/tinggi, termasuk saat detail terbuka dan layout bertumpuk di ponsel; daftar pelanggan panjang dapat digulir. Judul mengikuti Activity 22px, isi 13px dan metadata 12px.
- Pergerakan memakai definisi laporan: berat penerimaan awal per siklus cage (tidak berubah karena partial pick), keluar dari picks yang dikonfirmasi gateout hari ini, cage/order dihitung unik. Polling 60 detik memperbarui aktivitas dan ringkasan. Validasi: 6 tes terkait/52 assertions lulus; pemeriksaan fixture tambahan total 10 tests/100 assertions. Browser fixture SQLite menguji kedua pilihan dan detail buka/tutup pada 1440/1024/768/390/320px: kedua kartu sama ukuran, lima aktivitas, font sesuai, tanpa overflow. Build dan cache Blade sukses; login dan health HTTP200, CSS publik identik dengan build lokal. Verifikasi browser memakai fixture terisolasi, tanpa login produksi. Tidak commit/push.
- 20 November 2026: menambahkan keterangan “Tugas yang belum selesai” di bawah judul Tugas Forklift, memakai style deskripsi section yang sama dengan Activity/Pergerakan hari ini dan utility grid/gap yang sudah tersedia. Validasi CSS aktif, diff dan kompilasi cache Blade berhasil; perubahan template diterapkan langsung di server. Tidak commit/push.
- 20 November 2026: menyiapkan tiga mockup Biaya tambahan untuk mengganti presentasi “Sundries”: baris lipat, bagian ringkasan kanan, dan tombol dengan panel detail. Mockup memakai data contoh dan interaksi lokal, tersedia dalam percakapan untuk dipilih. Sintaks JavaScript dan struktur tiga varian diperiksa. Belum mengubah atau deploy tampilan/logic biaya produksi; menunggu pilihan pengguna.
- 20 November 2026: revisi mockup pilihan Baris lipat mengikuti arahan pemilik: label Sundries, nominal/keterangan kosong, tombol hijau + Tambah, lalu panah rincian di kanan. Rincian dipadatkan dengan metadata dan pill status; form layanan/jumlah sejajar dengan inset panah dropdown 14px. Hanya preview percakapan, belum implementasi/deploy aplikasi.
- Revisi mockup Sundries: jumlah item dipindahkan ke judul “Sundries (2)”; di sebelahnya hanya nominal, atau keterangan belum ada biaya saat kosong. Belum diterapkan ke aplikasi.
- 20 November 2026: implementasi/deploy Sundries compact khusus Outbound sesuai mockup terpilih. Judul memakai badge hijau jumlah biaya aktif, nominal di kanan, tombol hijau + Tambah dan panah rincian. Detail menampilkan layanan/kuantitas/tarif/tanggal, pill status, nominal, serta pembatalan biaya belum ditagih. Form inline layanan–jumlah sejajar, tanggal layanan tetap tersedia, panah dropdown berjarak 14px dari tepi. Total/badge mengecualikan biaya batal; riwayat batal tetap dapat dilihat. Service validasi, otorisasi, idempotensi dan invoice yang sudah ada tetap digunakan; request token inline dikunci. Inbound tidak diubah.
- Nomor order berulang di atas form dihapus; Outbound baru menjadi header action hijau sejajar judul pada desktop, mengikuti layout responsif header pada HP. Reset order juga membersihkan form biaya. Validasi SundryBillingTest 14 tests/106 assertions lulus, fixture render tambahan 1 test/4 assertions; browser memeriksa keadaan kosong/terisi, rincian lipat, field sejajar, badge dan warna di 1440/768/390/320px tanpa overflow. Pint, diff, build dan cache Blade berhasil. Health/login/CSS publik HTTP200; CSS server identik dengan hasil build. Browser memakai fixture SQLite tanpa login produksi. Tidak commit/push.
- 20 November 2026: menyiapkan tiga mockup notifikasi compact untuk dipilih: daftar dengan tombol CSV/XLSX langsung, satu tombol unduh dengan pilihan format, dan kelompok ekspor dengan riwayat terpisah. Mengurangi blok hijau dan teks berulang, mempertahankan badge belum dibaca, waktu, serta kedua format unduhan. Menggunakan data contoh dan interaksi lokal; sintaks JavaScript/struktur tiga varian diperiksa. Tidak mengubah/deploy notifikasi produksi.

- 20 November 2026: orientasi project sesuai permintaan pemilik sebelum audit per menu. Membaca panduan, riwayat revisi, struktur menu, route, role, serta pemetaan model/service untuk memahami alur Inbound–Warehouse–Outbound–Invoicing dan workspace Forklift/Gate. Belum melakukan audit, pengujian, perubahan kode aplikasi atau data; audit menunggu instruksi pemilik. Perubahan lokal yang sudah ada dipertahankan.

- 20 November 2026: revisi tiga mockup notifikasi menjadi informasi saja sesuai arahan pemilik: daftar paling ringkas, dua baris dengan ikon status, dan kelompok per tanggal. Seluruh tombol/tautan unduh dihapus dari mockup; pesan, waktu, badge serta penanda belum dibaca dipertahankan. Struktur tiga varian dan sintaks JavaScript diperiksa. Hanya preview percakapan, belum mengubah atau deploy notifikasi produksi.

- 20 November 2026: sesuai permintaan pemilik, menambahkan data operasional realistis melalui OperationalReadinessSeeder, tanpa reset data lama/akun/pengaturan. Data meliputi histori lima bulan, transaksi hari ini, seluruh status cage/invoice, partial pick, kondisi Hold/Damaged/expiry, kendala Forklift, SKU menunggu kelengkapan, lokasi lantai berbasis blok, aset kosong, alur loading dock aktif, dan Sundries aktif/batal. Penyimpanan rak tetap mengikuti penundaan fitur yang berlaku. Label contoh lama pada kolom tampilan dirapikan; barcode fisik, ledger, nilai invoice lama dan audit historis dipertahankan.
- Hasil database: 17 pelanggan, 59 produk (termasuk SKU menunggu kelengkapan), 365 siklus cage, 399 aset, 153 lokasi, 375 inbound, 240 outbound, 230 pick, 63 invoice (21 per status Draft/Terbit/Lunas), 18 Sundries. Home: 20 menunggu peletakan, 26 menunggu pemuatan, 33 peringatan, okupansi 15,8%; hari ini 30 penerimaan cage dan 12 gate-out. Saldo movement dan subtotal invoice data baru seimbang; pemeriksaan kolom tampilan pelanggan/produk/order/cage/tarif/invoice tidak menemukan demo/dummy/DMO.
- Validasi: OperationalReadinessSeederTest 2 tests / 1.116 assertions lulus (saldo/kapasitas/invoice, rollback, idempotensi, ringkasan, halaman utama/data/warehouse/laporan/log, drawer Outbound, workspace order, label dan PDF invoice); Pint/lint/diff check lulus. Preflight terhadap database server dibatalkan kembali sebelum pengisian final. Backup terverifikasi: /tmp/coldstorage-before-readiness-20261120.dump, 215.347 byte, SHA256 19d28578bdb8f480ee45c44f963303e94e0bb27f4ce718cd511c1f5a689a12fb. Ini penyiapan data untuk uji berikutnya, bukan audit seluruh menu. Tidak commit/push; perubahan aplikasi lain di workspace dipertahankan.
- 20 November 2026: implementasi dan deploy notifikasi pilihan “Daftar paling ringkas”. Popover memakai baris netral dengan pemisah tipis, judul Outfit 22px, isi 14px, badge hijau serta titik belum dibaca. Pesan/waktu sejajar di desktop; waktu turun di HP, format tanggal/jam Asia/Jakarta. Semua jenis notifikasi menjadi informasi saja tanpa tautan baris atau tombol unduh; data notifikasi, polling, pagination dan otorisasi unduhan tetap. Validasi 14 tes notifikasi/badge (61 assertions), Pint, diff check, build dan view:cache lulus. Browser dengan data contoh serta CSS build memeriksa 1440/768/390/320px tanpa overflow. Health/login/aset publik HTTP200, CSS publik identik dengan build. Tidak commit/push. Backup sebelum revisi di /tmp/coldstorage-notifications-before.
- 20 November 2026: memperjelas sorotan baris global dengan token bersama --wms-row-hover (#e2ece7), hijau abu-abu lembut. Diterapkan pada pilihan dropdown Filament (mouse/keyboard), menu netral, pencarian global, tabel Filament termasuk dialog/kolom sticky, tabel Workspace/Forklift/Gate, antrean Outbound, serta pencarian lokasi. Permukaan statis, status terpilih dan aksi berwarna tetap. Build dan diff check lulus; pemeriksaan browser fixture dengan CSS terkompilasi memverifikasi 11 jenis baris, sticky cells, fokus keyboard serta pilihan/menu nonaktif. Pemeriksaan responsif pada fixture gabungan tidak dijadikan validasi halaman produksi karena fixture tidak memuat seluruh struktur responsif halaman. Aset admin/peta publik identik dengan build, login/health HTTP200. Tidak commit/push; backup CSS awal di /tmp/coldstorage-row-hover-before.
- 20 November 2026: mockup susunan Home sesuai arahan pemilik: pengambilan belum dikonfirmasi tetap teratas, empat kartu ringkasan 2×2 di kiri dan Perlu perhatian/Kelengkapan SKU di kanan dengan tinggi sejajar, lalu Tugas Forklift serta pasangan Activity–Pergerakan. Preview menyediakan kondisi SKU terisi/kosong dan rincian lipat; data contoh, struktur serta sintaks diperiksa. Belum implementasi/deploy perubahan susunan ini.
- 20 November 2026: menyiapkan tiga mockup pengingat SKU belum lengkap: baris lipat, badge di judul dengan rincian popover, dan daftar langsung yang padat. Mengganti blok kuning besar dengan permukaan netral, badge jumlah, penanda terlambat dan aksi hijau; contoh memakai P00034. Interaksi rincian/pelengkapan hanya simulasi lokal, termasuk keadaan tanpa kasus. Struktur tiga varian serta sintaks JavaScript diperiksa. Belum mengubah/deploy tampilan aplikasi; menunggu pilihan pemilik.
- 20 November 2026: menyiapkan tiga mockup khusus Perlu perhatian/Kelengkapan SKU: daftar dua baris, tabel ringkas, serta kelompok berdasarkan batas 24 jam. Pemilih data contoh 0/1/3/5 kasus berlaku untuk semua konsep; keadaan kosong tetap memiliki judul dan pesan semua SKU lengkap. Menghilangkan paragraf panjang dan pengulangan judul per kasus; belum mengubah/deploy aplikasi.
- 20 November 2026: revisi mockup konsep badge SKU di kanan judul Inbound menjadi tiga variasi rincian: tabel mini, daftar dua baris, dan detail berlabel. Badge tetap di posisi yang sama; panel rata kanan mengambang di bawahnya tanpa menggeser form. Waktu penerimaan, usia, status lewat 24 jam dan aksi pelengkapan dipertahankan. Buka/tutup, Escape dan pelengkapan hanya simulasi lokal. Struktur/sintaks diperiksa; belum implementasi/deploy aplikasi.

- 20 November 2026: melengkapi kesiapan uji melalui ScenarioCoverageSeeder: 71 skenario terpetakan (48 data siap dibuka, 23 data awal beserta langkah pemicu), 7 pelanggan, 48 siklus cage, 5 akun tambahan dengan zona/role berbeda, kamar 5–8, dan 12 event intake/PDA sukses untuk uji pengulangan. Meliputi satuan dus/kg/ton/weight-only, seluruh tahap Kamar–Dock–timbang–pengembalian–selesai, FIFO/FEFO, zonasi/lokasi bertumpuk, kondisi stok/aset, tarif/invoice/Sundries, impor, akses, konflik perangkat dan pemulihan jaringan. Skenario gangguan jaringan/penolakan harus dipicu sesuai panduan; ini penyiapan data, bukan klaim seluruh kombinasi perilaku sudah diaudit. Akun lama dan pekerjaan aktif dipertahankan; tidak meninggalkan klaim aktif buatan.
- Preflight PostgreSQL menemukan parameter berat pecahan pada pencarian lokasi terbaca sebagai integer; diperbaiki dengan CAST NUMERIC di Location. Validasi terkait 29 tests / 886 assertions lulus; pengujian final ScenarioCoverageSeederTest 2 tests / 698 assertions lulus, termasuk idempotensi, rollback, saldo stok/tagihan, referensi, replay event, akses/tahapan dan render delapan keadaan Outbound. Pengisian live serta verifikasi akhir selesai tanpa kesalahan saldo/referensi/invoice. Backup sebelum pengisian: /tmp/coldstorage-before-scenario-coverage-20261120.dump.
- Paket daftar skenario dengan tautan data aplikasi dan empat CSV impor valid/ditolak tersedia di storage/app/private/scenario-coverage-20261120/paket-skenario.zip. Kredensial akun baru disimpan terpisah di /tmp/coldstorage-scenario-accounts-20261120.csv dengan izin 0600, tidak dimasukkan ke paket/repository/log. Bukti verifikasi: /tmp/coldstorage-scenario-verification-20261120.json. Tidak commit/push; perubahan lain di workspace dipertahankan.
- 20 November 2026: memperbarui mockup pilihan badge/daftar dua baris dengan tiga cage contoh: dua lewat 24 jam dan satu masih dalam batas waktu. Setiap cage memiliki tombol pelengkapan; simulasi menyimpan menghapus hanya baris terkait, mengurangi badge 3→2→1, lalu menyembunyikan badge saat habis. Panel tetap mengambang di kanan judul Inbound. Struktur data contoh/sintaks diperiksa; belum mengubah aplikasi produksi.
- 20 November 2026: mockup Home lengkap diperbarui memakai pilihan Daftar dua baris untuk Perlu perhatian. Pemilih contoh 0/1/3/5 kasus, badge serta ringkasan peringatan tersinkron; pengambilan belum dikonfirmasi tetap teratas. Panel ringkasan 2×2 dan panel perhatian sejajar dengan tinggi tetap 400px pada preview desktop; mobile bertumpuk dan mengikuti isi. Pemeriksaan browser 16 kombinasi jumlah/ukuran 1024/768/390/320px lulus tanpa overflow. Belum implementasi/deploy aplikasi.
- Revisi mockup Home: kolom ringkasan 60% dan Perlu perhatian 40% dari ruang setelah gap, dengan daftar dibatasi maksimal lima data. Pemeriksaan 0/1/3/5 kasus pada desktop/mobile lulus; tinggi kedua sisi desktop tetap 400px. Hanya mockup, belum deploy.
- Revisi mockup empat kartu ringkasan: label di atas, angka utama 40px di tengah ruang fleksibel, keterangan di bawah dengan padding konsisten. Mengurangi ruang kosong yang sebelumnya terkumpul di bawah konten; rasio 60:40 dan tinggi sejajar dipertahankan. Hanya mockup.
- 20 November 2026: implementasi/deploy batch pengingat SKU Inbound sesuai mockup badge kanan judul + daftar dua baris. Banner kuning di atas form dihapus. Badge menghitung cage aktif dengan SKU sementara; panel mengambang menampilkan kode cage, pelanggan, tanggal/jam WIB, usia, pill lewat 24 jam/sisa waktu, dan tombol hijau ke aksi completeSku yang sudah ada. Semua cage dapat diakses lewat daftar bergulir, urutan tertua dipertahankan. Polling tetap aktif saat kosong agar kasus baru bisa muncul; pelengkapan memperbarui jumlah dan badge hilang setelah seluruh kasus selesai. Header bersama mendapat slot opsional tanpa mengubah isi halaman lain.
- Validasi: SkuCompletionDeadlineTest, TemporarySkuDestinationTest, AdminRevisionTest lulus 28 tes/184 assertions; fixture tambahan 1 tes/34 assertions memverifikasi 3→2→1→0 dan penempatan di header. Pint, diff check, build dan view:cache lulus. Browser fixture hasil render aplikasi menguji 1440/768/390/320px: panel tetap di dalam layar, tidak menggeser form, tiga baris, klik buka/tutup, Escape/fokus, serta tombol pelengkapan menutup popover; tanpa error JS setelah menghapus penutupan Escape ganda. Health/login/aset admin dan Inbound publik HTTP200, CSS identik dengan build. Tidak mengubah data produksi, commit atau push. Backup scoped: /tmp/coldstorage-sku-badge-before.
- 20 November 2026: implementasi/deploy batch Home sesuai mockup final. HomeOperationalWidget kini menggabungkan empat kartu 2×2 (60%) dan Perlu perhatian/Kelengkapan SKU (40%) dengan tinggi sejajar di desktop; isi kartu memakai label atas, angka 40px di tengah, deskripsi bawah. Di ponsel panel bertumpuk, empat kartu tetap 2×2. Pengambilan belum dikonfirmasi tetap kelompok pertama; SKU lama di atas Tugas Forklift dihapus, bagian lain dipertahankan.
- Query SKU aktif dan batas 24 jam dipindahkan dari AttentionWidget tanpa mengubah aturan. Menampilkan maksimal lima cage terlama, badge menghitung seluruh kasus, keadaan kosong tetap tampil, tautan setiap baris ke Inbound terkait dan tautan sisa data bila total >5. Ringkasan serta SKU mengikuti polling 60 detik.
- Validasi: 10 tes terkait Home/SKU (102 assertions) serta fixture browser SQLite (1 test/2 assertions) lulus; Pint, diff check dan build staging berhasil. Browser memeriksa 25 kombinasi 0/1/3/5/7 kasus pada 1440/1024/768/390/320px: rasio 60:40 dan tinggi kiri/kanan desktop sama, baris maksimal lima, tanpa overflow dan deskripsi tidak menyisakan ruang bawah berlebihan. Aset admin live berubah oleh build lain selama pemeriksaan, tetapi identik byte-per-byte dengan kandidat terverifikasi admin-rieS_9Ol.css; tidak menimpa manifest/aset pekerjaan lain. view:cache berhasil, health/login/CSS publik HTTP200 dan CSS publik identik. Tidak login produksi, tidak mengubah transaksi, tidak commit/push. Backup sebelum batch: /tmp/coldstorage-home-layout-before.
- 20 November 2026: menyiapkan tiga mockup khusus penggabungan Perlu perhatian dan Tagihan lama perlu ditinjau: Daftar ringkas, Tab kategori, dan Kelompok lipat. Ketiganya memakai satu kartu, detail tagihan dapat dibuka, serta contoh kasus P00252 / INV-261120-0002 dari screenshot; kasus operasional lain merupakan ilustrasi. Struktur tiga varian dan sintaks JavaScript diperiksa. Belum mengubah aplikasi atau deploy; menunggu pilihan pengguna.
- 20 November 2026: revisi tombol pengingat SKU di header Inbound sesuai permintaan pemilik: lebar 320px (menyesuaikan HP), latar/border kuning memakai token warning, kotak merah transparan dengan ikon peringatan di kiri, badge jumlah senada dan chevron berjarak. Isi dropdown dan aksi pelengkapan SKU tetap. Build dan view:cache berhasil; fixture browser pada 1440/768/390/320px memverifikasi warna, lebar, tanpa overflow, buka/tutup dropdown serta Escape. Hanya entry aset Inbound terkait dipromosikan; /up, login dan CSS publik HTTP 200, CSS identik dengan build. Backup /tmp/coldstorage-sku-trigger-before. Tidak commit/push.
- 20 November 2026: revisi mockup ringkasan Home sesuai arahan terbaru: tiga kartu ringkasan ditumpuk vertikal, satu kartu Okupansi gudang selebar area dengan bar kapasitas, lalu Perlu perhatian memakai daftar ringkas konsep pertama (termasuk peninjauan tagihan). Angka ringkasan merupakan ilustrasi; rincian kasus dapat dibuka. Struktur, hitungan okupansi, dan sintaks JavaScript diperiksa. Tidak mengubah aplikasi atau deploy.
- 20 November 2026: perbaikan tinggi halaman Proses Inbound sesuai permintaan pemilik. Preview label kanan mengikuti alur halaman (tanpa sticky, batas tinggi viewport, atau scroll internal), sehingga form mengikuti panel yang paling tinggi. Hapus pemanggilan modal eksplisit di dalam grid karena komponen page Filament sudah merendernya; tiga wrapper modal kosong sebelumnya menyebabkan jarak bawah berlebih. Render fixture dan tes penyelesaian SKU lulus (2 tes, 38 assertions); browser 1440/1024/768/390px memastikan preview tidak terpotong, tinggi mengikuti kanan saat kiri pendek, serta jarak bawah form ke page turun dari 180px menjadi 36px. Build/view:cache berhasil; hanya aset Inbound terkait dipromosikan. /up, login, CSS publik HTTP 200 dan CSS identik build. Backup /tmp/coldstorage-inbound-height-before. Tidak commit/push.
- 20 November 2026: koreksi mockup Home menjadi dua kolom berasio 30:70: tiga kartu ringkasan bertumpuk di kiri, Okupansi gudang dan Perlu perhatian bertumpuk di kanan. Layar sempit beralih menjadi satu kolom. Struktur wrapper/grid dan sintaks JavaScript diperiksa; mockup saja, belum implementasi/deploy.
- 20 November 2026: mockup Home 30:70 disempurnakan: tinggi keseluruhan kolom kiri/kanan disamakan (termasuk saat rincian dibuka), kartu okupansi dipendekkan dan subjudulnya dihapus, Perlu perhatian dibatasi lima kasus individual. Browser lokal memeriksa 1024/736/390/320px, detail tutup/buka: kolom desktop sama tinggi, okupansi sekitar 106px, lima kasus, tanpa overflow horizontal; ponsel satu kolom. Data ilustrasi; belum implementasi/deploy.
- 20 November 2026: implementasi/deploy batch susunan biaya Inbound sesuai mockup yang disetujui: Plug-in, Lembur, dan Penagihan bongkar muat sejajar dengan proporsi 1:1:2 (25/25/50). Memakai Group/kolom Filament; catatan penerimaan di bawah selebar baris. Pada lebar kontainer ≤560px, kedua jam tetap berdampingan dan penagihan menjadi baris penuh. Nilai default, validasi, pilihan penagihan, dan penguncian order tetap. PHP lint/Pint/build/view:cache lulus; render fixture 1 tes/4 assertions dan browser enam ukuran 1920–320px memastikan kontrol sejajar, proporsi benar, catatan di bawah, tanpa overflow komponen. Hanya entry aset Inbound terkait dipromosikan; /up/login/CSS publik HTTP 200, CSS identik build. Backup /tmp/coldstorage-inbound-billing-row-before. Tidak commit/push.
- 20 November 2026: hapus placeholder keterangan “Berlaku untuk penerimaan ini. Ubah lewat Data Inbound → Edit order.” dari baris biaya Inbound sesuai permintaan pemilik, termasuk baris layout-nya. Susunan field dan logika penagihan tetap. PHP lint, Pint, dan diff whitespace lulus. Perubahan PHP diterapkan langsung pada checkout server aktif; tidak memerlukan build aset atau migrasi. Tidak commit/push.
- 20 November 2026: membuat tiga mockup Perlu perhatian tanpa accordion: Daftar aksi langsung, Tabel kasus, dan Kelompok terbuka. Masing-masing mempertahankan ringkasan kiri 30%, okupansi pendek + perhatian kanan 70%, lima kasus individual, serta tinggi kedua kolom desktop sama. Referensi, alasan, status dan tombol tujuan langsung terlihat; tombol hanya membuka pratinjau lokal. Pemeriksaan browser 12 kombinasi (3 konsep × 1024/736/390/320px): lima alasan terlihat, tinggi desktop sama, tanpa overflow, tombol pratinjau berfungsi, tanpa error JavaScript. Data ilustrasi; belum mengubah atau deploy aplikasi.
- 20 November 2026: menyiapkan mockup tiga konsep Perkiraan cage per SKU: Tabel ringkas (tambah kanan atas), Baris bernomor (tambah kiri bawah), dan Ringkasan dan editor (satu editor aktif). Masing-masing mendukung mode kosong/satu/dua SKU, tambah/hapus, dan contoh input lokal. Browser memverifikasi 54 kombinasi konsep/mode/lebar/pointer serta interaksi editor. Hanya mockup; belum mengubah atau deploy aplikasi. Data contoh untuk ilustrasi.
- 20 November 2026: implementasi/deploy batch Home konsep Daftar aksi langsung. Tiga indikator operasional yang sudah ada ditumpuk di kiri (30%); okupansi dipindahkan ke kartu pendek tanpa subjudul di kanan (70%), di atas Perlu perhatian. Kedua kolom desktop sama tinggi; ponsel bertumpuk. Daftar menggabungkan konfirmasi keluar yang melewati batas waktu, SKU aktif belum lengkap, dan peninjauan invoice lama; maksimal lima kasus individual per halaman, referensi/alasan/status/aksi terlihat langsung. Kasus kedaluwarsa tetap hanya di kanban. Banner pengambilan dan peninjauan invoice yang terpisah di Home dihapus. Badge/indikator perhatian menghitung semua kasus, pagination tetap menjangkau kasus berikutnya dan menyesuaikan saat kasus selesai; polling 60 detik dipertahankan.
- Tombol memakai tujuan operasional yang sudah ada: konfirmasi keluar/peninjauan ke ScanGateOut, pelengkapan SKU ke Inbound sesuai cage. Aturan invoice dan transaksi tidak diubah. Statistik okupansi tetap memakai perhitungan kapasitas laporan; jumlah lokasi kosong/aktif ditampilkan terpisah agar tidak dianggap jumlah slot.
- Validasi: HomeReportsRevisionTest, SkuCompletionDeadlineTest, PendingGateOutAlertWidgetTest lulus 24 tes/222 assertions; fixture campuran 1 tes/22 assertions. Browser fixture hasil render aplikasi memeriksa 15 kombinasi 0/2/5 kasus × 1440/1024/768/390/320px: tinggi/rasio desktop sesuai, okupansi 99px desktop, rincian langsung terlihat, tautan tersedia, tanpa overflow. Pint/diff check/build/view:cache lulus. Hanya entry CSS admin dipromosikan; CSS di luar selector Home identik dengan versi live sebelumnya. /up/login/aset publik HTTP200, aset admin-ByC3E_yC.css identik dengan build terverifikasi. Tidak login produksi atau mengubah transaksi, tidak commit/push. Backup scoped /tmp/coldstorage-home-attention-before.
- 20 November 2026: revisi mockup Tabel ringkas Perkiraan cage per SKU sesuai pilihan pemilik. Tombol tambah menjadi ikon + bulat hijau 28px (area sentuh 44px), keterangan bawah dipindah ke popover ikon info di samping judul/badge. Mode kosong/satu/dua SKU dan tambah/hapus tetap tersedia. Pemeriksaan browser 18 kombinasi lebar/mode/pointer lulus, termasuk popover muat, Escape, klik luar, serta tambah/hapus. Mockup saja, belum implementasi/deploy aplikasi.
- 20 November 2026: koreksi sesuai arahan terbaru: pengingat Pengambilan belum dikonfirmasi keluar gudang dikembalikan sebagai widget paling atas Home, dengan tampilan/aturan sebelumnya. Pengambilan dikeluarkan dari daftar, badge, serta keterangan Perlu perhatian; daftar tersebut kini hanya SKU belum lengkap dan peninjauan tagihan. Layout 30:70, okupansi pendek, batas lima kasus, dan kanban dipertahankan. Validasi HomeReportsRevisionTest/PendingGateOutAlertWidgetTest lulus 18 tes/146 assertions, termasuk urutan pengingat di atas ringkasan, tidak ada duplikasi, dan total perhatian mengecualikan pengambilan. Pint/diff check/view:cache lulus, /up dan login HTTP200. CSS pengingat sudah ada pada aset live sehingga tidak memerlukan build. Tidak commit/push atau mengubah transaksi.
- 20 November 2026: mockup Tabel ringkas Perkiraan cage disederhanakan lagi: hapus subjudul “Kedatangan ini · Opsional” dan garis pemisah horizontal pada baris/empty state. Tombol + hijau, badge jumlah, popover info, dan tiga mode dipertahankan. Mockup saja; belum implementasi/deploy.
- 20 November 2026: deploy revisi ringkas Home sesuai batch terbaru. Hapus paragraf usia/penerimaan dan penjelasan invoice pada baris Perlu perhatian; judul, referensi dan badge tetap terlihat. Aksi menjadi tombol ikon panah kotak di kanan badge pada satu baris, memakai komponen icon-button Filament dengan label aksesibel serta tujuan tautan sebelumnya. Tiga kartu ringkasan kembali memakai panel putih; okupansi hijau untuk kapasitas terisi dan kuning untuk sisa kapasitas. Validasi: 21 tes/208 assertions HomeReportsRevisionTest dan SkuCompletionDeadlineTest, Pint/diff check/build/view:cache lulus. Browser fixture 15 kombinasi 0/2/5 kasus × lima lebar memverifikasi tombol persegi dan sejajar badge, warna, rasio/tinggi desktop serta tanpa overflow. Hanya entry CSS admin dipromosikan; CSS di luar Home identik dengan live sebelumnya. /up/login/aset admin-BZWmfAl9.css HTTP200 dan isi aset sesuai build. Backup /tmp/coldstorage-home-compact-before; tidak commit/push.
- 20 November 2026: rapatkan lagi Perlu perhatian: padding baris menjadi 8px dan header 12px vertikal; tombol panah desktop menjadi 28px dengan ikon 16px. Arah flex horizontal tanpa wrapping ditetapkan eksplisit dengan selector khusus kartu agar tombol tetap sejajar di kanan badge, termasuk saat CSS lama ikut tersimpan dalam halaman. Target sentuh tetap 44px. Browser fixture 15 kombinasi jumlah kasus/lebar lulus dengan stylesheet lama + baru: tombol persegi 28px, sejajar badge, tanpa overflow, tinggi kolom desktop sama. Build/diff check lulus; CSS di luar Home tidak berubah. Deploy entry admin-B8Z26QWd.css, /up/login/aset HTTP200 dan hash sesuai build. Tidak mengubah alur/data, tidak commit/push.
- 20 November 2026: implementasi/deploy batch Perkiraan cage per SKU sesuai mockup terakhir: header judul/badge jumlah/ikon info, tombol + hijau bulat 28px dengan target sentuh 44px, baris tanpa kotak/garis pemisah, kolom SKU fleksibel dan jumlah cage 150px. Hapus subjudul serta keterangan permanen; informasi tersedia melalui dropdown Filament yang bisa ditutup dengan Escape/klik luar. Tampilan repeater khusus dibuat via make:view dan tetap memakai container field serta aksi tambah/hapus native; aturan SKU, batas/validasi jumlah, penyimpanan dan saran lokasi dipertahankan. Container responsif hanya membungkus body agar posisi popover tetap benar. Layar sempit menumpuk dua field dengan label terlihat. PHP lint/Pint/diff check/build/view:cache lulus; 2 tes terkait 21 assertions dan fixture tambah/hapus 43 assertions lulus. Browser 24 kombinasi mode/lebar/pointer memverifikasi ukuran tombol, lebar kolom, tanpa garis/overflow, dan popover. Hanya entry aset Inbound dipromosikan; /up/login/CSS publik HTTP200, CSS identik build. Backup /tmp/coldstorage-storage-plan-before. Tidak commit/push.
- 20 November 2026: implementasi/deploy batch Data Truk pada Proses Inbound. Ganti “Lainnya — data truk” menjadi “Data Truk” dengan badge netral “Opsional”; kedua field langsung terlihat tanpa accordion/panah atau kotak bertingkat. Supplier dan Nomor ASN memakai kolom Filament sama lebar, sejajar di desktop dan bertumpuk di HP. Judul, badge, jarak, dan warna mengikuti token form; batas panjang serta penguncian order tetap. PHP lint/Pint/diff check, render fixture SQLite (1 tes/4 assertions), build, dan view:cache lulus. Browser pada 1280/736/390/320px memastikan alignment, responsivitas, tanpa border tambahan/panah/overflow. Hanya entry aset Inbound dipromosikan; /up/login/CSS HTTP200, CSS publik identik dengan build. Backup /tmp/coldstorage-truck-details-before. Tidak commit/push atau mengubah data produksi.
- 20 November 2026: koreksi tipografi batch Perkiraan cage per SKU/Data Truk sesuai screenshot pemilik. Kedua judul kini memakai font body, ukuran/line-height token label form, weight 500 dan letter-spacing normal; selector terarah mengatasi font heading global. Heading kolom SKU/jumlah mengikuti label, keterangan kosong dan popover mengikuti helper form. Browser fixture pada 1280/736/390/320px memastikan computed font kedua judul dan Supplier/ASN identik dengan label Plat truk (Inter 12px/18px, 500), keterangan identik helper (Inter 11px/16px, 400), tanpa overflow. Build/diff check lulus; hanya entry aset Inbound dipromosikan. /up/login/CSS HTTP200 dan CSS inbound-work-Duw6p9iI.css publik identik build. Backup /tmp/coldstorage-intake-type-before; tanpa perubahan logika/data, commit/push.
- 20 November 2026: membuat Checklist Audit.md untuk Home berisi 14 area audit yang disepakati, termasuk rincian spacing, aturan penempatan kasus, interaksi klik, sumber data/hardcoding, dan format pencatatan temuan. Dokumen checklist saja; belum melakukan audit atau perubahan aplikasi.
- 20 November 2026: koreksi spacing Perkiraan SKU/Data Truk mengikuti field atas. Jarak judul ke isi dan label ke input 6px; hapus padding ganda heading kolom/baris SKU, pertahankan jarak antarbaris 16px. Margin negatif bawaan tombol + dinetralkan; baris judul Data Truk mengikuti tinggi header 28px (44px target sentuh). Font dan alur tetap. Fixture tambah/hapus lulus 1 tes/43 assertions; browser 24 kombinasi 0/1/2 SKU, empat lebar dan pointer desktop/sentuh memastikan gap sama dengan field Plat truk, tanpa overflow (judul boleh membungkus di 320px). Build/diff check lulus; hanya aset Inbound dipromosikan. /up/login/CSS publik HTTP200 dan aset identik build. Backup /tmp/coldstorage-intake-spacing-before. Tanpa commit/push atau perubahan data produksi.
- 20 November 2026: audit Home mengikuti 14 poin Checklist Audit.md tanpa memperbaiki/deploy aplikasi. Pemeriksaan kode, 71 tes terkait (69 lulus, dua gagal karena assertDontSee('ditampilkan') berbenturan aria-label ringkasan Forklift), ditambah tiga pemeriksaan terarah lulus/7 assertions: fixture render Home, akses drawer, dan kondisi data anomali. Total 74 tes/540 assertions, 72 lulus/2 gagal. Fixture sementara pada tes dihapus kembali. Browser hasil render aplikasi memakai aset aktual pada 1920/1440/1024/768/390/320px: tidak overflow halaman, rasio/tinggi kolom desktop sesuai, pasangan Activity sama ukuran, tombol perhatian sejajar; interaksi pengingat/Escape, timeline, pergantian masuk/keluar, dan klik baris Forklift berfungsi. Bukan login browser produksi atau uji beban produksi.
- Temuan audit: tautan review Home tidak membawa ID dan halaman tujuan membatasi tiga review tanpa pagination (kasus keempat tidak langsung tersedia); query Menunggu peletakan menghitung return_pending_at tanpa membatasi status, berbeda dari Forklift (fixture cage OUT menghasilkan 1 vs 0); simulasi lokal HTTP503 pada pembaruan Home mempertahankan lima baris lama tanpa pesan gagal (hook recovery aktif tetapi tidak menangani pembaruan nonmutasi dengan indikator); rounded utama 18/12/22px, subjudul 13/14px dan padding header belum seragam; kanban repeat(2,...) menyisakan ruang kosong pada satu kartu; warna/badge kanban masih hardcoded berbeda token. Font judul utama Outfit 22px/500 sudah sama, warna kartu putih dan okupansi hijau/kuning benar. Pergerakan harian/lokasi mengambil semua baris untuk agregasi, snapshot fixture Home 58 query (bukan tolok ukur beban produksi). Prioritas SKU sebelum review, duplikasi lintas kategori kanban, dan tampilan 0% untuk kapasitas seluruhnya unlimited perlu keputusan. Responsivitas tabel Forklift memakai scroll internal di layar sempit. Hasil disampaikan dalam tabel; tidak mengubah aturan bisnis atau data produksi.
- 20 November 2026: implementasi/deploy batch Cage & timbangan. Switch Palet tanpa tag dipindah ke kanan header menggunakan slot section Filament dan Group field native; layar kecil membungkus kontrol di header tanpa overflow. Petunjuk palet tanpa tag, barcode, dan jumlah dus menjadi popover ⓘ di baris label; Opsional tetap terlihat, helper tare berulang dihapus. Helper hasil scan/penolakan serta mode koreksi dipertahankan; pemeriksaan berat per dus hanya dirender saat jumlah dus terisi, validasi/alasan selisih tetap. Dua view integrasi dibuat via make:view. Validasi: enam tes terkait mode palet/scan/selisih lulus (51 assertions), fixture 1 tes/38 assertions memeriksa visibilitas, perubahan mode, tare dan warning tanpa transaksi. Browser 12 kombinasi tiga keadaan/empat lebar memverifikasi switch di header, popover klik/Escape/klik luar, warning terlihat, tanpa overflow. PHP lint/Pint/diff check/build/view:cache lulus. Hanya entry aset Inbound dipromosikan; /up/login/CSS publik HTTP200 dan CSS inbound-work-CzcxqcJ0.css identik build. Backup /tmp/coldstorage-cage-layout-before; tidak commit/push atau mengubah data produksi.
- 20 November 2026: membuat pratinjau perbandingan standar visual Home: rekomendasi radius kartu utama 18px, subjudul 14px, padding header 12×16px dibanding tampilan sekarang. Cuplikan Perlu perhatian, Forklift dan Activity memakai data ilustrasi; ada kontrol radius opsional serta pratinjau lokal tombol detail. Belum mengimplementasikan lima perbaikan audit atau deploy aplikasi.
- 20 November 2026: implementasi/deploy batch “3. Detail barang”: hapus “Lainnya” dan accordion; seluruh field langsung terlihat. Nomor lot dan Kedaluwarsa berlabel Opsional; petunjuk lot, kondisi stok, dan jenis tarif memakai popover ⓘ yang sudah tersedia. Peringatan customer tanpa tarif storage tetap ditampilkan sebagai helper; required/default/penyimpanan field tidak berubah. Grid dua kolom beralih satu kolom secara intrinsik saat sempit, menggantikan containment yang menyebabkan popover keluar viewport HP. PHP lint/Pint/diff check/build/view:cache lulus; fixture 1 tes/20 assertions memeriksa field opsional/wajib dan kedua keadaan tarif, ditambah render fixture awal 1 tes/4 assertions. Browser delapan kombinasi tarif tersedia/tidak tersedia × empat lebar memastikan empat field terlihat, dua penanda Opsional, tanpa collapse button/overflow dan popover klik/Escape/klik luar berfungsi. Hanya entry aset Inbound dipromosikan; /up/login/CSS HTTP200 dan CSS inbound-work-B1d3HHgp.css identik build. Backup /tmp/coldstorage-goods-details-before. Tanpa commit/push atau perubahan data produksi.
- 20 November 2026: membuat tiga mockup interaktif “4. Lokasi tujuan”: Pilihan langsung, Denah mini, dan Daftar petak. Menghilangkan accordion bertingkat, merangkum tujuan terpilih, mempertahankan pilihan format/kamar/blok/petak dan Pakai saran. Data ilustrasi; browser memeriksa 18 kombinasi konsep/lebar/pointer beserta pemilihan lokasi, format lama, saran dan pagination; tanpa overflow atau error JavaScript. Tinggi panggung perbandingan disamakan per breakpoint. Hanya mockup, belum implementasi/deploy aplikasi.

- 20 November 2026: menyelesaikan lima prioritas audit Home yang disetujui: tautan review tagihan membawa ID kasus dan anchor ke kasus terpilih; daftar review dipaginasi 5 kasus, menangani tautan selesai/tidak tersedia dan halaman terakhir setelah review. Hak pencatatan tetap Supervisor. Hitungan Menunggu peletakan dan daftar Forklift berbagi scope PENDING/PARTIAL yang menunggu pengembalian; flag lama pada cage OUT/STORED tidak ikut dihitung.
- Home kini menampilkan kegagalan refresh/offline beserta waktu data terakhir dan tombol Coba lagi khusus pembacaan widget. Status pulih hanya setelah respons berhasil; kegagalan widget lain tetap terlihat. Radius kartu utama 18px, subjudul 14px, padding header 12×16px dan warna badge memakai token bersama; grid kanban tidak memaksa baris kedua kosong.
- Validasi batch: 81 tes backend / 567 assertions lulus, pengujian JS Home refresh dan session recovery lulus, Pint dan diff check lulus. Browser dengan fixture lokal pada lebar 1920/1440/1024/768/390/320: tidak overflow halaman, kartu Activity/Pergerakan sama tinggi, badge–panah sejajar, kolom desktop seimbang, kanban satu item hanya satu baris. Simulasi 503 → coba lagi → sukses dan pembaruan semua widget lulus tanpa error browser; bukan transaksi/login produksi.
- Deploy terbatas aset admin-ICLNNf_Y.css dan dashboard-charts-D5xV-rQ7.js melalui merge dua entry manifest, lalu view:cache. Perbandingan CSS terhadap aset live sebelumnya hanya perubahan Home. Health dan login produksi HTTP 200, kedua aset HTTP 200 dan hash cocok. Backup batch /tmp/home-priority-before/. Tidak migrasi database, commit, atau push; pekerjaan lain di workspace dipertahankan.
- 20 November 2026: menindaklanjuti permintaan menyatukan lokasi ke format blok, inventarisasi database baca-saja menemukan 129 lokasi baris–kolom (kamar 1–4; 138 cage tersimpan/partial, 3 reservasi menurut relasi aplikasi) dan 76 lokasi blok. Kode lama dipertahankan oleh aplikasi; sebagian seeder masih membuat baris–kolom. Belum ditemukan pemetaan posisi fisik lama ke blok/lajur/kedalaman. Konversi memengaruhi aturan akses depan–belakang dan kesamaan customer/SKU per lajur, sehingga belum mengubah data atau menyembunyikan lokasi lama. Perlu memastikan apakah data sepenuhnya simulasi yang boleh ditata ulang atau mewakili gudang fisik; inventaris terperinci sementara di /tmp/coldstorage-location-inventory.json.

- 20 November 2026: optimasi dua ringkasan Home sesuai persetujuan: Pergerakan hari ini menghitung jumlah cage/order unik, berat penerimaan dan berat keberangkatan serta rincian pelanggan langsung di SQL. Total dan rincian per arah memakai satu statement UNION ALL agar snapshot konsisten saat transaksi bertambah. Rentang tanggal tanpa fungsi pada kolom menjaga batas hari WIB. Okupansi memakai agregat jumlah cage per lokasi sebelum join dan menghitung ringkasan di database; aturan STORED/PARTIAL, blocked, unlimited, kapasitas nol/lebih kapasitas dipertahankan. Tiga query keseluruhan, tanpa memuat model transaksi/lokasi satu per satu; tidak menambah cache atau mengubah tampilan/polling.
- Validasi: 30 tes Home/Activity/komposisi/chart (227 assertions) serta 2 tes ringkasan/laporan kapasitas unlimited (13 assertions) lulus. Regresi baru mencakup berat IN nol/beberapa IN/fallback OUT, satu cage lintas order/pelanggan, batas tanggal, total unik, lokasi blocked/unlimited/lebih kapasitas dan jumlah query/model hydration pada 201 pengambilan. Pemeriksaan baca-saja REPEATABLE READ pada PostgreSQL server membuktikan hasil lama dan baru sama untuk dua ringkasan. Pint/diff check lulus.
- Benchmark sementara SQLite terisolasi: 10.000 cage, 10.000 pick, 9.999 catatan IN dan 5.000 lokasi; hasil identik. Median tiga pengukuran dua ringkasan turun dari 6.977,37 ms menjadi 79,24 ms; tambahan peak memory PHP 57,45 MB menjadi sekitar 0,03 MB. Ini benchmark lokal ringkasan, bukan waktu halaman produksi atau simulasi banyak pengguna. Hasil /tmp/home-efficiency-benchmark.json; metode uji sementara dilepas dari suite. Tes benchmark 1/1 lulus.
- Perubahan PHP aktif di checkout server /home/coldstorage; PHP-FPM memvalidasi perubahan file setiap request. Health/login HTTP 200; tidak perlu build frontend, migration, restart, commit atau push. Backup tiga file sebelum batch di /tmp/home-efficiency-before/. Temuan di luar batch: test_generate_massal_action_with_blank_capacity pada KapasitasLokasiNullTest gagal validasi blok/nomor_akhir pada form generate lokasi; tidak diubah dalam optimasi Home ini.
- 20 November 2026: setelah pemilik memastikan seluruh data masih simulasi dan mengizinkan susunan bebas, konversi 129 lokasi baris–kolom ke blok; total 205 lokasi sekarang memakai blok. Seeder khusus NormalizeSimulationBlockLocationsSeeder tidak dipanggil DatabaseSeeder. Setiap petak lama mendapat lajur depan tersendiri pada blok kosong per kamar/baris, mempertahankan ID, kapasitas, status dan relasi stok; 76 lokasi blok sebelumnya tetap identik. Alias legacy yang sudah tersimpan dipertahankan; bila belum ada, kode sebelum konversi menjadi alias. Kode antara yang tidak menjadi alias tetap tercatat di audit/backup. Tiga kode tujuan cage diselaraskan dan revisi label dinaikkan. Seeder atomic, memeriksa benturan kode, audited per lokasi, idempotent. Saldo/cage selain kode tujuan & revisi, transaksi, invoice, pick, movement dan ID/kapasitas lokasi diperiksa identik sebelum commit.
- Backup terverifikasi /tmp/coldstorage-before-block-format-20261120.dump (289241 byte; SHA256 f58e88617534e87e902fab8942ab1ac10421b5fb2c7feb980af9534ee9de26ae); mapping /tmp/coldstorage-block-format-mapping.json. Preflight server rollback lulus sebelum apply. Pemilih format Inbound hanya muncul bila ada lebih dari satu format; pada data server kini tidak muncul, empty state dinetralkan. Validasi 27 tes InboundWork lulus; dua tes konversi lulus/21 assertions setelah perbaikan fixture, mencakup invariansi, collision rollback, idempotensi dan pemilihan petak di Livewire. Lint/Pint/diff check/view:cache lulus; /up dan login HTTP200. Tidak commit/push.
- Mockup lanjutan lokasi dibuat terpisah di lokasi-blok-tiga-konsep.html: Pilihan langsung (tiga field sejajar), Daftar kapasitas (lima baris), Denah ringkas (lima lajur depan–belakang). Seluruhnya tanpa pilihan format atau accordion; contoh status/kapasitas ilustratif, bukan sambungan live. Browser memeriksa 18 kombinasi tiga desain/lebar/pointer, tinggi panggung sama, tidak overflow, cascade/clear/pilih/saran/pagination dan petak disabled berfungsi. Desain baru belum diimplementasikan; menunggu pilihan pemilik.

- 20 November 2026: menerapkan okupansi adaptif di Home sesuai tiga kondisi yang disetujui. Semua lokasi aktif tanpa batas menampilkan jumlah lokasi terisi/total dan bar hijau–kuning berdasarkan keterisian lokasi; semua terbatas tetap persentase kapasitas; campuran menambahkan keterangan jumlah lokasi tanpa batas yang dikecualikan. Tanpa lokasi aktif atau kapasitas tersedia menampilkan keadaan kosong tanpa persentase menyesatkan. Penghitungan jumlah lokasi tanpa batas/kapasitas ditambahkan ke agregat SQL yang sama; aturan okupansi dan hasil persen bagi pemakai lain tetap.
- Validasi batch: 29 tes terkait / 229 assertions lulus, termasuk perpindahan mode setelah refresh, beberapa cage dalam satu lokasi, lokasi blocked, empty dan kapasitas nol. Fixture render tambahan 1 tes / 4 assertions; pemeriksaan browser 16 kombinasi (empat kondisi × empat lebar) tanpa overflow/error, desktop kiri–kanan tetap sama tinggi, bar/label aksesibel sesuai mode. Pint/diff check lulus; hanya empat selector kartu okupansi berubah pada CSS hasil build.
- Deploy hanya entry admin.css menjadi admin-I09SRtf-.css, merge manifest dan view:cache sukses. Health/login/aset HTTP 200; aset identik build. Pembacaan PostgreSQL tanpa mutasi mengonfirmasi 192 lokasi aktif, seluruhnya berkapasitas, 130 terisi saat pemeriksaan; karena itu data server saat ini tetap memakai mode persen. Backup batch /tmp/home-occupancy-before/. Tidak commit/push atau mengubah data lokasi/kapasitas.
- 20 November 2026: mockup revisi konsep Pilihan langsung untuk Lokasi tujuan: dropdown Kamar/Blok, pilihan lajur berhalaman, lalu dua tombol Depan/Belakang dengan kode petak, kapasitas, tanda Dipilih dan alasan tidak tersedia. Tidak ada ringkasan kode berulang. Layar sentuh sempit menampilkan tiga lajur per halaman; satu lajur ditampilkan sebagai label. Mockup lokal mendukung pilih/cascade/saran dan status penuh/terhalang/belum tersedia. Browser enam kombinasi lebar/pointer lulus, target sentuh minimal44px dan tanpa overflow; data ilustrasi. Belum mengimplementasikan atau deploy perubahan tampilan.

- 20 November 2026: batch prioritas Home sesuai persetujuan pemilik. Perlu perhatian diurutkan SKU belum lengkap ≥24 jam → peninjauan tagihan lama → SKU <24 jam; masing-masing paling lama dahulu dengan ID sebagai urutan pembanding, maksimal lima per halaman. Catatan SKU tanpa waktu penerimaan tetap tercakup. Stok expired dan mendekati expiry diurutkan tanggal expiry terawal lalu ID; Hold/Damaged serta invoice mempertahankan urutan terbaru.
- Cage tetap muncul di setiap kategori yang relevan, dengan badge kondisi kedua (Expired/Hold/Damaged/Segera expiry) tanpa menggandakan badge yang sama. Jumlah tetap per kategori; tooltip/label jumlah menjelaskan cage bisa masuk beberapa kategori. Badge dihitung dari data yang sudah dimuat, tanpa query tambahan; saldo kosong tidak mendapat badge Expired. Ruang minimum kode cage mencegah dua badge menjepit teks pada lebar 1024px.
- Validasi: 38 tes / 266 assertions HomeReportsRevisionTest dan AttentionWidgetTest lulus, mencakup batas tepat 24 jam, pergantian prioritas saat refresh, tanggal null, pagination, tanggal expiry dengan tie, overlap kategori/saldo berbasis berat, dan klik drawer. Fixture render tambahan 1 tes / 9 assertions; browser lima ukuran 1440/1024/768/390/320px tanpa overflow/error, kode cage utuh dan dua kategori membuka ID cage yang sama. Pint/lint/diff check lulus. CSS hasil build hanya menambah satu selector Home.
- Deploy entry admin.css menjadi admin-Dnm02ol_.css melalui merge manifest; view:cache sukses. /up, login dan CSS publik HTTP200, aset publik identik build. Backup scoped /tmp/home-order-before/. Tidak mengubah transaksi, tidak commit/push.

- 20 November 2026: revisi mockup Lokasi tujuan sesuai arahan terbaru: kembali ke tabel Lajur–Depan–Belakang dengan gulir vertikal di area denah, header tetap terlihat, tanpa pagination. Kamar/Blok, pilihan petak dan Pakai saran interaktif; ringkasan tujuan mengikuti pilihan. Pemeriksaan browser enam kombinasi lebar/pointer lulus tanpa overflow halaman atau error, termasuk retensi posisi scroll dan reset pilihan saat kamar/blok berganti. Mockup saja; belum mengimplementasikan atau deploy tampilan ini.
- 20 November 2026: pemilik memutuskan konsistensi bahasa label Home dibiarkan seperti sekarang. Seluruh temuan perbaikan Home yang telah disepakati dalam rangkaian audit sudah ditindaklanjuti dan diterapkan; penyeragaman bahasa tidak menjadi pekerjaan tersisa. Pernyataan ini merujuk temuan audit tersebut, bukan audit ulang penuh setiap butir checklist.
- 20 November 2026: mockup Lokasi tujuan diperbarui: ringkasan Tujuan pada label dengan ikon lokasi dan Pakai saran berada di atas denah; kondisi awal Belum dipilih, pilihan petak memperbarui ringkasan atas. Bagian bawah berakhir di legenda status tanpa ringkasan berulang. Browser enam kombinasi lebar/pointer lulus, termasuk scroll, pilihan/saran dan reset kamar/blok. Mockup saja, tanpa deploy.
- 20 November 2026: penyempurnaan Home sesuai tiga arahan terakhir: header Pelanggan/Cage/Berat (kg) pada kedua arah Pergerakan hari ini rata tengah; subjudul “Hal yang perlu ditindaklanjuti” dihapus; nomor order Forklift memakai deklarasi font bersama kode kanban (JetBrains Mono 13px/20px, weight600). Data, tautan, dan logika tetap. Build/diff check lulus; render fixture dengan tes terkait 1 tes/25 assertions, metode ekspor sementara dilepas. Browser 1440/1024/390/320px memastikan enam header center, computed font identik, subjudul hilang, tanpa overflow/error. Deploy hanya entry admin.css menjadi admin-DNLaJVCR.css dan view:cache; health/login/aset HTTP200, CSS publik identik build. Backup /tmp/home-final-polish-before/. Tidak commit/push.
- 20 November 2026: investigasi screenshot panel 500 pada Inbound. Log produksi 13:34:45 WIB mencatat ParseError “unexpected token else” pada render resources/views/filament/inbound/location-picker.blade.php (compiled view baris201). Saat investigasi, sumber sudah diperbarui13:35:08 dan compiled view13:35:10; lint compiled view terbaru lulus. Dua tes alur pemilihan lokasi yang tersedia lulus/35 assertions memakai SQLite terisolasi; tidak melakukan mutasi produksi atau menimpa perubahan Inbound yang sedang berlangsung. Panel besar berasal dari dialog error bawaan Livewire; session-recovery saat ini mengintersep419/502/503/504, bukan500, sehingga respons500 menampilkan halaman error. Panel yang telah terbuka tidak otomatis hilang setelah file server berubah. Temuan dan status disampaikan; tidak mengubah aplikasi/deploy pada investigasi ini.
- 20 November 2026: implementasi batch Lokasi tujuan sesuai mockup terakhir. Ringkasan Tujuan pada label/kapasitas/Pakai saran tetap di atas; pemilih Kamar dan Blok memakai input serta grid Filament. Accordion bertingkat diganti denah Lajur–Depan–Belakang dengan scroll vertikal dan header tetap, bagian bawah berakhir pada legenda. Petak yang tidak dipetakan tidak menjadi tombol; status penuh/diblokir dan pesan validasi tetap tersedia. Perubahan kamar/blok mengosongkan tujuan; pilihan/saran/draft menyinkronkan blok, dan petak terpilih digulir ke area terlihat tanpa menggulir seluruh halaman.
- Validasi batch: 28 tes InboundWork / 311 assertions lulus, termasuk regresi pergantian blok/kamar, blok tidak valid, draft dan saran tanpa perubahan stok; fixture render tambahan 1 tes / 6 assertions. Browser lokal 30 kombinasi (kosong/terpilih/satu lajur × lima lebar × pointer biasa/sentuh) lulus tanpa overflow, dropdown sejajar, header tetap, scroll ke pilihan dan legenda terakhir. Lint PHP, Pint InboundWork, build dan diff check lulus. Tidak mengubah data lokasi atau transaksi.
- Deploy terbatas entry resources/js/inbound-work.js: inbound-work-vjmpziG8.js dan inbound-work-DCU4tc50.css; dependensi identik baseline dan entry manifest lain dipertahankan. View cache sukses; health, login setelah redirect, CSS dan JS publik HTTP200; kedua aset publik identik hasil build. Backup batch /tmp/location-layout-before/. Tidak commit/push.

- 20 November 2026: perbaikan/pencegahan insiden500 Inbound sesuai permintaan pemilik. session-recovery kini mengintersep respons500 Livewire: pembacaan menampilkan pesan tetap di halaman beserta opsi Tutup/Muat ulang manual; aksi simpan/scan yang dikenali menampilkan pesan hasil belum terkonfirmasi di dekat tombol. Isi respons server tidak dirender, tidak ada auto-replay atau auto-reload, dan isian tetap ada. Pesan aksi lama tidak menimpa aksi baru/halaman yang sudah dilepas; penanganan419 serta502/503/504 dipertahankan.
- Tambah scripts/check-blade.php untuk mengompilasi semua sumber Blade ke file sementara dan memeriksa PHP hasilnya (view:cache saja tidak melakukan lint). Resolusi view factory mendaftarkan alias ikon. Konfigurasi CI dan deploy.sh menjalankan pemeriksaan ini; RULES.md mewajibkan lint/render sebelum deploy dan persiapan kandidat sementara sebelum penggantian atomik sumber Blade pada checkout aktif. Pemeriksaan153 tampilan lulus; contoh negatif dengan else ganda ditolak exit1, membuktikan jenis ParseError insiden tertangkap. Sumber lokasi terbaru yang sudah diperbaiki dalam pekerjaan Inbound dipertahankan.
- Validasi: InboundWorkTest dan ExpiredSessionRecoveryTest lulus37tes/359assertions, suite JS session-recovery dan home-refresh lulus, lint/Pint/shell syntax/diff check/build lulus. Fixture render tambahan1tes/28assertions; ekspor sementara dilepas. Browser pada1440/390px dengan respons500 buatan membuktikan pesan pembacaan dan inline simpan terlihat, nomor plat tetap ada, tidak ada livewire-error/error JavaScript/eksekusi HTML respons, dan save terkirim tepat sekali (permintaan __lazyLoad serta refresh terpisah merupakan pembacaan).
- Deploy hanya entry session-recovery.js menjadi session-recovery-CPfvN-EJ.js melalui merge manifest; pemeriksaan153tampilan di server dan view:cache lulus. /up/login/aset HTTP200, login memakai versi baru dan aset publik identik build. Tab yang sudah terbuka perlu dimuat ulang manual setelah isian diamankan untuk memasang handler baru. Tidak mengubah transaksi, tidak commit/push; perubahan konfigurasi CI tersimpan di checkout. Backup /tmp/server-error-guard-before/.
- 20 November 2026: mockup diskusi empat step Inbound dengan ringkasan saat dilipat. Data truk menampilkan customer/plat, Detail barang menampilkan kondisi/tarif, Cage & timbangan selalu terbuka, dan ringkasan tujuan tetap terlihat ketika denah dilipat. Interaksi buka–tutup, perubahan ringkasan, berat dan tujuan tersedia; kontrol desain dapat memperlihatkan semua bagian terbuka atau contoh error. Browser lokal desktop/mobile dan pointer biasa/sentuh lulus tanpa overflow. Mockup saja; belum mengubah atau deploy aplikasi untuk usulan ini.

- 20 November 2026: pendalaman menu Warehouse sesuai permintaan pemilik sebelum pemolesan. Menelusuri panduan, riwayat revisi, navigasi Peta Kamar → Pindah Lokasi → Detail Cage, sumber halaman/Blade/JS/CSS, relasi stok, layanan akses tumpukan/lajur serta skenario tes yang tersedia. Memetakan pencarian dan mode 2D/3D, pilihan lokasi/level dan drawer peta, tiga langkah perpindahan beserta riwayat/filter, tabel stok aktif/riwayat/status/reservasi dan drawer/label/koreksi melalui Inbound. Catatan konteks: peta hanya menghitung penghuni fisik STORED/PARTIAL, sedangkan tab Stok Aktif Detail Cage juga mencakup PICKED; pemilih tujuan Pindah Lokasi masih menggunakan pengelompokan/label Baris dibanding geometri blok/lajur/depan–belakang pada peta. Pemeriksaan sumber saja, bukan audit atau verifikasi browser terbaru; tidak menjalankan tes, mutasi data, build/deploy, commit/push atau mengubah kode aplikasi. Perubahan lokal yang sudah ada dipertahankan.

- 20 November 2026: memeriksa pertanyaan batas zoom Peta Kamar dari screenshot. Sumber room-map.js menetapkan jarak minimum kamera 3D sebesar 8 unit; tombol + mengikuti batas yang sama dengan kontrol zoom. Jika tombol/scroll tidak lagi mendekatkan tampilan, batas ini merupakan kemungkinan penyebab; posisi kamera aktual belum diverifikasi di browser. Tidak mengubah aplikasi atau data.

### 2026-11-20 — Inbound: step lipat dengan ringkasan
- Batch sesuai persetujuan mockup: judul menjadi `1. Data truk`; langkah 1 dan 3 dapat dilipat manual dengan ringkasan customer/plat serta kondisi/tarif. Semua langkah terbuka saat awal penerimaan; langkah 2 selalu terbuka. Langkah 4 melipat kontrol/denah saja, sementara tujuan pada label dan tombol Pakai saran tetap terlihat.
- Ringkasan mengikuti nilai form. Error validasi membuka bagian terkait; Penerimaan baru membuka kembali seluruh bagian. Komponen, tipografi, token warna dan kontrol Filament yang ada dipakai kembali; tidak mengubah aturan penerimaan, lokasi, stok atau database.
- Validasi: 28 tes Inbound sebelumnya (311 assertions), satu regresi baru ringkasan/reset (20 assertions), tes JS scan/cetak, 155 kompilasi Blade dan Pint lulus. Fixture render diuji di Chromium pada lebar 1440/768/390/320: buka-tutup, ringkasan reaktif, lokasi tetap terlihat, error reveal dan reset terisolasi komponen lulus, tanpa overflow atau error JS.
- Deploy hanya entry `resources/js/inbound-work.js`: `inbound-work-GYHYoB-G.js` + `inbound-work-DmiLK2CP.css`, mempertahankan manifest entry lain. Cache view diperbarui; health/login/aset HTTP 200, byte aset cocok. Backup sebelum batch: `/tmp/intake-fold-before/`. Tidak commit/push.

- 20 November 2026: memperluas zoom mendekat Peta Kamar 3D sesuai permintaan pemilik: controls.minDistance 8→2 unit, sehingga jarak minimum kamera menjadi seperempat batas sebelumnya. Tombol + dan scroll memakai batas yang sama; framing awal/fokus lokasi, zoom keluar dan mode 2D tetap. Validasi: sintaks JS, dua suite layout/label peta, build dan diff check lulus. Browser lokal memakai data contoh pada 1440/390px memverifikasi tombol + dan wheel mencapai 2 unit, zoom keluar/reset berfungsi, mode 2D tetap tersedia, tanpa error JavaScript; perbandingan gambar memastikan cage terlihat lebih dekat. Tidak mengubah transaksi atau menyiapkan database baru. Deploy hanya entry room-map.js menjadi room-map-C12MnjrJ.js melalui merge manifest atomik; perbandingan bundle hanya perubahan minDistance, CSS dan lima dependency identik. Health/login/aset HTTP200 dan hash aset yang dilayani cocok dengan build. Backup /tmp/warehouse-zoom-before/; bukti browser /tmp/warehouse-zoom-browser.json. Tanpa commit/push; perubahan workspace lain dipertahankan.

- 20 November 2026: membuat pratinjau interaktif tiga pilihan penanda cage terpilih di Peta Kamar sesuai permintaan pemilik: Garis tebal (bingkai sesuai warna level dan lapisan kontras), Sorot & redupkan (tint cage terpilih dan reduksi tampilan cage sekitar), serta Label & penunjuk (sudut penanda, garis penunjuk dan kode langsung). Klik kartu level menyinkronkan cage/warna/label pada ketiga desain; ketebalan dapat disesuaikan melalui kontrol desain. Denah dan cage ilustratif mengikuti konteks screenshot, bukan data live. Browser enam kombinasi tiga desain × desktop/ponsel lulus, setiap level dapat dipilih, satu pilihan aktif, label/penanda berubah dan tanpa overflow/error JavaScript; gambar desktop/ponsel ditinjau. Pratinjau percakapan saja; belum mengubah atau deploy tampilan aplikasi.

### 2026-11-20 — Respons drawer Data Inbound
- Menelusuri jeda klik baris: sebelumnya action tabel mengirim request untuk meneruskan event ke RecordDrawer (request kedua), dan render drawer cage membaca record yang sama 14 kali. Sel data Inbound kini mengirim event langsung dari Alpine ke drawer yang tetap memeriksa izin di server. Kolom Aksi/dokumen tetap memakai handler semula.
- Record cage dipakai ulang hanya selama satu request melalui properti protected; request berikutnya membaca kondisi stok terbaru, pergantian cage mengganti record. Jalur invoice tidak dicache agar edit/refresh total tetap mengikuti perilaku sebelumnya. Pengukuran fixture SQLite: pembacaan cage 14→1 dan total query pembukaan drawer 27→9; ini bukan pengukuran latensi jaringan produksi.
- Validasi: 53 tes OperationalDataStructure/RecordDrawerNavigation/CageResource lulus (836 assertions), lalu regresi klik final setelah pengecualian kolom dokumen lulus (6 assertions). Mencakup refresh kondisi stok, perpindahan cage dan pemeriksaan akses. Chromium pada tabel hasil render: 48 klik sel + 4 aktivasi keyboard menghasilkan 52 event tepat satu per klik, tanpa handler request tabel perantara atau error JS. Pint/diff check lulus.
- Perubahan PHP diterapkan di checkout server, view:cache berhasil, health/login HTTP200. Tidak ada perubahan aset frontend, transaksi atau skema. Backup `/tmp/inbound-drawer-before/`; tanpa commit/push.

### 2026-11-20 — Pratinjau Label Cage: kontrol tunggal dan lebar
- Menghapus tombol cetak bawaan dokumen hanya ketika label ditampilkan sebagai srcdoc di drawer; tombol Cetak/Unduh PDF pada footer tetap. Halaman label yang dibuka tersendiri tetap memiliki tombol cetak.
- Drawer label bertambah sekitar34px pada desktop (sekitar412→446px), tetap mengikuti lebar layar kecil. Preview kini memakai ukuran kertas eksplisit, berada di tengah, dan menghindari margin ganda pada label termal sehingga sisi label/barcode tidak terpotong. Ukuran/media cetak dan jumlah salinan tetap.
- Validasi: regresi pratinjau CageResource18assertions dan label Inbound15assertions lulus; Blade155tampilan/Pint/diff check/build lulus. Chromium1440/768/390/320px memverifikasi label/barcode utuh, tidak ada tombol tambahan dalam iframe, footer mencetak tepat sekali dan print zoom kembali1. Backup `/tmp/label-drawer-before/`.
- Deploy hanya entry admin.css melalui merge manifest atomik menjadi `admin-3ymFBLW4.css`; cache view diperbarui, aset HTTP200 dan byte cocok, health200. Tidak mengubah transaksi, commit atau push.

- 20 November 2026: footer pratinjau label disesuaikan sesuai permintaan: dua tombol memakai flex-basis0 sehingga lebarnya50:50; Unduh PDF memakai token kuning aplikasi beserta hover/warna ikon. Warna action download disamakan pada kedua pintu masuk drawer label. Pemeriksaan Chromium1440/768/390/320px memastikan lebar dan tinggi kedua tombol identik, background kuning sesuai token, serta fungsi cetak tetap berjalan. PHP lint/diff check/build lulus. Deploy hanya entry admin.css menjadi admin-DehEQF6G.css, mempertahankan entry lain; aset HTTP200/byte cocok dan health200. Backup /tmp/label-buttons-before/. Tidak mengubah data, commit atau push.

- 20 November 2026: implementasi/deploy pilihan Sorot & redupkan untuk Peta Kamar 3D sesuai persetujuan pemilik/Zufar. Cage terpilih tetap solid, mendapat tint dan bingkai tebal berlapis putih mengikuti warna level di panel kanan; cage lain diredupkan22%. Label Level/kode mengikuti posisi cage, ikut pembaruan kamera dan menjadi area yang dihindari label lokasi. Penanda lantai hijau tetap menunjukkan lokasi. Pemilihan kosong/pergantian kamar memulihkan tampilan, mode2D menyembunyikan penanda3D; refresh mempertahankan pilihan yang masih ada dan memilih ulang bila cage sudah berpindah. Overlay memakai geometri cage bersama dan salinan material; pembersihan pilihan menjaga geometri asli. Batas zoom2unit sebelumnya dipertahankan.
- Validasi: dua suite JS layout/label peta lulus, regresi rack memeriksa warna level, ketinggian, material terpilih/redup, pemulihan dan geometri tidak terbuang ketika pilihan dibersihkan. Sintaks/diff check/build lulus. Browser fixture lokal1440/390px dengan palet kayu/plastik/cage besi memeriksa tiga level, klik/Enter, warna/tint/label, zoom, refresh dan cage yang hilang, pilihan lokasi kosong,2D/3D serta kembali semua kamar; tanpa overflow/errorJS. Screenshot desktop/ponsel ditinjau. Tidak menulis transaksi atau menyiapkan database uji baru.
- Deploy hanya entry room-map.js melalui merge manifest atomik: room-map-CfrZou8U.js dan room-map-BlDxM2BZ.css. CSS live sebelumnya identik sebagai awalan, hanya selector label baru ditambahkan; lima dependency byte-identik, entry manifest lain dipertahankan. Health/login/JS/CSS HTTP200 dan hash aset yang dilayani cocok build. Backup /tmp/warehouse-spotlight-before/, bukti /tmp/warehouse-spotlight-browser.json. Tanpa commit/push; perubahan workspace lain dipertahankan.

- 20 November 2026: mockup diskusi perapian mode Lanjut/Koreksi Inbound, tiga alternatif: Ringkasan sejajar, Dua panel, dan Identitas pada judul. Semua menempatkan Penerimaan baru di kanan tombol SKU, memakai Sundries compact dengan badge jumlah/tombol tambah hijau, memisahkan status menjadi pills, serta memindahkan nomor siklus dan keterangan baca-saja panjang ke info. Interaksi info, menu aksi, contoh form koreksi dan Sundries tersedia; contoh biaya melalui kontrol desain. Chromium24kombinasi varian/lebar/pointer memverifikasi tanpa overflow serta tambah/rincian/popover. Hanya mockup di direktori visualisasi thread; aplikasi tidak diubah atau dideploy pada batch diskusi ini.

- 20 November 2026: mengganti penanda Peta Kamar3D ke pilihan Garis tebal sesuai arahan terbaru pemilik. Efek transparansi/redup seluruh cage, tint terpilih dan salinan mesh khusus sorotan dilepas; seluruh cage/palet tetap memakai material solid asli. Bingkai tebal berlapis putih mengikuti warna level serta label Level/kode dipertahankan. Perubahan hanya perilaku penanda; batas zoom2unit tetap.
- Validasi: dua suite JS layout/label lulus dengan regresi semua material cage opaque, tanpa tint/salinan mesh, warna/ketinggian outline serta pembersihan geometri. Sintaks/diff check/build lulus. Browser1440/390px memeriksa tiga level, klik/Enter, semua opacity1/transparentfalse, label/warna, zoom, refresh/cage hilang, lokasi kosong,2D/3D dan ganti kamar; tanpa overflow/errorJS. Screenshot desktop ditinjau memastikan box sekitar solid. Deploy hanya perubahan entry room-map.js menjadi room-map-CyaPnKyP.js; CSS room-map-BlDxM2BZ.css dan lima dependency byte-identik, entry lain dipertahankan melalui merge manifest atomik. Health/login/JS/CSS HTTP200 dan hash cocok. Backup /tmp/warehouse-outline-before/, bukti /tmp/warehouse-outline-browser.json. Tidak mengubah transaksi, commit atau push.

- 20 November 2026: revisi mockup koreksi Inbound mengikuti pilihan Identitas pada judul. Ubah membuka popup di atas halaman dengan nomor lot, kedaluwarsa, kondisi stok serta Batal/Simpan; posisi konten halaman tetap. Tombol titik tiga memakai kotak rounded dan setiap pilihan memiliki ikon di depan teks. Pemeriksaan Chromium pada 1024/390/320px lulus untuk buka/tutup, Escape, simpan berulang, menu dan tanpa overflow. Mockup percakapan saja, tanpa perubahan aplikasi/deploy.

- 20 November 2026: membuat tiga pratinjau penanda cage yang lebih rapi sesuai keluhan bingkai kubus bertumpuk: Pita palet (warna pada sisi palet), Kontur objek (satu garis mengikuti siluet gabungan barang/palet), dan Sudut pendek (empat penanda sudut). Seluruh box tetap solid; label level/kode berpindah ke samping dengan penunjuk, tanpa bingkai kubus penuh atau bracket hijau tambahan. Klik level menyinkronkan pilihan/warna/kode dan tersedia pengaturan ketebalan. Browser tiga desain×dua lebar memeriksa pemilihan level, soliditas dan tanpa overflow/error; screenshot desktop/ponsel ditinjau. Hanya pratinjau percakapan di warehouse-penanda-rapi.html, belum mengubah atau deploy aplikasi.

- 20 November 2026: implementasi/deploy mockup Kontur objek sesuai arahan terbaru pemilik, dengan label L{level} · kode di bawah cage dan latar warna level. Bingkai kubus/garis rusuk diganti satu garis luar2,5px: proyeksi siluet palet dan muatan digabung sebelum membentuk kontur, tanpa garis internal atau lapisan putih. Kontur mengikuti kamera, bentuk palet dan level rak; seluruh material cage tetap solid. Bracket lokasi tambahan disembunyikan saat cage terpilih. Label berada8px di bawah siluet; jika ruang bawah keluar viewport, label disembunyikan alih-alih menutupi barang. Warna/identitas level dan zoom2unit dipertahankan.
- Validasi: dua suite JS layout/label lulus; regresi rack memeriksa ketinggian dan dua siluet, ketiadaan kubus/tint, material opaque, label di bawah objek, warna dan pembersihan geometri. Sintaks/diff check/build lulus. Browser lokal1440/390px memakai palet kayu/plastik/cage besi memeriksa ketiga level, klik/Enter, kontur tanpa kubus, semua opacity1, warna label sesuai level, jarak label bawah sekitar8px, rotasi/zoom, refresh dan cage hilang, lokasi kosong,2D/3D serta ganti kamar; tanpa overflow/errorJS. Screenshot desktop/ponsel ditinjau.
- Deploy terbatas entry room-map.js melalui merge manifest atomik: room-map-BrL5R42D.js dan room-map-6KY6S7z3.css. Perbedaan CSS hanya tiga selector kontur; lima dependency identik byte dan entry lain dipertahankan. Health/login/JS/CSS HTTP200 dan hash aset cocok build. Backup /tmp/warehouse-contour-before/, bukti /tmp/warehouse-contour-browser.json. Tidak mengubah transaksi, commit atau push.

### 2026-11-20 — Koreksi Inbound: identitas pada judul dan popup
- Implementasi batch pilihan Identitas pada judul: judul Inbound · kode cage, nomor order pada subjudul, status berupa pills, nomor siklus/keterangan baca-saja melalui info. Baris order/card besar lama dihapus. Penerimaan baru dipindahkan ke header setelah tombol SKU dan memakai warna hijau.
- Ubah khusus Inbound membuka modal tengah dengan Batal/Simpan; alasan koreksi, validasi revisi, izin dan blok status dari action CageResource dipertahankan. Tindakan lainnya memakai tombol kotak rounded dan menu Filament dengan ikon di depan tiap item; pelepasan kunci/penghapusan mengikuti izin serta kondisi cage yang sudah ada.
- Sundries Inbound memakai pola compact yang disetujui: badge jumlah aktif, nominal/kondisi kosong, Tambah hijau, rincian lipat, layanan/jumlah sejajar. Service billing dan pembatalan dipakai ulang; token terkunci mencegah penyimpanan ulang dan reset saat penerimaan baru. Panah select di form biaya/popup diberi inset14px dan ruang teks44px.
- Validasi: fixture render dan suite OperationalDataStructure27tes/551assertions, SundryBilling15/138, CageManagement8/65 lulus; setelah menu difinalkan dua regresi32assertions dan render popup final5assertions lulus. Chromium1440/768/390/320 memeriksa menu berikon, popup tengah/Escape, dropdown14px, serta tanpa overflow/error JS pada fixture.156Blade, lint/Pint/build/diff check lulus.
- Tiga Blade kandidat dikompilasi/diperiksa render sebelum penggantian atomik. Deploy terbatas entry inbound-work.js menjadi inbound-work-Cle40CyQ.js + inbound-work-CwtKE9Bw.css; dependency identik, entry manifest lain dipertahankan. Cache view diperbarui; health/login/JS/CSS HTTP200 dan byte aset publik sesuai build. Backup /tmp/inbound-correction-before/. Tidak mengubah transaksi, commit atau push.
- 20 November 2026: membuat Style Format.md sebagai dokumen acuan style sesuai permintaan pemilik. Merangkum baseline Home yang sudah disepakati, keluarga/ukuran/weight/line-height font, warna dan makna status, radius per jenis komponen, border/bayangan, spacing/padding, alignment tabel, tombol/ikon/fokus, token form serta breakpoint/layout Home. Nilai mengikuti token dan override CSS final; perbedaan kartu utama18px, kartu kecil12px, badge7px dan input11px dijelaskan agar tidak disamaratakan. Cakupan Home dibedakan dari menu lama dan ketetapan bahasa tetap dipertahankan. Struktur tabel/rujukan sumber serta whitespace diperiksa. Dokumentasi saja; tidak mengubah aplikasi, build, deploy, commit atau push.

- 20 November 2026: membuat dua mockup kartu Urutan tumpukan cage sesuai permintaan: Kartu ringan dengan penanda warna level di kiri, latar netral/tint lembut untuk pilihan aktif dan tanda centang Dipilih; Daftar rapat dengan nomor level terpisah serta pemisah baris. Kode cage lebih menonjol, pelanggan/SKU memakai ukuran sekunder, tanpa bingkai ganda. Klik/Enter berpindah level dan menyinkronkan pilihan kedua desain; radius/padding tersedia sebagai kontrol desain. Chromium empat kombinasi dua desain×dua lebar lulus tanpa overflow/error, tepat satu pilihan/centang aktif; screenshot desktop/ponsel ditinjau. Mockup percakapan saja di warehouse-kartu-tumpukan.html, belum mengubah atau deploy kartu aplikasi.

- 20 November 2026: merapikan border aktif kartu Urutan tumpukan sesuai arahan pemilik, mempertahankan warna penuh/susunan/ukuran/font/padding. Bingkai ganda di luar kartu diganti satu garis2px di dalam; hover tidak menambah outline luar, fokus keyboard memakai satu garis internal3px. Warna garis memakai token panel yang sama. Perubahan scoped pada tiga rule kartu Peta Kamar; kontur3D dan logika klik tetap.
- Validasi: build/diff check lulus. Chromium1440/768/390/320px membandingkan sebelum/sesudah pada tiga level; klik/Enter/hover menghasilkan satu garis inset tanpa outline luar, tepat satu pilihan aktif, geometri/font/padding/border/radius/warna identik dan tanpa overflow/error. Screenshot ponsel ditinjau. Deploy hanya CSS entry room-map.js menjadi room-map-Bi0UuHcs.css; JavaScript byte-identik dan tetap room-map-BrL5R42D.js, entry lain dipertahankan melalui merge manifest atomik. Perbandingan CSS memastikan hanya rule selected/hover/focus kartu berubah. Health/login/CSS HTTP200 dan hash cocok build. Backup /tmp/warehouse-card-border-before/, bukti /tmp/warehouse-card-border-browser.json. Tidak mengubah data, commit atau push.

### 2026-11-20 — Respons tab Inbound
- Proses/Daftar Transaksi memakai prefetch hover native Livewire. Tab status langsung menunjukkan pilihan melalui state Alpine yang terhubung ke filter; request/filter/pagination tetap diproses Livewire. Area tabel sementara redup/inert saat status dimuat, spinner baru tampil setelah delay native, sehingga baris lama tidak dapat dioperasikan sebagai hasil status baru.
- Render sel scalar khusus InboundData diringankan tanpa mengurangi kolom/record. Format tanggal/angka, angka nol, placeholder, escaping, HTML lokasi, identitas monospace, badge status native, filter, ekspor dan klik drawer dipertahankan; tidak mengubah tabel Outbound atau data transaksi.
- Profil fixture 25 record, halaman10baris: pergantian status sebelum889–954ms / HTML779560byte menjadi650–670ms /595691byte, sekitar28% lebih cepat dan24% lebih kecil. Angka pengujian lokal, bukan jaminan waktu jaringan pengguna.
- Validasi OperationalDataStructure27tes/557assertions, render kandidat4assertions, profil final3assertions,157Blade, Pint/diff check lulus. Browser dengan respons sengaja ditunda600ms memeriksa indikator langsung aktif, satu request tiapklik, baris sesuai Draft/Semua/Selesai, penguncian sementara baris lama, prefetch hover dan tanpa errorJS. Fixture/bukti di /tmp/inbound-tabs-*; backup /tmp/inbound-tabs-before/.
- Dua Blade navigasi dipasang atomik setelah validasi kandidat; viewcache diperbarui. Health200 dan login redirect ke /cold-storage/login berakhir200. Tidak ada perubahan aset/build, commit atau push.

### 2026-11-20 — Perbandingan style Warehouse dengan Style Format
- Pemeriksaan terbatas Peta Kamar, Pindah Lokasi dan Detail Cage. Font dasar, warna token, judul riwayat22/30 dan header tabel13/20 sudah sejalan. Perbedaan utama: radius panel peta24px desktop/18px ponsel, kartu pindah20px, panel riwayat/tabel22px tanpa border; tombol peta24px dan konfirmasi999px; kode cage tabel memakai weight700. Header/padding dan keterangan peta masih memakai skala khusus. Angka18px dan header12×16 pada dokumen berasal dari pola Home, sehingga penyamaan Warehouse perlu berdasarkan fungsi komponen; detail visualisasi/warna level/kontur/border inset yang baru disetujui dipertahankan.
- Memastikan CSS admin-DehEQF6G dan room-map-Bi0UuHcs yang dilayani HTTP200 identik byte dengan manifest lokal. Chromium1440/390px mengukur cascade akhir pada fixture kelas komponen memakai CSS live; bukan pemeriksaan halaman login pengguna atau alur transaksi. Bukti /tmp/warehouse-style-check.json. Pemeriksaan saja, tanpa perubahan aplikasi, build/deploy, commit atau push.

### 2026-11-20 — Penyeragaman style menu Inbound
- Membandingkan Style Format.md dengan computed style markup Proses, Data Inbound, koreksi, drawer cage dan popup. Byte CSS awal dari server cocok aset lokal. Temuan: kartu12/22px, input Customer12px, badge999px, gap halaman20/28px, tombol header16px dan kode700; judul halaman32/40 serta label/input form12/13 sudah sesuai.
- Menyamakan kartu utama18px/border1px/panel #FAFBFC, kartu kecil drawer12px, input11px, badge7px dan warna status token, gap halaman24px/kolom16px, tombol header14/20, preview22/30 Outfit, kode13/20 Mono600. Header kelompok form tetap Inter14/20; field memakai token compact, termasuk tinggi output berat dan ruang panah select14px/teks44px. Teks tabel rata kiri, angka rata kanan; header tetap center. Fokus/hover mengikuti hijau bersama.
- CSS tambahan dibatasi body Inbound pada pages/inbound-style.css; override radius global halaman Proses dihapus dan aturan khusus form memakai token yang sama. Teks/alur transaksi, API, markup dan JavaScript tidak diubah. Format isi label cetak dipertahankan.
- Validasi: render fixture dari test yang sudah tersedia8assertions; computed style20kombinasi(5tampilan×1440/768/390/320), radius/font/spacing/alignment/panah dan tanpa overflow halaman lulus; screenshot desktop/ponsel ditinjau. Menu/popup/Escape/dropdown pada empat lebar lulus tanpa errorJS. Build/diff check lulus. Bukti /tmp/inbound-style-* dan backup /tmp/inbound-style-before/.
- Deploy manifest atomik hanya entry admin.css dan CSS inbound-work: admin-DCm1Regj.css serta inbound-work-CIejV3Iw.css; JS tetap inbound-work-Cle40CyQ.js byte-identik. CSS admin lama tetap sebagai awalan, tambahan hanya scope Inbound. Tambahan sumber Warehouse dari task paralel pada build terakhir dikecualikan; tidak menimpa sumber/manifest entry lain. Health/login200; CSS final200 dan byte cocok build. Tanpa commit/push.

### 2026-11-20 — Penyamaan style Warehouse
- Mengikuti Style Format.md pada Peta Kamar, Pindah Lokasi dan Detail Cage: panel utama radius18px/border1px/token panel, header12×16px, padding/gap16px, tombol teks radius18px/Inter14/20w500, kontrol form radius11px serta skala desktop/sentuh. Tabel riwayat13/20 dengan baris minimum44px, hover token dan teks petugas rata kiri; identitas cage memakai JetBrains Mono600. Filter/badge tabel dan drawer detail peta mengikuti skala komponen. Aturan dibatasi ke class Warehouse dalam pages/warehouse-style.css, diimpor admin terakhir. Acuan ditambah profil Warehouse beserta pengecualiannya.
- Warna/ukuran/padding kartu level, garis aktif inset2px/fokus3px, kontur objek3D, label di bawah cage, material solid, zoom dan alur transaksi dipertahankan. Tidak ada revisi Blade/PHP/JS atau pengujian database.
- Validasi: build Vite penuh ke direktori sementara serta kompilasi CSS batch lulus; diff check lulus. Chromium memeriksa tiga halaman melalui fixture kelas/markup dan JS peta aplikasi pada1440/1024/768/390/320px: panel/tombol/form/kode sesuai ukuran, fokus dan pemilihan tiga level tetap benar, kontur/material tetap solid, tanpa overflow halaman/errorJS. Tampilan desktop peta dan ponsel pindah ditinjau. Komponen setara di luar Warehouse identik sebelum/sesudah. Bukti /tmp/warehouse-style-browser.json; fixture bukan sesi pengguna yang login.
- Deploy hanya admin.css menjadi admin-warehouse-e935d6a9800d.css: CSS live sebelumnya dipertahankan byte-identik sebagai awalan dan hanya CSS Warehouse terkompilasi ditambahkan, sehingga pekerjaan lain yang belum live tidak ikut terpasang. Manifest digabung atomik; entry lain/JS/CSS peta tetap. Health200, halaman admin mengarah ke login200 yang sudah menautkan CSS baru, aset HTTP200 dan hash/byte cocok. Backup /tmp/warehouse-style-before/, bukti /tmp/warehouse-style-live.json. Tanpa commit/push.

### 2026-11-20 — Audit menu Inbound berdasarkan Checklist Audit
- Pemilik menegaskan cakupan Inbound, bukan Home. Empat belas kategori Checklist Audit.md dipakai sebagai kerangka; pemeriksaan khusus kartu/kanban Home tidak diterapkan. Audit saja: tidak memperbaiki/deploy aplikasi, mengubah transaksi live, commit atau push.
- Bukti backend: 158 tes regresi terkait penerimaan, scan, SKU, penimbangan, rencana lokasi, transport, label/tanda terima, Sundries, koreksi, tabel/ekspor dan akses; 156 lulus, 2 gagal pada ekspektasi petunjuk rak. Total 1.869 assertions. Dua reproduksi tambahan memastikan benturan nomor order dan form SKU kedaluwarsa; pengujian memakai SQLite memory dengan cache konfigurasi produksi dinonaktifkan. Dua berkas tes JS cetak/pemulihan sesi lulus.
- Bukti live READ ONLY PostgreSQL: 423 order (15 draft, 36 proses, 372 selesai); proyeksi 431 baris sama dengan cage + order kosong, 0 ID baris ganda. Ada 2 cage menunggu SKU; seluruh 205 lokasi memakai format baru. Zona waktu Asia/Jakarta. Query count proyeksi sekitar24,7ms, bukan waktu muat halaman. Health200; kedua halaman Inbound tanpa login diarahkan ke login. CSS admin-warehouse-e935d6a9800d, inbound-work-CIejV3Iw dan JS inbound-work-Cle40CyQ yang dilayani HTTP200 identik byte dengan berkas lokal.
- Bukti frontend: computed style lima tampilan (Proses, Daftar, koreksi, drawer, popup) ×1440/768/390/320px lulus20kombinasi, tanpa overflow halaman. Ikon info membuka catatan, aria-expanded berubah true, Escape menutup. Fixture browser request503 membuktikan Draft aktif tetapi tiga baris Semua tetap terlihat, inert sudah dilepas, tanpa alert/errorJS. Fixture menggunakan markup aplikasi/Livewire dan aset tersedia; bukan sesi browser produksi terautentikasi.

| ID / prioritas | Kondisi dan bukti | Dampak | Status / usulan |
|---|---|---|---|
| IN-A01 / Tinggi | InboundOrder::nextOrderNumber memakai jumlah order+1 (app/Models/InboundOrder.php:70). Buat0001/0002/0003, hapus0001: nomor berikutnya0003 dan create melempar QueryException unique. | Penerimaan baru gagal setelah ada celah penomoran pada hari yang sama. | Perlu perbaikan: nomor berikut berdasarkan sequence yang aman terhadap penghapusan dan konkurensi; pertahankan constraint unik. |
| IN-A02 / Sedang | Lengkapi SKU dari halaman koreksi cage yang sedang dibuka: database product_id berubah1 tetapi form tetap2 dan labelPreview masih BELUM DIKETAHUI. completeSkuAction hanya menghapus cache computed, tidak mengisi ulang data form (app/Filament/Pages/InboundWork.php:938). | Form/preview tidak mencerminkan SKU yang sudah disimpan sampai reload; pengguna dapat mengira koreksi gagal. | Perlu perbaikan: sinkronkan form dan preview untuk cage aktif setelah completion, pertahankan draft cage lain. |
| IN-A03 / Sedang | Klik Draft lalu respons503: activeTab Draft1, beforeRows3/afterRows3, inert0, alerts kosong. State tab optimistis pada inbound-data.blade.php; session-recovery.js:147 menekan error502/503/504 tanpa pesan saat request tidak dikenali sebagai aksi tulis. | Tabel lama terlihat sebagai hasil filter baru dan dapat diklik. | Perlu perbaikan: tampilkan gagal/stale, pulihkan pilihan terakhir yang berhasil atau pertahankan penanda belum termuat; beri retry. |
| IN-A04 / Rendah, bersyarat | Dua tes InboundStoragePlanTest gagal karena petunjuk “Penggunaan rak ditunda sementara.” dan “Isi berat kotor untuk memeriksa batas beban rak.” sudah tidak tampil. Pada rak aktif dengan berat kosong, suggestDestination menghasilkan null. | Alasan tidak adanya saran lokasi tidak terlihat; bukan bukti bahwa backend mengizinkan rak terlarang. | Perlu keputusan pemilik: tampilkan petunjuk kontekstual/ikon info dengan style compact, atau tetapkan perilaku penggantinya dan perbarui tes. Jangan sekadar menghapus assertion tanpa pengganti. |
| IN-A05 / Rendah | incompleteSkuCages mengambil semua kasus lewat get() (InboundWork.php:909), seluruhnya dirender di header yang polling60detik. Data live saat audit hanya2; profil tab10baris/25fixture memakai5query,585–603ms/render dan HTML595.691byte. | Daftar pengingat tumbuh tanpa batas; render tabel masih cukup berat, meski query bukan N+1 pada fixture tersebut. | Perlu perbaikan bertahap: batas/pagination pengingat sambil mempertahankan total; profil volume lebih besar sebelum optimasi lanjutan. Belum terbukti sebagai kelambatan produksi saat ini. |

Cakupan kategori (status hanya berlaku pada pemeriksaan yang disebutkan):

| Checklist | Hasil audit Inbound |
|---|---|
| 1. Fungsi komponen | Perlu perbaikan IN-A02; alur simpan, koreksi, biaya, label dan filter tercakup tes terkait. |
| 2. Muncul/hilang kasus | Sesuai pada tes SKU aktif, selesai/OUT dikecualikan, deadline24jam, completion dan polling tanpa perubahan stok. |
| 3. Akurasi backend | Hitungan live cocok, tanggal/bobot awal/asset berulang/ekspor tercakup; penomoran perlu perbaikan IN-A01. |
| 4. Font/warna | Sesuai pada computed style fixture dengan CSS live; tidak menyatakan seluruh kondisi visual produksi telah diperiksa. |
| 5. Rounded/visual | Sesuai pada radius panel/input/badge/drawer/popup yang diukur. |
| 6. Layout/spacing | Sesuai pada20kombinasi fixture: padding, gap, alignment dan inset panah select. |
| 7. Data ekstrem | Tes mencakup nol, order kosong, asset dipakai ulang, input invalid/asing, batas kapasitas dan tanggal; celah penomoran gagal IN-A01. Nama sangat panjang dan halaman terakhir hilang akibat transaksi pengguna lain belum diverifikasi menyeluruh. |
| 8. Responsivitas | Empat lebar320–1440px tanpa overflow halaman pada fixture; zoom browser nyata, monitor lebih besar dan perangkat sentuh fisik belum diverifikasi. |
| 9. Pembaruan/kegagalan | Perlu perbaikan IN-A02/03; tes pemulihan sesi/cetak lulus tetapi tidak menutupi kegagalan filter503. |
| 10. Hak akses | Sesuai pada tes peran/inaktif, akses ekspor, koreksi stale/tampering, stock reserved, hapus pending dan idempotensi biaya/intake; tes tidak mengganti pengujian konkurensi PostgreSQL produksi. |
| 11. Performa | IN-A05; proyeksi live/read-only dan profil lokal tersedia. Belum ada uji beban paralel produksi atau pengukuran jaringan pengguna. |
| 12. Kemudahan penggunaan | Info/Escape/aria-expanded berfungsi; petunjuk rak perlu keputusan IN-A04; uji pembaca layar menyeluruh belum dilakukan. |
| 13. Klik/navigasi | Tes memeriksa dispatch row sesuai cage/order, konteks koreksi, reset/filter/ekspor, label dan akses tujuan; semua kontrol pada setiap kombinasi mouse/keyboard/sentuh belum diuji satu per satu. |
| 14. Sumber data/hardcoding | Hitungan berasal dari database, semua lokasi live sudah format baru, aset live cocok; fallback legacy masih ada di kode untuk data lama, tidak terlihat dengan205lokasi saat ini. |

- Bukti rinci sementara: /tmp/inbound-audit-tests.log, inbound-audit-extra.log, inbound-audit-evidence.log, inbound-audit-number-collision.log, inbound-audit-failed-tab.mjs/png, inbound-audit-style.log, inbound-style-after-metrics.json, inbound-audit-profile.log, inbound-audit-js.log; reproduksi PHP /tmp/InboundAuditEvidenceTest.php. Printer/scanner fisik, sesi pengguna produksi, race antaroperator dan kondisi ekstrem di atas tetap perlu verifikasi terpisah. Checklist Home asli tidak dicentang karena bukan modul yang diaudit.

### 2026-11-20 — Audit Warehouse berdasarkan Checklist Audit
- Mengadaptasi14aspek checklist Home untuk Peta Kamar/Pindah Lokasi/Detail Cage; hasil lengkap ditambahkan terpisah dalam Checklist Audit.md, tanpa mencentang pemeriksaan Home.13catatan terkonfirmasi dengan bukti/dampak/usulan: label blok berubah00/tujuan duplikat;92dari205lokasi berisi73cage tidak cocok denah; satuSTORED A-0005/R00000009 tanpa lokasi/flagtransit; tujuan terhalang diterima UI lalu ditolak simpan; refresh menghilangkan fokus; query saran11→49untuk1→20cage;3Dtetap dibuat saat2D; flag akses belum memasukkan claim offline; polling503tanpa penanda data lama; teksPICKED detail penuh; tombol sentuh36×40; fallbacklevelnull; radius/border detail penuh yang masihlama. Temuan data/denah memerlukan verifikasi pemilik, tidak diperbaiki otomatis.
- Pemeriksaan sumber/backend, SQLagregat live baca-saja(PgSQL/AsiaJakarta), serta browser lokal menggunakan aset live/markup render/snapshot geometri yang disamarkan.205lokasi/186cageberlokasi,0levelganda/kelebihankapasitas. Map7query/~129–199ms/104KB pada pembacaan lokal;113titik tergambar, termasukKamar3yangtidakmemilikidenahblok. Pilihan lama/empty/searchkeyboard/fallbackWebGL/akses/guardstok/riwayat diperiksa; batasan browserfixture, uji beban, perangkatfisik dan konkurensiPgSQL dinyatakan.
- Regresi111lulus,2gagal pada MasterLokasi: LocationOccupancyStatusTest81danKapasitasLokasiNullTest215 masihmengirim/menuntutformatlama padaformblok.7probeaudit/42assertion mengonfirmasitemuan;3suiteJS peta/label/kode lulus. Tidak memperbaiki tes/modul lain. Probe dibuat dengan generator bawaan lalu dipindahkan ke /tmp/WarehouseAuditProbeTest.php; tidak menambah tes permanen yang mengabadikan perilaku keliru. Bukti /tmp/warehouse-audit-*.json.
- Tidak mengubah aplikasi/data/master/stok, tidak build/deploy perbaikan, commit atau push. Perubahan batchaudit hanya dokumentasiChecklist/PROGRESS.

### 2026-11-20 — Perbaikan tiga temuan utama audit Inbound
- IN-A01: nomor order dialokasikan melalui counter per prefix/tanggal dengan transaksi dan row lock. Migration khusus inbound_number_sequences menyalin angka tertinggi dari nomor existing; counter bertahan setelah order dihapus, mendukung suffix lebih dari4digit, prefix persis, pergantian hari dan rollback. Nomor/format order existing dipertahankan. Penomoran baru tidak lagi memakai count+1.
- IN-A02: Lengkapi SKU pada cage koreksi aktif mengisi ulang form, preview dan pemilih lokasi setelah service berhasil. Perubahan tujuan pending ikut terlihat; lokasi fisik tidak diubah. Melengkapi cage lain tetap mempertahankan draft penerimaan yang sedang diisi.
- IN-A03: pilihan tab optimistis dipisahkan dari filter server. Commit yang gagal memulihkan pilihan sesuai tabel terakhir dan menampilkan pesan “Gagal memuat … Tabel tetap menampilkan …” beserta Coba lagi. Retry hanya saat diklik; penguncian/loading tabel selama request tetap. Hook dibersihkan ketika komponen dilepas; pemulihan sesi global/menu lain tidak diubah.
- Validasi kandidat: 76tes/1.022assertions lulus (nomor order, prefix dokumen, SKU, InboundWork dan OperationalDataStructure). Regresi baru mencakup hapus nomor awal/terakhir, reservasi sebelum insert, seed migration,9999→10000, rollback, SKU/tujuan baru dan draft cage lain. Browser fixture dengan Livewire menguji502/503/504/500/koneksi putus: pilihan pulih, tabel konsisten, pesan terlihat, retry satu request, hasil benar, tanpa errorJS; desktop/390px dan prefetch tetap.157Blade, render kandidat4assertions, Pint/lint/diff check lulus.
- Konkurensi diuji dengan kode model kandidat pada PostgreSQL16 sementara lewat socket lokal terisolasi di /tmp: empat worker menghasilkan40nomor unik secara bersamaan setelah nomor9999; total41record dan counter10039. Database uji dihentikan setelah pemeriksaan; transaksi operasional tidak dipakai untuk tes.
- Deploy hanya migration khusus tersebut dan tiga file runtime (InboundOrder.php, InboundWork.php, inbound-data.blade.php), dipasang atomik setelah verifikasi kandidat dan pemeriksaan bahwa sumber tidak berubah paralel. Viewcache diperbarui; tidak ada build/perubahan manifest aset. Pemeriksaan live READ ONLY:423order/431baris tetap,27series counter valid dan tidak ada counter di bawah nomor existing; health/login200. Backup /tmp/inbound-audit-fixes-before/, bukti /tmp/inbound-fixes-* dan /tmp/inbound-number-concurrency.php. Tidak commit/push. IN-A04 (petunjuk rak) dan IN-A05 (batas pengingat/performa) belum diubah sesuai cakupan pemilik.


### 2026-11-20 — Pemahaman menu Outbound sebelum pemolesan
- Menelusuri panduan modul B, riwayat revisi, navigasi Proses/Daftar Transaksi, form Customer/SKU multi-baris (dus/kg/ton), stok tersedia, pengulangan order, draft sesi, preview kanan, ringkasan simpan, Sundries compact, tugas Forklift dan Surat Jalan. Memastikan aksi tabel saat ini membuka drawer Edit outbound yang dapat beralih ke Proses tugas; catatan riwayat Lanjut/Koreksi bukan acuan tunggal implementasi terbaru.
- Memetakan service simpan/alokasi FIFO/FEFO atomik, reservasi/idempotensi, penguncian struktur sesudah konfirmasi/persiapan kamar, kendala dan kunci PDA, alur kamar–timbang Admin–muat dock, label sisa/antrean peletakan kembali serta kompatibilitas transaksi lama. Daftar memproyeksikan baris SKU/pick; badge status menghitung order, ekspor mengikuti filter. Komponen/CSS tabel, drawer dan class body berbagi dengan Inbound, sehingga pemolesan perlu memperhatikan cakupan selector.
- Pemeriksaan sumber dan cakupan tes existing saja untuk persiapan revisi berikutnya; tidak menjalankan tes, browser produksi, build/deploy, mutasi data, commit atau push. Tidak mengubah kode/tampilan aplikasi; hanya mencatat hasil di PROGRESS.md.

### 2026-11-20 — Petunjuk lokasi dan pagination pengingat SKU Inbound
- Menindaklanjuti persetujuan pemilik untuk IN-A04/05. Ikon ⓘ pada Lokasi tujuan menjelaskan saran/pemilihan petak; ketika rak dinonaktifkan, info menyebut penyimpanan menggunakan lantai. Saat pilihan efektif rak membutuhkan berat, pesan singkat muncul dekat ringkasan tujuan dan hilang setelah berat kotor diisi. Aturan penempatan/stok tidak diubah.
- Pengingat SKU mempertahankan total seluruh kasus, tetapi detail hanya dimuat ketika dropdown dibuka: maksimal 5 cage per halaman, urut penerimaan terlama lalu ID. Polling 60 detik saat tertutup hanya menghitung kasus; panah navigasi dan rentang terlihat saat terbuka. Completion memperbarui total dan halaman terakhir menyesuaikan; nol kasus menghilangkan trigger serta menghentikan pengambilan detail. Tutup/Escape tidak membuat request detail tambahan. Gagal muat menampilkan Coba lagi.
- Validasi: 24 tes / 248 assertions lulus pada kandidat (SKU dan rencana penyimpanan), termasuk query count-only saat tertutup, 11 kasus/3 halaman, completion di halaman terakhir, perubahan oleh operator lain, serta draft dan stok tetap. Tiga Blade lolos kompilasi/lint; render fixture 4 assertions; Pint dan diff check lulus. Browser fixture memakai markup/Livewire dan CSS live: pagination, buka/tutup saat request berjalan, info/Escape, gagal 503/retry serta desktop1440/ponsel390 lulus tanpa error JS; utility pagination tersedia. Bukti /tmp/inbound-guidance-*; bukan sesi browser produksi terautentikasi.
- Deploy empat file runtime (InboundWork.php, header, foldable-section, location-picker) secara atomik setelah membandingkan backup untuk menjaga perubahan paralel; view cache diperbarui. Tidak ada migration, perubahan data, build/manifest aset, commit atau push. Backup /tmp/inbound-guidance-before/.
- Pemeriksaan pascadeploy: health HTTPS200, Inbound mengarah ke login HTTP200; seluruh 15 Blade pada folder Inbound lolos pemeriksaan sintaks.


### 2026-11-20 — Pemahaman menu Laporan sebelum pemolesan
- Menelusuri panduan proyek/modul A–B, riwayat laporan dan implementasi terkini: delapan tab Overview, Stock by Location, Inbound, Outbound, Aging Stock, Okupansi, Movement Log dan Piutang. Sidebar Laporan saat ini membuka Stock by Location; Overview merupakan dashboard terpisah. Pratinjau Tagihan Bulan tetap bagian Invoice, bukan tab Laporan.
- Memetakan sumber dan unit baris: stok/aging per siklus cage STORED/PARTIAL/PICKED (saldo saat ini); Inbound per order dengan berat penerimaan awal dari histori/fallback; Outbound per pick yang sudah gateout; Okupansi per lokasi dengan cage fisik STORED/PARTIAL; Movement per transaksi stok ditambah histori perpindahan terpisah ketika satu siklus dipilih; Piutang hanya invoice terbit belum lunas. Akses laporan untuk Admin/Supervisor.
- Memetakan UI bersama: InteractsWithReportLayout, report-header/report-context, laporan-tabs, inline-filters, ReportAnalyticsService, reports.css serta report-headers/report-tooltips yang dimuat dashboard-charts. Tujuh laporan memakai dua KPI bertumpuk dan grafik batang/garis rasio20:40:40 dari seluruh query terfilter; tabel memakai pemilih kolom (semua detail terlihat secara default), kolom pertama sticky, teks panjang dua baris dengan tooltip dan aksi ikon eksplisit tanpa drawer baris. Overview memakai enam kartu ringkasan, grafik aktivitas/arus barang/status cage serta ringkasan kapasitas/invoice.
- Catatan perilaku untuk revisi: Stock by Location default semua stok aktif; Aging/default laporan lain satu bulan, sehingga umur tua tidak otomatis tercakup di Aging; periode stok/aging berdasarkan tanggal masuk dan bukan saldo historis. Okupansi tanpa periode, blocked dikecualikan dari ringkasan dan kapasitas unlimited dari persentase. Overview menggunakan pilihan Hari Ini/7Hari/30Hari/1Tahun, sedangkan laporan tabel juga90Hari; batas1Tahun Outbound/Overview berbeda dari laporan lainnya. Reset filter tidak mereset periode. Ekspor PDF/XLSX/CSV mengikuti pencarian/filter seluruh halaman; PDF maksimal500baris, XLSX/CSV melalui antrean; Overview tanpa ekspor. Pemetaan aksi mencakup histori/peta, dokumen cetak/order, referensi transaksi dan rincian invoice.
- Pemeriksaan sumber dan pembacaan cakupan tes existing untuk persiapan revisi berikutnya; tidak menjalankan tes/browser, build/deploy, mutasi data, commit atau push. Tidak mengubah kode/tampilan aplikasi; hanya menambahkan catatan ini, mempertahankan perubahan workspace yang sudah ada.


### 2026-11-20 — Perbaikan tiga temuan utama audit Warehouse
- W01: pemilih tujuan Pindah Lokasi mengelompokkan Blok A/B terpisah dan menampilkan kode petak sebenarnya; format baris numerik lama tetap. Kandidat Blade dikompilasi/render sebelum penggantian atomik, lalu cache view diperbarui.
- W02: pemilik mengonfirmasi seluruh data masih simulasi/boleh ditata ulang dan memilih Kamar7–8 tetap sebagai area skematis terpisah. Rencana menata88lokasi pada lajur depan yang belum dipakai:36Kamar3→1,24tetapKamar4,28tetapKamar5.113lokasi yang sudah sesuai dipertahankan;4lokasi7–8 tetap beserta zonanya. Peta2D/3D/overview mengenali kedua area tambahan, menampilkan labelSkematis dan hanya petak terdaftar tanpa mengarang denah vendor. Seluruh205lokasi tergambar; Kamar3tetapmenunggudenah.
- W03: A-0005/R00000009/siklus9 ditempatkan pada1-A15level1 setelah guard zona/customer/kapasitas/akses. Seeder pemeliharaan eksplisit (tidak masukDatabaseSeeder) memerlukan rencana/supervisor aktif, menolak snapshot usang/kode atau lajur bentrok/offlineclaim/tujuan tidak sah, atomik dan idempotent.89log aktivitas sebelum/sesudah;20referensi planned_location_code dan label_revision diselaraskan. Identitas, saldo, status dan tanggal stok tetap; tidak membuat movement dengan sumber fiktif.
- Validasi:60tes/419assertions,3suiteJS,Blade/Pint/lint/diff/build lulus. Dry-run PostgreSQL dibatalkan sebelum apply; snapshot hasil apply identik kandidat browser. Stock_movements/cage_location_movements/cage_assets/settings byte-identik terhadap snapshot sebelum batch; ID/kapasitas/customer/alias existing tetap. Live205lokasi/187cageberlokasi,0STORED/PARTIALmenetaptanpalokasi,0levelganda/overcapacity. Browser fixture2D/3D seluruharea/pencarianA-0005/pilihlokasi7–8/materialsolid/320–1440px lolos tanpaerror/overflow; bukan sesi pengguna login atau verifikasi fisik gudang.
- Deploy hanya sumberBlade dan entryJS peta room-map-B981bZq4.js; CSS/dependency/entry manifest lain tidak berubah. Manifest digabung atomik,health/login/asetHTTP200 dan byteaset cocok. Backup/rencana/hasiluji:/tmp/warehouse-three-fixes/. ChecklistAudit ditambah status penyelesaianW01–W03; W04–W13 tidak diubah. Tanpa commit/push.

### 2026-11-20 — Penyamaan style Outbound dengan Inbound
- Mengikuti Inbound terbaru pada Proses Outbound: kartu utama/preview/Sundries radius18px, input11px, header form Inter14/20w500, padding header12×16px/isi16px, gap kolom16px, preview Outfit22/30w500, badge pratinjau7px, tombol mengikuti radius18px/skala form dan tinggi sentuh. Override token radius8/12px khusus halaman lama dilepas agar mewarisi token bersama. Struktur form/teks dan seluruh aksi tetap.
- Kartu Tugas Forklift pada halaman/drawer memakai radius12px, padding16px, isi13/20 dan kode JetBrains Mono600. Kolom permintaan/alokasi/aktual/sisa Outbound rata kanan mengikuti angka Inbound; tabel/filter/drawer lain memakai style shared yang sudah sesuai. Selector tambahan dibatasi halaman Proses dan navigasi Outbound, tanpa perubahan PHP/Blade/JS atau data.
- Validasi: build Vite dan diff check lulus; OutboundPresentation7tes/41assertions serta render fixture dari OutboundDispatch1tes/13assertions lulus pada SQLite memory. Chromium56kombinasi sebelum/sesudah (order kosong, Proses+Sundries, Data, drawer edit, drawer tugas, popup simpan, pembanding Inbound ×1440/768/390/320px) lulus; radius/font/padding/alignment sesuai, tanpa overflow halaman/errorJS, pengukuran Inbound identik. Screenshot desktop/ponsel dan drawer ditinjau. Fixture memakai markup aplikasi/aset aktual, bukan sesi produksi terautentikasi; tidak mengklaim pengujian alur transaksi/scanner.
- Dipasang hanya tambahan CSS Outbound ke aset admin live yang dipertahankan sebagai awalan byte-identik; manifest digabung atomik menjadi admin-outbound-52370be72dbe.css, seluruh entry lain tetap. Health/login/aset HTTP200 dan CSS publik identik dengan kandidat; login menautkan aset baru. Backup /tmp/outbound-style-before/, bukti /tmp/outbound-style-metrics.json dan outbound-style-*.log/png. Tidak commit/push.

### 2026-11-20 — Pisahkan Denah utama dan Area skematis Warehouse
- Atas arahan pemilik, peta kini memiliki dua pilihan di atas kontrol pencarian: Denah utama menjadi tampilan awal untuk Kamar1–6 (201lokasi); Area skematis menampilkan Kamar7–8 saja (4lokasi). Bangunan/halaman/LoadingDock denah utama tidak digambar pada area skematis. Jumlah terdaftar/terisi mengikuti area aktif.
- Dropdown tetap menyediakan seluruh kamar; memilih kamar, hasil pencarian cage/lokasi atau tautan lokasi otomatis mengaktifkan area yang sesuai. Tombol overview/kembali mengikuti area aktif. Pergantian area pada2D mereset bingkai2D dan menyiapkan bingkai3D yang sesuai ketika mode diganti; polling mempertahankan area aktif. Tidak ada perubahan data/master/stok/zona, bentuk/warna cage, zoom atau alur transaksi.
- UI memakai kelompok tombol wms-room-modes yang sudah tersedia, dengan tiga aturan CSS khusus untuk padding/token dan tombol14px/44px. Kandidat Blade diperiksa sintaks dan dirender sebelum penggantian atomik:4tes kandidat/37assertions lulus;3suiteJS peta/label/kode,build,Pint dan diff check lulus. Browser fixture dari snapshot live memeriksa pemisahan201/4titik pada2D/3D, kamera, dropdown lintasarea, pencarian, tautan lokasi, keyboard, polling dan320/390/768/1024/1440px tanpa overflow/errorJS. Bukan sesi pengguna produksi terautentikasi; sumber data pembaruan fixture dipertahankan di dalam scriptJSON agar tidak merender teksJSON ke halaman.
- Deploy hanya Blade peta dan entry room-map-BvqGJfqt.js/room-map-CJ1ZGKUt.css; penghapusan tiga aturan baru menghasilkan CSS live sebelumnya secara identik. Lima dependency dan seluruh entry manifest lain tetap; cache view diperbarui. Health/halamanlogin/asetHTTP200; asetJS/CSS live identik byte dengan kandidat. Bukti/backup:/tmp/warehouse-area-switch/. Tanpa commit/push.

### 2026-11-20 — Tombol Tambah barang di header Permintaan pengeluaran
- Sesuai gambar pemilik, Tambah barang dipindahkan secara visual ke kanan judul “2. Permintaan pengeluaran” memakai header action Filament berwarna primary, teks12px dan tinggi32px (44px perangkat sentuh). Pemicu header memanggil aksi add repeater yang sama; tombol bawah disembunyikan. Pada layar sempit tombol tetap di kanan judul; judul dapat membungkus. Penguncian setelah konfirmasi/persiapan tetap berlaku.
- Kandidat PHP diuji sebelum pemasangan: render dan aksi native tambah baris/default dus/simpan serta penolakan tambah pada order terkunci lulus1tes/19assertions di SQLite memory. Browser fixture12kombinasi (kosong/multi-baris/order tersimpan ×1440/768/390/320px) memastikan tepat satu tombol terlihat, hijau, kecil, sejajar kanan judul, tanpa tombol bawah/overflow; fokus keyboard lulus dan screenshot ditinjau. Pint/lint/diff check serta kompilasi CSS tambahan lulus; bukan pemeriksaan sesi produksi login.
- Deploy hanya OutboundWork.php dan CSS tombol scoped; sumber dipasang atomik setelah dibandingkan backup. Manifest hanya mengganti admin.css menjadi admin-outbound-add-f4e8e6bf0275.css, awalan CSS live/entry lain tetap. Health/login/aset HTTP200, login menautkan aset baru dan byte publik cocok kandidat. Backup/bukti /tmp/outbound-add-button-*. Tanpa perubahan transaksi, commit atau push.

### 2026-11-20 — Sejajarkan switch area dengan 2D/3D pada peta Warehouse
- Sesuai gambar pemilik, Denah utama/Area skematis dipindahkan ke kiri2D/3D dalam satu kelompok kontrol di kanan pencarian/pemilih kamar. Baris terpisah di atas dihapus. Desktop memuat pencarian, kamar dan kedua switch dalam satu baris; tablet menjaga kedua switch sejajar, ponsel membungkus kelompok sesuai ruang. Pemilih format lama tetap mempunyai baris ketika tersedia.
- Perubahan hanya susunan Blade dan CSS grid/flex bertoken. Kandidat Blade lolos pemeriksaan sintaks dan render1tes/10assertions sebelum pemasangan atomik. Browser fixture dari snapshot yang sudah tersedia memeriksa8lebar320–1920px ×duaarea (16kombinasi): posisi kiri/sejajar pada lebar>=640px, satu baris dengan pencarian pada>=1400px, tombol area44px, tanpa overflow/errorJS; keyboard dan tombol2D tetap bekerja. Screenshot desktop/tablet/ponsel ditinjau; build/diff check lulus. Tidak menambah lingkungan/akun/database/tes permanen.
- Deploy hanya Blade dan CSS peta room-map-D-J6uMbm.css. JavaScript live room-map-BvqGJfqt.js dipertahankan byte-identik, lima dependency dan seluruh entry manifest lain tetap. Viewcache diperbarui; health/halamanlogin/CSS HTTP200 dan byteCSS publik cocok. Backup/bukti:/tmp/warehouse-switch-inline/. Tidak mengubah data/alur/pencarian/peta, commit atau push.


### 2026-11-20 — Ikon dan warna tombol aksi Laporan
- Memperbaiki KentTable yang menimpa ikon eksplisit laporan menjadi mata dan memasang style toska umum. Tujuh halaman dengan InteractsWithReportLayout kini mempertahankan ikon masing-masing: printer untuk cetak, jam untuk riwayat, pin/peta untuk lokasi, dokumen untuk rincian invoice, serta panah keluar untuk membuka order/referensi. Aksi dan tujuan tautannya tetap.
- Seluruh tombol aksi Laporan memakai token hijau mint Kent (latar selected, ikon brand), radius 8px, ukuran desktop 36px dan layar sempit/perangkat sentuh 44px. Hover, fokus keyboard, dan keadaan nonaktif konsisten. Selector hanya untuk tombol Laporan.
- Regresi ikon mereproduksi kegagalan pada ketujuh tab sebelum perbaikan. Kandidat lulus ReportTableActionsTest 14 tes / 909 assertions serta satu tes tombol tabel Customer / 27 assertions. Render fixture tambahan 1 tes / 7 assertions. Chromium memeriksa 28 kombinasi tujuh tab dengan desktop 1440px, ponsel 390/320px dan sentuh 390px: 60 tombol, warna/ukuran/disabled/fokus/hover sesuai, tanpa overflow atau error JavaScript. Screenshot tombol ditinjau; pemeriksaan memakai render aplikasi dengan data uji, bukan sesi pengguna produksi. PHP lint, Pint, kompilasi CSS dan diff check lulus.
- Deploy batch ini saja: KentTable.php dipasang atomik setelah dibandingkan backup; tambahan CSS scoped dipasang pada aset admin live dengan awalan byte-identik. Manifest hanya mengganti entry admin.css ke admin-reports-7df7482656a1.css, seluruh entry lainnya tetap. Health/login/CSS publik HTTP 200, login menautkan aset baru dan CSS publik identik kandidat. Tidak ada perubahan transaksi, migration, Blade, commit atau push. Backup dan bukti: /tmp/report-actions-before/, /tmp/report-actions-*.log/json/png.

### 2026-11-20 — Audit menu Outbound berdasarkan Checklist Audit
- Menerapkan14aspek pada Proses/Data/drawer/Sundries/tugas/dokumen; hasil rinci ditambahkan terpisah dalam Checklist Audit.md, tanpa mencentang checklist Home.9catatan: OUT-A01nomor bentrok setelah hapus(P1); A02header session usang menimpa koreksi operator; A03drawer menerima1,5dus→alokasi2dus; A04status kamar/timbang/muat berbeda pada Data; A05lokasi asal hilang padahal snapshot pick ada; A06filter/pencarian503tanpa pesan; A07N+1label tugas; A08nominal Sundries besar bertumpuk diHP; A09satuorderlegacySelesai denganpickbelumdiambil,perluverifikasipemilik.
- Regresi262tes/1.963assertions dan8probe/31assertions lulus memakaiSQLite memory;2berkasJS pemulihan/cetak lulus. Browser28kombinasi render normal,12kombinasi ekstrem/pointer,2CSSzoom150% dan2request503memakai markup/aset aplikasi; bukan sesi produksi login atau pengujian printer/scanner. Normal tanpa overflow/errorJS; benturan internal Sundries tetap tercatat. Probe sementara dari generator berada di /tmp/OutboundAuditProbeTest.php, tidak menambah tes permanen.
- Live PostgreSQL melaluiREPEATABLE READ/READ ONLY:260order(10/43/207),252pick/206gateout,262baris/IDunik,0tokenganda/pickyatim/nilainegatif/duspecahan;17tugas memiliki label tahap menyesatkan,1orderlegacyperlu ditinjau. Proyeksi sekitar35–40ms lokal,bukan waktu muat halaman. CSS publikHTTP200 byte-identik; route kedua halaman mengarah loginHTTP200. Profil relasi1→20pick:13→32query,termasuk2→21lookuporder;live maksimum2pick/order.
- Audit saja: hanya dokumentasiChecklist/PROGRESS; tidak memperbaiki kode/data, build/deploy, commit atau push. Bukti /tmp/outbound-audit-*; batas konkurensi/volume/perangkat fisik/sesi login dijelaskan dalam laporan.

### 2026-11-20 — Samakan ukuran switch Warehouse dan kontrol sejajar
- Pemilik menegaskan sebaris saja belum cukup: kedua switch harus sama ukuran dan proporsional. Mengganti aturan khusus tombol area dengan aturan bersama untuk semua switch header: Inter14px/20px500, paddinghorizontal12px, radiusdalam7px, gap/paddingtrack4px, lebar pilihan dalam masing-masing switch sama. Tinggi luar keduanya44px pada desktop, sama dengan pembungkus pencarian/dropdown; radius luar11px sama. Pada layar sempit/perangkat sentuh, seluruh kontrol52px dan tombol dalam44px agar target sentuh tetap cukup. Nilai memakai token kontrol/form/spacing yang tersedia dan satu variabel lokal tinggi header.
- Perubahan hanyaCSSpeta. Build/diff check lulus; browser memuat CSS kandidat beserta CSSadminlive dan font aktual.22kombinasi dua keadaan aktif ×delapan lebar desktop320–1920px dan tiga lebar perangkat sentuh memastikan tinggi keempat kontrol identik, top/bottom switch sejajar, font/padding/radius/lebar pasangan tombol sama, inset4px, target sentuh44px dan tanpa overflow/errorJS. Screenshot header desktop/tablet/ponsel ditinjau. Tidak membuat tes permanen/lingkungan/database atau menjalankan regresi backend untuk perubahan visual ini.
- Deploy hanya CSS entrypeta; JavaScript room-map-BvqGJfqt.js, lima dependency dan semua entry manifest lain tetap identik. Manifest digabung atomik; health/halamanlogin/CSS HTTP200 dan byteCSSpublik cocok. Backup/bukti:/tmp/warehouse-switch-size/. Tidak mengubah Blade/JS/data/alur, commit atau push.

### 2026-11-20 — Perbaikan seluruh temuan audit Outbound
- MenyelesaikanOUT-A01–A08:counter nomor harian/prefixdenganrowlock+seedexisting;reloadordertersimpandariDBdanrevisiformuntukkonflikWork/drawer;validasiintegerdus/presisi2desimal;statuskartu/tabel/filterterpusat;lokasisumberdarisnapshot/histori;feedbackgagal/retrykhususreadsertaWIBpolling;parentpicktanpaN+1;Sundriesmobiletanpaoverlapnominal. TombolTambahbarangtetapdiheaderkecil/hijau.
- Pemilik menyerahkan penangananOUT-A09 (“km atur aja dah”). Order119/OUT-261026-0001 dikoreksiSelesai→Proses denganalasanauditdanotorisasi dilogaktivitas. Fingerprint enamtablepick/stok/movement/invoiceidentikdalamtransaksikoreksi. Tidak mengisi waktu kejadian atau mengubahnominal/stok. GuardmodelmenolakSelesaiuntuktugasbelumtuntas.
- Kandidat:268tesregresi/1.979assertions,10tesbaru,tesnotifikasikonflikdrawer,2berkasJSlulus. Blade157sumber+3kandidat/Pint/lint/diff/kompilasiasetlulus. Browser15skenariogagal/retry(502/503/504/500/network×status/search/poll)tanpaerrorJSatauulangaksiwrite;12kombinasiekstrem+2CSSzoom150%tanpaoverlap/overflow. PostgreSQLlokalterisolasi4worker/40nomorbaruuniklulus;serverujidihentikankembali. BukanE2Esesiproduksi/perangkatfisik.
- Deployhanyamigrationoutbound_number_sequences,17 file runtime terkait dan 2 entry aset admin/outbound-label-print. PrefixCSSlive/entrymanifestlaindipertahankan;filedipasangatomikdanviewcachediperbarui. Health/login/CSS/JSHTTP200danbytepublikcocokkandidat. ProyeksiPostgreSQLbaca-sajasetelahdeploy262baris/IDunik,0labelberbeda,0snapshotlokasihilang. ChecklistAuditditambahverifikasi9temuan. Backup/bukti:/tmp/outbound-fixes/. Tanpacommit/push.


### 2026-11-20 — Perbandingan style Laporan dengan Style Format.md
- Pemeriksaan saja atas acuan, sumber/cascade, dan render delapan tab memakai CSS admin live admin-outbound-fixes-1366da8c12de.css (SHA256 1366da8c12ded3e0e420bfdac0486d9de646b79b8a6bff5e142754c2dba2b095). Login setelah redirect HTTP200 menautkan aset tersebut; CSS publik HTTP200 byte-identik. Warna dasar, permukaan panel, header tabel hijau/center, judul halaman desktop Outfit32/40w600, serta ikon/tombol mint hasil batch sebelumnya sesuai.
- Perbedaan terukur: KPI tujuh laporan memakai Inter25/30w600 (21/26 pada <=1100px), bukan keluarga Outfit untuk angka; isi tabel Inter13/18 alih-alih13/20. KentTable::getColumns menimpa alignment sehingga jumlah/berat/nominal serta deskripsi menjadi center, hanya nama pelanggan (dan tujuan order tertentu) start; aturan acuan angka end/deskripsi start belum diikuti. Tabel/panel Overview radius22px tanpa border kartu yang diminta acuan utama, kartu ringkasan Overview16px dengan border rgba0,04; kartu KPI/grafik tujuh laporan sudah18px dan border1pxDEE5E7.
- Overview: judul Aktivitas/Arus Barang22/30 dan subjudul14/20 sudah sesuai; Status Cage/Okupansi Kapasitas/Status Invoice20/28 dengan subjudul13/20. Padding header grafik24×24/16, status18×20/12, belum mengikuti12×16. Bar Okupansi Kapasitas8px dengan sisa hijau muda, berbeda acuan7px hijau/kuning. KPI/grafik laporan gap10px/padding10×12 dan12×14; acuan kelompok Home16px. Filter pencarian/kalender radius12px dibanding token form11px. Tombol periode sekitar40,2px desktop/37px ponsel, belum target44px pada sentuh.
- Membedakan persamaan style dari penyalinan layout Home: komposisi Laporan20:40:40, grafik compact, ukuran angka menurut konteks, dan pengecualian radius22px untuk komponen lain diperbolehkan dokumen; angka40px/pola Home30:70 serta badge7px tidak otomatis diwajibkan ke semua laporan. Temuan merupakan perbandingan untuk pemolesan, bukan alasan mengubah seluruh komponen global.
- Browser lokal40kombinasi (8tab×1440/1024/768/390/320px), font aktual dan report-headers aktif, tanpa errorJS. Tujuh tabel tidak melebar ke halaman. Overflow Overview320px berasal canvas300px yang belum diinisialisasi Chart.js pada fixture; tidak dinyatakan sebagai bug responsivitas produksi. Pengujian tampilan memakai render aplikasi/data SQLite memory yang sudah tersedia, bukan login produksi atau pengujian grafik interaktif lengkap. Render fixture1tes/8assertions. Bukti /tmp/report-style-metrics.json, report-style-narrow.json dan report-style-*.png/log. Hanya menambah catatan ini; tanpa perubahan kode/UI, build/deploy, data produksi, commit atau push.


### 2026-11-20 — Samakan style Laporan dengan Style Format dan deploy
- Mengikuti persetujuan pemilik untuk hasil perbandingan: KPI memakai Outfit28/32w500 dengan labelInter14/21, isi tabelInter13/20; angka/berat/nominal rata kanan, deskripsi rata kiri dan badge status tetap center. KentTable menerapkan alignment tersebut hanya pada tujuh halaman laporan, mempertahankan aturan tabel modul lain. Ikon/fungsi aksi dan tombol mint batch sebelumnya tetap.
- Kartu KPI/grafik/tabel/Overview radius18px, border1pxDEE5E7 dan permukaanFAFBFC; gap dalam kelompok16px, judul kartuOutfit22/30w500, subjudulInter14/20, header12×16px dan isi16px. Input/kalender radius11px; periode minimum44px termasuk ponsel/sentuh. Bar okupansi Overview7px dengan hijau untuk terisi/kuning untuk sisa. Komposisi20:40:40 dan pembagian widget Overview dipertahankan. Perubahan CSS memakai token dan selector Laporan saja.
- Kandidat lulus14tesReportTableActions/938assertions (termasuk regresi alignment),1tes tabelCustomer/27assertions dan renderfixture8tab1tes/8assertions; Pint/lint/diffcheck serta kompilasiCSS lulus. Browser78kombinasi:40normal (8tab×1440/1024/768/390/320px),30kosong/teks panjang/angka besar pada ponsel,8sentuh390px; tanpa overflow/errorJS. Font/radius/border/padding/gap/alignment/kontrol44px/okupansi7px diperiksa; screenshot desktop/ponsel ditinjau. GrafikOverview diinisialisasi dengan modulChart.js dan plugin aplikasi asli; bukan sesi pengguna produksi atau uji transaksi/scanner.
- Deploy khusus batchini: KentTable.php dipasang atomik; tambahanCSS3765byte memakai prefixCSSlive370892byte identik. Manifest hanya mengganti entryadmin.css ke admin-reports-style-f5fe0f5e0957.css; entry lain tetap. Health/login/CSSpublikHTTP200, login menautkan asetbaru dan bytepublik cocok kandidat. Tidak mengubahBlade/data/migration, tidak commit/push. Backup/bukti:/tmp/report-style-match-before/, report-style-match-*.log/json/png.


### 2026-11-20 — Pemahaman menu Master Data sebelum pemolesan
- Penelusuran sumber saja sesuai permintaan pemilik: tujuh tab berurutan Pelanggan, Produk, Lokasi, Cage Asset, Jenis Palet, Jenis Tarif, Tarif. Membaca panduan proyek/modul A–B, riwayat revisi terkait, resource/form/tabel, navigasi, policy/model, import/generate/cetak, komponen popup dan stylesheet bersama serta Style Format.md. Users berada di Pengaturan.
- Pola terbaru: list memakai MasterDataListRecords dan template/navigasi bersama; tambah/edit berupa popup tengah 2xl dengan header/footer tetap dan isi menggulir. MasterDataForm memindahkan petunjuk ke ikon info. Ketujuh resource menonaktifkan klik baris/detail drawer; rincian berada pada kolom tabel. KentTable menonaktifkan sorting, seleksi/bulk action dan pemilih kolom pada master meskipun beberapa deklarasinya masih ada di resource; alignment/style akhir juga mengikuti lapisan shared, bukan resource saja.
- Relasi penting: produk milik pelanggan dengan override pengambilan/kategori/halal; default storage pelanggan berasal dari jenis tarif yang sudah memiliki tarif. Jenis Palet menyediakan awalan C/P dan tare cadangan; Cage Asset menyimpan identitas permanen, pemilik, kondisi dan tare individual, terpisah dari siklus isi/stok. Lokasi mendukung petak blok, posisi rak dan koordinat lama beserta kapasitas/zona/customer khusus, import/generate/pemetaan/cetak. Jenis Tarif menentukan basis/pemicu/kuantitas, Tarif menentukan nominal/minimum per pelanggan dengan override produk; trigger inbound/outbound per palet bernilai nol, bongkar muat melalui BM-KG.
- Akses: Admin/Supervisor pada master operasional; tambah Pelanggan/Produk oleh Admin memerlukan izin khusus aktif. Jenis Tarif/Tarif dan hapus data hanya Supervisor pada policy saat ini; beberapa konfigurasi zona/rak, kecepatan keluar dan tare individual juga khusus Supervisor. Filter yang dideklarasikan tersedia pada Lokasi, Cage Asset dan Tarif.
- Hanya menambahkan catatan ini; tidak mengubah kode/UI/data, tidak menjalankan transaksi/import/generate, tes runtime/browser, build/deploy, commit atau push. Penelusuran ini merupakan konteks pemolesan berikutnya, bukan audit fungsi atau verifikasi tampilan live.


### 2026-11-20 — Penyelesaian audit Warehouse W04–W13
- Tujuan Pindah Lokasi menonaktifkan petak tidak sah beserta alasan akses/offline/lajur/zona/kapasitas/beban; pengaman pemilihan dan transaksi disatukan, validasi ulang dan lock tetap. Peta/tumpukan memakai status klaim offline yang sama. Pembacaan peer/claim dibatch: pencarian1/20lokasi belakang sama-sama9query.
- Fokus keyboard kartu dipulihkan setelah refresh tanpa mengambil fokus dari pencarian. Ponsel2D tidak mengunduh/membuat3D sampai dipilih; status memuat, satu renderer, fallback dan siklus lepas/buka kembali diperiksa. Cage levelnull tampil netral dengan keterangan urutan belum pasti, tanpa level3D fiktif. Lima kontrol sentuh minimal44×44 dan membungkus.
- Pemilik menyetujui indikator kecil waktu pembaruan berhasilWIB + Data belum diperbarui + Coba lagi. Feedback khusus peta mempertahankan waktu terakhir saat gagal, retry hanya baca, tanpa pengulangan aksi tulis/popup baru; lifecycle/hasil usang ditangani. Teks PICKED detail penuh sesuai pelepasan kapasitas; panel penuh18px/border1px, kartu level tetap.
- Validasi193tes backend/1.356assertions,4berkas tesJS (termasuk3kasus feedback), Blade3kandidat/render, Pint/lint/diffcheck/build lulus. Browser320–1440px memeriksa fokus, target sentuh/tidak bertabrakan, fallback, pemuatan tertunda/reconnect, level belum tercatat dan feedback gateway/retry; screenshot ditinjau. Fixture memakai markup/snapshot dan aset aplikasi, bukan sesi login produksi atau perangkat fisik. PostgreSQL baca-saja205lokasi/187cage, peta7query; query tujuan berhasil.
- Deploy atomik hanya5kelasPHP/3Blade dan entry peta room-map-CJUQc93j.js + room-map-DUckpW9j.css serta overlay admin-warehouse-audit-b2eb905f3e4b.css196byte. CSS live sebelumnya dipertahankan byte-identik, dependency/entry lain tetap. CacheBlade, health/login/asetHTTP200 dan byteaset cocok. ChecklistAudit ditambah status W04–W13; tanpa migration/mutasi stok, commit/push. Bukti/backup:/tmp/warehouse-remaining/.


### 2026-11-20 — Seragamkan tombol Master Data ke hijau mint Kent dan deploy
- Sesuai arahan pemilik dari gambar: tombol edit/tinjau/cetak/pemetaan/hapus, aksi header termasuk tambah/generate/import, toolbar/filter serta tombol popup memakai latar mint --wms-selected, ikon/teks --wms-brand dan border --wms-line. Hover, fokus keyboard dan nonaktif memakai token bersama. Aksi ikon seragam 36px/radius8px desktop dan44px pada layar sempit/perangkat sentuh. Selector terbatas Master Data, mengecualikan Users; ikon, konfirmasi, izin dan aksi bisnis tetap.
- Validasi: build Vite ke direktori sementara dan diff check lulus. Render aplikasi tujuh tab beserta popup tambah/edit/hapus memakai SQLite memory:1tes/91assertions. Chromium84kombinasi (7tab×4keadaan×1440/390/320px),723kemunculan tombol: warna latar/teks/ikon dan ukuran aksi sesuai, tanpa overflow halaman/errorJS. Hover/fokus/nonaktif diuji; pembanding sebelum/sesudah pada body Users dan Outbound identik. Screenshot tabel desktop dan popup ponsel ditinjau. Pemeriksaan memakai markup aplikasi/data uji, bukan sesi produksi terautentikasi; tanpa transaksi bisnis live.
- Deploy khusus CSS batchini: tambahan2105byte pada aset admin terbaru dengan awalan377588byte dipertahankan identik; manifest digabung atomik menjadi admin-master-mint-2d5f81fbfb6f.css. Seluruh entry lain identik. Health/login/CSS publikHTTP200, login menautkan aset baru dan byteCSS publik cocok kandidat. Tidak ada perubahan PHP/Blade/JS/data/migration, commit atau push. Backup/bukti:/tmp/master-mint-before/, /tmp/master-mint-candidate/, /tmp/master-mint-*.log/json/png.


### 2026-11-20 — Pagination Riwayat perpindahan dan penghapusan garis judul
- Menghapus border horizontal tepat di bawah judul Riwayat perpindahan lewat selector khusus pembungkus isi section. Footer kini memakai partial pagination bersama tabel lain: pilihan10/25/50/100baris (default10), ringkasan rentang/total, nomor halaman serta sebelumnya/berikutnya. Filter dan perubahan jumlah baris kembali ke halaman pertama; nilai ukuran di luar pilihan dinormalisasi. Query tetap dibatasi role dan tidak mengubah data riwayat/stok.
- KandidatPHP/Blade disiapkan terpisah; sintaksBlade, Pint/lint/diffcheck dan3tes riwayat/33assertions lulus (peran, filter, navigasi23baris/3halaman, ukuran halaman, reset dan hasilkosong). Browser render aplikasi1440/390/320px dengan CSSaktual memeriksa border0, komponenpagination yang sama dan tanpa overflow halaman; screenshotdesktop/ponsel ditinjau.
- Deploy atomik hanyaMoveCage.php, BladePindahLokasi dan tambahanCSS81byte dengan seluruh CSSlive sebelumnya sebagai awalan byte-identik. Manifest hanyaadmin.css→admin-movement-pagination-c738b38bf464.css; entrylain tetap. CacheBlade diperbarui; health/login/asetHTTP200, login menautkan CSSbaru dan bytepublik cocok. Tanpa migration/mutasi data, commit/push. Backup/bukti:/tmp/warehouse-history-pagination/.

### 2026-11-20 — Spinner tab Data Inbound tampil saat idle
- Penyebab: markup memakai wire:loading.delay.flex, sedangkan selector CSS awal Livewire tidak mencakup kombinasi modifier tersebut. Menetapkan display:none awal pada indikator yang sama; Livewire tetap menampilkannya sebagai flex hanya selama selectOrderStatus. Indikator juga dipusatkan vertikal di baris tab.
- Kandidat Blade lolos lint dan render terarah (1 tes / 4 assertions). Browser fixture dengan CSS/Livewire memeriksa idle tersembunyi, request terlihat, sukses/gagal tersembunyi, retry dan rollback filter; 502/503/504/500/offline serta desktop/ponsel lulus tanpa error JS. Fixture awal sempat terbaca sebelum hasil render terbaru; diulang setelah render selesai dan lulus. Bukti /tmp/inbound-spinner/.
- Pemanggilan fixture awal tanpa filter turut menjalankan tes induk: 27 lulus, 1 gagal di invoice cage detail (OperationalDataStructureTest:431, jumlah baris 0 vs 3); berada di luar perubahan satu baris tampilan Inbound dan tidak diubah.
- Deploy hanya inbound-data.blade.php secara atomik setelah membandingkan backup; view cache diperbarui. Tidak mengubah query/data, aset, commit atau push.


### 2026-11-20 — Hilangkan garis sambungan tab status secara konsisten
- Sesuai permintaan pemilik, aturan bersama silverline menghapus border horizontal pada sambungan tab berbentuk folder dengan panel. Mencakup tab status Warehouse, Inbound, Outbound, resourceInvoice/wrappernya, kategoriPengaturan, serta pembungkus khusus PantauanKeluar; baseline panjang tabGate pada ponsel juga dilepas. Bentuk/warna tabaktif, border samping/bawah panel dan pemisah isi tabel dipertahankan; navigasi modul dengan model garis aktif terpisah tetap. Aturan ditambahkan ke Style Format.md untuk revisi selanjutnya.
- Penelusuran seluruh pemakai kent-status-tabs/kent-settings-tabs dan traitHasStatusTabs. KompilasiCSS/diffcheck lulus. Browser48kombinasi (6pola×2posisiaktif×1440/768/390/320px) memeriksa border atas/baseline0px, serta border sisi/bawah, pemisahbaris, bayangan dan styletabaktif tidak berubah. Warehouse/Inbound/Outbound memakai markup render aplikasi existing; Invoice/Pengaturan/Gate memakai struktur komponen sesuai sumber. ScreenshotWarehouse ditinjau; bukan sesi login produksi atau pengujian alur bisnis.
- Deploy hanya tambahanCSS299byte dengan awalanCSSlive379775byte identik; manifest digabung atomik hanyaadmin.css→admin-tab-seams-b7e507a8eb44.css, entrylain tetap. Health/login/asetHTTP200, login menautkan CSSbaru dan bytepublik cocok. Tanpa perubahanPHP/Blade/JS/data/migration, commit/push. Backup/bukti:/tmp/shared-tab-seams/.


### 2026-11-20 — Perbandingan Master Data dengan Style Format.md
- Pemeriksaan saja atas acuan terbaru, source/cascade dan render tujuh tab menggunakan CSS admin live admin-tab-seams-b7e507a8eb44.css. Login dan CSS publikHTTP200; halaman login menautkan aset tersebut dan byteCSS publik identik lokal. Memakai fixture aplikasi/data SQLite yang sudah tersedia dari batch mint, tanpa menyiapkan lingkungan/akun/database baru atau menjalankan transaksi bisnis live.
- Sesuai: judul halamanOutfit32/40w600, warna dasar/panel/teks, header tabel mint/hijau center, isi tabelInter13/20, kode CageAssetJetBrainsMono13/20w600, warna badge status semantik yang diperiksa, input formradius11px/tinggi40px/internal38px/teks13/20 dan tombol tambah form13/20radius18px. Mint seluruh aksi mengikuti instruksi pemilik terbaru, mengesampingkan warna aksi utama/berbahaya pada acuan umum.
- Perbedaan terukur: tombol header40px/radius999px pada1440/768/390/320, dibanding acuan tombol umum44px/radius18px; searchradius12px dibanding input11px; gap form12px/antarkolom20px dibanding token dasar14px/16px; tombol simpan edit12/20tinggi44px dibanding tambah13/20tinggi40px. Angka berat/tarif/minimum serta deskripsi/alamat masih center karena KentTable, sementara acuan angkaend/deskripsistart. Panel tabelradius22px/border0, berbeda pola kartuutama18px/border1px; dokumen tetap mengizinkan22px untuk komponen lain, sehingga bukan otomatis pelanggaran. Popup26px/judulOutfit20/28/header14×18px/isi16×18px dan badgepill dicatat sebagai variasi konteks; ukuran kartu/judul/badgeHome tidak otomatis berlaku pada dialog/form/master.
- Chromium84kombinasi (7tab×list/tambah/edit×1440/768/390/320px) tanpa overflow halaman/errorJS; keluarga font, geometri, spacing dan alignment diperiksa. Bukti:/tmp/master-style-metrics.json, master-style-check.log/mjs dan master-style-*.png. Pemeriksaan render dengan CSS live, bukan sesi produksi terautentikasi atau audit fungsional menyeluruh. Hanya catatan ini; tanpa perubahan kode/UI, build/deploy, commit/push.


### 2026-11-20 — Pemahaman menu Pengaturan sebelum pemolesan
- Penelusuran sumber saja sesuai permintaan pemilik: menu Pengaturan memiliki navigasi Pengaturan dan Users; Log Aktivitas pada implementasi saat ini adalah grup/menu tersendiri, berbeda dari sebagian riwayat lama. Konfigurasi dan Users khusus Supervisor/Owner; Log Aktivitas dapat dibaca Admin dan Supervisor.
- Lima kategori konfigurasi: Perusahaan (identitas/alamat/NPWP/telepon/upload logo), Cetak Dokumen (margin A4, label thermal, rangkap/nama lembar), Penomoran (prefix dokumen dan template Code cage), Operasional (prioritas/zona/ukuran kamar, lantai/rak, FIFO, kecepatan keluar, validasi kontainer, toleransi berat, peringatan transit/gate-out), PPN (tarif dan faktor DPP). Satu form menyimpan seluruh kategori ke settings id=1; tab bertahan di URL, tombol simpan sticky muncul saat perubahan terdeteksi termasuk isi aturan kamar. Validasi zona memeriksa kesesuaian stok existing; template Code dan snapshot PPN invoice memiliki dampak khusus pada data baru.
- Users: tabel identitas/PDA/role/status/tanggal/aktivitas, popup tambah/edit, ubah password terpisah, PIN Forklift/Gate, zona Forklift, izin tambah Pelanggan/SKU Admin dan pelepasan PDA beralasan. Akun sendiri tidak dapat dihapus/nonaktifkan lewat kontrol yang tersedia; tidak ada bulk action/detail drawer. Membaca model/policy, layanan terkait dan tes existing sebagai rujukan perilaku.
- Titik tampilan: Pengaturan.php dan Blade pengaturan/settings-address; settings.css memakai token bersama dan ditimpa lapisan silverline/form/drawer yang dimuat sesudahnya. Users juga mewarisi body master serta style tabel/form bersama, dengan pengecualian pada sebagian aturan Master Data. Style Format.md menjadi acuan pemolesan berikutnya, termasuk sambungan tab tanpa garis horizontal.
- Hanya menambahkan catatan ini; tanpa perubahan kode/UI/data, tes runtime/browser, build/deploy, commit atau push. Penelusuran ini merupakan pemahaman struktur/perilaku dari sumber, bukan audit fungsi atau verifikasi tampilan live.


### 2026-11-20 — Audit menu Laporan berdasarkan Checklist Audit
- Mengadaptasi14aspek untuk Overview dan tujuh laporan; hasil/bukti/dampak/usulan ditambahkan pada bagian Hasil audit Laporan di Checklist Audit.md tanpa mencentang checklist Home.9temuan: pencarian kode cage Outbound mengarah ke IDnumerik (hasil kosong, bukan500); cakupan aging/piutang/riwayat lama; kegagalan baca tanpa pesan; pagination tabel/riwayat; okupansi unlimited0%; presisi kg grafik; label siklus identik; urutan PDF; pemuatan seluruh model untuk selector/sebagian grafik.
- PostgreSQL REPEATABLE READ/READ ONLY: saldo laporan197cage/5.557dus/47.313,25kg cocok pembanding; okupansi17,0% (187/1.101slot); Piutang bawaan3invoice/Rp10.313.770 dibanding seluruhTerbit22invoice/Rp33.818.576 karena periode. Verifikasi pencarian memakai helper cast Filament asli: A-0003 menghasilkan0baris, relasi aset yang benar1baris. Probe query awal tanpa cast tidak dijadikan bukti error500. Tidak mengubah stok/invoice/master.
- Regresi118kasus memuat1errorrender komponen; tes tersebut dan9tes kelasInbound lulus saat diulang terpisah.23tesPDF/208assertions,32tesakses dan11probe/53assertions lulus. Putaran awal141kasus terhenti dan tidak dinyatakan lulus penuh. Browser48kombinasi visual+2CSSzoom,15skenario interaksi/gagal,1polling503 dan kalender/fokus keyboard; recheck grafik390px stabil tanpaoverflow. Pemulihan502/503/504/network mempertahankan hasil lama tanpaalert;500 menampilkan pesan global. Fixture memakai markup/aset aplikasi danLivewire/Chart.js asli, bukan sesi produksi login atau uji perangkat fisik.
- Audit saja; perubahan repository hanya tambahan Checklist/PROGRESS. Tidak build/deploy perbaikan, commit/push, atau mengubah kode/data. CSSsnapshot publik identik; entry aset berubah oleh pekerjaan lain dengan prefix lama dipertahankan, tidak ditimpa. Bukti /tmp/report-audit-*; batas pemeriksaan dicantumkan dalam laporan.


### 2026-11-20 — Perbandingan style Pengaturan/Users dengan Style Format.md
- Pemeriksaan saja atas acuan, sumber/cascade dan render lima kategori Pengaturan serta daftar/tambah/edit/ubah-password Users. CSS hasil akhir pemeriksaan: assets/admin-master-style-fix-cf69073c5921.css, SHA256 cf69073c59218ebabc5ed134c2beae0aeb45f7b398774e75840a3a956f36f738; memakai aset terkompilasi yang sama dengan entry manifest lokal. Tidak menilai Log Aktivitas karena sudah merupakan menu tersendiri.
- Sesuai: judul desktop Outfit32/40w600; warna canvas/panel/teks; label Inter12/18w500, isi input13/20, helper11px, pembungkus40px/input38px/radius11px. Form Pengaturan desktop gap14×16px, padding isi16px; tab kategori tanpa garis sambungan. Isi tabel Users13/20, header mint/hijau center, badge semantik, hover E2ECE7 dan ring fokus input hijau2px sesuai. Simpan form13/20/radius18px/tinggi40px, menjadi44px pada perangkat sentuh.
- Perbedaan konkret: + User tinggi40px/radius999px, termasuk pada perangkat sentuh, dibanding tombol umum44px/radius18px; tombol grup tindakan baris Users36px pada sentuh. Nama/email/username Users center karena KentTable, dibanding deskripsi start. Popup Users gap12×20px dibanding token dasar14×16px (jarak label-kontrol4px, sementara Pengaturan6px; ketentuan6px pada acuan secara eksplisit menyebut pola Inbound). Warna normal Simpan Pengaturan/popup memakai primary600/#064937, sedikit lebih gelap dari hijau aksi utama acuan #07513D; + User sudah #07513D.
- Variasi konteks: panel Pengaturan/Users radius22px tanpa border, sedangkan pola kartu utama18px/border1px; acuan masih mengizinkan22px untuk komponen lain. Popup26px/judul20/28 dan badgepill dicatat, tidak otomatis dianggap salah karena angka kartu/badge Home tidak diwajibkan ke dialog atau Users. Judul section Pengaturan disembunyikan oleh style halaman; tidak menerapkan judul kartuHome22px ke kelompok field.
- Render aplikasi/data SQLite memory yang tersedia:1tes/15assertions; browser49kombinasi (9keadaan×5lebar1440/1024/768/390/320 +4keadaan sentuh390), font aktual, hover/fokus dan screenshot ditinjau. Tidak ada errorJS pada fixture statis. Overflow tunggal Perusahaan320px berasal inputfile mentah303px sebelum FilePond diinisialisasi, bukan bukti bug produksi; tab bergulir pada pembungkusnya. Nilai field/toggle/upload/plugin tidak dihidrasi penuh oleh Livewire/Alpine pada fixture sehingga bukan penilaian interaksi atau sesi login produksi. Penyiapan fixture awal terkoreksi karena tab tersembunyi/editor logo ikut terlihat; angka akhir diambil setelah struktur visibilitas diperbaiki. Bukti:/tmp/settings-style-metrics.json, settings-style-*.png/html/mjs dan /tmp/SettingsStylePreviewTest.php.
- Hanya menambahkan catatan ini; tidak mengubah kode/UI/data produksi, build/deploy, commit atau push.


### 2026-11-20 — Samakan style Master Data dengan Style Format dan deploy
- Menyelesaikan perbedaan hasil perbandingan yang disetujui pemilik: tombol header44px/radius18px; panel tabelradius18px/border1pxDEE5E7/permukaanFAFBFC; searchradius11px; gap form14px/antarkolom16px; tombol tambah/simpan formInter13/20w500/radius18px, tinggi40px desktop dan44px pada ponsel/perangkat sentuh. Warna mint Kent dan ukuran aksi ikon batchsebelumnya dipertahankan. Selector mengecualikanUsers; popup tetap memakai geometri dialognya sendiri.
- KentTable menerapkan alignment berdasarkan makna hanya padaMasterDataListRecords: deskripsi/alamat/kontak/kode ke kiri, jumlah/berat/tarif/minimum ke kanan, badgecenter. Ditambahkan regresi eksplisit pada tujuh tabel yang mereproduksi kegagalan alamatcenter sebelumnya. Perubahan Invoicing yang masuk selama pengerjaan dipertahankan; kandidat disusun ulang dari sumber dan CSS terbaru, tanpa menimpa pekerjaan lain.
- Validasi kandidat final:25tesMasterDataPopup/ReportTableActions/InvoicingTableLayout dengan1.202assertions lulus. Renderfixture7tab danpopup tambah/edit/hapus1tes/91assertions; emptyfixture1tes/7assertions. Chromium105kombinasi (7tab×list/tambah/edit×1440/1024/768/390/320px) memeriksa ukuran/radius/border/spacing/font/alignment;27kombinasi tambahan keadaan kosong/teks panjang/nominal besar, sertahover/fokus/nonaktif, tanpaoverflow halaman/errorJS. PembandingUser/Outbound sebelum-sesudahCSS identik. Screenshot desktop dan popup ponsel ditinjau. Pemeriksaan memakai markup aplikasi/dataSQLite memory dan font/aset asli, bukan sesi produksi terautentikasi atau transaksi bisnis live. KompilasiCSS/Pint/lint/diffcheck lulus.
- Deploy khususbatchini: KentTable.php danmaster-data.css dipasang atomik setelah dibandingkan backup; tambahanCSS1.003byte pada prefixlive385.799byte identik, manifest hanyaadmin.css→admin-master-style-fix-cf69073c5921.css. Seluruhentrylain identik, health/login/CSSpublikHTTP200, login menautkan asetbaru danbytepublik cocok kandidat. Tidak mengubahBlade/JS/data/migration atau commit/push. Backup/bukti:/tmp/master-style-fix-before/, /tmp/master-style-fix-candidate/, /tmp/master-style-fix-*.log/json/png.

### 2026-11-20 — Perbaiki sembilan temuan audit Laporan dan deploy
- Menyelesaikan LP-A01–LP-A09 atas instruksi pengguna: pencarian kode cage Outbound melalui aset; Aging/Piutang bawaan seluruh data aktif; seluruh riwayat pada tautan siklus; pagination valid setelah data berkurang; label siklus unik + pencarian maksimal50hasil; ketelitian grafik berat2desimal; PDF mengikuti urutan tabel; okupansi tanpa batas memakai jumlah nyata; agregasi SQL grafik/ringkasan tanpa memuat seluruh model.
- Menambahkan penanda pembaruan dan kegagalan baca pada delapan tab, termasuk polling Overview. Hasil lama tidak bisa dipakai selama pembacaan/gagal; Coba lagi hanya mengulang query yang gagal. Tidak mengulang aksi ekspor atau transaksi. Warna/notifikasi memakai token mint bersama. Detail status pertemuan diperbarui pada bagian Laporan di Checklist Audit.md; checklist Home tetap utuh.
- Verifikasi kandidat:74tes/1.414assertions dan80tes/400assertions lulus; delapan regresi baru termasuk putaran kedua. Setelah deploy delapan regresi47assertions lulus kembali; penguatan progressbar tanpa batas1tes/11assertions lulus sebelum/sesudah pemasangan. Lima tesJS lulus;158Blade tanpa kegagalan dan view:cache sukses. Browser15skenario normal/gagal beserta retry, polling503 dan satu interaksi bundle final lulus;24kombinasi visual delapan tab pada1440/390/320px tanpaoverflow/errorJS. Pemeriksaan menggunakan fixtureLivewire/SQLite memory, bukan login produksi terautentikasi. Agregat PostgreSQL read-only cocok untuk okupansi dan grafik7hari/30hari/1tahun; tidak mengubah data live.
- Deploy khususbatchini:28file sumber dipasang atomik setelah guard backup; tambahanCSS984byte danJS3.295byte mempertahankan seluruh prefix aset live. Manifest hanyaadmin.css→admin-reports-audit-d4464f8b9292.css dandashboard-charts.js→dashboard-charts-reports-audit-414026393323.js; entry lain dipertahankan. Health/login/asetpublikHTTP200, bytepublik cocok kandidat. Tidak commit/push. Backup, log, screenshot dan hasilpemeriksaan:/tmp/report-fixes/.


### 2026-11-20 — Samakan style Pengaturan/Users dengan Style Format dan deploy khusus batch
- Sesuai persetujuan pemilik: + User tinggi44px/radius18px, tombol grup aksi Users44×44 pada layar sempit/perangkat sentuh; nama/email/username/identitasPDA rata kiri dengan pembungkus teks Filament ikut diselaraskan. Badge/kolom status tetap center. Popup Users kembali mewarisi token form14×16px desktop dan12×16px pada ponsel; jarak label-kontrol4px yang merupakan variasi compact dipertahankan. Simpan Pengaturan/popup memakai hijau utama07513D dengan hover034431.
- Panel kategori Pengaturan dan tabel Users radius18px/border1pxDEE5E7/permukaanFAFBFC. Border atas kategori tetap0 dan sudut tab pertama menyatu, mengikuti aturan sambungan tanpa garis. Perubahan sumber hanya tambahan scoped di settings.css; tidak mengubah PHP/KentTable/Blade/JS, hak akses atau alur simpan.
- BuildVite ke/tmp dan diffcheck lulus. Browser memakai fixture markup aplikasi existing dan font/aset aktual:49kombinasi(9keadaan×1440/1024/768/390/320 +4sentuh390), assertions ukuran/radius/border/warna/gap/perataan pembungkus teks lulus; screenshot desktop/ponsel ditinjau. Hover/fokus/nonaktif/teks panjang lulus; perbandingan computed style pada bodyMasterData,Outbound,LogAktivitas identik sebelum/sesudah. Tidak ada errorJS fixture. Overflow Perusahaan320 hanya inputfile mentah sebelumFilePond aktif seperti pemeriksaan awal, bukan bugproduksi terkonfirmasi. Fixture statis bukan sesi loginproduksi atau uji upload/transaksi; pemeriksaan awal alat diperbaiki untuk viewport sentuh, pemuatanfont dan target pembungkus teks sebelum hasil akhir diambil.
- Deploy atomik khusus CSSbatch: tambahan1806byte dengan awalanCSSaktif389990byte dipertahankan identik; hanya entryadmin.css diganti ke admin-settings-style-fix-c4cea6a34ae5.css. Seluruh entrymanifest lain identik. Health/halamanlogin/CSSpublikHTTP200, login menautkan asetbaru dan bytepublik identik kandidat. Tidak menjalankan deployment menyeluruh, restart, migration/mutasi databisnis, commit atau push. Backup/bukti:/tmp/settings-style-fix-before/, /tmp/settings-style-fix-candidate/, /tmp/settings-style-fix-*.log/json/png.


### 2026-11-20 — Audit Master Data berdasarkan Checklist Audit
- Mengadaptasi14aspek untuk tujuh tab Pelanggan/Produk/Lokasi/CageAsset/JenisPalet/JenisTarif/Tarif dan popup/import/generate/cetak; hasil rinci ditambahkan terpisah di Checklist Audit.md, tanpa mencentang checklist Home.8temuan:MD-A01hapusSKU mengubah tarif khusus menjadi semua produk(P1; resolver memilih25untukSKU lain yang semestinya100); A02tarif menerima produk pelanggan lain/pilihan tidak reaktif; A03Admin dapat menyimpan defaultstorage transaksi tanpa rate; A04tare/beratperdus negatif; A05pemilik SKU dapat diganti meski dirujuk siklus; A06popupusang menimpa koreksioperator; A07hapusjenistarifterpakai melemparFK; A08gateway/network baca/simpan tanpa pesan.
- Regresi105tes/764assertions dan8probe/65assertions lulus diSQLite memory; probe tambahan matriks4role×7rute/profilquery/fixture lulus. ProfilPelanggan1→20baris tetap6query, sekitar210→1.677ms termasukrender tes. Browser20skenario (5berhasil/15gagal) plus recheck503simpan memastikan callMountedTableAction;7pemeriksaan sentuh/zoom tanpaoverflow/errorJS. Bukti105kasusstyle/27ekstrem batchsebelumnya dipakai kembali, tidak diklaim dijalankan ulang.
- Produksi dibaca dalamREPEATABLE READ/READ ONLY:24pelanggan/89produk/205lokasi/451aset/8jenispalet/27jenistarif/92tarif;0anomali pada indikator relasi silang/berat negatif/tarifganda/defaultstorage tidak sah/identitasganda/asetaktifganda. Tidak memperbaiki data; guard penerimaan tetap menolak tare/defaulttidaksah sehingga audit tidak mengklaim netstok/invoiceproduksi salah. CSSpublik cocoklokal, entryberubah olehpekerjaan lain denganprefixMasterdipertahankan.
- Hanya dokumentasiChecklist/PROGRESS; tanpa perbaikan kode/data, build/deploy, commit/push. Tidak ada tespermanen baru. Bukti:/tmp/master-audit-*, /tmp/MasterDataAuditProbeTest.php. Batasloginproduksi/SPA/uploadCSV/perangkatfisik/konkurensiPostgreSQL dijelaskan pada laporan.

### 2026-11-20 — Poles navigasi, header, perataan, tanggal dan pill Laporan; deploy batch ini
- Waktu Diperbarui dipindahkan ke ujung kanan baris tab Overview–Piutang, tetap ikut pembaruan filter dan pemulihan koneksi. Pesan kegagalan baca tetap dekat hasil dan tidak menyisakan baris kosong ketika tersembunyi. Tab tetap bisa digeser pada ponsel.
- Header tabel memakai font14/20 yang tetap, tinggi65px dan lebar minimum per kolom; judul panjang dapat membungkus tanpa mengecil. Kolom ikon Sudah Keluar Gudang tidak lagi menyusut sehingga judulnya terjepit. Identitas cage/SKU/lokasi/siklus, satuan/lot/ASN/No.Inbound/level, seluruh nilai dus/kg dan tanggal center; deskripsi/pelanggan tetap kiri dan nilai uang tetap kanan. Tanggal tabel, periode invoice serta tanggal pada riwayat/pilihan siklus memakai d M Y (contoh20 Nov2026).
- Pill Status Cage/Kondisi Stok, Status Order Outbound dan Status Invoice memakai pemetaan semantik yang sama dengan menu asalnya: success/warning/danger/gray, melalui token bersama. Tidak mengubah query, aturan stok/billing, nilai transaksi atau tampilan tabel menu lain.
- Verifikasi:17tes ReportTableActions/InvoicingTableLayout dengan1.143assertions lulus sebelum penguatan pemetaan dua status;7tes provider final858assertions lulus sebelum/sesudah pemasangan. Render8tab1tes/8assertions lulus,3Blade kandidat lolos kompilasi/lint dan view:cache sukses;Pint/diffcheck lulus. Browser16kombinasi8tab×1440/390px memeriksa timestamp sejajar kanan, huruf header14px, tinggi64–65px (kemudian diseragamkan65px);2pemeriksaan final Outbound/Piutang memastikan65px dan warna pill aktual, tanpaoverflow/errorJS. Tujuh interaksi normal/gagal503/retry lulus termasuk timestamp di posisi baru. Menggunakan fixtureLivewire/SQLite memory dan aset sebenarnya, bukan login produksi terautentikasi.
- Deploy khusus9file sumber dengan guard backup dan pemasangan atomik. PrefixCSS aktif dan prefixJS selain helper feedback dipertahankan; manifest hanya dua entry admin.css dan dashboard-charts.js. Aset akhiradmin-reports-polish-1b420262db75.css/dashboard-charts-reports-polish-f4ac4016a93e.js, health/login/asetpublikHTTP200 dengan byteidentik;login merujuk CSSbaru. Tidak commit/push. Backup/log/screenshot:/tmp/report-polish/.


### 2026-11-20 — Perbaikan delapan temuan audit Master Data dan deploy
- MD-A01–A08 selesai: FK tarif-produk RESTRICT; pemilik produk Tarif divalidasi dan pilihan direset saat ganti pelanggan; default storage harus memiliki tarif pelanggan; berat/tare nonnegatif dengan batas presisi; pemilik SKU terpakai dikunci; tujuh popup edit memakai revisi bertanda tangan + row lock; hapus Jenis Tarif memakai GuardedDelete; pesan mint gagal baca/simpan dengan retry baca eksplisit dan tanpa replay tulis. Guard lokasi/aset/role dipertahankan, Users tidak diikutkan. Checklist hanya mengubah status delapan temuan Master Data dan menambah hasil verifikasi, checklist Home utuh.
- 117 tes terkait/933 assertions lulus, termasuk 12 regresi baru/169 assertions; 12 regresi lulus lagi sesudah deploy. 35 tes JS lulus. Browser 20 skenario normal/gagal 502/503/504/500/network +10 retry baca berhasil dan 4 pemeriksaan 320/1440px dengan isian popup tetap ada, tanpa overflow/error JS. Markup/Livewire/aset aktual dan data uji; bukan sesi produksi terautentikasi. Pemeriksaan revisi tujuh popup juga memakai timestamp tetap. Lint/Pint/diff-check lulus.
- Dependensi billing/inbound:41 tes,37 lulus dan4 kegagalan PricingTypePerCage yang juga muncul pada baseline sebelum perbaikan (peringatan BM-KG/notifikasi generate); dicatat tanpa memperbaiki modul lain. Satu fixture default storage ditambah rate yang sah. Kegagalan awal uji karena fixture lokasi, namespace ReflectionMethod dan kolom hitungan revisi sudah dikoreksi.
- Deploy terarah:10 PHP+JS+CSS, migrasi restrict_rate_card_product_deletion saja (32,63ms); 89produk/92tarif tetap. Tambahan CSS937byte mempertahankan prefix393.387byte; manifest hanya admin.css→admin-master-audit-e60010179ec2.css dan session-recovery.js→session-recovery-master-audit-3246f435f9ab.js. Health/login akhir/aset200, login memakai filebaru, bytepublik identik kandidat. Sumber dan manifest dipasang atomik dengan pemeriksaan baseline; perubahan chat lain dipertahankan. Tanpa koreksi data bisnis, deployment menyeluruh, restart, commit/push. Backup/bukti:/tmp/master-fixes/; batas produksi/perangkat/konkurensi/import dijelaskan pada Checklist.


### 2026-11-20 — Perbaiki sembilan temuan audit Invoicing dan deploy
- INV-A01–A09 selesai: guard penerbitan bersama; lindungi hapus sumber tagihan otomatis; counter nomor dengan row lock; revisi popup mencegah overwrite; validasi nominal atomik; badge mengikuti search/filter; konteks pelanggan/bulan dari Pratinjau; penanda gagal baca dan retry khusus baca pada tiga tab; tabel bulanan memakai token13/20/radius18. Koreksi nominal Draft/penyesuaian dan kewenangan lama tetap tersedia. Checklist mencatat hasil tindak lanjut terpisah dari bukti audit awal; Home utuh.
- Regresi232tes/1.550assertions lulus; penguatan akhir28tes/311assertions dan11regresi baru pada sumber terpasang/118assertions lulus. Dua file tesJS, limaBlade, render8keadaan1tes/22assertions, lint/Pint/diff-check/view:cache lulus. Browser40kombinasi visual dan24skenario normal/gagal502/503/504/500/network/retry lulus pada bundle final. Uji PostgreSQL terisolasi4proses×10nomor menghasilkan40unik hingga10039; server uji ditutup. Fixture/Livewire/aset sebenarnya, bukan sesi loginproduksi/perangkatfisik/stress penuh; batas dijelaskan di Checklist.
- Deploy terarah17file runtime atomik dan migrasi counterInvoice saja41,79ms/12seri. Dua entrymanifest:admin-invoice-fixes-f1fac50b00c1.css/session-invoice-fixes-fb311bfee501.js; prefix aset/entry lain dipertahankan, termasuk pembaruan MasterData yang masuk selama pengerjaan. Health/login/asetpublik200 dan byteidentik. Sidik8tabel bisnis sebelum/sesudah identik (65invoice/827baris/103periode); tanpa koreksi databisnis, deploy menyeluruh, commit/push. Backup/bukti:/tmp/invoice-fixes/.

### 2026-11-20 — Center No. Kendaraan/Okupansi dan perbaiki filter Movement Log
- No.Kendaraan dan seluruh kolom tabel Okupansi center; lebar Chamber112px agar judul tetap satu baris. Perubahan dibatasi pada layout Laporan.
- Filter siklus memakai placeholder singkat Semua cage; petunjuk kode cage/inbound/ID siklus tetap tersedia di dropdown. Lebar pembungkus Choices dan label dibatasi pada kontrol, label panjang memakai ellipsis tanpa menutup dropdown. Pada desktop1280–1599px, filter Movement Log tersusun menjadi tiga kolom dengan pencarian di baris sendiri; ruang teks tidak lagi dipaksakan sempit/menimpa Tipe.
- Verifikasi:7tes provider/868assertions lulus sebelum dan sesudah pemasangan,1tes pencarian/identitas siklus6assertions lulus,render8tab1tes/8assertions lulus;lint/Pint/diffcheck lulus. Browser9kombinasi:MovementLog1440/1280/1024/768/390px dengan Choices/Alpine/Livewire dan seluruhCSSFilament, label awal/panjang, buka/tutup dropdown, serta Okupansi/Outbound1440/390px. Kontrol/label tetap di dalam kotak, Chamber satu baris, perataan dan tidak adaoverflow/errorJS; screenshot ditinjau. Fixture browser diperbaiki agar memuat forms/supportCSS dan memeriksa pembungkus perataan native, bukan menganggap kelas berada pada root teks. Menggunakan data uji, bukan sesi produksi terautentikasi.
- Deploy atomik3file sumber dan tambahanCSS khususreport; prefixCSS aktif serta entrymanifest lain dipertahankan. Entryadmin.css→admin-reports-filters-4bd4a8510f66.css;health/login/CSSpublikHTTP200,login merujuk asetbaru dan bytepublik cocok kandidat. Tidak mengubahBlade/JS/data transaksi,commit/push. Bukti/backup:/tmp/report-filter-fix/.


### 2026-11-20 — Poles perataan kolom dan pill Master Data sesuai daftar pemilik
- Pelanggan: Saran kecepatan berupa pill center (Cepat hijau, Sedang kuning lembut, Lambat biru). Produk: kode/tipe/berat per dus/UOM/pallet denomination center. Lokasi: seluruh kolom center; minimum isi generik140px dilepas hanya pada tab ini dan padding mengikuti token8/12px agar lebar mengikuti judul/isi. Cage Asset: kode/barcode/tare individual/tare berlaku/nomor lama center. Jenis Palet: Kode Aset Baru berwarna (C hijau/P biru); tare dan tanggal center. Jenis Tarif: unit/jumlah dipakai/pemicu/minimum hari center. Tarif: pill Jenis Tarif memakai hijau untuk period_based, biru untuk per_event_per_day, kuning lembut untuk transaction. Memakai badge Filament dan token status bersama.
- Hanya5PHP tampilan, tambahanCSS scoped208byte, dan pembaruan ekspektasi perataan pada tes existing. Tidak mengubah data, validasi/alur bisnis, JS/Blade, atau kolom lain. Tes perataan1tes/37assertions lulus sebelum/sesudah pemasangan; fixture render7tab1tes/7assertions lulus. Browser15kombinasi tujuh tab pada1440/390px +Lokasi320px memeriksa perataan computed/pill beda warna/tanpa overflow halaman atau errorJS; lebar tabelLokasi pada fixture2977→1911px. Menggunakan markup/aset/font aplikasi dan dataSQLite memory, bukan login produksi terautentikasi. Pemilih awal alat turut membaca sel aksi sebagai teks; diperbaiki sebelum hasil final. Lint/Pint/diffcheck lulus.
- Dipasang atomik setelah guard baseline; manifest hanyaadmin.css→admin-master-columns-b66a6ce7d7ee.css dengan prefix397.935byte dipertahankan, entry lain utuh. Login/CSSpublikHTTP200; login menautkan asetbaru dan bytepublik identik. Tanpa migrasi, deploy menyeluruh, commit/push. Backup/log/screenshot:/tmp/master-columns/.


### 2026-11-20 — Pill Metode/Basis dan perataan kolom Invoice
- Metode memakai pill hijau success; Basis Month hijau, Day biru info, Transaction kuning warning dan nilai lain gray, melalui komponen/token Filament yang sudah dimuat. Hari tagihan, Satuan, Berat Tagihan dan Lokasi Saat Tagihan center pada tabel detail. Perubahan perataan dibatasi cabang Invoicing pada KentTable; pembaruan Master Data yang masuk bersamaan dipertahankan.
- Tiga tes layout/render terkait133assertions lulus, lint tigaPHP/diff-check lulus. Browser4kombinasi Daftar/Baris×1440/390px memastikan fill pill, wrapper center dan tanpa overflow/errorJS; fixture aplikasi/datauji, bukan sesi produksi terautentikasi. Kesalahan awal pemanggilan helper warna pada tes dikoreksi sesuai signature Filament sebelum hasil akhir.
- Deploy atomik3PHP dengan guard baseline, tanpa perubahanBlade/CSS/JS/aset/data/migrasi, commit atau push. Memakai palette yang tersedia sehingga tidak perlu build/deploy aset lain. Backup dan bukti:/tmp/invoice-pills/.


### 2026-11-20 — Timestamp sejajar tab dan tombol header Invoice hijau tua
- Diperbarui dipindahkan ke ujung kanan baris navigasi Daftar Invoice/Pratinjau/Rincian, tetap wire:ignore dan memakai selector feedback yang sama. Tab dapat bergeser pada layar sempit; pesan gagal baca tetap dekat hasil dan tidak meninggalkan ruang kosong saat tersembunyi. Tombol header kanan atas memakai token brand07513D/hover034431 dengan teks putih; keadaan nonaktif tetap memakai token muted. Aksi tabel/popup tetap mengikuti pola sebelumnya.
- Perubahan duaBlade dan tambahanCSS scoped1.218byte. Pemeriksaan2Blade tanpa error, render3tab1tes/3assertions dan regresi feedback1tes/10assertions lulus; tesJSfeedback lulus. Browser12kombinasi tiga tab×1440/768/390/320px memastikan timestamp tunggal di kanan dan sejajar tengah tab, fill/teks tombol sesuai, tidak ada overflow/errorJS. Screenshotponsel ditinjau. Fixture markup/aset/datauji, bukan loginproduksi terautentikasi; pemetaan font dan formatRGB/RGBA pada alat pemeriksaan disesuaikan sebelum hasil final.
- Deploy atomik3sumber setelah guard baseline dan satuentryadmin.css→admin-invoice-header-8a0a96d282ff.css; seluruh prefixCSSaktif/entrylain dipertahankan. view:cache sukses; health/login/CSSpublik200, login merujuk asetbaru dan bytepublik identik. Tidak mengubahJS/query/aturanbilling/data, migrasi, commit/push. Backup/bukti:/tmp/invoice-header/.


### 2026-11-20 — Basis Hitung berupa teks dan tombol header Master Data hijau tua
- Sesuai permintaan pemilik: melepas badge Basis Hitung pada Jenis Tarif, mempertahankan perataan center. Seluruh tombol aksi di kanan atas tujuh tab Master Data memakai token hijau07513D/teks putih, hover034431; keadaan nonaktif/fokus tetap jelas. Tombol baris tabel/popup dan Users mempertahankan tampilan sebelumnya. Hanya2PHP tampilan serta tambahanCSS scoped, tanpa perubahan data/alur bisnis/Blade/JS.
- Tes perataan existing1tes/37assertions dan render tujuh tab1tes/7assertions lulus; lint/Pint/diffcheck lulus. Browser14kombinasi tujuh tab×1440/390px memeriksa fill/teks seluruh tombol header, Basis Hitung tanpa badge/tetap center, tombol baris tetap mint dan tanpa overflow/errorJS; hover/fokus/nonaktif serta perbandingan negatif Users/Inbound lulus. Fixture markup/aset aplikasi dengan datauji, bukan loginproduksi terautentikasi. Pemilih pemeriksaan kolom disesuaikan ke class billing-basis sebelum hasil akhir.
- Sumber dipasang atomik setelah guard baseline. Guard aset menahan manifest yang sempat berubah oleh revisi Invoice; overlay digabung ulang pada CSS terbaru dan browser diulang lulus. Deploy hanyaentry admin.css→admin-master-header-debead047927.css, tambahan587byte dengan prefix399.362byte identik; entry lain tetap. Login/CSSpublikHTTP200, tautan login dan bytepublik cocok. Tanpa migrasi, deployment menyeluruh, commit/push. Backup/bukti:/tmp/master-header/.


### 2026-11-20 — Audit fitur dan hardcoding Pengaturan/Users
- Audit lima kategori Pengaturan, Users/popup/PIN/PDA, akses, validasi, cache, pembaca dokumen/operasional dan kegagalan interaksi. Hasil9catatan ditambahkan terpisah diChecklistAudit:SET-A01formPengaturanusang;A02popupUsersmengaktifkanulangakun(P1);A03password1karakterditerimaformumum;A04logkonfigurasi/password/statusabsen;A05margin1,9→1mm;A06search/filterUsersdisembunyikanCSS;A07pagination502/503/504/networktanpapesan;A08pesangagalSimpanmemotongtombolponsel(x=-54,109px/tinggi116px);A09Supervisor terakhir dapat turunrole,perlu keputusanpengaman. Tidak memperbaiki temuan.
- Tidak menemukan nilai bisnis tetap yang mengabaikan fieldpengaturan pada pembaca yang diuji:prefix/Code/rangkap/identitas/margin/PPN/ambang/zona/FIFO/berat/peringatan mengikutiSetting. Default,tekscontoh,kontrakpalettanpatag2label,ukuranthermaldanenumdibedakandarihardcodingbermasalah. Snapshotinvoice/Codeexistingtetapmengikutiaturan. Raknonaktifdanambangkirimanbesarnullmerupakankeputusanterdahulu.
- Regresi238tes/951assertionslulus; tambahan51kasuszona/FIFO/kontainer/return:50lulus,1errorrenderEditProduct(Undefinedarraykey0),kasustersebutlulusdiulangterpisah1tes/9assertions. Probe11tes/181assertionslulus;capturebrowserulangterarah1tes/14assertions;1berkasJSlulus. Browser16skenarioLivewire/Alpine/FilePondaktualdenganresponsdatauji,ditambah1pengukuranlayout503;tanpaerrorJS/replayrequestwrite. Bukti49kombinasistylenormalbatchsebelumnyadipakaikembali,bukandijalankanulang. Batasfixture/loginproduksi/perangkatfisikdijelaskandiChecklist.
- PostgreSQLREPEATABLE READ/READ ONLYlalurollback:1setting/3aturankamar,9akun/1Supervisoraktif;0usernameganda/zonainvalid/operatoraktiftanpaPIN/izinmasterrolekeliru. Alamat/NPWP/telepon/logoperusahaankosong,tidakdiisidenganasumsi. Login/CSSpublik200danbytecocoklokalpadasnapshotadmin-master-header-debead047927.css;tidakmenimpaperubahanchatlain. HanyadokumentasiChecklist/PROGRESS,tanpakode/UI/dataproduksi/build/deploy/commit/push.Bukti:/tmp/settings-audit-*.


### 2026-11-20 — Pemeriksaan folder dan pemakaian disk project
- Pemeriksaan tanpa penghapusan: penggunaan terukur sekitar858MiB di /home/coldstorage; disk penampung242GiB, terpakai208GiB(87%), tersedia34GiB. Angka project tidak mencakup database/file di luar folder dan isi storage/app/private/livewire-tmp yang tidak dapat dibaca.
- Terbesar:tmp318MiB, vendor146MiB, .git146MiB, node_modules114MiB, storage61MiB, output22MiB, public21MiB, work19MiB, sites956KiB. tmp berisi14worktree terdaftar; preserve-approved-ui-20261029 memiliki4entri perubahan/untracked dan team-pull-20261027 memiliki67, sedangkan12lainnya bersih menurut gitstatus (belum memeriksa ketercakupan commit di branch utama). Ada pula salinan tanpa.git forklift-nav-fix/pdf-overall-fix. Kandidat arsip/bersih:work/sites dan output bila hasil dokumennya tidak dibutuhkan; pembersihan tmp memerlukan penyelamatan pekerjaan/penilaian branch lebih dulu.
- vendor dibutuhkan runtime; node_modules untuk build; storage memuat certbot-runtime44MiB dan sertifikat yang dirujuk konfigurasiHTTPS/renewal sehingga bukan sampah. design-system adalah acuan spesimen terdokumentasi. Pengaturan penyembunyian folder sudah ada di .vscode/settings.json dan Cold Storage.code-workspace. Tidak mengubah aplikasi/data/pengaturan, menjalankan tes/build/deploy, commit atau push; hanya catatan ini.


### 2026-11-20 — Pull dan deploy khusus update Forklift sore
- Sesuai permintaan pemilik, mengambil origin/main dan fast-forward 3d79fa1→6b5e755 (push 17.53 WIB): feedback/banner tunggal, jumlah notifikasi, petunjuk peletakan dan penyesuaian peta PDA. Catatan PROGRESS remote digabung dengan seluruh catatan lokal. Tidak membuat commit atau push baru.
- Build disiapkan di direktori sementara; tiga Blade kandidat lolos kompilasi/lint sebelum dipasang atomik. Deploy hanya 13 sumber/tes Forklift dan dokumentasi; manifest hanya mengganti tiga entry PDA beserta CSS/dependency terkait. Seluruh 975 file sumber lain, semua aset lama dan entry dashboard/admin dipastikan identik dengan snapshot sebelum pull; revisi lokal pengguna tetap utuh.
- Validasi: 45 tes PdaOffline/PdaPutawayOffline dengan 376 assertions dan lima berkas tes JavaScript PDA lulus; lima Blade PDA lolos sintaks, diff-check/build/view:cache lulus. Situs aktif https://151.245.85.180:8100: health/login/worker HTTP200, worker merujuk ketiga bundle baru; delapan aset publik (termasuk CSS admin dan JS dashboard pembanding) HTTP200 dan byte-identik dengan berkas lokal. Tidak menjalankan transaksi/scanner fisik atau mutasi data bisnis.
- Backup sumber, manifest, sidik berkas dan bukti: /tmp/forklift-pull-20261120/.


### 2026-11-20 — Paket commit dan push seluruh revisi pemilik
- Atas instruksi eksplisit pemilik untuk push semua pekerjaan, mengemas 208 file sumber, tes, data simulasi, acuan style/checklist/workspace dan panduan deploy. Tujuh commit aplikasi dipisah menjadi Inbound/Warehouse, Outbound, billing, Master Data/Users, Home/Laporan/aktivitas, simulasi dan komponen bersama; dokumentasi/tooling menjadi commit terakhir. Basis tetap 6b5e755 sehingga update Forklift sore ikut dipertahankan. Tidak memasukkan .env, vendor, node_modules, build publik atau berkas sementara. Pemeriksaan pola private key/token tidak menemukan kecocokan.
- Perbaikan integrasi kecil sebelum commit: import invoice-feedback pada session-recovery dilengkapi ekstensi .js agar dapat di-resolve langsung oleh tes Node; tes pemulihan sesi kemudian lulus. Tidak mengubah perilaku compiled asset live.
- Verifikasi paket: 114 PHP dan 20 JS lolos sintaks; 159 Blade tanpa kegagalan; bash syntax/diff-check dan build terisolasi (311 modul) lulus. Pemeriksaan 31 berkas tes PHP: 371 lulus, 9 gagal/4.531 assertions, durasi286,19detik. Kegagalan: detail invoice OperationalDataStructure (1), OperationalReadiness/ScenarioCoverage (4, default tarif customer divalidasi sebelum rate card fixture tersedia), PricingTypePerCage (4, ekspektasi peringatan BM-KG/notifikasi). Temuan dicatat tanpa memperluas task push menjadi revisi bisnis/fixture.
- Frontend awal 17/19 berkas lulus; kegagalan session-recovery sudah diperbaiki dan pengulangan terarah lulus. Suite asset-foundation masih gagal pada jumlah stylesheet (32 vs29) dan token runtime --wms-label-paper-width; masalah tersebut telah tercatat dari upstream sebelum revisi hari ini. Karena workflow main menjalankan pemeriksaan ini, CI masih berpotensi berhenti pada pemeriksaan aset. Tidak mengklaim seluruh suite lulus.
- Seluruh isi 200 file aplikasi/tes sudah dibandingkan dengan commit dan identik; delapan file dokumentasi/tooling ikut commit terakhir. Push ditujukan ke origin/main tanpa force. Hanya pengemasan Git; tidak menjalankan deploy ulang, migration/seeder atau transaksi produksi. Bukti pemeriksaan/daftar commit: /tmp/coldstorage-push-20261120/.


### 2026-11-20 — Konfirmasi push dan ketercakupan area kerja lama
- GitHub membandingkan commit lokal f19da2bcbde891d2c338269541a18efdb9db7c20 dengan main secara langsung: identical, ahead0/behind0. Folder utama bersih dan diff terhadap origin/main kosong sebelum catatan pemeriksaan ini. Status ahead40 mengacu ke upstream branch codex/live-approved-ui-20261029 yang berbeda dari tujuan push main; tidak menandakan40commit belum masuk main. Tidak mengubah upstream.
- Seluruh HEAD14worktree tmp adalah ancestor origin/main;12worktree bersih. Empat berkas berubah/untracked di preserve-approved-ui-20261029 sudah memiliki isi identik di main atau riwayatnya. Pada team-pull-20261027,62dari67berkas berubah/untracked cocok main/riwayat,5versi berkas tidak ditemukan persis di riwayat main:PROGRESS.md, OperationalDataTable.php, operational-data-links.blade.php, OperationalDataStructureTest.php, inbound-data-filters.blade.php. Ini salinan lokal lama yang berbeda dari sumber terbaru, bukan bukti push utama gagal; pertahankan/arsipkan sebelum menghapus area kerja tersebut.
- Pengambilan Git dibatasi direktori.git baca-saja dan akses jaringan shell; verifikasi remote berhasil melalui koneksiGitHub. Tidak menghapus berkas/worktree, commit/push, mengubah kode/data, build/tes/deploy; hanya mencatat hasil.


### 2026-11-20 — Audit dan bersihkan kode lama dengan acuan aplikasi live
- Sesuai permintaan pemilik, memeriksa konfigurasi Nginx/PHP-FPM terpasang (root public dan chdir project utama), referensi sumber/deploy, symlink dan proses aktif. Tidak ada pemakai tmp/work/sites. HEAD seluruh 14 worktree lama tercakup di origin/main; worktree dihapus melalui Git dengan branch tetap tersedia. Sisa salinan/prototipe tmp serta bahan audit/prototipe work/sites ikut dibersihkan. output (dokumen/PDF), design-system (acuan terdokumentasi), dependensi, storage/sertifikat, route lama dan halaman yang ditemukan otomatis tetap dipertahankan.
- Menghapus 11 Blade tanpa pemanggil: auth/role-portal, components/pda-progress, filament/order-sundries, filament/activity/user-role, filament/invoices/line-service, filament/partials/invoice-preview-lines, outbound-pick-queue, sku-completion-age, dan filament/tables/inbound-order-pagination, operational-data-export, operational-data-print-actions. Router QA tmp/software-closure-qa/router.php ikut dihapus. Komponen document-preview dipertahankan karena terkait JavaScript aktif. Tidak mengubah logika aplikasi, CSS/JS/bundle/manifest.
- Cadangan private mode 0600 dibuat sebelum penghapusan dan setiap file dicocokkan hash dengan sumber: /tmp/coldstorage-cleanup-20261120/obsolete-folders.tar.gz (17.931 file) dan unused-views.tar.gz (11 file), total 99,458,719 byte. Termasuk perubahan lokal/berkas ignored pada salinan lama; symlink dependensi tidak diikuti. Rincian kandidat/penghapusan/snapshot/bukti tersedia di direktori tersebut.
- Verifikasi akhir: 1.044 file sumber/aset yang dipertahankan identik terhadap baseline; hanya 11 kandidat Blade dalam snapshot yang hilang. Blade syntax 148 diperiksa, 0 gagal; diff-check lulus. Tes sebelum/sesudah identik: 11 tes / 290 assertions, 10 lulus dan 1 gagal lama InboundPresentationTest:188 (ekspektasi teks Kembali pada preview). Tidak memperbaiki kegagalan di luar cakupan. Percobaan tes awal terbentur config cache server dan gagal koneksi PostgreSQL; pengulangan memverifikasi APP_ENV=testing, SQLite :memory: serta config/routes/view terpisah sebelum tes.
- HTTP sebelum/sesudah: health/login/worker PDA 200; admin guest tetap menuju login; 27 aset publik byte-identik lokal. Tes memakai render/alur terarah dan GET publik, bukan transaksi pengguna produksi/perangkat scanner. Tanpa migration/seeder/transaksi bisnis produksi, restart, build/deploy aset, commit atau push.
- Project sekitar 859→521 MiB (berkurang sekitar 338 MiB); pengukuran akhir 545,419,264 byte, isi livewire-tmp yang tidak dapat dibaca tetap tidak dihitung. Cadangan di luar project sekitar 94.9 MiB sehingga pengurangan bersih disk lebih kecil daripada pengurangan folder project.


### 2026-11-20 — Hapus design-system lama dan satukan output ke docs
- Sesuai arahan pemilik, menghapus folder root design-system beserta style.css yang tidak dipakai runtime; memperbarui DESIGN.md/DESIGN_SYSTEM.md agar menunjuk tokens.css dan silverline.css aplikasi aktif. Salinan CSS lama tersedia di Git dan /tmp/coldstorage-cleanup-20261120/design-system-style.css.
- Memindahkan Matriks Audit Revisi 27 Okt 2026.md ke docs/revisions di sebelah PDF revisi yang sudah ada. Kedua PDF sumber identik SHA-256 099627df0a30120f3326a2d73fc4f476449366975aba32db5c9ed169d7bf45ed sehingga salinan duplikat output dihapus; PDF canonical tetap byte-identik. Tautan PDF pada matriks dan tautan matriks di handover diperbarui. Bahan audit anggaran, denah WiFi, rekomendasi perangkat serta prototipe beserta aset/metadata dipindah utuh ke docs/output; folder root output hilang.
- Empat helper pembuat dokumen menurunkan lokasi dari __file__, sehingga gambar/PDF pendukung tetap ditemukan setelah pindah; helper tidak dijalankan dan PDF tidak dibuat ulang. Aturan ignore output lokal mengikuti lokasi baru /docs/output/ agar prototipe dengan repository tertanam tidak terikut sebagai submodule. Matriks di docs/revisions terlihat sebagai dokumen baru Git. Menghapus aturan Explorer output yang sudah tidak relevan pada workspace/settings lokal.
- Pemeriksaan: seluruh 175 file asal terpetakan ke tujuan, 170 konten identik (termasuk semua PDF/gambar/metadata), 5 perubahan hanya lokasi helper dan tautan PDF matriks. Sintaks 4 helper dan 2 JSON pengaturan valid; tautan baru/asset pendukung ada, diff-check lulus, prototipe tetap bersih. Seluruh 1.044 file sumber/aset aktif identik terhadap snapshot sebelumnya. Tidak mengulang tes aplikasi/build/deploy untuk perubahan dokumentasi/folder; tidak mengubah data produksi, commit atau push. Bukti: /tmp/coldstorage-cleanup-20261120/documentation-move-verification.json.


### 2026-11-20 — Rapikan file root dan pertahankan konfigurasi aplikasi live
- Atas arahan pemilik dari screenshot, memeriksa pemanggil file root, konfigurasi Composer/npm/Vite/PHPUnit serta workflow deploy. File yang diperlukan aplikasi/build/test/editor tetap di root: .env/.env.example, artisan, composer.json/lock, package.json/lock, phpunit.xml, vite.config.js, .editorconfig, .gitattributes/.gitignore dan workspace. AGENTS.md/CLAUDE.md/RULES.md/PROGRESS.md/README.md dipertahankan sebagai pintu masuk panduan dan status.
- Memindahkan 13 dokumen: prd/system-flow/PRODUCT ke docs/product; DESIGN/DESIGN_SYSTEM/Style Format ke docs/design; panduan Developer A/B dan pembagian-tugas ke docs/development; Checklist Audit ke docs/audits; test-billing/test-dev-a ke docs/testing; Review 18 Nov.pdf ke docs/revisions. File dipertahankan, PDF byte-identik. Referensi dokumen aktif, tautan relatif, navigasi README dan konfigurasi tampilan Explorer diperbarui; catatan historis PROGRESS tetap utuh.
- Menghapus hanya .phpunit.result.cache yang dapat dibuat ulang dan label-reference-mockup.html lama yang tidak memiliki pemanggil aplikasi/build/test. Cadangan seluruh file asal yang dipindah/dihapus tersedia di /tmp/coldstorage-cleanup-20261120/root-files/. Root berkurang 33→18 file.
- Verifikasi: 13 dokumen ada di tujuan; 28 tautan lokal valid; dua JSON workspace/settings valid; diff-check lulus. Hash 12 file konfigurasi/root penting dan seluruh 1.044 file sumber/aset runtime identik. HTTP health/login/worker PDA 200; admin guest tetap menuju login; 27 aset publik cocok byte lokal. Perubahan sebatas dokumentasi/cache/mockup; tanpa tes bisnis ulang, build, migration, transaksi produksi, restart/deploy aset, commit atau push. Bukti verifikasi dan rencana pemetaan: /tmp/coldstorage-cleanup-20261120/root-files/verification.json dan plan.json.


### 2026-11-20 — Audit kesesuaian paket client 18 Nov 26
- Membaca seluruh 5 berkas (Addendum1/2, add on BM/rak, workbook13sheet dan labelP00251); laporan rinci: docs/audits/Audit Kesesuaian Revisi Client 18 Nov 2026.md. Ketentuan terbaru diprioritaskan; brief15halaman di luar paket tidak diklaim telah diaudit ulang. Tidak memperbaiki kode atau mengubah data live.
- 292tes backend/1.983assertions dan4berkasJS terkait lulus padaSQLite memory dengan konfigurasi/views terisolasi. Probe966baris lokasi berhasil; probeimporaset membuktikan kode digenerate ulang/tare tidak terbawa. Probe partial: stok100kg/10dus, ambil9dus, sisa12kg(+20% terhadap sisa proporsional) diterima tanpa alasan karena guard memakai beratkeluar. ProbeST-PLT tarifilustrasi300rb, masuk15Nov, invoiceDesember setelahNovember=310rb(31hari), berbeda rumusan bulankalenderExcel; memerlukan keputusan aturan.
- BacaPostgreSQL REPEATABLE READ/READ ONLY lalurollback:205lokasilantai vs966Excel; dengan nomor denah diasumsikan sama201kodecocok/765belumada/4ekstra/120bedaatribut. Ambanglotbesarkosong, aturan kamarhanya6/7/8;18dari24pelanggan belumkelasspeed,6arrival_window;2pelangganbertarifBM,31tarifin/outnol.413siklus/413receiptunik;451aset/1tareindividual;6dari8jenispaletbelumprefixbaru. Report membedakan showcase/pemetaanfisik/konfigurasi dari bug.
- Fieldemailtagihan/termin/PPh/Coretax,tarifberlaku,massasimpanproduk dan kompatibilitasimpor belumlengkap. Definisijadwaltersedia tetapi pemicuschedulerWMSlokal tidakditemukan. Labelcontohexpired sesuaiDBdanHold. Health/login/worker200,27asetpublikidentik;1.038fileruntimeidentikbaseline. Tanpadeploy/build/migrasiDBproduksi/commit/push. Bukti:/tmp/coldstorage-revision-audit-20261120/.


### 2026-11-20 — Uji end to end stok, invoice, dan impor
- Sesuai permintaan pemilik, menjalankan tiga alur browser Chrome/Laravel aktual pada salinan lokal: inbound100kg/10dus→putaway→outboundpenuh→muat (saldo0/lokasikosong), draftinvoiceOktober→PDF2halaman, serta CSVaset3baris→worker→2valid/1ditolak. Database/akun/unggahan/antrean terisolasi; 633 sumber runtime cocok live dan tetap identik setelahnya.
- Delapan skenario bisnis dirinci di docs/audits/Laporan E2E 20 Nov 2026.md. Tambahan3tesintegrasi perjalanan/46assertions dan5tesimporter/12assertions lulus. Mencakup partial40+60kg, kilogram30.25+69.75, selisihsisa20%wajibalasan, retrytanpaduplikasi, penagihantertahansebelummuat, diskon/snapshot/PPhinformasi. PDFsubtotal100000/PPN11000/PPh2000/total111000; tarifBMfixturekosong memunculkanperingatan yangdicatat.
- Temuan: satuobservasi simpanoutboundterlalucepat menampilkanvalidasijumlahkosong (berhasilsetelahpembaruanformselesai); tautanlangsunginvoice?action=generate berulangmemunculkangalatJS/tabledanpopupgagalterbuka, sedangkanhalamannormal+tombolInvoice berhasil. Tidakmemperbaikikode. BatasSQLite/desktopSupervisor/perangkatfisik/offline/penjadwalan/Coretaxsertaaturanclienttertunda dijelaskanlaporan.
- Bukti /tmp/coldstorage-e2e-20261120/. Health/login/workerPDAlive200. Tanpatransaksiproduksi/build/deploy/migration/seeder/commit/push; perubahanrepositorytaskini hanyalaporan dancatatanini.


### 2026-11-21 — Perbaikan simpan cepat outbound dan bookmark invoice
- Mereproduksi simpan segera setelah mengetik jumlah: debounce eksplisit menunda state lokal sehingga request save tidak membawa qty terbaru. OutboundWork memakai live bawaan agar state langsung diperbarui, sedangkan request preview tetap memiliki debounce bawaan. Browser klik cepat dan Enter berhasil menyimpan jumlah terbaru.
- ListInvoices menyiapkan action generate dari bookmark sebelum render, lalu memakai pembuka modal existing setelah komponen siap. Konteks customer/bulan dipertahankan; batal tidak membuka ulang popup; tombol biasa dan bookmark edit existing tetap bekerja. Browser dengan pemuatan tabel ditunda 1,2 detik lulus tanpa galat JavaScript.
- Dua tes bookmark baru terbukti gagal sebelum perubahan dan lulus sesudahnya. Total 45 tes / 332 assertions lulus (InvoiceGenerateLayar, OutboundDispatch, RecordDrawerNavigation); lint PHP, Pint, Blade pembuka popup, dan diff-check lulus. Laporan E2E 20 Nov diperbarui dengan hasil tindak lanjut.
- Memasang secara atomik hanya 2 PHP aplikasi dan 1 berkas tes setelah memeriksa sumber belum berubah. Runtime lain identik; tidak mengubah data produksi, rumus billing, aset frontend atau menjalankan build/migration/commit/push. Health/login/worker PDA live 200 dan invoice tanpa sesi menuju login. Bukti/cadangan: /tmp/coldstorage-e2e-fixes-20261121/.

### 2026-11-21 — Pengujian semua role termasuk Forklift Kamar/Dock
- Menguji empat role dengan lima akun browser terpisah: Supervisor, Admin, Forklift Kamar, Forklift Dock, Gate/Security. 45/45 akses URL sesuai; 250 tes PHP/1.368 assertions dan 5 berkas JS PDA lulus. Laporan: docs/audits/Laporan Pengujian Semua Role 21 Nov 2026.md.
- Browser lintas role: Admin inbound100kg/10dus→Forklift peletakan offline/reload/sinkron→pindah lokasi→Admin outbound→Kamar menyiapkan tanpa mengurangi stok→Dock antrean saat koneksi putus/reload/sinkron→OUT0kg/0dus dengan tepat1movement. Barcode salah ditolak. Gate melihat0/1→1/1 cage dan hanya memantau; akses invoice ditolak. Admin membuat draft/PDF tanpa kewenangan terbit; Supervisor review/terbit/PDF berhasil, total116550 dan PPh2100 hanya informasi.
- Kendala harness alamat aset disamakan dengan service worker live sebelum hasil offline dinilai; assertion nama kolom/sinkron otomatis disesuaikan. Tidak ditemukan bug aplikasi baru pada skenario akhir. Data/tarif sintetis; batas SQLite, perangkat fisik, beban, serta aturan/master client tertunda dijelaskan di laporan. Bukti: /tmp/coldstorage-roles-20261121/.
- 633 sumber runtime identik baseline dan salinan uji; manifest frontend cocok. Database/akun/sesi/transaksi terisolasi, tanpa perubahan kode atau data produksi, deploy/build/migrasi produksi/commit/push. Perubahan repository task ini hanya laporan dan catatan ini.

### 2026-11-21 — Persiapan commit dan push atas permintaan pemilik
- Menggabungkan hasil perapian repository, revisi client, perbaikan outbound/invoice, dan laporan pengujian yang sebelumnya belum di-commit. Tujuan push adalah branch aktif codex/live-approved-ui-20261029 pada origin; main tidak diubah dan workflow deploy khusus main tidak dipicu.
- Fetch origin selesai tanpa divergensi; HEAD sebelum commit sama dengan origin/main. Sumber runtime masih identik dengan baseline pengujian semua role (633 berkas); tidak mengulang transaksi/test yang sudah lulus. Berkas .env, dependensi, artefak uji sementara, output lokal, dan PDF tetap mengikuti aturan ignore.


### 2026-11-22 — Tinjauan awal feedback handover 21–22 November
- Membaca PDF Hasil Uji WMS Cold Storage (8 halaman) dan mencocokkan aturan serta catatan pengujian proyek. Tiga penghambat yang dilaporkan: peletakan, login/pelepasan kunci PDA, dan PPN INV-261120-0003. Memisahkan sembilan temuan tambahan, pengujian bentrok dua PDA, perubahan alur tare, serta keputusan tarif/billing yang masih menunggu Kent.
- Pemeriksaan sumber terbatas: PdaDeviceService memang menolak login ketika identitas PDA berbeda atau klaim lama tersebar di beberapa perangkat; form invoice masih mengizinkan nominal PPN manual pada Draft ketika otomatis dimatikan. Ini mendukung arah investigasi, belum membuktikan penyebab kasus demo atau kondisi invoice tersebut. Uji internal terisolasi sebelumnya tidak mencakup seluruh kondisi data/sesi demo dalam feedback.
- Belum mereproduksi transaksi atau memeriksa database demo; tanpa perubahan kode/data, reset PIN, penghapusan data uji, pengujian ulang, deploy, commit atau push. Usulan dalam lampiran diperlakukan sebagai bahan review, bukan instruksi pelaksanaan.


### 2026-11-22 — Perbaikan peletakan dari feedback handover (poin 1)
- Pemeriksaan PostgreSQL dalam transaksi READ ONLY: akun demo `forklift` tanpa zona tidak berhak peletakan setelah akun Kamar/Dock aktif, sehingga menerima 0 tugas; `arif.kamar` dan `yusuf.kamar` menerima 31 tugas (29 PENDING dan 2 pengembalian partial). P00221/R00000709 dan P00225/R00000710 masih PENDING dengan tujuan 5-A17. Tidak mengubah zona akun, PIN, kunci atau transaksi demo.
- Snapshot PDA menyertakan kewenangan peletakan; layar membedakan akun tanpa zona/Dock, data belum dimuat, dan antrean benar-benar kosong. Akun tanpa zona diarahkan memakai Forklift Kamar atau meminta Supervisor mengatur zona melalui Users. Izin server tetap berlaku, termasuk kompatibilitas akun lama ketika belum ada pembagian zona.
- Scan supervisor dan pilihan dari antrean memakai penanganan validasi yang sama. ValidationException kini tampil sebagai pesan scanner dan mengakhiri status menunggu; input kosong/scan tambahan pada tahap konfirmasi mendapat penjelasan. Gejala persis scan diam pada laporan belum berhasil direproduksi: kode dan receipt dua cage demo maju ke konfirmasi pada pemeriksaan baca-saja; pengujian browser sintetis juga berhasil sebelum perbaikan. Tidak mengklaim akar penyebab insiden itu telah terbukti.
- Validasi kandidat: 65 tes PHP/346 assertions lulus (ScanPutaway, PdaPutawayOffline, PilihLokasiPutaway, PutawayPresentation, ZonedForklift); 65 tes JS dalam 5 berkas PDA lulus. Empat tes regresi PHP dan dua JS gagal pada sumber awal lalu lulus setelah perbaikan. Pint/lint PHP, build, diff-check dan kompilasi/lint 148 Blade lulus.
- Browser Chrome pada salinan SQLite: inbound melalui InboundIntakeService menghasilkan 4 cage; Supervisor memindai via Lanjut/Enter/receipt, menolak kode cage/lokasi salah dan scan ulang, lalu menyimpan 2 cage. Forklift Kamar menyelesaikan 1 cage offline (antrean tetap ada setelah reload, server masih PENDING), sinkronisasi otomatis menjadi STORED tepat 1 event, lalu 1 cage online. Keempat cage STORED di lokasi benar, saldo tetap 100kg/10dus; tidak ada galat JS pada skenario akhir. Akun tanpa zona menampilkan penjelasan. Penyesuaian harness: tautan hash perlu reload untuk akun tanpa menu, serta menunggu sinkronisasi otomatis alih-alih menekan tombol sinkron yang sudah nonaktif; ikatan akun sintetis dibersihkan hanya pada database uji setelah tidak ada klaim. Scanner fisik belum diuji.
- Deploy atomik 3 sumber dan 3 berkas tes; manifest hanya mengganti 3 entry PDA beserta bundlenya, 615 berkas runtime/aset baseline lainnya identik. Cadangan dan bukti: /tmp/coldstorage-putaway-20261122/. Health/login/worker publik HTTP200; worker merujuk bundle baru dan keenam aset terkait byte-identik dengan lokal. Tidak ada migration, perubahan data bisnis, reset akun, atau perbaikan poin 2–10.
- Pemeriksaan persetujuan otomatis menolak usulan membuat sesi Supervisor sementara untuk browser demo karena melewati login biasa; tindakan tidak dijalankan/tidak dicoba lewat cara lain. Pengganti: uji browser dengan login normal akun sintetis terisolasi, pemeriksaan data demo baca-saja, dan pemeriksaan publik setelah deploy.
- Commit/push diminta pemilik; tujuan branch aktif codex/live-approved-ui-20261029, sebelum commit identik dengan remote (ahead0/behind0). Main tidak diubah.

### 2026-11-22 — Login ulang dan pelepasan kunci PDA (feedback poin 2)
- Login membaca ID PDA yang sudah tersimpan di IndexedDB secara baca-saja sebelum validasi ikatan perangkat, dengan cookie sebagai fallback. Password/PIN, rate limit, status akun dan penolakan perangkat lain tetap berlaku. Pembacaan tidak membuat identitas pengganti, tidak menyentuh antrean dan berhenti dengan aman bila penyimpanan tidak tersedia.
- Form detail outbound dipisahkan dari tindakan tugas; tombol simpan tetap terhubung ke form utama. Dialog kini memakai tombol “Lepaskan kunci”, memeriksa klaim yang dibuka agar tidak mencabut klaim pengganti, serta menampilkan kegagalan pada dialog/notifikasi tanpa label “Outbound belum tersimpan”. Browser membuktikan pelepasan tidak mengirim metode save dan draft pengiriman tetap utuh; tombol simpan utama serta Enter tetap menyimpan.
- Pick lama yang sudah diambil dan menunggu rekonsiliasi Admin tidak lagi dihitung sebagai pekerjaan PDA aktif. Klaim pengambilan yang belum selesai, putaway, dan partial Kamar/Dock yang sudah ditimbang tetapi belum dimuat tetap menahan penggantian perangkat. Rekonsiliasi/waktu keluar tidak ditandai selesai otomatis. Supervisor dapat melepas kunci rekonsiliasi tanpa mengubah transaksi/stok; pemilik, ID/hash dan bukti hasil yang sudah diterima dipertahankan agar retry memperoleh konfirmasi tanpa pengurangan ganda. Alasan serta pemilik kunci lama diaudit.
- Tiga regresi gagal pada kode awal lalu lulus setelah perbaikan. Pemeriksaan terkait: 164 tes PHP/1.218 assertions, 26 tes JS, Pint, build dan kompilasi/lint 148 Blade lulus; setelah penyesuaian akhir, 3 regresi terkait/27 assertions dan pemeriksaan Blade diulang lulus. Tes mencakup PIN/password, perangkat lain, stale dialog, logout, tugas zoned, offline, stok dan pembatasan role.
- Chrome pada SQLite terisolasi: antrean dibuat lewat layar operator saat offline, tetap ada setelah reload, login ulang berhasil setelah seluruh cookie dihapus dengan ID antrean utuh. Simulasi respons konfirmasi hilang: hasil diterima server, Supervisor melepas kunci, retry membersihkan antrean dengan tepat 1 movement 100kg/10dus. Skenario kedua: kunci dicabut sebelum sinkronisasi, kiriman ditolak dengan pesan Supervisor dan tetap ada setelah reload; stok tetap 100kg/10dus tanpa movement. Tidak ada galat JavaScript pada skenario akhir. Pengujian menemukan dan memperbaiki benturan x-data form login serta penggunaan atribut form-id pada tombol Filament sebelum deploy; penyesuaian locator/harness tidak dianggap kegagalan bisnis.
- Deploy atomik per berkas: 9 sumber + 4 berkas tes, satu entry manifest/bundle role-login; 612 berkas runtime/aset baseline lainnya identik. Halaman login publik sudah merender helper/bundle baru; health, login, worker PDA dan aset HTTP200, isi aset cocok lokal. Tanpa migration, reset akun/PIN, perubahan transaksi/data produksi, atau penghapusan antrean. Browser memakai akun sintetis dan login normal; PDA/scanner fisik belum diuji. Bukti/cadangan: /tmp/coldstorage-pda-locks-20261122/.
- Commit/push diminta pemilik mengikuti langkah sebelumnya; tujuan branch aktif codex/live-approved-ui-20261029, bukan main.

### 2026-11-22 — PPN otomatis dan koreksi invoice demo (feedback poin 3)
- Pemeriksaan PostgreSQL baca-saja menemukan INV-261120-0003 (id102) berstatus Terbit, subtotal Rp1.830.000, diskon Rp10.000, PPN manual Rp50.000, total Rp1.870.000. Sumber angka tepat ditemukan pada kasus keenam ScenarioCoverageSeeder: ppn_auto=false dan ppn=50000; bukan kesalahan rumus otomatis atau bukti input manual operator. Kasus demo tersebut kini menggunakan perhitungan otomatis; seeder tidak dijalankan ulang di produksi.
- Draft memakai satu perhitungan server dengan snapshot tarif/faktor invoice; kiriman nominal PPN, total, mode manual atau penggantian snapshot diabaikan/dikoreksi. Rumus yang disepakati: basis subtotal setelah diskon, DPP dibulatkan dari 11/12 × basis, lalu PPN dibulatkan dari 12% × DPP. Form cepat dan halaman edit menghapus mode manual. Guard penerbitan menolak Draft lama yang masih manual; menyimpan Draft menghitung ulang. Perubahan tanggal saja pada Terbit/Lunas mempertahankan nominal historis.
- Membuka kembali invoice tetap khusus Supervisor, sekarang wajib alasan; perubahan status serta nilai sebelum/sesudah tampil di Log Aktivitas. Pratinjau pembukaan kembali memperlihatkan hasil otomatis sebelum disimpan. Pembatasan role, pemeriksaan revisi form dan kunci pelanggan/invoice tetap berlaku; callback diskon membaca ulang status di bawah kunci agar form lama tidak mengubah invoice yang sudah Terbit.
- Pemilik mengonfirmasi “Masih demo internal, koreksi ke Draft”. Koreksi produksi terbatas id102 dijalankan dalam transaksi setelah mencocokkan seluruh row/baris dengan cadangan: Draft, ppn_auto=true, DPP Rp1.668.333, PPN Rp200.200, total Rp2.020.200. Seluruh baris, diskon, snapshot tarif, tanggal, identitas serta seluruh invoice lain identik. Tidak diterbitkan ulang. Log4038 (hitung PPN) dan4039 (status/alasan, Terbit→Draft, sebelum/sesudah) memakai actor system secara jujur, tanpa menyamar sebagai akun Supervisor. Pembacaan terpisah setelah commit transaksi memverifikasi nilai dan kedua audit tersimpan.
- Dua regresi inti gagal pada kode awal lalu lulus setelah perbaikan. Hasil gabungan pengujian billing/PPN: 290 kasus berbeda, 286 lulus, 4 gagal yang juga direproduksi pada kode awal: format tanggal LaporanPiutangTest, tombol detail cage OperationalDataStructureTest, dan 2 kasus ScenarioCoverageSeederTest akibat tarif storage fixture yang tidak tersedia. Tidak memperbaiki empat kegagalan lama di luar cakupan. Pemeriksaan terfokus terakhir 92 tes/838 assertions lulus; pemeriksaan PPN/audit terakhir 46 tes/254 assertions lulus (ada overlap). Fixture akses/presentasi yang bukan pengujian pajak kini memakai tarif nol eksplisit; tes data korup tetap menyuntik lewat DB agar guard penerbitan tetap diuji. Lint18 PHP, Pint8 sumber dan git diff --check lulus.
- Browser Chrome dengan login normal akun sintetis pada SQLite terisolasi: Admin tidak dapat membuka kembali; batal mempertahankan nilai lama; simpan Draft menghitung Rp200.200; Supervisor harus mengisi alasan; audit dan PDF memuat DPP/PPN/total yang tepat; penerbitan ulang setelah tinjau berhasil pada salinan uji; invoice Lunas pembanding tetap Rp50.000. Tidak ada galat JavaScript pada skenario akhir. Pengujian browser tidak mengubah akun/data produksi.
- Deploy atomik18 berkas (8 sumber termasuk seeder, 10 tes); 616 berkas runtime/aset baseline lain identik. Tanpa migration atau build aset karena tidak ada perubahan Blade/JS/CSS. Health, login dan worker publik HTTP200; URL invoice admin mengarah ke login tanpa sesi. Pemeriksaan awal salah memakai URL tanpa /admin menghasilkan404; URL sesuai route telah diverifikasi. Bukti, backup sumber/data dan hasil pengujian privat: /tmp/coldstorage-ppn-20261122/.
- Commit/push diotorisasi pemilik melalui instruksi melanjutkan dengan cara sebelumnya; tujuan branch aktif codex/live-approved-ui-20261029.

### 2026-11-22 — Temuan prioritas tinggi: daftar PDA dan Users (feedback poin 4)
- Cakupan disepakati hanya dua temuan tinggi. Pemeriksaan produksi READ ONLY: D-0045/pick40 pada CS-OUT-0082 sudah gate-out dan tidak masuk snapshot; yang masih tampil adalah pick113 untuk CS-OUT-0084 (5 dus) yang belum dikerjakan. D-0153 memiliki pick112/CS-OUT-0266 (8 dus) dan pick114/CS-OUT-0268 (5 dus), keduanya aktif dan berbeda. Tidak ada ID tugas ganda dalam snapshot empat akun Forklift. Tidak menghapus order/pick sah atau mengubah stok untuk menyembunyikan cage yang sama.
- Kartu, ringkasan utama dan tugas berikutnya PDA sekarang menunjukkan nomor order; daftar menjelaskan bahwa cage yang sama dapat melayani order berbeda. Duplikat ID pick disaring di tampilan, sementara tugas berbeda pada cage yang sama tetap muncul. Daftar diambil ulang saat masuk kembali ke panel tugas/home/putaway ketika aman, ditambah tombol Perbarui daftar tugas; guard form aktif, offline, sesi dan proses berjalan tetap berlaku. Event antrean tidak dihapus oleh refresh atau penyaringan daftar.
- Tab Pengaturan/Users memakai navigasi halaman biasa sehingga tidak bergantung pada keadaan navigasi Livewire halaman sebelumnya. Alur normal tab→Users→Edit User ternyata berhasil pada kode awal, termasuk empat putaran simpan nama/password/PIN; tidak mengklaim penyebab persis insiden handover terbukti. Kegagalan 503 saat membuka Edit User berhasil direproduksi tanpa pesan terlihat; kini kegagalan koneksi/500/503 menampilkan pesan di atas tabel dan mengarahkan klik Edit User lagi. Percobaan ulang baca berhasil, pesan hilang setelah sukses, dan penyimpanan tidak diputar ulang otomatis. Akses Users tetap khusus Supervisor.
- Pengujian: 85 tes PHP/680 assertions lulus (PDA offline, zoned, klaim/perangkat, kendala, Users dan pembatasan Admin); 82 tes JS lulus (27 offline,17 kartu/putaway,38 pemulihan sesi). Lima regresi JS gagal pada sumber awal dan lulus setelah perbaikan: penyaringan ID, identitas order, serta tiga status kegagalan buka Edit User. Lint JS/PHP, Pint, build, diff-check dan kompilasi/lint148 Blade lulus. Percobaan awal atribut Blade bersyarat terdeteksi gagal sebelum deploy, diganti parameter spa-mode bawaan Filament lalu seluruh85 tes PHP lulus; harness browser disesuaikan dengan role tab/tombol dan dependensi fixture baseline yang benar.
- Chrome desktop: navigasi Pengaturan↔Users berulang, Edit User dan simpan nama/password/PIN berhasil; 503 buatan membuktikan pesan terlihat dan klik ulang membuka form. Chrome390px: snapshot sengaja berisi ID berulang, dua order pada satu cage tetap menjadi tepat dua kartu; penyelesaian order pertama melalui PartialPickService/GateOutService membuatnya hilang saat kembali ke daftar dalam <5detik, order kedua tetap ada. Order kedua dicatat offline melalui form, antrean/event tetap identik setelah reload, tugas antrean tidak muncul ulang, lalu sinkronisasi menghapus hanya event terkonfirmasi. Saldo akhir27dus/270kg, tepat2 movement OUT total13dus/130kg; tidak ada galat JS pada skenario akhir. Semua browser memakai login normal akun sintetis/SQLite terisolasi; tidak mengubah akun, password/PIN, tugas atau data produksi.
- Deploy atomik6 sumber +5 tes, empat entry manifest (PDA offline/workspace/putaway dan session-recovery),616 berkas runtime/aset lainnya identik. Health/login/workerHTTP200; Users tanpa sesi diarahkan login;7 aset terkait byte-identik dengan lokal dan worker merujuk bundle PDA baru. Tanpa migration, reset kunci/antrean atau pengerjaan temuan sedang/rendah. Bukti/cadangan privat: /tmp/coldstorage-high-20261122/. Commit/push diminta pemilik dengan cara sebelumnya ke branch codex/live-approved-ui-20261029.

### 2026-11-22 — Tindak lanjut handover: empat temuan prioritas sedang
- Jenis Tarif: 27 baris live menjadi 11 jenis katalog aktif + 16 alias arsip. `pricing:normalize-catalog` menyediakan pratinjau, menolak aturan alias yang berbeda, memberi kode ST-PLT/ST-KGD/ST-KGM/IN-PLT/OUT-PLT/PLUG/OT/BM-KG dan mencatat audit; pengulangan tidak menambah perubahan. Jenis khusus lain tetap tersedia. Filter Aktif/Arsip/Semua; tarif baru hanya memilih jenis aktif, tarif/perjanjian existing tetap memakai ID lama. Tidak menggabungkan FK atau mengubah ledger penagihan. Rak, harga sundries dan keputusan billing yang masih menunggu Kent tidak ditebak.
- Plug In/Overtime: tabel dan formulir menampilkan durasi jam per truk/order; penyimpanan model menegakkan Hour/transaction. Uji 2,5 jam × Rp20.000 tetap Rp50.000 sebelum/sesudah pengarsipan, dengan satu baris penagihan meskipun generate diulang.
- Koreksi Keluar Transaksi Lama: jalur konfirmasi waktu sekarang kini memiliki alasan wajib 5–1.000 karakter, dipangkas whitespace dan divalidasi server. Alasan tersimpan pada pick bersama pelaku, waktu keluar, waktu pencatatan dan log aktivitas. Jalur tanggal aktual tetap wajib alasan; konfirmasi ganda tidak menggandakan audit. Browser membuktikan alasan kosong ditolak lalu koreksi sintetis berhasil disimpan.
- Kode lokasi/aset: pemeriksaan baca-saja membuktikan seluruh 205 lokasi live sudah memakai petak blok baru, sedangkan kode koordinat lama berada sebagai alias scan. Workbook Kent 18 Nov secara eksplisit mempertahankan nomor aset lama; 197 kode aset lama dan 254 kode P tidak diganti massal. Uji generator C/P, nomor penerimaan, impor identitas dan perlindungan aset aktif lulus. Pemetaan fisik/master final tetap mengikuti keputusan menunggu data Kent yang sudah dicatat sebelumnya.
- Beranda/Peta: selisih131/129 berasal dari2lokasi terisi di kamar skematis7–8. Peta kini menampilkan total seluruh gudang dari `Location::occupancySummary()` yang juga dipakai Beranda, terpisah dari jumlah area tampilan. Snapshot live131terisi/192lokasi aktif;13lokasi diblokir terpisah. Uji pergantian area dan pembaruan ringkasan tanpa perubahan data petak lulus, tampilan390px tanpa overflow.
- Validasi:142tesPHP/764assertions,15tesJS,148Blade tanpa kegagalan, build/Pint/diff-check lulus. Browser desktop/ponsel melalui login normal pada SQLite terisolasi: katalog11aktif, popup Hour, alasan koreksi, total seluruh gudang/area, tanpa errorJS. Tidak membuat transaksi uji atau sesi Supervisor produksi.
- Deploy atomik17berkas sumber, migration arsip, dan satu entrymanifest room-map;617berkas runtime sebelumnya dipertahankan. Pengarsipan live24perubahan tercatat audit (8kode utama+16arsip), fingerprint12tabel termasuk92tarif/65invoice/827baris invoice/416siklus/451aset/205lokasi identik sebelum–sesudah. Health/login dan aset publik200, halaman terlindungi mengarah ke login, byte bundle publik cocok hasil deploy. Backup/bukti privat:/tmp/coldstorage-medium-20261122. Commit/push mengikuti permintaan melanjutkan dengan proses sebelumnya.

### 2026-11-22 — Temuan rendah: peta 2D dan pesan alasan berat
- Peta selalu dibuka dalam 2D; tombol 3D tetap tersedia dan pustaka 3D baru dimuat saat dipilih. Status tombol awal sesuai mode tampilan.
- Pesan validasi alasan selisih berat dibersihkan saat alasan sudah valid atau berat/jumlah dus kembali dalam toleransi. Alasan kosong/terlalu pendek/panjang tetap ditolak bila diperlukan; kesalahan field lain tetap ditampilkan. Perubahan input tidak menyimpan stok, validasi akhir tetap berlaku.
- Validasi: 19 tes PHP/172 assertions (berat dan label), 23 tes JS (peta dan cetak), 148 Blade, Pint dan build lulus. Chrome melalui login normal pada QA SQLite yang sudah tersedia: awal/reload 2D, 3D manual berhasil, pesan hilang setelah alasan/berat/dus diperbaiki, tanpa error JS. Pengujian browser hanya memakai data sintetis; penyesuaian locator pesan ganda dan salinan terjemahan QA diselesaikan sebelum hasil akhir.
- Deploy atomik 5 berkas sumber/tes dan satu entry manifest room-map; 636 berkas runtime baseline lain identik. Cache tampilan diperbarui; health/login/aset HTTP200, bundle publik byte-identik, halaman terlindungi mengarah ke login. Tanpa migration atau perubahan data produksi. Bukti/cadangan privat: /tmp/coldstorage-low-20261122/. Commit/push mengikuti otorisasi proses sebelumnya ke codex/live-approved-ui-20261029.
- Cetak tanpa dialog DITUNDA atas permintaan pemilik karena perangkat belum diketahui. Tidak menerbitkan perubahan launcher/paket cetak. Sebelum uji fisik perlu versi Windows, merek/model printer, koneksi USB/jaringan dan ukuran label; cetak fisik belum diuji.

### 2026-11-23 — Uji ulang tiga masalah kritis pada demo asli (uji 22 November, 23.41–23.58 WIB)
- Login normal Admin, Supervisor dan arif.kamar di demo versi d608086; kredensial demo yang tersedia diverifikasi tanpa reset, pembuatan sesi lewat server atau penyamaran akun. Browser Chrome desktop/390px; input ketik/Enter, bukan scanner fisik.
- P00221/R00000709 berhasil melalui Konfirmasi Peletakan Admin (kode+Lanjut, receipt+Enter, lokasi5-A17); barcode salah dan ulang peletakan mendapat alasan. P00225/R00000710 terlihat di PDA, persiapan offline ditolak422 karena P00211/pick410/OUT-261120-0029 masih memiliki pengambilan di5-A17. Jalur resmi PDA online berhasil. Keduanya STORED level2/3, tetap500kg/50dus dan300kg/30dus; audit4067/4074. Offline tujuan awal belum dinyatakan lulus. Riwayat PDA sempat menampilkan pesan “Belum ada respons server”; hasil tersimpan diverifikasi terpisah, penyebab pesan belum dipastikan.
- Login PIN dengan IndexedDB identitas fc7ecf16 dipertahankan dan tanpa cookie autentikasi berhasil; antrean kosong tetap utuh, browser lain ditolak dengan penjelasan. Simulasi sesi kosong, bukan menunggu timeout alami. A-0002/pick2 dan D-0045/pick40 sudah keluar sebelum retest: tidak dihitung pekerjaan PDA aktif, tombol lepas disembunyikan; simulasi aksi tampilan lama memberi “Tugas sudah keluar” tanpa memanggil save outbound. D-0045/pick113/CS-OUT-0084 disiapkan lalu dilepas Supervisor (audit4073); dialog sukses, draft pengiriman tidak tersimpan, tugas tersedia kembali setelah reload. Tidak merekonstruksi status rekonsiliasi lama atau membuat antrean offline berisi pada putaran demo ini.
- INV-261120-0003 tetapDraft: subtotal1.830.000-diskon10.000, DPP1.668.333, PPN200.200, total2.020.200. Form tanpa PPN manual dan PDF demo cocok; audit4038/4039 tetap tersedia. PDF dua invoice pembanding juga dapat diunduh. Invoice tidak disimpan/diterbitkan ulang.
- Perbandingan fingerprint sebelum/sesudah: seluruh outbound_orders, stock_movements, putaway_events, invoices dan invoice_lines identik; hanya cage746/747, timestamp cage92 dari persiapan otomatis yang dibatalkan, dan metadata klaim pick113 berubah. Saldo A-0002/D-0045 tetap160kg/15dus dan130kg/32dus. Arif logout, binding lepas,0klaim/0antrean; tugas D-0072 akun forklift lama tetap utuh. Beberapa retry harness akibat locator tersembunyi/ganda, cookie dihapus saat request berjalan, penyesuaian URLPDF sesuai tautan demo, navigasi hash serta perpindahan otomatis ke tugas berikutnya dicatat privat; hasil akhir di atas diverifikasi terpisah.
- Laporan6halaman PDF, HTML, screenshot asli, PDF invoice dan JSON terverifikasi + SHA256 dalam paketZIP: docs/output/handover-retest-20261122/ (artefak lokal sesuai ignore). Bukti kerja privat: /tmp/coldstorage-retest-20261122/. Tidak ada perubahan kode/deploy atau pengiriman ke penguji; laporan disiapkan untuk dibagikan pemilik. Cetak tanpa dialog tetap ditunda.

### 2026-11-23 — Uji bentrok dua PDA, kapasitas, tumpukan dan antrean offline
- Menggunakan PostgreSQL16 QA terpisah pada port15439 dan salinan kode/aset d608086; 641 berkas runtime/aset identik sebelum/sesudah. Database demo tidak dipakai untuk mutasi. Dua browser Chrome390x844 login normal dengan akun sintetis; server QA4worker. Belum memakai PDA/scanner fisik atau Wi-Fi gudang.
- 7 tes/114 assertions lulus, mencakup9 bentrokan dengan2 backend PostgreSQL terbukti bersamaan menunggu lock sebelum dilepas. Berebut pick:1pemilik; slot terakhir dari2/3 kapasitas untuk pelanggan sama maupun berbeda:1masuk,1ditolak,3posisi unik. Dua perpindahan cage yang sama:1movement; pindah versus pengambilan cage teralokasi:move ditolak, room_prepare berhasil. Pindah cage atas dan klaim cage bawah pada tumpukan sama terserialisasi, kedua saldo tetap100kg/10dus.
- Duplikasi event peletakan menghasilkan1event tanpa penambahan stok. Duplikasi masing-masing tahap Kamar/Dock menghasilkan2forklift_events, tepat1movement OUT100kg/10dus, saldo0 dan statusOUT; respons retry identik. Tanggal masuk cage diperiksa tetap utuh.
- Dua sesi browser mengirim klaim peletakan yang sama bersamaan melalui API terautentikasi:200/422, kemudian mengerjakan cage berbeda lewat form. Saat offline, masing-masing antrean1 bertahan setelah reload dengan event asli utuh; server masihPENDING dan0event. Simulasi konfirmasi hilang: event asli dikirim melalui sesi login yang sama saat layar tetapoffline, respons tidak diteruskan ke antrean layar. Dua retry serentak perPDA semuanya200 dengan bukti sama; setelah tersambung, kedua antrean0 diverifikasi pada IndexedDB dan layar. QA-PDA-01/02 STORED4-A01/4-A03 level1, total200kg/20dus tetap, tepat2putaway_events dan0movement tambahan;0galatJS pada hasil akhir.
- Penyesuaian harness: lot wajib, koordinat fixture unik, navigasi tab setelahreload, intersepsi request yang dilewati serviceworker, dan pemeriksaan queue0 yang terlalu awal sebelumIndexedDB dimuat. Bukti akhir diverifikasi setelah penyesuaian; tidak mengubah aplikasi. Fixture proses disimpan sebelum databaseQA disiapkan untuk browser.
- LaporanPDF3halaman, HTML,8screenshot, hasilJSON terkurasi dan PHPUnit/JUnit dalam docs/output/two-pda-20261123/; bukti kerja privat /tmp/coldstorage-concurrency-20261123/. Tidak ada perubahan kode aplikasi/deploy/commit/push atau pengiriman laporan ke pihak lain. Hasil berlaku untuk skenario terarah diQA, bukan uji beban atau transaksi demo langsung; uji dua perangkat fisik tetap perlu dilakukan di gudang.

### 2026-11-23 — Tindak lanjut keputusan handover: tare, jenis cage dan kesiapan gudang
- Pemilik meminta pelaksanaan seluruh bagian yang sudah jelas dengan pengujian/deploy/push seperti sebelumnya, lalu menegaskan belum ada daftar batch aset: siapkan dua jenis saja. Tare inbound kini kosong dan wajib setiap penerimaan; pilihan isi otomatis dari master bawaan false. Nilai aktual pertama mengisi master individual yang kosong secara atomik dengan audit operator; input berikutnya tidak menimpa master. Supervisor tetap satu-satunya pengubah master setelah aset kosong, tanpa alasan wajib. Selisih >3kg dan batas min/max jenis adalah peringatan, bukan penghalang simpan. Form utama, scan, penimbangan lama, preview dan label mengikuti nilai input tanpa fallback tersembunyi.
- Migration menambah auto_fill_tare dan batas tare jenis. Command pratinjau/apply menyiapkan CG-B1 (147kg) dan CG-B2 sementara (161kg), min140/max170 sebagai batas peringatan awal. Live id41/42 dibuat; audit system jujur, tanpa menyamar sebagai Supervisor. Delapan jenis lama dan451aset tidak dipindah/diganti; daftar pembagian batch menunggu pemilik.
- Validasi utama: 114 kasus terkait diperiksa; putaran lengkap menghasilkan113lulus/1gagal pada pemilihan catatan audit lama, lalu pemeriksaan audit diperbaiki dan pengujian akhir terfokus19tes/120assertions lulus. Pengulangan gabungan setelah format terhenti pada90kasus (exit143), tidak diklaim selesai. Pengujian mencakup wajib tare, master pertama/tidak tertimpa, rollback, retry, nol, rentang, warning, scanner, inbound/label, stok tanpa dus dan hak akses. Lint26PHP, Pint dan148Blade lulus. Lima pembuat data contoh menambahkan tare eksplisit; dua fixture CLI menetapkan master sintetis dengan audit system. Tes tambahan11kasus:9lulus,2error tarif customer pada OperationalReadinessSeeder direproduksi dengan file seeder sebelum perubahan (termasuk1risky cleanup); tidak diperbaiki di luar scope, tidak menjalankan seeder di live.
- Chrome QA login normal Admin/Supervisor: tare kosong ditolak,247−147=100kg dan274−174=100kg tersimpan sebagai tepat2movementIN; master tetap147kg, audit pertama milikAdmin. Pengaturan otomatis tersimpan dan mengisi147kg; menghapusnya membuat net kosong. Harness disesuaikan untuk render pilihan SKU/lokasi, tab Operasional dan nama tombol; hasil akhir tanpa galatJS. Demo live dibaca lewat login Supervisor normal: health200, togglefalse, kedua jenis tampil, tare awal kosong; tanpa transaksi stok baru.
- Review billing mereproduksi perbedaan dari PDF:10Mei–15Juni saat ini1bulan+6hari, sementara PDF1bulan+5hari. Bila invoiceMei dibuat lebih dahulu, mesin menghasilkan22hari+15hari, dengan tarif harian bulanan/30. Tidak mengaktifkan aturan final atau menghitung ulang invoice: nominal harian, waktu tagih bulan penuh dan aturan tanggal berlaku menungguKent. Catatan perbandingan dan pertanyaan siap dibagikan pemilik; belum mengirim keKent. Gate tetap pemantauan.
- Deploy atomik28berkas sumber/tes/dokumen dan cacheBlade diperbarui; tidak memerlukan buildJS/CSS. Snapshot13tabel bisnis (termasuk seluruh stok, aset, invoice, tarif, jenis/pengaturan lama) identik sebelum/sesudah setelah mengecualikan kolom baru dan2jenis baru.974berkas baseline di luar perubahan identik. LaporanPDF3halaman, buktiQA dan daftar persiapan uji fisik tersedia di docs/output/handover-followup-20261123/; backup/bukti privat /tmp/coldstorage-tare-20261123/. Kiosk printing tetap ditunda sampai perangkat diketahui; belum uji fisik gudang. Commit/push mengikuti otorisasi pemilik ke branch aktif codex/live-approved-ui-20261029.

### 2026-11-23 — Inventaris data demo dan akun untuk persiapan operasional
- Menjalankan inventaris baca-saja sesuai permintaan melanjutkan persiapan daftar perubahan. Snapshot07.36WIB:24pelanggan,90SKU,205lokasi,451aset,416siklus cage,634movement,425inbound,261outbound,65invoice/827baris,9akun(8aktif). Seluruh416saldo kg/dus cocok dengan IN−OUT, selisih0;226siklus belumOUT dengan54.278,25kg adalah saldo demo, bukan pengesahan stok fisik.
- Workbook Kent pada folder revisi18Nov masih templat (Panduan versi11Nov, nomor kamar gudang kosong, aset/pengguna/saldo awal contoh). Perbandingan kode dengan normalisasi nol depan hanya untuk review:966lokasi templat vs205demo,201cocok,765hanya templat,4hanya demo(kamar7/8),120beda kapasitas; belum mengubah kode/kapasitas atau mengimpor.451aset dicatat untuk pencocokan fisik;450tare individual kosong mengikuti alur timbang pertama, batch tidak ditebak.
- Excel9sheet memuat751dokumen beserta status, ketergantungan, indikasi asal master, rujukan skenario dan kolom keputusan.25Draft tanpa cage/pick(15inbound/10outbound) adalah kandidat tinjau, bukan izin hapus; biaya/baris order tetap perlu diperiksa.23invoiceDraft,21Terbit,21Lunas dipertahankan. Asal master cocok seeder/audit tidak otomatis membuktikan seluruh transaksi berikutnya adalah uji.
- Akun uji existing arif.kamar+yusuf.kamar aktif, kredensial demo cocok, tidak terikat perangkat atau tugas server; dimas.dock untukDock. Akunforklift lama masih terikat pick58/D-0072/CS-OUT-0128 sehingga tidak direset.7akun masih cocok password demo tersedia(termasuk1nonaktif),2lainnya belum dibandingkan. Antrean offline perangkat belum diperiksa; nama operator asli/jadwalrotasi/masterfinal/klasifikasi data masih menunggu. Tidak membuat akun atau mengubah password/PIN, role, binding maupun tugas.
- Dua pembacaan PostgreSQLREPEATABLE READ/READ ONLY lalurollback membuktikan20tabelbisnis,9akun dan jumlah audit identik. Tidak mengubah kode aplikasi/deploy. LaporanPDF3halaman, Excel yang jumlah barisnya diverifikasi dan ringkasan lokal: docs/output/operational-readiness-20261123/. Tanpa kredensial/hash/token/IDperangkat dalam artefak; sumber kerja privat /tmp/coldstorage-readiness-20261123/. Tidak mengirim laporan ke pihak lain atau membersihkan data; catatanPROGRESS belumcommit.
- Konfirmasi lanjutan pemilik23November2026: “blm ada transaksi asli yg masuk”. Seluruh751dokumen dalam inventaris kini berlabel data demo terkonfirmasi pada Excel/PDF/JSON; identifikasi asli/uji tidak perlu ditanyakan ulang untuk snapshot ini. Konfirmasi ini tidak mengesahkan master fisik atau menjadi perintah menghapus database/mereset akses sekarang. Data tetap dipertahankan untuk uji gudang; master final, identitas operator asli, metode arsip/pembersihan dan jadwal peralihan belum ditetapkan. Tidak ada perubahan data aplikasi atau akun.

### 2026-11-23 — Penggantian password/PIN sesuai permintaan pemilik
- Melalui login Supervisor normal dan form Users, mengganti password akun admin/supervisor serta PIN empat operator aktif: forklift, arif.kamar, dimas.dock, yusuf.kamar. Nilai mengikuti pesan pemilik, tidak dicantumkan dalam repositori/laporan. Audit user.update4078–4083 mencatat perubahan tanpa rahasia; akun lain, username, role dan status aktif tetap.
- Enam hash kredensial terverifikasi cocok. Login browser baru Admin, Supervisor dan PIN Yusuf berhasil hingga portal/profil akun. Pemeriksaan layar antrean oleh harness mengalami timeout locator; browser uji tidak melakukan transaksi/tugas. Binding browser Yusuf dilepas lewat aksi Supervisor resmi setelah browser ditutup; tidak meninggalkan akun terikat. PIN operator lain diverifikasi hash, tanpa login dari perangkat lain.
- Fingerprint picks, cages, stock_movements, invoices, invoice_lines, putaway_events dan forklift_events identik. Binding dan tugas akun forklift lama tetap utuh; perubahan tambahan hanya waktu aktivitas akun yang diuji serta versi pelepasan binding Yusuf. Tidak memeriksa atau menghapus antrean pada PDA fisik. Ini perubahan data akun, tanpa perubahan kode atau deploy. Bukti privat /tmp/coldstorage-credentials-20261123/; catatan PROGRESS belum commit.

### 2026-11-23 — Status sinkronisasi sejajar ringkasan peta
- Mengelompokkan ringkasan “Seluruh gudang…” dan status/waktu sinkronisasi dalam satu baris flex, status rata kanan; membungkus otomatis pada layar sempit. Memakai tujuh utility Filament yang sudah terkompilasi, tanpa CSS/JS atau perubahan hitungan.
- Kandidat Blade lolos kompilasi/lint dan pratinjau browser sebelum penggantian atomik. Halaman aktif diverifikasi pada1920/1440px: kedua teks sejajar;390px membungkus tanpa overflow. Status/waktu sinkronisasi tampil; tanpa build aset atau perubahan data. Catatan dan revisi belum commit/push.

### 2026-11-23 — Menu Laporan membuka Overview
- Tujuan menu sidebar Laporan diarahkan ke Overview (reports/charts); tab Stock by Location tetap menuju laporan stok. Memperbarui komentar navigasi yang relevan, tanpa perubahan laporan/perhitungan.
- Lint PHP kandidat lulus sebelum penggantian atomik. Browser live: klik Laporan dari Home membuka Overview, tab Stock by Location dapat dibuka, lalu klik Laporan kembali membuka Overview. Locator harness tab disesuaikan dari role link ke teks tab. Tidak memerlukan build aset; belum commit/push.

### 2026-11-23 — Kolom Bulan / Tahun rata kiri
- Menghapus billing_month dari daftar rata tengah tabel Invoicing agar sel mengikuti alignment start; override terbatas pada header kolom tersebut karena style header bersama memaksa center. Kolom lain/perhitungan invoice tetap.
- Lint PHP dan build Vite lulus; hanya stylesheet admin baru beserta entri manifest dipublikasikan. Browser live memastikan header text-align:start/justify-content:flex-start dan isi text-align:start. Pemeriksaan awal menemukan override header dan locator ganda, hasil akhir sudah lulus. Belum commit/push.

### 2026-11-23 — Notifikasi PDA ringkas dalam popover berpenunjuk
- Mengimplementasikan konsep yang disetujui: popup melayang di bawah lonceng dengan penunjuk, indikator titik, kartu ringkas berisi jumlah/ringkasan dan tombol menuju tugas. Daftar kode panjang diganti ringkasan; rincian tetap pada tugas. Kategori operasional, peringatan kunci/antrean dan status baca dipertahankan. Panel menyesuaikan layar, menggulir isi dan dapat ditutup melalui lonceng, X, klik luar atau Escape.
- Build Vite, git diff --check dan dua file pengujian JS terkait lulus. Browser Chrome menggunakan HTML workspace aktual dan data sintetis: ukuran390×844,320×568,480×800,1280×900 tanpa overflow/galatJS; penunjuk sejajar lonceng, buka/tutup dan navigasi CTA lulus. Data tugas/antrean sintetis tetap identik, konfirmasi kunci dinonaktifkan saat offline; kategori Dock dan kondisi kosong diperiksa. Ini uji browser, bukan PDA fisik.
- Deploy atomik hanya tiga entri manifest PDA dan aset dependensinya; entri modul lain serta aset lama dipertahankan. Seluruh enam aset yang disajikan server HTTP200 identik dengan build yang diuji; health200. Tidak mengubah transaksi, akun atau antrean perangkat. Bukti privat /tmp/coldstorage-pda-notifications-20261123/. Belum commit/push; cakupan permintaan batch ini implementasi dan deploy.

### 2026-11-23 — Lima tugas berikutnya dalam kartu netral compact
- Menerapkan pilihan Kartu netral hanya pada bagian Tugas berikutnya: maksimum5tugas selain tugas utama, tanpa subteks jumlah, kode cage tebal700, metadata compact dan badge status di kanan tengah. Teks netral, tersedia biru, kendala amber, dipegang operator abu; nama operator tetap lengkap dan dapat membungkus. Aksi klik serta urutan tugas tetap mengikuti alur existing.
- LintJS, diffcheck dan buildVite lulus. Browser dengan HTMLworkspace aktual/data sintetis pada320/390/480px memverifikasi5kartu, tanpa overflow, font700, badge sejajar tengah/rata kanan termasuk nama panjang; klik terkendala/terkunci menuju daftar, tersedia membuka tugas. Tanpa galatJS. Deploy atomik hanya3entri manifestPDA beserta dependensinya;6aset HTTP200 identik build teruji, health200. Bukti privat /tmp/pda-next-tasks-20261123/. Tanpa perubahan data atau commit/push.

### 2026-11-23 — Latar hijau muda transparan pada kartu tugas berikutnya
- Mengganti hanya background kartu preview dengan token hijau muda --wms-selected pada60% opacity menggunakan color-mix; teks, badge, layout dan jumlah tugas tetap. Build/diffcheck lulus; browser memverifikasi alpha0,6 pada background dan opacity teks tetap1. Aset PDA dipublikasikan atomik;6aset HTTP200 identik build teruji. Bukti privat /tmp/pda-green-cards-20261123/. Tanpa commit/push.

### 2026-11-23 — Pill status lebih kontras pada kartu hijau
- Khusus Tugas berikutnya: pill tersedia biru solid, terkendala amber gelap dan dipegang abu kebiruan; teks putih lembut memakai token panel. Menghapus dua token latar pastel yang tidak digunakan. Layout/data tetap.
- Build/diffcheck lulus; browser memastikan3warna berbeda dan rasio kontras teks5,69–6,95:1 tanpa galatJS. Deploy atomik entri/aset PDA;6aset HTTP200 identik build teruji. Bukti privat /tmp/pda-pill-colors-20261123/. Tanpa commit/push.

### 2026-11-23 — Status tugas berikutnya tanpa blok pill
- Mengganti pill solid dengan teks berwarna dan titik5px, tanpa latar/padding; nama operator lengkap, posisi kanan tengah tetap. Hanya CSS status di Tugas berikutnya.
- Build/diffcheck lulus; browser320/390px memverifikasi transparansi, alignment dan nama panjang tanpa overflow/galatJS. Deploy atomik aset PDA;6aset HTTP200 identik build teruji. Bukti privat /tmp/pda-status-seamless-20261123/. Tanpa commit/push.

### 2026-11-23 — Ketuk luar menutup popup PDA
- Menambahkan dismiss backdrop pada dialog native petunjuk peletakan dan konfirmasi bersama (batalkan peletakan/ganti PDA). Ketukan harus mulai dan berakhir di luar batas panel; klik padding, isi, atau drag dari dalam tidak menutup. Penutupan selalu menghasilkan cancel, mempertahankan cleanup timer/fokus dan tidak menjalankan aksi persetujuan. Notifikasi, profil, detail lokasi sudah mendukung klik luar; kamera berupa layar penuh tanpa area luar.
- LintJS, diffcheck, buildVite dan pengujian JS peletakan terkait lulus; kasus backdrop ditambahkan untuk dua jenis konfirmasi, termasuk padding/drag/fokus. Browser build dengan sentuhan390px lulus untuk notifikasi/profil/petunjuk/konfirmasi/detail lokasi, klik isi tetap terbuka, Escape dan tombol persetujuan tetap bekerja; data tugas/antrean sintetis identik dan tanpa galatJS. Fixture peta dilengkapi opsi kamar/renderMap setelah locator lokasi awal timeout.
- Deploy atomik hanya entri/aset PDA;6aset HTTP200 identik build teruji. Tanpa perubahan data, Blade, commit/push. Bukti privat /tmp/pda-popup-dismiss-20261123/.

### 2026-11-23 — Warna kartu dan pill antrean peletakan seragam
- Menyamakan seluruh latar kartu antrean peletakan dengan mint kartu Tugas saya menggunakan token existing; pill Tersedia mengikuti latar/teks pill Tugas saya. Perubahan terbatas pada warna daftar peletakan.
- Build Vite dan pemeriksaan browser320/390px lulus: warna seragam, ukuran kartu tetap, status terkunci tetap berbeda. Diff hasil build hanya perubahan CSS tersebut dan referensi nama aset. Deploy atomik graf aset PDA dengan entri modul lain dipertahankan; CSS publik identik build teruji dan service worker merujuk aset terbaru. Bukti /tmp/pda-queue-colors-20261123/. Tanpa perubahan data atau commit/push.

### 2026-11-23 — Tiga konsep penyederhanaan daftar tugas pengambilan PDA
- Menyiapkan mockup interaktif Kartu ringkas, Daftar padat, dan Buka rincian untuk dipilih pengguna. Memadatkan informasi order/lokasi/jumlah, meringkas waktu pembaruan, menempatkan petunjuk di Cek order, serta menyembunyikan aksi mulai pada contoh tugas terkendala/dipegang operator lain. Data tambahan hanya ilustrasi.
- Pratinjau browser pada lebar736/320px lulus untuk filter, rincian, petunjuk, refresh dan simulasi mulai; tanpa overflow atau galatJS. Mockup tersimpan di direktori visualisasi chat. Belum ada perubahan aplikasi, deploy, commit atau push untuk batch konsep ini; menunggu pilihan pengguna.

### 2026-11-23 — Peta PDA compact sesuai mockup terakhir
- Mengganti pilihan tampilan/baris dan pagination8petak dengan tombol area Kamar–Blok–Lajur, dropdown berinset18px, grid koordinat bergulir dua sumbu (maks318px), filter switch, dan Notes berlegenda. Semua petak pada area tersedia; filter meredupkan petak lain agar koordinat tidak bergeser. Ringkasan lokasi di bawah dihapus; ketuk petak membuka rincian cage existing. Pencarian cage/lokasi dan alias serta akses lokasi dari tugas dipertahankan; snapshot lama tetap dapat ditampilkan tanpa menebak koordinat dari kode.
- LintJS, kompilasi/lint Blade kandidat, render workspace memakai pengguna sintetis tanpa simpan, buildVite,9tes peta dan tes feedback/putaway terkait lulus. Chrome pada320/390/480px: snapshot205lokasi (10/14lajur), simulasi84petak (14×6), gulir dua sumbu termasuk gestur sentuh horizontal, picker bertingkat/terapkan/batal, switch, pencarian, rincian/klik luar/Escape, kondisi kosong dan snapshotlama lulus tanpa overflowhalaman/galatJS. Snapshot/antrean fixture tetap identik; tidak menjalankan transaksi demo atau PDA fisik.
- Deploy hanya3sumber peta dan graf asetPDA; pemeriksaan awal menahan deploy karena pembaruan warna antreanpeletakan masuk bersamaan. Baseline disegarkan, perubahan tersebut dipertahankan, build/browser diulang sebelum deploy atomik. Entri modul lain/aset lama utuh;6aset publikHTTP200 identik build, worker merujuk versi terbaru,health200. Bukti privat /tmp/pda-map-compact-20261123/. Tanpa perubahan data, commit atau push.

### 2026-11-23 — Pill status pada Tugas berikutnya
- Mengubah status bertitik menjadi pill rounded sesuai referensi: tersedia/tugas sendiri hijau mint, terkendala amber, dipegang operator abu kehijauan. Memakai token bersama; nama operator tetap lengkap dan membungkus. Hanya CSS #next-tasks.
- Build Vite dan browser320/390px lulus: pill rata kanan/tengah tanpa overflow, kontras teks5,92–9,04:1. Fixture HTML lama disesuaikan dengan workspace terbaru setelah inisialisasi peta gagal; pemeriksaan akhir lulus tanpa galatJS. Pembaruan peta yang telah terpasang dipertahankan; JS build identik kecuali referensi aset. Deploy atomik aset/manifest PDA; CSS publik identik build dan worker merujuk aset baru. Bukti /tmp/pda-next-pills-20261123/. Tanpa perubahan data atau commit/push.

### 2026-11-23 — Dropdown area peta memakai menu aplikasi
- Mengganti kontrol terlihat Kamar/Blok/Lajur dengan tombol dan listbox aplikasi: menu mengikuti lebar field, memilih arah atas/bawah sesuai ruang layar, tinggi maksimal240px dengan opsi44px yang dapat digulir, indikator centang/hijau, serta inset ikon18px. Select tersembunyi hanya menjadi penyimpan pilihan; popup native browser tidak dipakai. Pilihan bertingkat dan tombol terapkan/batal tetap mengikuti alur sebelumnya.
- Mendukung klik luar, Escape (menu dahulu lalu dialog), panah/Home/End/Enter dan pemulihan fokus. Build, lintJS, kompilasi/lint/render Blade serta9tes peta lulus. Browser sentuh320/390/480px termasuk tinggi568px memastikan menu tidak terpotong, opsi15lajur bisa digulir, pergantian kamar mereset blok/lajur, batal tidak mengubah area, snapshot/antrean fixture utuh dan tanpa galatJS. Locator klik luar pada pengujian awal disesuaikan ke padding yang tidak tertutup menu.
- Deploy atomik hanya3sumber terkait dan entri/asetPDA; entri modul lain dipertahankan.6aset publik identik build teruji,worker merujuk versi terbaru,health200. Bukti /tmp/pda-map-dropdown-20261123/. Tanpa perubahan data,commit/push.

### 2026-11-23 — Kartu ringkas daftar pengambilan PDA (konsep 1)
- Mengimplementasikan pilihan pengguna khusus daftar Tugas pengambilan: order di bawah cage, lokasi/peta sejajar jumlah, pelanggan dan SKU/sisa compact, petunjuk melalui Cek order, waktu pembaruan ringkas (tanggal tetap tampil untuk data hari lain), serta jumlah pada filter. Tombol mulai disembunyikan untuk tugas terkendala/dipegang orang lain; status/alasan kendala, laporan, estimasi berat dan instruksi relokasi tetap tersedia. Tampilan detail aktif dan peletakan tetap memakai pola existing.
- Lint JS, kompilasi/lint Blade kandidat, render dengan pengguna sintetis tanpa simpan, build Vite dan dua suite JS terkait lulus. Chrome menggunakan runtime PDA lengkap dengan API simulasi pada320/390/768px: filter, akses/pulang dari peta, masuk mulai/laporan, kontrol offline/terkendala/dipegang, nama panjang, kg dan kondisi kosong lulus tanpa overflow/galatJS atau kiriman API. Ini pemeriksaan browser, bukan perangkat PDA fisik.
- Pembaruan pill status dan pemilih area peta dari batch bersamaan dipertahankan; deploy awal ditahan saat manifest berubah, kandidat disesuaikan lalu build/browser diulang. Deploy atomik hanya5sumber terkait dan graf asetPDA, entri modul lain/aset lama dipertahankan. Bukti /tmp/pda-pick-compact-20261123/. Tanpa perubahan data, commit atau push.
- Verifikasi sesudah deploy:6aset publikHTTP200 identik build teruji, service worker merujuk aset terbaru, halaman loginHTTP200.

### 2026-11-23 — Tiga konsep Muat & Keluar
- Membuat mockup percakapan: Ringkasan padat, Scan utama, dan Dua tahap. Menghilangkan pengulangan nomor order, merapatkan metadata, memakai tombol peta/scan serta galeri/manual yang ringkas. Rencana dan sisa tetap dibedakan. Pratinjau scan, input manual, rincian, serta pergantian tahap bersifat lokal.
- Tiga konsep diperiksa pada320/736px tanpa overflow dan interaksi scan/manual lulus. Mockup tersimpan di direktori visualisasi thread (pda-muat-keluar-concepts.html); belum mengubah atau deploy aplikasi, menunggu pilihan pengguna.

### 2026-11-23 — Tombol area peta berwarna kuning
- Mengganti hanya latar tombol Kamar–Blok–Lajur ke token kuning lembut --wms-status-warning-surface; teks/ikon gelap dan switch filter tetap. Build serta browser memastikan latar rgb(255,223,160), filter tetap mint, dan tombol membuka pilihan area.
- Diff CSS build dibuktikan hanya satu background, JS identik setelah normalisasi referensi aset. Baseline disesuaikan ke build kartu pengambilan terbaru sebelum deploy; perubahan batch lain dipertahankan. Aset PDA dipublikasikan atomik,6asetHTTP200 identik build,worker200. Bukti /tmp/pda-map-yellow-20261123/. Tanpa perubahan data,commit/push.

### 2026-11-23 — Revisi mockup Muat & Keluar pilihan Ringkasan padat
- Rencana dus dan tujuan pengiriman rata kanan. Mengganti CTA scan hijau dengan kotak kamera bergaris putus seperti pola PDA, lalu tombol Ketik kode dan tombol Lapor kendala. Galeri hanya pada pratinjau pemindai.
- Mockup tunggal pda-muat-keluar-refined.html diperiksa pada320/736px: rata kanan sejajar, tanpa overflow, input manual/pemindai/laporan berfungsi lokal. Belum implementasi atau deploy aplikasi; menunggu persetujuan mockup.

### 2026-11-23 — Warna kartu pengambilan mengikuti peletakan
- Mengganti hanya background kartu daftar pengambilan ke mint yang sama dengan peletakan: campuran45% --wms-selected dan --wms-panel. Layout, teks, status dan aksi tetap.
- Build dan browser320/390px lulus: warna computed identik kartu peletakan, tanpa overflow/galatJS. Diff CSS build tepat satu background; JS identik setelah normalisasi nama aset. Deploy atomik aset/manifest PDA, entri modul lain utuh;6aset publikHTTP200 identik build, worker merujuk aset terbaru. Bukti /tmp/pda-pick-mint-20261123/. Tanpa perubahan data, commit/push.

### 2026-11-23 — Mockup popup PDA seragam di tengah
- Menyiapkan satu gaya panel putih dengan bagian judul/ikon, isi, dan footer tombol; contoh Berhasil, Gagal sinkron, Petunjuk, Konfirmasi, Pilih area, serta Detail lokasi. Warna dibatasi pada penanda jenis pesan dan tombol. Mockup dapat ditutup/dibuka ulang; pilihan area dan contoh coba lagi interaktif tanpa transaksi.
- Browser memeriksa enam contoh terpusat, latar putih, batas320px dan interaksi tanpa galatJS. Sumber visualisasi pda-popup-seragam.html pada direktori chat. Belum diimplementasikan atau dideploy; menunggu pilihan pengguna.

### 2026-11-23 — Tombol Lihat tugas hijau tua
- Menggunakan class aksi utama existing pada tombol Lihat tugas di antrean kosong, dengan teks putih dan jarak atas20px tetap.
- LintJS/buildVite dan browser lulus: warna rgb(7,84,62), teks putih, tombol membuka daftar tugas. Deploy terbatas dua perubahan sumber dan graf asetPDA;6aset publikHTTP200 identik build, worker merujuk versi terbaru. Bukti /tmp/pda-queue-button-20261123/. Tanpa perubahan data, commit/push.

### 2026-11-23 — Revisi mockup popup compact
- Merapatkan jarak judul, isi, konteks dan tombol; menghapus garis di atas tombol, target sentuh tetap44px. Mockup hanya empat jenis pesan (berhasil, gagal sinkron, petunjuk, konfirmasi); Pilih area dan Detail lokasi tetap menggunakan tampilan existing, dikeluarkan dari usulan perubahan.
- Preview320/736px lulus tanpa overflow, garis footer0px, tutup/buka berfungsi. Sumber pda-popup-compact.html di direktori visualisasi chat. Belum implementasi atau deploy.

### 2026-11-23 — Muat & Keluar compact sesuai mockup yang disetujui
- Menerapkan Ringkasan padat khusus capture finalization=dock_exit: cage/status, lokasi dan tombol Peta, pelanggan/rencana sejajar, SKU/sisa, order sekali dan tujuan rata kanan. Kartu mint dan token bersama; jarak bawaan paragraf/small dirapatkan. Susunan scan kotak kamera132px → Ketik kode yang dapat dibuka → tombol Lapor kendala amber. Tombol galeri halaman disembunyikan, galeri dalam pemindai tetap ada. Capture operasi lain mengembalikan kontrol/layout existing. Hanya CSS dan JS UI; tanpa perubahan Blade atau alur simpan/validasi.
- Lint JS, diffcheck, build Vite,27tes offline dan3tes identitas scan lulus. Browser runtime lengkap dengan API sintetis320/390/480/1280px: rata kanan, urutan aksi, tanpa overflow, peta/kembali, buka kamera/galeri, barcode salah ditolak dan benar masuk jumlah/timbang sisa, laporan, reset capture lama, tugas timbang tanpa cage dan teks panjang lulus tanpa galatJS/kirimanAPI. Kamera fisik tidak diuji.
- Mempertahankan pembaruan tombol antrean dari batch bersamaan. Pemeriksaan distribusi awal menahan deploy karena alias ekspor internal Vite berubah; normalisasi membuktikan modul lain identik selain nama aset/alias. Deploy atomik hanya2sumber dan graf asetPDA; entri modul lain/aset lama dipertahankan.6aset publik identik build teruji,worker merujuk versi baru; login302 normal menuju halamanlogin200. Bukti privat /tmp/pda-loading-compact-20261123/. Tanpa perubahan data,commit/push.

### 2026-11-23 — Tombol peta kuning dan kotak kamera peletakan
- Mengganti latar Lihat di peta pada tugas peletakan aktif ke token kuning --wms-status-warning-surface. Scan cage membuka pola pd-scan-tile existing dengan ikon kamera, judul/petunjuk dan Ketik kode manual; input awal tersembunyi. Hasil kamera membuka input; barcode salah membuka/fokus input untuk koreksi. Scan tetap opsional dan SELESAI memakai validasi existing.
- LintJS/buildVite serta18tes peletakan lulus, termasuk toggle manual dan callback hasil kamera. Browser320/390/768px memeriksa kuning, border dashed, responsivitas, akses/pulang peta, pembukaan kamera/penolakan izin, barcode salah/benar, dan satu event peletakan offline di IndexedDB simulasi; tanpa overflow/galatJS atau API transaksi. Tidak menguji kamera fisik atau mengubah data operasional.
- Deploy atomik dua sumber dan tes terkait beserta graf aset PDA; modul lain dipertahankan dan JS selain peletakan identik setelah normalisasi referensi aset. Bukti /tmp/pda-putaway-scan-tile-20261123/. Tanpa commit/push.
- Verifikasi publik:6asetHTTP200 identik build, service worker merujuk aset terbaru dan loginHTTP200.

### 2026-11-23 — Mockup kartu peletakan dengan asal → tujuan
- Menyiapkan mockup ringkas sesuai arahan: satu baris kode asal → kode tujuan / Belum ditentukan, menghapus label Lokasi tujuan dan teks Peletakan baru, merapatkan pelanggan/jumlah/SKU serta aksi Siapkan/Lanjutkan. Warna mint dipertahankan. Kode asal merupakan contoh visual, bukan data operasional terverifikasi.
- Preview736/320px lulus tanpa overflow/galatJS; tombol pratinjau/tutup bekerja. Sumber pda-location-route-compact.html di direktori visualisasi chat. Belum implementasi/deploy aplikasi; menunggu persetujuan mockup.

### 2026-11-23 — Deploy popup PDA compact sesuai mockup
- Pesan berhasil/gagal, petunjuk peletakan, dan konfirmasi memakai panel putih compact di tengah, header berikon/aksen status, isi ringkas, serta tombol tanpa garis pemisah di atasnya. Menggunakan token bersama; Pilih area, Detail lokasi, popover notifikasi/profil dan kamera tetap memakai tampilan existing.
- Pesan memakai dialog native untuk fokus modal/Escape; X dan ketuk luar menutup, konfirmasi tertutup selalu batal. Pesan sukses tetap hilang otomatis4detik, error/petunjuk menunggu ditutup agar selesai dibaca. Coba lagi hanya pada kegagalan sinkronisasi dan memanggil alur sinkronisasi existing; menutup/mengganti pesan menghapus callback. Validasi biasa tidak mengulang transaksi.
- Build, lintJS, kompilasi/render Blade,16tes feedback,18tes peletakan,27tes offline lulus. Browser runtime lengkap dengan API simulasi320/390/480px memeriksa posisi/putih/jarak/tombol44px, X/Escape/ketuk luar/drag, fokus kembali, pembatalan/persetujuan, pesan panjang, serta kegagalan sinkronisasi→retry. Area/detail peta tetap berfungsi; tanpa API transaksi atau perubahan stok. Belum diuji pada PDA fisik.
- Guard menahan deploy ketika batch kotak kamera peletakan masuk; perubahan tersebut dipertahankan lalu build/browser diulang. Deploy atomik6sumber terkait dan2tes, hanya graf asetPDA; aset lama dan entri modul lain dipertahankan.6aset publik identik build, worker versi terbaru dan health/loginHTTP200. Bukti /tmp/pda-popup-compact-20261123/. Tanpa commit/push.

### 2026-11-23 — Semua pemindai PDA memakai satu tampilan
- Menyatukan shell pemindai pada partial components/pda-scanner-dialog.blade.php: header hijau, judul/subjudul, bingkai, panel bawah, tombol Flash dan Galeri bertumpuk sama besar. Dipakai workspace pengambilan/muat-keluar/scan peletakan offline serta komponen online cage/lokasi pada Peletakan, Pindah lokasi dan Gate mobile. Style bersama pda-scanner.css dimuat PDA dan admin untuk Gate; output CSS admin dibuktikan hanya menambah aturan scanner. Halaman scan desktop di luar PDA tetap pada alurnya.
- Workspace mendeteksi dukungan torch, menyalakan/mematikan Flash lewat constraint kamera, menampilkan Tak tersedia bila tidak didukung, dan menjaga status async ketika ditutup. Judul header/panel mengikuti cage/lokasi/order. Penolakan kamera tetap menampilkan panel dan Galeri; Tab menjangkau kontrol, Kembali/Escape/pagehide menghentikan kamera. Validasi identitas, tujuan callback dan alur simpan tetap.
- Kompilasi/lint3Blade, render kandidat/live dengan pengguna sintetis tanpa simpan, lintJS/build/diffcheck serta39tesJS(27offline/3identitas/9lifecycle) lulus. Browser cage/lokasi/Gate online dan workspace offline masing-masing5ukuran320×568 sampai1024×768 termasuk640×360: layout sama tanpa clipping, Flash tersedia/tidak/gagal, galeri/busy, izin kamera ditolak, Escape/media release lulus. QRPNG sintetis benar-benar didecode melalui Galeri ke3input yang tepat; alur Muat & Keluar320/390/480/1280px tetap lulus tanpa kirimanAPI. Fixture awal diperbaiki untuk hints QR dan penantian render Alpine; pengujian akhir lulus tanpa galatJS. Kamera/Flash fisik tidak diuji.
- Mempertahankan pembaruan kartu scan/tombol peta dan popup yang masuk bersamaan melalui penyesuaian baseline sebelum build/pemeriksaan akhir. Deploy atomik hanya sumber scanner terkait serta graf asetPDA dan CSSadmin; entri modul lain/aset lama dipertahankan.7aset publikHTTP200 identik build, worker terbaru dan login200. Bukti privat /tmp/pda-scanner-unified-20261123/. Tanpa perubahan data,commit/push.

### 2026-11-23 — Mockup Pengambilan transaksi lama mengikuti Muat & Keluar
- Menyiapkan satu mockup sesuai arahan: kartu mint compact, rencana/sisa dan tujuan rata kanan, nomor order sekali, tombol Peta, kotak scan → Ketik kode → Lapor kendala. Penanda Transaksi lama di bawah judul agar tidak memanjangkan heading. Data mengikuti referensi D-0126/2-C11/8dus/sisa40dus/CS-OUT-0220.
- Browser320/736px: rata kanan, tanpa overflow dan interaksi manual/scan/laporan lokal lulus. Artefak percakapan pda-pengambilan-lama-compact.html; hanya mockup, belum mengubah/deploy aplikasi.

### 2026-11-23 — Revisi mockup SKU dan jumlah peletakan
- Jumlah dipindah ke samping SKU menjadi CS-SKU-X · 32 dus pada ketiga kartu; tombol kanan dibuat sama lebar. Hanya mockup percakapan, tanpa implementasi/deploy aplikasi.
- Preview 736/320px lulus tanpa overflow/galat JS; interaksi pratinjau tetap bekerja.

### 2026-11-23 — Pencatatan seluruh batch agent ke Git
- Atas permintaan pemilik, menggabungkan seluruh24file perubahan aplikasi/tes/catatan yang telah dikerjakan agent, termasuk popup compact dan scanner seragam, pada branch codex/live-approved-ui-20261029. File mockup percakapan di luar repository tetap sebagai pratinjau chat.
- Pemeriksaan diff, sintaks2PHP, kompilasi/lint5Blade, serta70tes terkait(16feedback/18peletakan/9peta/27offline) lulus. Branch remote telah diperiksa dan sejajar sebelum commit; tidak ada perubahan kode atau deploy tambahan pada tahap pencatatan ini.

### 2026-11-23 — Deploy Pengambilan transaksi lama compact
- Menerapkan mockup yang disetujui pada capture lama tanpa zona: memakai pola kartu Muat & Keluar, order sekali, rencana/sisa dan tujuan rata kanan, tombol Peta, kotak scan → Ketik kode → Lapor kendala. Penanda Transaksi lama di bawah judul; hint menyesuaikan dus/kg. Hanya JS UI dan satu aturan CSS label; alur validasi/simpan tetap.
- Build/lintJS/diffcheck dan30tes terkait lulus. Browser runtime dengan API sintetis320/390/480/1280px memeriksa layout, peta/kembali, scanner/galeri, barcode salah/benar, wajib timbang sisa sebelum tinjau, nilai tinjauan, laporan, kg tanpa timbang sisa, teks panjang, serta reset ke kamar/dock/order. Tanpa overflow/galatJS/kirimanAPI. Deploy atomik2sumber dan graf asetPDA;6aset publik identik build,worker terbaru,login200. Bukti /tmp/pda-legacy-compact-20261123/. Tanpa perubahan data,commit/push.

### 2026-11-23 — Perapian tombol mockup peletakan
- Nama perusahaan dan SKU/jumlah dirapatkan dengan jarak 2px; tombol sama ukuran ditempatkan di kanan, sejajar tengah terhadap kedua baris teks. Preview 736/320px lulus tanpa overflow/galat JS. Hanya mockup, tanpa deploy aplikasi.

### 2026-11-23 — Deploy kartu peletakan asal → tujuan compact
- Menerapkan mockup terakhir pada daftar peletakan: kode cage hijau token brand, asal → tujuan / Belum ditentukan, nama perusahaan berjarak 2px dari SKU · jumlah, tombol Siapkan/Lanjutkan sama lebar108px dan sejajar di kanan. Status, alasan terkunci/kendala, dependensi dan pengembalian sisa tetap terbaca; form tugas aktif memakai layout existing.
- Payload menambahkan source_location dari relasi lokasi cage dengan eager loading; asal kosong/cache lama ditampilkan Asal belum tersedia. Tidak memakai kode contoh mockup atau mengubah alokasi/stok.
- LintPHP/buildVite/diffcheck,18tesJS peletakan, payload asal tersedia/kosong dengan model tanpa simpan, serta browser320/390/768px lulus: warna, spacing, ukuran/alignment, teks panjang, keadaan terkunci/kendala dan Lanjutkan. Tanpa API transaksi/data operasional. Bukti /tmp/pda-putaway-route-20261123/.
- Deploy atomik5sumber/tes terkait dan graf asetPDA; entri modul lain/aset lama dipertahankan.6aset publikHTTP200 identik build, worker terbaru dan login200. Tanpa commit/push.

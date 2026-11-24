# Cetak label otomatis pada komputer Windows

Gunakan `deploy/windows/Open-ColdStoragePrint.ps1` pada komputer penerimaan yang terhubung ke printer label. Launcher memakai profil Chrome khusus sehingga pilihan printer label tidak bercampur dengan profil browser sehari-hari. Tidak ada perubahan registry, printer default Windows, atau kredensial aplikasi oleh script.

## Pilihan printer timbangan

Untuk satu komputer Admin di sebelah timbangan, gunakan **TSC TE200 lewat USB**. Cetak tanpa dialog diatur lewat profil Chrome pada langkah di bawah. Pilih **TSC TE210** jika printer perlu diakses langsung melalui LAN, misalnya dari beberapa komputer.

Keduanya mendukung thermal transfer 203 dpi, ukuran label 100 × 150 mm, dan lebar ribbon 110 mm. Setelah unit tersedia, uji hasil cetak pada label Yupo dan ribbon full resin yang akan dipakai di gudang. [Spesifikasi resmi TSC, halaman 2](https://fs.tscprinters.com/system/files/te_series_en_web_20261016.pdf#page=2)

## Persiapan sekali per workstation

1. Pasang driver printer label di Windows dan cetak halaman uji dari driver. Untuk **Simpan & Cetak** di Penimbangan Inbound, pilih media **100 × 150 mm** dan orientasi potret. Label Inbound memiliki margin 3 mm. Cocokkan ukuran di driver dengan ukuran stiker yang terpasang.
2. Buka PowerShell pada folder script, lalu jalankan `./Open-ColdStoragePrint.ps1 -Setup`. Jika alamat server berbeda, tambahkan `-Url 'https://alamat-aplikasi/cold-storage/admin/inbound-work'`. Gunakan kebijakan eksekusi script organisasi yang berlaku.
3. Login dengan akun berwenang. Buka label penerimaan uji yang sudah tersimpan dan pilih **Cetak ulang label**. Pada dialog Chrome, pilih printer label fisik, ukuran 100 × 150 mm, satu salinan, dan matikan header/footer. WMS sudah menyiapkan jumlah halaman label, sehingga Chrome cukup mencetak satu salinan dokumen. Pastikan hasil muat, barcode bisa dipindai, dan lokasi tujuan terbaca.
4. Tutup jendela Chrome khusus label supaya pilihan printer tersimpan. Jalankan script tanpa `-Setup` untuk penggunaan normal. Launcher memeriksa bahwa pilihan printer tersimpan dan masih terdaftar di Windows; tujuan PDF/XPS/Fax ditolak.
5. Gunakan profil tersebut hanya untuk pekerjaan label. Untuk Tanda Terima, invoice, atau dokumen A4, unduh dan buka pada browser/aplikasi dokumen biasa agar tidak terkirim otomatis ke printer label. Jika perlu mengganti printer atau ukuran, ulangi `-Setup`.

Mode normal memakai `--kiosk-printing` untuk mengonfirmasi cetak secara otomatis. Periksa hasil di printer karena Chrome hanya meneruskan pekerjaan cetak. Browser biasa tetap menyediakan dialog cetak. [Dokumentasi kode Chromium](https://chromium.googlesource.com/chromium/src/+/HEAD/chrome/common/chrome_switches.h)

## Uji penerimaan di gudang

- Simpan satu cage lewat **Simpan & Cetak** pada profil khusus. Pastikan cetak berjalan tanpa klik konfirmasi dan jumlah label fisik sesuai jumlah halaman WMS. Customer tetap terpilih dan form siap menerima cage berikutnya.
- Simpan dua cage berturut-turut: isi barcode/tujuan pada kedua label cocok dan urut.
- Putuskan printer/kertas habis: penerimaan tetap ada. Periksa antrean cetak Windows sebelum **Cetak ulang label**, karena job lama mungkin masih menunggu; jangan mencetak ganda ketika koneksi kembali.
- Cetak ulang label lama: tidak membuat cage, movement IN, atau order tambahan.
- Scan barcode hasil cetak dengan PDA gudang. Pastikan ukuran, kontras dan bahan stiker cocok untuk cold storage.

Uji otomatis mencakup pengiriman ke tujuan PDF virtual, kegagalan memuat label, antrean, batas waktu, dan cetak ulang. Uji driver Windows, dua label fisik per cage, dan pemindaian barcode dijalankan di komputer timbangan setelah printer tersedia.

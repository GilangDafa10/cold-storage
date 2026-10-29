# Cetak label otomatis pada komputer Windows

Gunakan `deploy/windows/Open-ColdStoragePrint.ps1` pada komputer penerimaan yang terhubung ke printer label. Launcher memakai profil Chrome khusus sehingga pilihan printer label tidak bercampur dengan profil browser sehari-hari. Tidak ada perubahan registry, printer default Windows, atau kredensial aplikasi oleh script.

## Persiapan sekali per workstation

1. Pasang driver printer label di Windows dan uji lewat Windows. Nama/model, ukuran stiker, margin, serta orientasi harus diperiksa dengan perangkat sebenarnya. Default aplikasi 100 × 60 mm, margin 3 mm; cocokkan `PRINT_LABEL_WIDTH_MM`, `PRINT_LABEL_HEIGHT_MM`, dan `PRINT_LABEL_MARGIN_MM` pada konfigurasi server dengan stok stiker.
2. Buka PowerShell pada folder script, lalu jalankan `./Open-ColdStoragePrint.ps1 -Setup`. Jika alamat server berbeda, tambahkan `-Url 'https://alamat-aplikasi/cold-storage/admin/inbound-work'`. Gunakan kebijakan eksekusi script organisasi yang berlaku.
3. Login dengan akun berwenang. Buka label penerimaan uji yang sudah tersimpan dan pilih **Cetak ulang label**. Pada dialog Chrome, pilih printer label fisik, satu salinan, ukuran yang benar, tanpa header/footer; uji agar barcode dan tujuan terbaca. Tidak perlu membuat penerimaan baru untuk mengulang cetak.
4. Tutup jendela Chrome khusus label supaya pilihan printer tersimpan. Jalankan script tanpa `-Setup` untuk penggunaan normal. Launcher memeriksa bahwa pilihan printer tersimpan dan masih terdaftar di Windows; tujuan PDF/XPS/Fax ditolak.
5. Gunakan profil tersebut hanya untuk pekerjaan label. Untuk Tanda Terima, invoice, atau dokumen A4, unduh dan buka pada browser/aplikasi dokumen biasa agar tidak terkirim otomatis ke printer label. Jika perlu mengganti printer atau ukuran, ulangi `-Setup`.

Mode normal memakai `--kiosk-printing` untuk menekan tombol cetak secara otomatis. Ini perilaku [Chromium](https://chromium.googlesource.com/chromium/src/+/7837615375f73fe6ff4de0b8f9d8ea70ddf35cfd/chrome/common/chrome_switches.cc), bukan bukti kertas telah keluar. Browser biasa tetap menyediakan dialog cetak. Aplikasi tidak dapat membaca sensor printer atau mengetahui kertas habis lewat `window.print()`; pesan layar meminta pemeriksaan hasil, tidak mengklaim berhasil tercetak.

## Uji penerimaan di gudang

- Simpan satu cage: label keluar satu kali, customer tetap, siap scan cage berikutnya.
- Simpan dua cage berturut-turut: isi barcode/tujuan pada kedua label cocok dan urut.
- Putuskan printer/kertas habis: penerimaan tetap ada. Periksa antrean cetak Windows sebelum **Cetak ulang label**, karena job lama mungkin masih menunggu; jangan mencetak ganda ketika koneksi kembali.
- Cetak ulang label lama: tidak membuat cage, movement IN, atau order tambahan.
- Scan barcode hasil cetak dengan PDA gudang. Pastikan ukuran, kontras dan bahan stiker cocok untuk cold storage.

Batas verifikasi: uji otomatis dapat membuktikan pengiriman ke mesin cetak browser dengan tujuan PDF virtual, kegagalan memuat label, antrean, timeout dan retry. Script Windows, driver, spooler, hasil kertas dan scanner fisik tetap memerlukan workstation sebenarnya. Model/koneksi printer belum diberikan saat implementasi.

# Poin 10 · QR nomor order di surat jalan

**25 November 2026 · Rilis akhir `1343972`**

Sebelumnya surat jalan hanya menampilkan nomor order sebagai teks. Sekarang setiap salinan memuat QR **Scan nomor order** di samping data pengiriman. Isinya persis nomor outbound yang diminta Forklift Dock saat memuat sebagian isi cage.

Admin dapat membuka **Pratinjau Surat Jalan** sebelum konfirmasi muat. QR sudah bisa dipindai pada tahap ini. Jumlah barang keluar tampil setelah Dock mengonfirmasi muatan.

Pada uji pertama, PDA membaca gambar dekat QR, tetapi gagal menemukan QR pada gambar seluruh halaman A4. Pengujian berikutnya menemukan bahwa kamera perlu mencoba kembali pada frame berikutnya. Versi akhir memakai pencarian menyeluruh pada gambar dari galeri dan pemindaian berulang pada kamera langsung. Tombol untuk pengambilan sebagian menampilkan **Pindai QR surat jalan**.

## Hasil uji

- **PDF.** Dua salinan sebelum muat dan dua salinan setelah muat terbaca sebagai **OUT-261125-0001**. Dokumen versi lama tidak menghasilkan scan.
- **PDA Dock.** Chrome memakai aplikasi rilis dan data QA. Dari tombol **Pindai QR surat jalan**, gambar halaman A4 utuh di galeri berhasil memuat 8 dus (80 kg) tanpa mengetik. Server mengonfirmasi muatan, mutasi keluar tercatat satu kali, dan saldo cage tersisa 32 dus (320 kg).
- **Kamera.** Pada order QA terpisah, kamera virtual Chrome memindai QR langsung dari gambar surat jalan dengan hasil yang sama. Gambar surat jalan lama tanpa QR ditolak dan tidak mengirim konfirmasi muat.
- **Otomatis.** 32 tes lulus dengan 189 asersi, mencakup PDF, pratinjau Admin, nomor order dengan awalan khusus, hak akses, dan pemuatan di Dock. QR juga tersedia pada surat jalan setelah barang keluar.
- **Deploy.** 208 tes frontend dan 149 pemeriksaan templat Blade lulus. Health, login, dan aset pemindai yang disajikan ke PDA produksi mengembalikan HTTP 200.

## Bukti

![Nomor order beserta QR di surat jalan sebelum muat](01-qr-sebelum-muat.png)

[Surat jalan sebelum perbaikan](00-sebelum-surat-jalan.png) · [PDF yang diuji](surat-jalan-yang-dipindai.pdf) · [Gambar A4 yang dipindai](02-gambar-yang-dipindai.png)

[Tombol pada PDA Dock](03-pda-dock.png) · [Scan tersimpan di PDA](04-pda-scan-tersimpan.png) · [Surat jalan sesudah muat](05-surat-jalan-sesudah-muat.png) · [Hasil sebelum](sebelum.json) · [Hasil sesudah](pascarilis.json)

[Gambar yang dibaca kamera virtual](06-frame-kamera-virtual.png) · [Hasil uji kamera](kamera-virtual.json)

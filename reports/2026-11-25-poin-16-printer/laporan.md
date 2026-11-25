# Poin 16 · Pilihan printer timbangan

**25 November 2026**

## Jawaban untuk Kak Ryan

Kak, untuk satu komputer timbangan aku sarankan **TSC TE200 lewat USB**. Setelah profil cetak WMS disetel, Admin bisa cetak tanpa dialog. **TE210** lebih cocok kalau beberapa komputer perlu akses langsung lewat LAN.

## Hasil pengecekan

- Kedua model mendukung thermal transfer 203 dpi. Label 100 × 150 mm dan lebar ribbon 110 mm masuk spesifikasi keduanya. TE210 memiliki port Ethernet. [Spesifikasi resmi TSC, halaman 2](https://fs.tscprinters.com/system/files/te_series_en_web_20261016.pdf#page=2)
- Pengaturan produksi menunjukkan **dua label 100 × 150 mm per cage**. WMS membuat dua halaman, jadi pilih satu salinan saat menyiapkan Chrome. [Panduan komputer timbangan](../../docs/windows-label-printing.md)
- Pada versi aktif `453b25c`, Chrome membuka dua label untuk cage QA **P06003**. PDF unduhan WMS berukuran 100 × 150 mm per halaman. Chrome menghasilkan 99,82 × 149,94 mm per halaman. Barcode dari kedua salinan di masing-masing PDF terbaca secara digital pada 203 dpi. [Screenshot dua label](pratinjau-dua-label.png) · [Hasil pengukuran](hasil-uji-digital.json)
- 22 tes PHP (107 asersi) dan 11 skenario JavaScript cetak label lulus. Uji mencakup ukuran, jumlah salinan, antrean, dan cetak ulang. Uji Chrome sebelumnya juga berhasil mencetak tanpa klik konfirmasi ke printer PDF virtual. [Catatan uji Chrome](../../docs/pdf-compliance-2026-10-29.md)

Poin 16 menunggu pilihan Kak Ryan. Hasil pada Yupo dengan ribbon full resin dan pemindaian label di gudang akan diuji pada poin 17 setelah unit tersedia.

# Pindah Lokasi · Konsep 1

**24 November 2026 · Lanjutan poin 2**

Tampilan desktop tetap memakai tiga kolom. Kartu hijau merangkum nomor cage, pelanggan, SKU, dan lokasi asal. Di bawah pilihan kamar, kode petak dan alasan petak terkunci tampil sejajar. Panel konfirmasi menampilkan rute asal → tujuan.

| Hasil di desktop | Sebelum | Sesudah |
| --- | ---: | ---: |
| Tinggi kartu cage | 140 px | 59 px |
| Tinggi ringkasan konfirmasi sebelum memilih tujuan | 255 px | 90 px |

## Hasil uji

| Pemeriksaan | Hasil |
| --- | --- |
| Chrome desktop, 1536 px | Tiga kolom sejajar. Petak 5-A01 dan 5-A02 berbagi alasan “Selisih 8 hari · maks. 7”. Alasan 5-A06 ada di baris berikutnya. Pilihan kamar dan kolom alasan terlihat utuh. |
| Chrome seluler, 390 dan 320 px | Ketiga panel tersusun dalam satu kolom tanpa gulir horizontal. |
| Pindah cage di QA | Mengganti tujuan memperbarui rute. Alasan 4 karakter menahan konfirmasi, 5 karakter mengaktifkannya. Satu konfirmasi mencatat satu perpindahan dari 5-A05 ke 5-A03. |
| Batas FIFO pada PostgreSQL produksi | Pemeriksaan baca-saja pada petak 1-A11 menerima selisih 7 hari dan menampilkan “Selisih 8 hari · maks. 7” untuk selisih 8 hari. |
| Regresi dan rilis | 61 tes alur lantai dan lajur lulus (486 asersi), 208 tes frontend lulus, dan 149 templat Blade lolos pemeriksaan. Endpoint kesehatan, login, dan CSS aplikasi merespons HTTP 200. |

Chrome memakai kode dan aset rilis dengan data serta transaksi QA di SQLite terpisah. [Hasil Chrome sebelum rilis](hasil-kandidat.json) · [Hasil Chrome setelah deploy dan SHA rilis](hasil-pascarilis.json)

## Screenshot setelah deploy

![Tiga kolom dengan kartu cage ringkas dan alasan petak sejajar](desktop-tiga-kolom.png)

![Konfirmasi perpindahan setelah tujuan dipilih](konfirmasi-pindah.png)

[Tampilan seluler 390 px](seluler-390.png)

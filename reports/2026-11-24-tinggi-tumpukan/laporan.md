# Poin 1 — Tinggi tumpukan maksimal

**Selesai dan aktif pada 24 November 2026.** Seluruh 205 petak lantai di produksi berkapasitas 8 cage. Sebelum revisi, 124 petak berkapasitas 3 dan 81 petak berkapasitas 10.

Supervisor dapat mengubah **Tinggi tumpukan maksimal** di **Pengaturan → Operasional**. Petak lama dan baru mengikuti angka yang sama, termasuk petak yang dibuat lewat impor atau pembuatan massal. Pengaturan menolak batas yang lebih rendah daripada tinggi tumpukan yang ada ditambah antrean peletakannya. Posisi rak fisik tetap satu cage per posisi.

## Tampilan Pengaturan Operasional

Konsep 1 memakai satu baris per aturan. Di desktop, input dan satuan sejajar dengan label. Di ponsel, kontrol berada di bawah keterangan. Garis pemisah hanya tampil di antara baris.

| Pemeriksaan | Hasil |
| --- | --- |
| Jarak form | Padding baris 14 px di desktop dan 12 px di ponsel. Jarak antarkolom 16 px. Jarak ke kontrol di ponsel 6 px. |
| Tampilan Chrome | Lulus pada lebar 1440, 390, dan 320 px. Garis bawah dan garis footer 0 px. Seluruh kontrol muat pada lebar layar. |
| Interaksi | Editor aturan kamar membuka keempat field. Pada salinan data QA, Supervisor menyimpan 8 → 7 → 8 dan memeriksa nilai setelah memuat ulang. |
| Regresi | 17 tes terkait Pengaturan lulus dengan 164 asersi. |
| Produksi | Pengaturan dan Pindah Lokasi aktif bersama pada rilis `c8315d9`. Health, login, dan CSS admin merespons HTTP 200. CSS yang disajikan server cocok dengan aset rilis. |

![Form operasional di desktop](operasional-desktop.png)

[Screenshot ponsel](operasional-ponsel.png) · [Hasil uji tampilan](hasil-ui.json)

## Hasil pengujian kapasitas petak

| Pemeriksaan | Hasil |
| --- | --- |
| Batas peletakan dan pindah cage | Delapan cage bisa diletakkan. Peletakan atau pemindahan cage kesembilan ke petak tersebut ditolak. |
| Tinggi fisik dan reservasi | Satu cage di level 3 dengan satu reservasi membutuhkan 4 tingkat. Batas 3 ditolak dan batas 4 diterima. |
| Hak akses dan validasi | Supervisor bisa mengubah batas. Percobaan simpan oleh Admin serta nilai kosong, nol, negatif, dan pecahan ditolak. |
| Perubahan serentak di PostgreSQL QA | Saat pembuatan petak berjalan bersamaan dengan perubahan batas ke 6, seluruh 206 petak pada salinan QA berakhir dengan kapasitas 6. |
| Integrasi rilis | 102/102 tes alur lantai, lajur, Inbound, dan pengembalian lulus dengan 904 asersi. Seluruh 208 tes frontend dan kompilasi 149 template Blade juga lulus. |
| Server setelah deploy | Pemeriksaan baca-saja menemukan 205/205 petak lantai bernilai 8. Health, login, dan aset peta PDA merespons HTTP 200. |
| Chrome setelah deploy | Pada database QA terpisah, Supervisor mengubah 8 menjadi 6. Setelah halaman dimuat ulang, nilai tetap 6 dan ketiga petak uji menampilkan kapasitas 6. Nilai QA kemudian dikembalikan ke 8. |

Pemeriksaan regresi awal berjalan saat kandidat masih berubah. Kasus yang saat itu gagal sudah lulus pada uji ulang versi akhir, termasuk tes server HTTP lokal dan hitungan okupansi. Ada 18 tes konkurensi khusus MySQL yang dilewati dalam suite SQLite. Untuk poin ini, pengujian konkurensi memakai PostgreSQL seperti server produksi.

## Screenshot uji kapasitas awal

**Pengaturan Supervisor dengan nilai awal 8**

![Tinggi tumpukan maksimal di tab Operasional](pengaturan-8.png)

**Master Lokasi setelah nilai QA diubah menjadi 6**

![Tiga petak uji menunjukkan kapasitas 6](petak-6.png)

Versi aplikasi yang diuji adalah `797211b`. [Rincian hasil uji](hasil-uji.json)

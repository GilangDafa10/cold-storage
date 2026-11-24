## Uji peletakan dan pengambilan

Pada versi awal, Chrome menerima scan manual 5-A01 meskipun 5-A02 kosong. Pengambilan cage belakang saat depan terisi sudah ditolak.

Uji setelah deploy memakai kode rilis aktif dan database QA terpisah. Kapasitas di lajur uji disetel dua cage per petak agar urutan lengkap dapat diperiksa.

| Kondisi | Hasil |
| --- | --- |
| Belakang kosong atau baru terisi satu cage | Scan depan ditolak. Cage pertama dan kedua ditempatkan di belakang. |
| Belakang sudah penuh | Cage ketiga dapat ditempatkan di depan. |
| Depan masih terisi | Scan cage teratas di belakang ditolak. Pesan menampilkan petak depan 5-A01 sebagai penghalang. |
| Cage depan sudah diambil | Cage belakang dapat diambil. Kedua pengambilan tercatat di QA. |
| Pindah dalam satu lajur | Cage dari belakang penuh tidak dapat dipindah ke depan jika hal itu mengosongkan tempat di belakangnya. |
| Petak tunggal atau belakang diblokir | Petak depan yang tersedia tetap dapat menerima cage. |

Pada rilis `7df80e1`, 216 tes integrasi lulus dengan 1.393 asersi. Rangkaian lajur juga lulus di PostgreSQL dan MySQL, masing-masing 31 tes dengan 164 asersi. Di MySQL, saat koneksi kedua melepas reservasi terakhir di belakang, pemeriksaan saat simpan membaca ruang yang baru tersedia dan menolak tujuan depan.

Setelah deploy, health dan login produksi merespons HTTP 200. Pemeriksaan baca-saja pada Master Lokasi menemukan **0 pasangan** petak lantai dengan kamar, blok, dan lajur yang sama serta kedalaman depan dan belakang terdaftar. Penerapan pada lajur fisik memerlukan kedua petak tersebut dipetakan sesuai denah.

![Scan peletakan meminta petak belakang diisi](01-peletakan-belakang.png)

![Scan pengambilan menampilkan petak depan yang menghalangi](02-pengambilan-depan.png)

[Hasil Chrome](hasil-browser.json)

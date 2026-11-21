<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Dokumentasi project

- Produk: [spesifikasi](docs/product/prd.md), [ringkasan](docs/product/PRODUCT.md), dan [alur sistem](docs/product/system-flow.md).
- Desain: [pedoman UI](docs/design/DESIGN_SYSTEM.md), [format tampilan](docs/design/Style%20Format.md), dan [catatan desain](docs/design/DESIGN.md).
- Pengembangan: [pembagian tugas](docs/development/pembagian-tugas.md), [panduan Developer A](docs/development/AGENTS-developer-A.md), dan [Developer B](docs/development/AGENTS-developer-B.md).
- Audit dan revisi: [checklist audit](docs/audits/Checklist%20Audit.md), [review 18 November](docs/revisions/Review%2018%20Nov.pdf), dan [matriks revisi](docs/revisions/Matriks%20Audit%20Revisi%2027%20Okt%202026.md).
- Pengujian manual: [Billing](docs/testing/test-billing.md) dan [Developer A](docs/testing/test-dev-a.md).
- Panduan kerja dan status terbaru tetap di [RULES.md](RULES.md) dan [PROGRESS.md](PROGRESS.md).

## Server lokal Cold Storage dengan OPcache

Hentikan server lokal lama terlebih dahulu, lalu jalankan dari root proyek:

```sh
composer serve:fast
```

Buka `http://localhost:8000/cold-storage/admin`. Launcher mengaktifkan OPcache
hanya untuk proses server ini, tanpa mengubah `php.ini` global. Perubahan kode
PHP tetap diperiksa setiap request. Ctrl+C menghentikan server di terminal tersebut.

Gunakan `composer serve:fast -- --port=8010` untuk port alternatif, atau tambahkan
`--check` untuk memeriksa kesiapan tanpa memulai server. OPcache harus tersedia
pada PHP lokal; launcher memberi pesan jika ekstensi tidak dapat diaktifkan.

Perintah ini hanya menjalankan server web development, bukan queue atau Vite.
`php artisan serve` dan `composer dev` yang lama tetap tersedia, tetapi tidak
otomatis memakai launcher cepat. Lihat [spesifikasi dan petunjuk lengkap](docs/superpowers/specs/2026-10-14-local-navigation-performance-design.md).
Jangan gunakan server built-in ini untuk deployment production.

## Serah terima revisi 29 Oktober 2026

Mulai dari [catatan serah terima](docs/handover-2026-10-29.md) untuk tampilan yang sudah disetujui, hasil merge tim, dan acuan revisi final.

## Deployment Cold Storage

Konfigurasi server, PostgreSQL lokal, prosedur backup/restore, dan hasil
verifikasi migrasi tersedia di [panduan deployment](docs/deployment-local-postgresql.md).
Panduan mencatat kondisi server per 19 Oktober 2026; kredensial dan backup
database tetap disimpan di server, bukan di repository.

## Pintu masuk berdasarkan role

Gunakan `/cold-storage/supervisor` dan `/cold-storage/admin` untuk login
username/password, serta `/cold-storage/forklift` dan `/cold-storage/gate`
untuk username/PIN personal 6 digit. Username menerima huruf besar/kecil.
Setiap form hanya menerima akun aktif dengan role yang sesuai.

Halaman Forklift menampilkan login atau workspace pada URL yang sama.
Link lama `/cold-storage/pda/login` menuju halaman Forklift. Home back office
berada di `/cold-storage/admin/home`; Gate langsung membuka konfirmasi
keluar gudang. Logout kembali ke pintu masuk role akun tersebut.

Tab dalam browser yang sama berbagi sesi. Saat role berbeda masih aktif,
portal menampilkan identitas akun dan pilihan ganti akun. Forklift harus
menggunakan **Ganti Operator** di workspace agar pemeriksaan form, antrean
lokal, serta tugas perangkat tetap dijalankan. Pergantian akun tidak
memindahkan atau menghapus antrean. Halaman login tidak disimpan dalam
cache offline; hanya shell PDA dan asetnya yang disimpan.

## Dataset dummy lengkap

`php artisan db:seed --class=ShowcaseSeeder --force` menambahkan dataset demo
ke database yang dikonfigurasi aplikasi. Buat backup dahulu; jangan memakai
`migrate:fresh` atau menjalankan `DatabaseSeeder` untuk memperbarui server.
Seeder memerlukan satu akun Supervisor aktif dan menggunakan akun Forklift
aktif bila tersedia. Akun, password, PIN, pengaturan, dan data bisnis lama
tidak diubah.

Dataset ditandai `[DEMO]`/`DMO-`: 6 pelanggan, 24 produk, 48 titik lokasi di
kamar `DMO1`–`DMO3`, 162 siklus cage, 168 inbound, 114 outbound, 30 invoice,
serta tarif, histori stok/lokasi, dan contoh kendala PDA. Riwayat mencakup
lima bulan tagihan selesai dan aktivitas 30 hari terakhir, termasuk stok
aktif/Hold/Damaged/expired, antrean scan dan invoice Draft/Terbit/Lunas.
Grafik invoice mengikuti tanggal terbit akhir bulan: pilih **30 Hari** atau
**1 Tahun** untuk melihat tagihan pada contoh bertanggal 20 Oktober 2026.

Seluruh penambahan dilakukan dalam satu transaksi. Marker
`demo.showcase.v1` mencegah duplikasi saat perintah diulang; pengulangan
tidak menggeser tanggal atau mengembalikan data demo yang sudah diedit.
Nomor barcode tetap memakai generator aplikasi. Stok, FIFO, putaway,
partial pick, gate-out dan tagihan dibuat melalui service aplikasi.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

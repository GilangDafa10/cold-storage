# PROGRESS.md — Status Pengerjaan WMS Cold Storage

> **Cara pakai file ini (wajib untuk semua AI Agent):**
> - Sebelum mulai task, cek dulu di sini apakah itemnya sudah `[x]` atau masih `[ ]`.
> - Kalau kamu **baru selesai** mengerjakan satu item (sudah jalan & sudah dites, bukan cuma di-generate kerangkanya) → **update file ini**, ubah `[ ]` jadi `[x]`, dan tambahkan catatan singkat (tanggal + apa yang sebenarnya sudah jalan) di kolom Catatan.
> - Jangan centang kalau baru sebagian (generate model tanpa isi logic, atau resource tanpa validasi bisnis) — pakai status `[~]` (sedang jalan/partial) dan jelaskan di Catatan sisa apa yang belum.
> - Update file ini **di commit yang sama** dengan kode yang menyelesaikan item tsb, supaya progress selalu sinkron dengan kode aktual — jangan percaya centang lama begitu saja, cek kode/DB sungguhan kalau ragu.
> - List dipisah per pemilik modul sesuai `pembagian-tugas.md` §3: **Developer A**, **Developer B**, **Bersama**. Jangan kerjakan item milik developer lain tanpa konfirmasi user (lihat `CLAUDE.md` §2).

Legenda: `[x]` selesai & teruji · `[~]` sedang jalan / partial · `[ ]` belum mulai

---

## Fase 0 — Pondasi Bersama

Acuan: `pembagian-tugas.md` §2

- [x] Setup project Laravel + Filament + DB — **Catatan (2026-08-24):** Laravel 12.67.0 + Filament v3.3.54 (bukan Laravel 11 — branch itu sudah lewat masa dukungan security fix per tanggal ini, lihat commit `bd63148`). DB pakai **Neon PostgreSQL** (bukan MySQL), host **direct** bukan pooler (endpoint `-pooler` gagal untuk migration DDL, lihat catatan di `.env`).
- [ ] Struktur tabel inti sesuai `prd.md` §7 — **Belum ada satu pun** dari: `customers`, `products`, `pallet_types`, `locations`, `rate_cards`, `cages`, `inbound_orders`, `outbound_orders`, `outbound_lines`, `picks`, `stock_movements`, `billing_periods`, `invoices`, `invoice_lines`, `activity_logs`. Baru ada tabel bawaan Laravel (`users`, `cache`, `jobs`).
- [~] Auth + role (Admin, Supervisor, Forklift Driver, Gate/Security) + middleware akses per layar — **Catatan (2026-08-24):** Auth dasar Filament sudah jalan (login/logout, `App\Models\User` implement `FilamentUser::canAccessPanel()`). **Belum ada** kolom `role`, belum ada middleware pembatasan akses per role/layar — saat ini SEMUA user yang login otomatis boleh akses seluruh panel. Lihat komentar di `app/Models/User.php`.
- [ ] Komponen scan barcode HID reusable (dipakai di Putaway, Pick, Gate-Out) — belum dibuat.
- [ ] State machine status cage (`PENDING → STORED → PARTIAL/PICKED → OUT`) — belum ada, karena model `Cage` sendiri belum ada.
- [ ] Konvensi kode: format Cage ID, Code128, layout PDF dasar (A4) — belum disepakati/didokumentasikan.

### Infrastruktur & Deployment (di luar 18 layar, tapi prasyarat kerja semua orang)

- [x] Admin user pertama dibuat — **Catatan (2026-08-24):** `cold@getcore.id`, via `php artisan make:filament-user`. Ini **bukan** Master User (layar 8) — itu masih di bawah, punya Developer B.
- [x] Live di `https://intern.getcore.id/cold-storage` — nginx reverse-proxy (path prefix, full passthrough — bukan strip) + app jalan via `php artisan serve` di-manage pm2 (`cold-storage`, port 8020).
- [x] CI/CD GitHub Actions (`.github/workflows/deploy.yml`) — push/merge ke `main` otomatis: test → SSH ke server → `composer install` → `migrate --force` → restart pm2 → health check. Deploy key terpisah dari key personal, secrets di GitHub Actions repo `Getcore-ID/cold-storage`.
- [x] Server-side notes yang wajib diketahui siapa pun yang deploy/edit infra lagi:
  - PHP built-in server (`php artisan serve`) salah deteksi base URL untuk app yang di-reverse-proxy di bawah subpath → sudah di-fix di `public/index.php` (force `SCRIPT_NAME`). **Jangan dihapus** kalau tidak paham kenapa itu ada di sana.
  - Livewire generate URL script/update-nya sendiri tanpa lewat helper `url()` Laravel — override-nya ada di `app/Providers/AppServiceProvider.php`. Kalau nanti pakai fitur Livewire file upload/preview (`livewire/upload-file`, `livewire/preview-file/{filename}`), route itu **belum** di-override untuk subpath — akan 404 sampai ditambahkan serupa.
  - Symlink `public/cold-storage → .` wajib ada supaya asset statis ke-serve lewat prefix URL — dibuat otomatis tiap deploy oleh `deploy/scripts/deploy.sh`, tidak di-commit ke git (lihat `.gitignore`).

---

## Developer A — Barang Masuk & Lokasi

Acuan: `AGENTS-developer-A.md`. Kerja paralel dengan Developer B di branch `dev-a` (belum di-merge ke `main`).

| # | Layar | Status | Catatan |
|---|---|---|---|
| 3 | Master Customer | [x] | **(2026-08-24)** Model+migration+`CustomerResource` jalan, CRUD teruji (create/read/relasi/delete via tinker terhadap Neon). |
| 4 | Master Produk | [x] | **(2026-08-24)** Model+migration+`ProductResource` jalan, relasi `belongsTo(Customer)` teruji, unique index `(customer_id, kode)`. |
| 5 | Master Jenis Palet | [x] | **(2026-08-24)** Model+migration+`PalletTypeResource` jalan, `tare_kg` teruji — dipakai `LocationSuggestionService`/penimbangan nanti untuk auto-deduct. |
| 6 | Master Lokasi (+ import CSV) | [~] | **(2026-08-24)** Model+migration+`LocationResource` jalan & teruji (default kapasitas=1, status=aktif, badge warna). `LocationImporter` (`make:filament-importer`, bukan `make:filament-import` — command lama tidak ada di Filament 3.3.54) sudah wired ke `ImportAction` di header tabel, upsert by `kode`. **Belum diuji end-to-end lewat UI upload CSV asli** — tandai partial sampai ada verifikasi manual. |
| 9 | Inbound Order (list + form) | [ ] | |
| 10 | Layar Penimbangan & Buat Cage | [ ] | Termasuk logic auto-deduct tare, generate Cage ID + barcode Code128 — **perlu kesepakatan format Cage ID/barcode dulu dengan Developer B (lihat Fase 0)** |
| 11 | Cetak Label Cage | [ ] | Perlu base PDF template disepakati dulu dengan B |
| 12 | Layar Scan Putaway (mobile) | [ ] | Butuh komponen scan barcode HID dari Fase 0 dulu (shared dengan B, belum dibuat siapa pun) |

---

## Developer B — Barang Keluar & Uang

Acuan: `AGENTS-developer-B.md`. **Belum ada satu pun yang dimulai** — bisa mulai dari Master Tarif & Master User dulu (tidak perlu nunggu Developer A, lihat `pembagian-tugas.md` §5.5).

| # | Layar | Status | Catatan |
|---|---|---|---|
| 7 | Master Tarif | [ ] | |
| 8 | Master User | [ ] | Beda dari 1 admin user yang sudah ada — ini CRUD resource-nya |
| 13 | Outbound Order (list + form) | [ ] | Form-nya bisa dibangun sebelum FIFO jalan (§5.5) |
| 14 | Pick List + FIFO (dengan tombol override) | [ ] | Wajib nunggu ada cage `STORED` dari Developer A |
| 15 | Layar Scan Pick (mobile) | [ ] | Butuh komponen scan barcode HID dari Fase 0, & barcode cage dari Inbound A |
| 16 | Layar Scan Gate-Out (mobile) | [ ] | Wajib nunggu Scan Pick jalan (status `PICKED`) |
| 18 | Invoicing (list, generate, cetak) | [ ] | Wajib nunggu cage `STORED` dengan `tgl_masuk` valid + `stock_movements` terisi |

---

## Bersama

Acuan: `pembagian-tugas.md` §3 tabel "Bersama".

| # | Layar | Status | Catatan |
|---|---|---|---|
| 1 | Login | [~] | **(2026-08-24)** Login/logout admin sudah jalan di `/cold-storage/admin/login`. Belum ada pembedaan akses per role (Admin/Supervisor/Driver/Security) — lihat item role di Fase 0. |
| 2 | Dashboard | [ ] | Masih halaman default Filament (widget "Welcome" + versi Filament). Belum ada widget okupansi, inbound/outbound hari ini, stock mendekati expiry. |
| 17 | Laporan (Stock by Location, Aging, Okupansi — sisi A; Outbound, Movement — sisi B) | [ ] | Belum dimulai sama sekali. |

---

## Referensi Cepat

- Detail aturan bisnis & skema tabel lengkap → `prd.md`
- Diagram alur proses → `system-flow.md`
- Siapa nunggu siapa (dependency) → `pembagian-tugas.md` §5
- Aturan generator/scaffolding, standar response JSON → `RULES.md`

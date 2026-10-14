# Revisi sistem hasil audit 14 Oktober 2026

Urutan sistem lalu UI mengikuti arahan user setelah laporan cross-check audit.

## Berat historis

Berat masuk berasal dari movement IN per siklus cage. Cage lama tanpa IN memakai
rekonstruksi berat sisa + movement OUT. Perhitungan berupa query agregat agar
Laporan Inbound, Excel, PDF, Tanda Terima, dan angka berat masuk dashboard memakai
sumber yang sama. Berat stok berjalan tetap memakai net_kg.

## Billing

Pertahankan mesin bersama preview/generate, tanggal keluar gate-out, minimum hari
per baris, dan ledger anti-dobel-tagih. Tambahkan regresi contoh audit: masuk 250
kg 16 September, pick 220 kg 23 September, sisa 30 kg. Uji gate-out September,
gate-out Oktober, belum gate-out, dan OUT yang sudah ditagih rumus lama.
Sediakan command read-only untuk menampilkan movement, tanggal keluar billing,
invoice lama, dan rencana sebelum/sesudah penyaringan ledger. Kasus production
A-0002 harus disimpulkan dari data server, bukan diasumsikan dari screenshot.

## Rekonsiliasi data lama

Command default dry-run, penerapan melalui --apply. Sinkronkan status inbound
berdasarkan cage, lengkapi metadata FIFO kosong tanpa menimpa snapshot asli.
Jika aturan asli tidak tersedia, jelaskan bahwa kelompok direkonstruksi memakai
aturan sekarang dan alasan rekomendasi asli tidak tersedia. Code lama dapat
diisi dengan --codes hanya untuk cage yang mempunyai lokasi dan identitas
lengkap, memakai format aktif dan qty awal. Jangan membuat lokasi/tanggal scan,
mengubah barcode aset, berat, movement, pilihan pick, atau invoice historis.
Semua penerapan dicatat di activity log dan idempotent.

## Override

Kebijakan yang sudah disetujui tetap berlaku: expired atau kelompok berbeda
dapat dipilih manual dengan alasan dan log. Perkuat validasi server untuk role,
customer, SKU, status stok, qty tersedia, reservasi, dan pick yang sudah discan.
Jangan mengurangi qty rencana diam-diam ketika kandidat tidak mencukupi.

## Expiry dan dokumen

Siapkan hitungan serta daftar stok expired terpisah di backend untuk fase UI.
Hubungkan rangkap/label lembar Tanda Terima dan Surat Jalan ke template yang
sudah ada. Cetak ulang Tanda Terima tetap memakai berat masuk historis.

## Verifikasi dan batas

Gunakan test database terisolasi untuk laporan historis, billing preview versus
generate, legacy ledger, dry-run/idempotensi, validasi override, expiry, dan PDF.
UI mobile/tab/sidebar serta identitas dan tarif nyata customer dikerjakan
sesudah tahap sistem. Penerapan data production dilakukan oleh bot server dengan
command terdokumentasi; tidak ada migrasi data otomatis saat deploy.

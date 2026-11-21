# Panduan AI untuk seluruh repository

Baca dan ikuti [RULES.md](RULES.md), terutama **§0: Fokus pada inti task**,
sebelum mengerjakan perubahan. Instruksi terbaru pengguna menentukan cakupan task.

- Kerjakan hanya permintaan pengguna dan perubahan yang diperlukan agar hasilnya berfungsi.
- Gunakan pemeriksaan yang sebanding dengan perubahan; jangan memperluas revisi kecil menjadi audit atau penyiapan lingkungan uji baru tanpa kebutuhan nyata.
- Temuan di luar task cukup dilaporkan singkat, jangan langsung diperbaiki.
- Untuk UI, ikuti RULES.md §0.1: utamakan Filament/utility Tailwind yang tersedia,
  gunakan token bersama, dan buat class custom hanya untuk pola berulang atau
  kebutuhan khusus. Pastikan utility tambahan terkompilasi dan dimuat halaman.
- Baca bagian [PROGRESS.md](PROGRESS.md) serta panduan modul yang relevan:
  [Developer A](docs/development/AGENTS-developer-A.md) untuk Inbound/lokasi atau
  [Developer B](docs/development/AGENTS-developer-B.md) untuk Outbound/billing.
- Acuan tampilan: [Style Format](docs/design/Style%20Format.md).
- Catat hasil secara singkat di PROGRESS.md. Commit dan push hanya jika diminta pengguna.

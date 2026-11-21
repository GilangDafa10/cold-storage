# CLAUDE.md — Entry Point untuk AI Coding Agent

> File ini dibaca otomatis oleh Claude Code di awal sesi kerja di root proyek ini.
> Proyek: **WMS Cold Storage** · Stack: Laravel 11 + Filament + PostgreSQL/MySQL

---

## 0. Langkah Pertama — WAJIB

**Fokus pada inti task:** ikuti [RULES.md §0](RULES.md#0-fokus-pada-inti-task--arahan-pemilik-17-november-2026).
Jangan memperluas revisi kecil menjadi audit atau penyiapan lingkungan uji baru
tanpa kebutuhan nyata; pilih pemeriksaan yang sebanding dengan dampak perubahan.

**Styling UI:** ikuti RULES.md §0.1. Utamakan Filament/utility Tailwind yang
tersedia, token bersama, serta class custom untuk pola berulang/kebutuhan khusus.
Pastikan utility tambahan benar-benar terkompilasi dan dimuat pada halaman admin.

Sebelum menulis kode apa pun, baca dulu file-file berikut **sesuai urutan dan konteks siapa yang sedang kerja**:

1. **`RULES.md`** — aturan kerja wajib untuk AI agent (scaffolding-first, standar response JSON, larangan). Berlaku untuk siapa pun, di modul mana pun.
2. **`docs/product/prd.md`** — spesifikasi produk lengkap: 18 layar, skema DB, alur bisnis, checklist penerimaan.
3. **`docs/product/system-flow.md`** — diagram alur sistem (inbound, putaway, outbound, invoicing, status lifecycle cage).
4. **`docs/development/pembagian-tugas.md`** — pembagian modul antar developer + peta dependency (§5) siapa nunggu siapa.
5. **`PROGRESS.md`** — status pengerjaan terkini: apa yang sudah selesai & teruji, apa yang masih jalan, apa yang belum dimulai, dipisah per Developer A/B/Bersama. **Wajib dicek dulu** sebelum mulai task (supaya tidak mengerjakan ulang atau mengasumsikan sesuatu sudah ada padahal belum), dan **wajib di-update** (centang `[x]` + catatan singkat) begitu task selesai & sudah dites — dalam commit yang sama dengan kodenya.
6. **Lalu, pilih SATU sesuai siapa yang kamu bantu:**
   - Kerja di sisi **Barang Masuk & Lokasi** (Master Data, Inbound, Penimbangan, Cetak Label, Scan Putaway) → baca **`docs/development/AGENTS-developer-A.md`**
   - Kerja di sisi **Barang Keluar & Uang** (Master Tarif/User, Outbound, FIFO, Scan Pick, Scan Gate-Out, Invoicing) → baca **`docs/development/AGENTS-developer-B.md`**

**Jangan campur konteks.** Kalau tidak jelas task ini punya siapa, cek tabel §1 di masing-masing `docs/development/AGENTS-developer-*.md`, atau tanya dulu ke user sebelum mulai.

---

## 1. Peta Cepat — File Mana untuk Kebutuhan Apa

| Kebutuhan | Baca file |
|---|---|
| Aturan generator (`artisan make:...`), standar response JSON, larangan umum | `RULES.md` |
| Detail 18 layar, skema tabel lengkap, aturan bisnis, checklist penerimaan | `docs/product/prd.md` |
| Diagram alur proses (mermaid): inbound → putaway → outbound → invoicing | `docs/product/system-flow.md` |
| Siapa pegang modul apa, siapa nunggu siapa (dependency), timeline fase | `docs/development/pembagian-tugas.md` |
| **Apa yang sudah selesai/belum, per modul** — cek sebelum mulai, update setelah selesai | `PROGRESS.md` |
| Task spesifik modul Inbound/Putaway/Master Data (sisi A) | `docs/development/AGENTS-developer-A.md` |
| Task spesifik modul Outbound/FIFO/Invoicing (sisi B) | `docs/development/AGENTS-developer-B.md` |

---

## 2. Aturan Lintas Modul yang Tidak Boleh Dilanggar Siapa Pun

Ringkasan dari `RULES.md` §7 — detail lengkap tetap wajib dibaca dari sana:

- Status cage hanya: `PENDING → STORED → PARTIAL/PICKED → OUT`. Jangan tambah status baru tanpa persetujuan.
- Saat partial pick: `tgl_masuk`, Cage ID, dan barcode cage sisa **tidak boleh berubah**.
- **[Revisi P0 Item 1 & 2, 2026-09-22]** Cage ID & barcode bukan lagi kolom di `cages` — sudah pindah ke tabel `cage_assets` (identitas fisik permanen, didaftarkan sekali, dipakai ulang lintas banyak siklus inbound), terhubung lewat `cages.cage_asset_id`. Barcode symbology balik ke Code128. Detail & alasan di `RULES.md` §7.
- **[Aturan Billing FINAL, Paket Billing v2, 2026-09-27 — menggantikan catatan Item 3/Gap 1/Gap 2]** Satu customer = **satu invoice per bulan kalender** (tanggal terbit = akhir bulan tagihan); pricing type **per cage**; hari **inklusif**; basis Day dihitung **per bulan** (minimum 10 hari per baris keluar, sisa tanpa minimum); tanggal keluar = **tanggal gate-out**; basis Month = bulan penuh rolling + sisa hari (tarif÷30); biaya Inbound/Outbound/Plug In/Overtime = **basis Transaction** (tarif di rate card). Generate: bulan harus sudah berakhir, ditagih berurutan, invoice Terbit/Lunas tidak pernah diubah; anti-dobel lewat `ledger_key`. Detail & alasan di `RULES.md` §7.
- FIFO dihitung per kombinasi `customer_id + product_id`, bukan global.
- Kalau task menyentuh modul **milik developer lain** (lihat tabel di `docs/development/AGENTS-developer-A.md` §2 atau `docs/development/AGENTS-developer-B.md` §2), **stop dan konfirmasi ke user dulu** — jangan langsung dikerjakan, berisiko bentrok dengan kerja paralel.

---

## 3. Kalau Ragu

Ikuti prinsip yang sama di semua file rule proyek ini: **berhenti dan tanya, jangan diasumsikan sendiri** — terutama untuk perubahan skema tabel `cages`/`stock_movements`, format barcode, atau apa pun yang dipakai bersama kedua sisi (lihat titik integrasi di `docs/development/AGENTS-developer-A.md` §7 dan `docs/development/pembagian-tugas.md` §6).

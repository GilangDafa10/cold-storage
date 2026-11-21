# PT Kent Coldstorage Jakarta

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Admin dan Supervisor mengelola operasi gudang dari browser kantor. Driver
forklift memakai layar konfirmasi peletakan/pengambilan di perangkat genggam.
Gate/Security mengonfirmasi barang keluar. Hak akses mengikuti role yang ada.

## Product Purpose

Menghubungkan inbound, penimbangan cage, lokasi penyimpanan, outbound, dan
penagihan, dengan stok serta jejak aktivitas yang dapat diperiksa.

## Operating Context

Satu gudang cold storage; barcode Code128 melalui scanner HID atau input
manual. Bahasa antarmuka Indonesia. Home merupakan ringkasan operasional;
angka berdasarkan periode dan snapshot stok saat ini memiliki arti berbeda.

## Capabilities and Constraints

Codebase Laravel 12 dan Filament v3 dengan Livewire SPA. Spesifikasi awal
menyebut Laravel 11; versi aktual mengikuti composer.json dan lockfile.
FIFO, reservasi, expiry, penimbangan, billing, dan hak akses sudah memiliki
pengujian dan tidak diubah dalam redesign Home/kerangka navigasi.
Tidak ada fitur AI assistant, mode offline, atau integrasi perangkat baru.

## Brand Commitments

Nama PT Kent Coldstorage Jakarta dan logo public/images/logo-pt-kent.png
dipertahankan. Pengguna menyetujui referensi video untuk Home, header, dan
sidebar: tampilan terang, sidebar ramping/collapsible, aksen hijau sesuai logo PT Kent, responsif.
Pola visual ini juga diterapkan ke halaman transaksi, Master Data, Laporan,
Pengaturan, dan Login pada revisi lanjutan 15 Oktober 2026. Aturan bisnis dan
hak akses dipertahankan.

## Evidence on Hand

docs/product/prd.md, RULES.md, docs/product/system-flow.md, PROGRESS.md, test aplikasi, dan widget
operasional yang sudah berjalan. Referensi video diberikan pengguna pada
15 Oktober 2026. Data dashboard harus berasal dari query yang ada, bukan
angka atau tren contoh.

## Product Principles

- Pertahankan arti angka, aturan bisnis, serta akses tiap peran.
- Prioritaskan informasi operasional yang dapat ditindaklanjuti.
- Navigasi dan kontrol harus bekerja pada desktop maupun ponsel.
- Tampilan baru tidak boleh menunda konten atau menambah dependency berat.

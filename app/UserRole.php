<?php

namespace App;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ScanGateOut;

/**
 * Empat role per prd.md §4 — jangan tambah nilai baru tanpa persetujuan.
 * Matriks akses persis mengikuti prd.md §4 & system-flow.md §8:
 *
 * | Role            | Akses                                             |
 * |-----------------|----------------------------------------------------|
 * | Supervisor      | Semua layar, termasuk Master Tarif/User & hapus data |
 * | Admin           | Semua layar KECUALI Master User & Master Tarif      |
 * | Forklift Driver | HANYA Scan Putaway & Scan Pick                      |
 * | Gate/Security   | HANYA Scan Gate-Out                                 |
 *
 * Keputusan yang dibuat sadar karena prd.md tidak eksplisit menyebutnya:
 * "hapus data" cuma disebut di baris Supervisor, jadi Admin TIDAK bisa
 * hapus record di layar manapun (cuma create/update/view) — kalau ini
 * salah baca, tinggal ubah `canDelete()` di sini, satu tempat saja.
 */
enum UserRole: string
{
    case ADMIN = 'admin';
    case SUPERVISOR = 'supervisor';
    case FORKLIFT_DRIVER = 'forklift_driver';
    case GATE_SECURITY = 'gate_security';

    public function label(): string
    {
        return match ($this) {
            self::ADMIN => 'Admin',
            self::SUPERVISOR => 'Supervisor / Owner',
            self::FORKLIFT_DRIVER => 'Forklift Driver',
            self::GATE_SECURITY => 'Gate / Security',
        };
    }

    public function portalSlug(): string
    {
        return match ($this) {
            self::ADMIN => 'admin',
            self::SUPERVISOR => 'supervisor',
            self::FORKLIFT_DRIVER => 'forklift',
            self::GATE_SECURITY => 'gate',
        };
    }

    public function usesPin(): bool
    {
        return in_array($this, [self::FORKLIFT_DRIVER, self::GATE_SECURITY], true);
    }

    public function portalUrl(): string
    {
        return url('cold-storage/'.$this->portalSlug());
    }

    /**
     * Layar "back office" biasa (Master Data selain User/Tarif, Inbound,
     * Outbound, Invoicing, Laporan, Dashboard) — semua KECUALI dua role
     * mobile-only yang dibatasi "HANYA" di prd.md §4.
     */
    public function canAccessBackOffice(): bool
    {
        return in_array($this, [self::ADMIN, self::SUPERVISOR], true);
    }

    /** Halaman pertama sesuai pekerjaan masing-masing role. */
    public function landingUrl(): string
    {
        return match ($this) {
            self::FORKLIFT_DRIVER => $this->portalUrl(),
            self::GATE_SECURITY => ScanGateOut::getUrl(),
            default => Dashboard::getUrl(),
        };
    }

    /**
     * Master User & Master Tarif — Admin eksplisit dikecualikan di prd.md
     * §4 ("kecuali setting user & tarif"), cuma Supervisor.
     */
    public function canManageUsersAndRates(): bool
    {
        return $this === self::SUPERVISOR;
    }

    /**
     * Hapus record di layar manapun — cuma Supervisor yang disebut prd.md
     * ("termasuk ... hapus data"), lihat catatan keputusan di atas class.
     */
    public function canDelete(): bool
    {
        return $this === self::SUPERVISOR;
    }

    /**
     * Revisi Billing C1: membuka kembali (status mundur: Terbit/Lunas ->
     * Draft/Terbit) invoice hanya untuk Supervisor. Metode sendiri (bukan
     * pinjam canDelete) supaya maknanya jelas dan bisa diatur terpisah.
     */
    public function canReopenInvoice(): bool
    {
        return $this === self::SUPERVISOR;
    }

    public function canIssueInvoice(): bool
    {
        return $this === self::SUPERVISOR;
    }

    public function canAdjustInvoiceCharges(): bool
    {
        return $this === self::SUPERVISOR;
    }

    public function canRecordActualGateOut(): bool
    {
        return in_array($this, [self::ADMIN, self::SUPERVISOR], true);
    }

    public function canScanPutaway(): bool
    {
        return in_array($this, [self::ADMIN, self::SUPERVISOR, self::FORKLIFT_DRIVER], true);
    }

    public function canScanPick(): bool
    {
        return in_array($this, [self::ADMIN, self::SUPERVISOR, self::FORKLIFT_DRIVER], true);
    }

    public function canViewGateOut(): bool
    {
        return $this->canAccessBackOffice() || $this === self::GATE_SECURITY;
    }

    public function canScanGateOut(): bool
    {
        return $this->canAccessBackOffice();
    }
}

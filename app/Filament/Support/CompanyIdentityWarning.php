<?php

namespace App\Filament\Support;

use Filament\Tables\Actions\Action;

/**
 * Review 2 O5 (2026-09-07): identitas perusahaan (Pengaturan > Identitas
 * Perusahaan) masih kosong di database demo -- akibatnya Label Cage,
 * Tanda Terima, Surat Jalan, dan Invoice semuanya tercetak dengan tulisan
 * placeholder "Nama Perusahaan" (default config/print.php::company.name),
 * sampai ke tangan customer & supir truk tanpa identitas perusahaan sama
 * sekali. Review eksplisit bilang mengisi datanya sendiri BUKAN pekerjaan
 * developer (butuh input pemilik proyek, lihat Pengaturan.php), tapi
 * "pertimbangkan menambah peringatan bila dokumen dicetak sementara
 * identitas belum diisi" -- itu yang dikerjakan di sini.
 *
 * Pola SAMA dengan banner DRAFT (Review #1 T-4, lihat
 * InboundOrderResource/OutboundOrderResource): requiresConfirmation()
 * SEBELUM PDF dibuka, BUKAN ikut tercetak di dalam PDF-nya sendiri --
 * supaya yang lihat peringatan itu operator/admin yang klik tombolnya,
 * bukan customer yang pegang kertasnya.
 */
class CompanyIdentityWarning
{
    /**
     * Placeholder literal dari config/print.php::company.name -- kalau
     * masih persis ini (atau kosong), berarti Pengaturan > Identitas
     * Perusahaan belum pernah diisi sama sekali.
     */
    public static function isIncomplete(): bool
    {
        $name = config('print.company.name');

        return blank($name) || $name === 'Nama Perusahaan';
    }

    public static function modalHeading(): string
    {
        return '⚠ Identitas perusahaan belum diisi';
    }

    public static function modalDescription(): string
    {
        return 'Pengaturan > Identitas Perusahaan masih kosong — dokumen ini akan tercetak dengan placeholder "Nama Perusahaan", bukan nama perusahaan sesungguhnya. Isi dulu di halaman Pengaturan supaya dokumen yang dipegang customer/supir terlihat profesional.';
    }

    /**
     * Tempel konfirmasi peringatan ke action cetak PDF yang BELUM punya
     * requiresConfirmation() sama sekali -- cuma benar-benar muncul kalau
     * identitas memang belum diisi (dicek ulang saat tombol diklik,
     * bukan dibekukan saat halaman dimuat).
     *
     * PENTING: modalHeading/modalDescription/modalSubmitActionLabel di
     * sini WAJIB closure yang balikin null kalau lengkap -- Filament
     * menentukan apakah modal muncul lewat hasCustomModalHeading()/
     * hasModalDescription() (isi bukan null), TIDAK murni dari kondisi
     * requiresConfirmation() itu sendiri (lihat
     * Filament\Actions\Concerns\CanOpenModal::shouldOpenModal()). String
     * statis di sini akan bikin modal SELALU muncul walau identitas
     * sudah lengkap -- justru kebalikan dari yang dimaksud.
     */
    public static function confirmBeforePrint(Action $action): Action
    {
        return $action
            ->requiresConfirmation(fn (): bool => static::isIncomplete())
            ->modalHeading(fn (): ?string => static::isIncomplete() ? static::modalHeading() : null)
            ->modalDescription(fn (): ?string => static::isIncomplete() ? static::modalDescription() : null)
            ->modalSubmitActionLabel(fn (): ?string => static::isIncomplete() ? 'Tetap Cetak' : null);
    }
}

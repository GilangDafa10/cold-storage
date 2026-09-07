<?php

namespace Tests\Feature;

use App\Filament\Support\CompanyIdentityWarning;
use Filament\Tables\Actions\Action;
use Tests\TestCase;

/**
 * Review 2 O5 (2026-09-07): "pertimbangkan menambah peringatan bila
 * dokumen dicetak sementara identitas belum diisi". Dites langsung di
 * level helper (bukan cuma lewat halaman) supaya perilaku
 * requiresConfirmation()-nya dibuktikan literal -- termasuk perangkap
 * nyata yang sempat ditemukan saat menulis ini: modalHeading/modalDescription
 * WAJIB closure, string statis bikin modal SELALU muncul (lihat komentar
 * panjang di CompanyIdentityWarning::confirmBeforePrint()).
 */
class CompanyIdentityWarningTest extends TestCase
{
    protected function tearDown(): void
    {
        config(['print.company.name' => 'Nama Perusahaan']);

        parent::tearDown();
    }

    public function test_is_incomplete_true_for_default_placeholder(): void
    {
        config(['print.company.name' => 'Nama Perusahaan']);

        $this->assertTrue(CompanyIdentityWarning::isIncomplete());
    }

    public function test_is_incomplete_true_for_blank_name(): void
    {
        config(['print.company.name' => '']);

        $this->assertTrue(CompanyIdentityWarning::isIncomplete());
    }

    public function test_is_incomplete_false_once_real_name_is_set(): void
    {
        config(['print.company.name' => 'PT Cold Storage Sejahtera']);

        $this->assertFalse(CompanyIdentityWarning::isIncomplete());
    }

    public function test_confirm_before_print_shows_modal_when_identity_incomplete(): void
    {
        config(['print.company.name' => 'Nama Perusahaan']);

        $action = CompanyIdentityWarning::confirmBeforePrint(Action::make('cetak'));

        // hasCustomModalHeading()/hasModalDescription() adalah gerbang yang
        // sebenarnya dipakai Filament (Actions\Concerns\CanOpenModal::shouldOpenModal())
        // untuk memutuskan modal muncul atau tidak -- dites langsung di sini,
        // bukan lewat shouldOpenModal() penuh (butuh konteks table/Livewire
        // yang tidak ada di test unit murni ini).
        $this->assertTrue($action->hasCustomModalHeading());
        $this->assertTrue($action->hasModalDescription());
        $this->assertSame('⚠ Identitas perusahaan belum diisi', $action->getModalHeading());
        $this->assertNotNull($action->getModalDescription());
    }

    /**
     * Ini kasus yang paling penting untuk dites eksplisit -- kalau
     * modalHeading/modalDescription ditulis balik ke string statis
     * (bukan closure), test ini yang akan gagal duluan.
     */
    public function test_confirm_before_print_does_not_show_modal_once_identity_is_filled(): void
    {
        config(['print.company.name' => 'PT Cold Storage Sejahtera']);

        $action = CompanyIdentityWarning::confirmBeforePrint(Action::make('cetak'));

        $this->assertFalse($action->hasCustomModalHeading());
        $this->assertFalse($action->hasModalDescription());
    }
}

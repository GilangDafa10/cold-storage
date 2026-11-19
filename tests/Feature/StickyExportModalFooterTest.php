<?php

namespace Tests\Feature;

use Filament\Actions\Action;
use Filament\Tables\Actions\ExportAction;
use Filament\Tables\Actions\ImportAction;
use Tests\TestCase;

/**
 * Review 3 S9 (2026-09-08): "Tombol di modal Export jatuh di bawah
 * layar. Pada tinggi jendela 800px, tombol Ekspor/Batal hampir tidak
 * terlihat karena daftar kolomnya panjang." Filament sudah punya solusi
 * resmi untuk ini (->stickyModalFooter(), lihat
 * vendor/filament/actions/src/Concerns/CanOpenModal.php) -- defaultnya
 * SENGAJA cuma aktif untuk modal gaya slide-over, bukan modal biasa
 * yang dipakai ExportAction/ImportAction di app ini. AdminPanelProvider::boot()
 * mendaftarkan ->stickyModalFooter() GLOBAL lewat configureUsing() --
 * berlaku ke SEMUA instance di panel ini (belasan titik pemakaian
 * ->exporter(), tidak diulang manual satu-satu), termasuk yang
 * ditambahkan nanti.
 */
class StickyExportModalFooterTest extends TestCase
{
    public function test_actions_have_one_close_control_and_keep_cancel_when_x_is_disabled(): void
    {
        foreach ([Action::class, \Filament\Forms\Components\Actions\Action::class, \Filament\Tables\Actions\Action::class] as $class) {
            $action = $class::make('singleClose');
            $this->assertTrue($action->hasModalCloseButton());
            $this->assertNull($action->getModalCancelAction());
            $action->modalCloseButton(false);
            $this->assertNotNull($action->getModalCancelAction());
        }
    }

    public function test_export_action_modal_footer_is_sticky_globally(): void
    {
        $action = ExportAction::make('export');

        $this->assertTrue($action->isModalFooterSticky());
    }

    public function test_import_action_modal_footer_is_sticky_globally_too(): void
    {
        // Pola bug yang SAMA persis (form panjang, modal biasa) berlaku
        // untuk Import juga (mis. Lokasi CSV) -- disertakan sekalian,
        // bukan menunggu dilaporkan terpisah.
        $action = ImportAction::make('import');

        $this->assertTrue($action->isModalFooterSticky());
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Widgets\RecentActivityWidget;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RecentActivityWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_shows_latest_activity_first(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        ActivityLog::create(['user_id' => $user->id, 'aksi' => 'inbound.buat_cage', 'tabel' => 'cages', 'record_id' => 1, 'waktu' => now()->subHours(2)]);
        $latest = ActivityLog::create(['user_id' => $user->id, 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => 2, 'waktu' => now()]);

        // Review 3 S4 (2026-09-08): kolom "Aksi" sekarang diformat lewat
        // ActivityLogger::label() ("Scan Putaway", "Buat Cage"), bukan
        // kode mentah lagi -- assertion diupdate supaya cocok dengan
        // teks yang SUNGGUHAN dirender ke user sekarang.
        Livewire::test(RecentActivityWidget::class)
            ->assertOk()
            ->assertSee('Konfirmasi Peletakan')
            ->assertSeeInOrder(['Konfirmasi Peletakan', 'Buat Cage']);
    }

    /**
     * Review 3 S4: kode mentah tidak boleh bocor sama sekali lagi.
     */
    public function test_raw_action_code_never_leaks_to_rendered_html(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        ActivityLog::create(['user_id' => $user->id, 'aksi' => 'invoicing.generate', 'tabel' => 'invoices', 'record_id' => 1, 'waktu' => now()]);

        Livewire::test(RecentActivityWidget::class)
            ->assertOk()
            ->assertDontSee('invoicing.generate')
            ->assertSee('Generate Invoice');
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->gateSecurity()->create());

        $this->assertFalse(RecentActivityWidget::canView());
    }
}

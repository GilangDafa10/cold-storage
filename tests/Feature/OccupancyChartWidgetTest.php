<?php

namespace Tests\Feature;

use App\Filament\Widgets\OccupancyChartWidget;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OccupancyChartWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_computes_kosong_sebagian_penuh_matching_occupancy_summary(): void
    {
        $this->actingAs(User::factory()->create());

        // Sama persis data yang dipakai LaporanOkupansi/LocationSuggestionService
        // -- widget ini cuma membungkus Location::occupancySummary(), TIDAK
        // menghitung ulang dengan definisi sendiri.
        Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1', 'kapasitas' => 10]);
        Location::create(['kode' => 'A-02-1', 'chamber' => 'A', 'baris' => '02', 'level' => '1', 'kapasitas' => 10]);

        $counts = Livewire::test(OccupancyChartWidget::class)->instance()->computeCounts();

        $this->assertSame(Location::occupancySummary()['kosong'], $counts['kosong']);
        $this->assertSame(Location::occupancySummary()['sebagian'], $counts['sebagian']);
        $this->assertSame(Location::occupancySummary()['penuh'], $counts['penuh']);
        $this->assertSame(2, $counts['kosong']); // 2 lokasi, tidak ada cage sama sekali
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());

        $this->assertFalse(OccupancyChartWidget::canView());
    }
}

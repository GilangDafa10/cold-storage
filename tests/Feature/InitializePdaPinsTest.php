<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InitializePdaPinsTest extends TestCase
{
    use RefreshDatabase;

    public function test_initialization_only_fills_missing_active_operator_pins_and_never_prints_them(): void
    {
        $first = User::factory()->forkliftDriver()->create();
        $second = User::factory()->forkliftDriver()->create();
        $existing = User::factory()->forkliftDriver()->create(['pda_pin' => '375928']);
        $oldHash = $existing->pda_pin;
        $inactive = User::factory()->forkliftDriver()->create(['is_active' => false]);
        $admin = User::factory()->admin()->create();
        $path = sys_get_temp_dir().'/pda-pin-test-'.bin2hex(random_bytes(6)).'.txt';
        try {
            $this->artisan('pda:initialize-pins', ['--output' => $path])->assertSuccessful();
            $text = file_get_contents($path);
            preg_match_all('/PIN: ([0-9]{6})/', $text, $matches);
            $this->assertCount(2, $matches[1]);
            $this->assertNotSame($matches[1][0], $matches[1][1]);
            $this->assertTrue(Hash::check($matches[1][0], $first->fresh()->pda_pin));
            $this->assertTrue(Hash::check($matches[1][1], $second->fresh()->pda_pin));
            $this->assertSame(0600, fileperms($path) & 0777);
            $this->assertSame($oldHash, $existing->fresh()->pda_pin);
            $this->assertNull($inactive->fresh()->pda_pin);
            $this->assertNull($admin->fresh()->pda_pin);
            $hash = $first->fresh()->pda_pin;
            $this->artisan('pda:initialize-pins', ['--output' => $path])->assertFailed();
            $this->assertSame($hash, $first->fresh()->pda_pin);
        } finally {
            @unlink($path);
        }
    }
}

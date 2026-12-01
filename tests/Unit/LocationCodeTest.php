<?php

namespace Tests\Unit;

use App\Support\LocationCode;
use PHPUnit\Framework\TestCase;

class LocationCodeTest extends TestCase
{
    public function test_location_segments_keep_the_exact_code_and_share_the_map_palette(): void
    {
        $palette = json_decode(file_get_contents(dirname(__DIR__, 2).'/resources/data/warehouse-room-colors.json'), true);
        foreach ($palette as $room => $colors) {
            $code = $room.'-03-05';
            $html = LocationCode::html($code)->toHtml();
            $this->assertSame($code, strip_tags($html));
            $this->assertStringContainsString('font-weight:700', $html);
            $this->assertStringContainsString('style="color:'.$colors[1].'">'.$room.'</span>', $html);
            $this->assertStringContainsString('style="color:#dc2626">03</span>', $html);
            $this->assertStringContainsString('style="color:#111111">05</span>', $html);
        }
    }

    public function test_null_and_legacy_codes_remain_readable_and_html_is_escaped(): void
    {
        $empty = LocationCode::html(null)->toHtml();
        $this->assertSame('-', strip_tags($empty));
        $this->assertStringContainsString('wms-empty-value', $empty);
        $this->assertSame('Belum tersedia', LocationCode::html('', 'Belum tersedia')->toHtml());
        $this->assertStringContainsString('>DMO1-01-01</span>', LocationCode::html('DMO1-01-01')->toHtml());
        $html = LocationCode::html('"><img src=x onerror=alert(1)>')->toHtml();
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;img', $html);
    }

    public function test_unrecognized_room_has_a_safe_fallback_without_changing_its_code(): void
    {
        $html = LocationCode::html('12-01-11')->toHtml();
        $this->assertSame('12-01-11', strip_tags($html));
        $this->assertStringContainsString('style="color:#006fe6">12</span>', $html);
    }
}

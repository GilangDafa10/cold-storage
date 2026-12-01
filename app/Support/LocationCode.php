<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

class LocationCode
{
    public static function html(?string $code, ?string $fallback = null): HtmlString
    {
        if ($code === null || trim($code) === '') {
            return new HtmlString($fallback === null
                ? '<span class="wms-empty-value wms-location-empty" role="img" aria-label="Tidak ada data">-</span>'
                : e($fallback));
        }

        $content = e($code);
        if (preg_match('/^(\d+)-(\d+)-(\d+)$/D', $code, $parts)) {
            static $palette;
            $palette ??= json_decode(file_get_contents(dirname(__DIR__, 2).'/resources/data/warehouse-room-colors.json'), true, flags: JSON_THROW_ON_ERROR);
            $roomColor = $palette[(int) $parts[1]][1] ?? '#006fe6';
            $content = '<span class="wms-location-room" style="color:'.$roomColor.'">'.$parts[1].'</span>'
                .'-<span class="wms-location-row" style="color:#dc2626">'.$parts[2].'</span>'
                .'-<span class="wms-location-column" style="color:#111111">'.$parts[3].'</span>';
        }

        return new HtmlString('<span class="wms-location-code" data-location-code="'.e($code).'" style="font-weight:700;white-space:nowrap">'.$content.'</span>');
    }
}

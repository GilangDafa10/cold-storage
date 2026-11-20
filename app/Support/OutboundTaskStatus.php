<?php

namespace App\Support;

use App\Models\Pick;

/** Shared vocabulary and precedence for task cards, data rows and filters. */
class OutboundTaskStatus
{
    public const UNALLOCATED = 'Belum dialokasikan';

    public const EXITED = 'Sudah keluar';

    public const ISSUE = 'Kendala';

    public const WEIGHED = 'Sudah ditimbang · menunggu muat';

    public const ROOM = 'Menunggu Forklift Kamar';

    public const DOCK = 'Siap dimuat di Dock';

    public const WEIGH = 'Menunggu timbang Admin';

    public const LEGACY = 'Perlu rekonsiliasi Admin';

    public const CLAIMED = 'Disiapkan di PDA';

    public const READY = 'Siap dimuat';

    public static function labels(): array
    {
        return [self::UNALLOCATED, self::ROOM, self::WEIGH, self::WEIGHED, self::DOCK,
            self::READY, self::CLAIMED, self::ISSUE, self::LEGACY, self::EXITED];
    }

    public static function label(Pick $pick): string
    {
        if ($pick->gateout_at) {
            return self::EXITED;
        }
        if ($pick->latestIssue && ! $pick->latestIssue->resolved_at) {
            return self::ISSUE;
        }
        if ($pick->admin_weighed_at) {
            return self::WEIGHED;
        }
        if ($pick->outboundOrder->zoned_workflow && ! $pick->room_prepared_at) {
            return self::ROOM;
        }
        if ($pick->outboundOrder->zoned_workflow && $pick->room_prepared_at) {
            $full = $pick->isWeightOnly()
                ? abs((float) $pick->net_kg_rencana - (float) $pick->cage->net_kg) < .005
                : $pick->dus_rencana === $pick->cage->jumlah_dus_sisa;

            return $full ? self::DOCK : self::WEIGH;
        }

        return $pick->picked_at ? self::LEGACY : ($pick->pda_device_id ? self::CLAIMED : self::READY);
    }

    /** Conditions use the same precedence as label(); SQL keeps filtering/pagination in the database. */
    public static function sql(): string
    {
        $full = '(CASE WHEN picks.dus_rencana IS NULL AND picks.net_kg_rencana IS NOT NULL '
            .'THEN ABS(picks.net_kg_rencana - cages.net_kg) < 0.005 ELSE picks.dus_rencana = cages.jumlah_dus_sisa END)';
        $rules = [
            self::UNALLOCATED => 'picks.id IS NULL',
            self::EXITED => 'picks.gateout_at IS NOT NULL',
            self::ISSUE => 'EXISTS (SELECT 1 FROM pick_issues WHERE pick_issues.pick_id = picks.id AND pick_issues.resolved_at IS NULL)',
            self::WEIGHED => 'picks.admin_weighed_at IS NOT NULL',
            self::ROOM => 'outbound_orders.zoned_workflow = TRUE AND picks.room_prepared_at IS NULL',
            self::DOCK => 'outbound_orders.zoned_workflow = TRUE AND picks.room_prepared_at IS NOT NULL AND '.$full,
            self::WEIGH => 'outbound_orders.zoned_workflow = TRUE AND picks.room_prepared_at IS NOT NULL',
            self::LEGACY => 'picks.picked_at IS NOT NULL',
            self::CLAIMED => 'picks.pda_device_id IS NOT NULL',
        ];
        $sql = 'CASE';
        foreach ($rules as $label => $condition) {
            $sql .= " WHEN {$condition} THEN '{$label}'";
        }

        return $sql." ELSE '".self::READY."' END";
    }
}

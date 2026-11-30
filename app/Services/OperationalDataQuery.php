<?php

namespace App\Services;

use App\Models\Cage;
use App\Models\OperationalDataRow;
use App\Support\OutboundTaskStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OperationalDataQuery
{
    private static function key(string $prefix, array $columns): string
    {
        $parts = ["'{$prefix}'"];
        foreach ($columns as $column) {
            $parts[] = "'-'";
            $parts[] = "COALESCE({$column}, 0)";
        }

        return DB::connection()->getDriverName() === 'mysql'
            ? 'CONCAT('.implode(', ', $parts).')' : '('.implode(' || ', $parts).')';
    }

    private static function rows(Query $query): Builder
    {
        return OperationalDataRow::query()->fromSub($query, 'operational_data_rows');
    }

    private static function recordedLocation(?string $before = null): string
    {
        $cutoffMove = $before ? " AND cage_location_movements.created_at <= {$before}" : '';
        $cutoffAudit = $before ? " AND activity_logs.waktu <= {$before}" : '';
        $json = match (DB::connection()->getDriverName()) {
            'pgsql' => "activity_logs.metadata->>'location_code'",
            'mysql' => "JSON_UNQUOTE(JSON_EXTRACT(activity_logs.metadata, '$.location_code'))",
            default => "json_extract(activity_logs.metadata, '$.location_code')",
        };

        return "COALESCE(
            (SELECT location_history.kode FROM cage_location_movements JOIN locations AS location_history ON location_history.id = cage_location_movements.to_location_id WHERE cage_location_movements.cage_id = cages.id {$cutoffMove} ORDER BY cage_location_movements.id DESC LIMIT 1),
            (SELECT {$json} FROM activity_logs WHERE activity_logs.tabel = 'cages' AND activity_logs.aksi = 'putaway.scan' AND activity_logs.record_id = cages.id {$cutoffAudit} ORDER BY activity_logs.waktu DESC, activity_logs.id DESC LIMIT 1)
        )";
    }

    public static function inbound(): Builder
    {
        $net = Cage::inboundNetKgExpression()->getValue(DB::connection()->getQueryGrammar());
        $query = DB::table('inbound_orders')
            ->leftJoin('cages', 'cages.inbound_id', '=', 'inbound_orders.id')
            ->leftJoin('customers', 'customers.id', '=', 'inbound_orders.customer_id')
            ->leftJoin('products', 'products.id', '=', 'cages.product_id')
            ->leftJoin('cage_assets', 'cage_assets.id', '=', 'cages.cage_asset_id')
            ->leftJoin('locations', 'locations.id', '=', 'cages.location_id')
            ->leftJoin('users', 'users.id', '=', 'cages.intake_user_id')
            ->selectRaw(self::key('in', ['inbound_orders.id', 'cages.id']).' as id')
            ->addSelect([
                'inbound_orders.id as order_id', 'inbound_orders.no as order_no', 'inbound_orders.tanggal as tanggal',
                'inbound_orders.status as order_status', 'inbound_orders.customer_id', 'customers.nama as customer_name',
                'cages.id as cage_id', 'cage_assets.kode as cage_code', 'cages.product_id', 'products.kode as sku',
                'products.deskripsi as description', 'cages.jumlah_dus_awal as cartons', 'cages.tare_kg',
                'cages.lot_no', 'cages.expiry_date', 'cages.stock_status', 'cages.status as cage_status',
                'cages.planned_location_code as planned_location',
                'cages.stack_position', 'cages.created_at as recorded_at', 'cages.placed_at', 'cages.intake_token',
                'cages.cage_asset_id', 'inbound_orders.supplier', 'inbound_orders.container_no', 'inbound_orders.asn_no',
            ])
            ->selectRaw('COALESCE(locations.kode, '.self::recordedLocation().') as location_code')
            ->selectRaw("{$net} as net_kg, ({$net} + cages.tare_kg) as gross_kg")
            ->selectRaw("COALESCE(users.name, (SELECT users.name FROM stock_movements JOIN users ON users.id = stock_movements.user_id WHERE stock_movements.cage_id = cages.id AND stock_movements.tipe = 'IN' ORDER BY stock_movements.id LIMIT 1)) as operator_name");

        return self::rows($query);
    }

    public static function outbound(): Builder
    {
        $query = DB::table('outbound_orders')
            ->leftJoin('outbound_lines', 'outbound_lines.outbound_id', '=', 'outbound_orders.id')
            ->leftJoin('picks', 'picks.outbound_line_id', '=', 'outbound_lines.id')
            ->leftJoin('cages', 'cages.id', '=', 'picks.cage_id')
            ->leftJoin('cage_assets', 'cage_assets.id', '=', 'cages.cage_asset_id')
            ->leftJoin('products', 'products.id', '=', 'outbound_lines.product_id')
            ->leftJoin('customers', 'customers.id', '=', 'outbound_orders.customer_id')
            ->leftJoin('locations', 'locations.id', '=', 'cages.location_id')
            ->leftJoin('users', 'users.id', '=', 'picks.gateout_by')
            ->selectRaw(self::key('out', ['outbound_orders.id', 'outbound_lines.id', 'picks.id']).' as id')
            ->addSelect([
                'outbound_orders.id as order_id', 'outbound_orders.no as order_no', 'outbound_orders.tanggal',
                'outbound_orders.status as order_status', 'outbound_orders.customer_id', 'customers.nama as customer_name',
                'outbound_orders.tujuan', 'outbound_orders.no_kendaraan', 'outbound_orders.dock_finalization', 'outbound_orders.quick_load_state',
                'outbound_lines.id as line_id', 'outbound_lines.product_id', 'products.kode as sku', 'products.deskripsi as description',
                'outbound_lines.qty_diminta as requested_qty', 'outbound_lines.uom as requested_unit',
                'picks.id as pick_id', 'picks.dus_rencana as planned_cartons', 'picks.net_kg_rencana as planned_kg',
                'picks.dus_aktual as actual_cartons', 'picks.net_kg_keluar as actual_kg',
                'picks.gross_kg_sisa as remaining_gross_kg', 'picks.room_prepared_at', 'picks.picked_at', 'picks.gateout_at',
                'picks.gateout_recorded_at as recorded_at', 'users.name as operator_name', 'picks.pda_device_id',
                'cages.id as cage_id', 'cage_assets.kode as cage_code', 'cages.lot_no', 'cages.expiry_date',
                'cages.stock_status',
            ])
            ->selectRaw("COALESCE(NULLIF(picks.source_location_code, ''), CASE WHEN picks.picked_at IS NULL AND picks.room_prepared_at IS NULL THEN locations.kode ELSE COALESCE(".self::recordedLocation('COALESCE(picks.room_prepared_at, picks.picked_at)').', CASE WHEN cages.placed_at <= COALESCE(picks.room_prepared_at, picks.picked_at) THEN locations.kode END) END) as location_code')
            ->selectRaw('CASE WHEN picks.picked_at IS NOT NULL THEN COALESCE(picks.net_kg_sisa, 0) END as remaining_kg')
            ->selectRaw(OutboundTaskStatus::sql().' as task_status');

        return self::rows($query);
    }

    public static function awaitingAdminWeigh(): Builder
    {
        return self::outbound()->where('task_status', OutboundTaskStatus::WEIGH)
            ->where('order_status', 'proses')->where('dock_finalization', true)
            ->whereNull('picked_at')->whereNull('pda_device_id');
    }

    public static function waitingPickForScan(string $value): ?int
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > 255) {
            return null;
        }
        $cage = app(CageLookupService::class)->resolveActiveCage($value);
        if (! $cage) {
            return null;
        }
        $picks = self::awaitingAdminWeigh()->where('cage_id', $cage->id)->limit(2)->pluck('pick_id');
        if ($picks->count() > 1) {
            throw ValidationException::withMessages(['barcode' => 'Ada lebih dari satu tugas timbang untuk cage ini. Pilih tugas di Outbound.']);
        }

        return $picks->isEmpty() ? null : (int) $picks->first();
    }

    public static function stock(): Builder
    {
        $reservedDus = '(SELECT COALESCE(SUM(picks.dus_rencana), 0) FROM picks WHERE picks.cage_id = cages.id AND picks.picked_at IS NULL)';
        $reservedKg = '(SELECT COALESCE(SUM(picks.net_kg_rencana), 0) FROM picks WHERE picks.cage_id = cages.id AND picks.picked_at IS NULL)';
        $reserved = "CASE WHEN cages.jumlah_dus_sisa IS NULL THEN {$reservedKg} ELSE {$reservedDus} END";
        $balance = 'COALESCE(cages.jumlah_dus_sisa, cages.net_kg)';
        $query = DB::table('cages')
            ->leftJoin('inbound_orders', 'inbound_orders.id', '=', 'cages.inbound_id')
            ->leftJoin('customers', 'customers.id', '=', 'cages.customer_id')
            ->leftJoin('products', 'products.id', '=', 'cages.product_id')
            ->leftJoin('cage_assets', 'cage_assets.id', '=', 'cages.cage_asset_id')
            ->leftJoin('locations', 'locations.id', '=', 'cages.location_id')
            ->whereIn('cages.status', ['STORED', 'PARTIAL', 'PICKED'])
            ->selectRaw(self::key('stock', ['cages.id']).' as id')
            ->addSelect([
                'cages.id as cage_id', 'cages.inbound_id as order_id', 'inbound_orders.no as order_no',
                'cages.customer_id', 'customers.nama as customer_name', 'cages.product_id', 'products.kode as sku',
                'products.deskripsi as description', 'cage_assets.kode as cage_code', 'cages.lot_no',
                'cages.status as cage_status', 'cages.stock_status', 'cages.net_kg', 'cages.jumlah_dus_sisa as cartons',
                'cages.tgl_masuk as tanggal', 'cages.expiry_date', 'locations.kode as location_code',
                'locations.chamber as room', 'cages.location_id', 'cages.stack_position',
            ])
            ->selectRaw("CASE WHEN cages.jumlah_dus_sisa IS NULL THEN 'kg' ELSE 'dus' END as quantity_unit, {$reserved} as reserved_qty")
            ->selectRaw("CASE WHEN {$balance} > ({$reserved}) THEN {$balance} - ({$reserved}) ELSE 0 END as free_qty");

        return self::rows($query);
    }
}

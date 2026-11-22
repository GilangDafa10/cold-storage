<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\CageLocationMovement;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OrderDateCorrection;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\PickIssue;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\SundryCharge;
use App\Models\User;
use App\UserRole;
use Illuminate\Support\Collection;

class ActivityLogDisplay
{
    /** Resolve identities for one table page, without querying arbitrary log table names. */
    public static function labels(Collection $logs): array
    {
        $models = [
            'customers' => [Customer::class, []],
            'sundry_charges' => [SundryCharge::class, ['inboundOrder', 'outboundOrder']],
            'cages' => [Cage::class, ['cageAsset']],
            'inbound_orders' => [InboundOrder::class, []],
            'outbound_orders' => [OutboundOrder::class, []],
            'invoices' => [Invoice::class, []],
            'picks' => [Pick::class, ['cage.cageAsset', 'outboundOrder']],
            'stock_movements' => [StockMovement::class, ['cage.cageAsset']],
            'locations' => [Location::class, []],
            'cage_assets' => [CageAsset::class, []],
            'products' => [Product::class, []],
            'cage_location_movements' => [CageLocationMovement::class, ['cage.cageAsset']],
            'pick_issues' => [PickIssue::class, []],
            'order_date_corrections' => [OrderDateCorrection::class, []],
            'users' => [User::class, []],
        ];
        $labels = [];
        foreach ($logs->groupBy('tabel') as $table => $entries) {
            $sources = collect();
            if (isset($models[$table])) {
                [$model, $relations] = $models[$table];
                $sources = $model::query()->with($relations)->whereKey($entries->pluck('record_id'))->get()->keyBy('id');
            }
            foreach ($entries as $log) {
                $record = $sources->get($log->record_id);
                $identity = $record ? match ($table) {
                    'customers' => $record->kode.' · '.$record->nama,
                    'sundry_charges' => implode(' · ', array_filter([$record->inboundOrder?->no ?? $record->outboundOrder?->no ?? $log->metadata['order'] ?? null, $record->description])),
                    'cages' => $record->cage_id,
                    'picks' => implode(' · ', array_filter([$record->cage?->cage_id, $record->outboundOrder?->no])),
                    'stock_movements', 'cage_location_movements' => $record->cage?->cage_id,
                    'locations', 'cage_assets', 'products' => $record->kode,
                    'pick_issues' => $record->cage_code ?: $record->order_no,
                    'order_date_corrections' => $record->order_no,
                    'users' => $record->name.' (@'.$record->username.')',
                    default => $record->no,
                } : null;
                $identity = $log->metadata['subject']['label'] ?? $identity ?? $log->metadata['cage_code'] ?? $log->metadata['order'] ?? null;
                $labels[$log->id] = $identity ?: 'Catatan #'.$log->record_id.' · '.str_replace('_', ' ', $table);
            }
        }

        return $labels;
    }

    /** Only explicitly approved audit fields may reach the screen. */
    private const DETAIL_FIELDS = [
        'name' => 'Nama', 'username' => 'Username', 'email' => 'Email', 'role' => 'Role',
        'forklift_zone' => 'Zona Forklift', 'is_active' => 'Akun aktif',
        'can_create_operational_master' => 'Izin tambah Pelanggan / SKU',
        'lot_no' => 'Lot', 'expiry_date' => 'Kedaluwarsa', 'stock_status' => 'Kondisi stok',
        'location_code' => 'Lokasi tujuan', 'source_location_code' => 'Lokasi asal',
        'reason' => 'Alasan', 'cage_code' => 'Cage', 'receipt_number' => 'Nomor penerimaan',
        'before_customer_id' => 'ID pemilik sebelumnya', 'after_customer_id' => 'ID pemilik sesudahnya',
        'gross_remaining' => 'Berat kotor sisa (kg)', 'expected_kg' => 'Berat acuan (kg)',
        'actual_kg' => 'Berat aktual (kg)', 'actual_kg_per_carton' => 'Berat aktual per dus (kg)',
        'reference_kg_per_carton' => 'Berat acuan per dus (kg)', 'tolerance_percent' => 'Toleransi (%)',
        'mixed_storage' => 'Penyimpanan campuran', 'physical_verified' => 'Fisik sudah diperiksa',
        'physical_not_placed' => 'Belum diletakkan', 'decision' => 'Keputusan', 'suggested' => 'Saran',
        'period_end' => 'Akhir periode', 'order' => 'Order', 'amount' => 'Nilai layanan',
        'chamber' => 'Kamar', 'storage_zone' => 'Zona', 'storage_type' => 'Penyimpanan',
        'expected_cages' => 'Perkiraan cage', 'cage_count' => 'Jumlah cage', 'quantity' => 'Jumlah',
        'pallet_type_id' => 'ID jenis palet', 'location_id' => 'ID lokasi',
        'label_revision' => 'Revisi label',
        'status' => 'Status invoice', 'subtotal' => 'Subtotal', 'diskon' => 'Diskon',
        'ppn_auto' => 'PPN otomatis', 'ppn_rate' => 'Tarif PPN (%)', 'dpp_numerator' => 'Pembilang DPP',
        'dpp_denominator' => 'Penyebut DPP', 'dpp' => 'DPP Nilai Lain', 'ppn' => 'PPN', 'total' => 'Total invoice',
    ];

    public static function details(ActivityLog $log): array
    {
        $metadata = $log->metadata ?? [];
        $details = [];
        foreach (self::DETAIL_FIELDS as $key => $label) {
            if (array_key_exists($key, $metadata) && is_scalar($metadata[$key])) {
                $details[] = $label.': '.self::detailValue($metadata[$key], $key);
            }
        }
        if (array_key_exists('after_kg', $metadata)) {
            $details[] = 'Tare (kg): '.self::detailValue($metadata['before_kg'] ?? null).' → '.self::detailValue($metadata['after_kg']);
        }
        $before = $metadata['before'] ?? null;
        $after = $metadata['after'] ?? null;
        if (is_array($before) || is_array($after)) {
            if ((is_array($before) && array_is_list($before)) || (is_array($after) && array_is_list($after))) {
                $details[] = 'Pilihan penyimpanan: '.self::detailValue($before).' → '.self::detailValue($after);
            } else {
                foreach (self::DETAIL_FIELDS as $key => $label) {
                    if (! array_key_exists($key, is_array($after) ? $after : (is_array($before) ? $before : []))) {
                        continue;
                    }
                    $old = is_array($before) ? ($before[$key] ?? null) : null;
                    $new = is_array($after) ? ($after[$key] ?? null) : null;
                    if (is_array($before) && is_array($after) && $old === $new) {
                        continue;
                    }
                    $details[] = $label.': '.(is_array($before) && is_array($after)
                        ? self::detailValue($old, $key).' → '.self::detailValue($new, $key)
                        : self::detailValue(is_array($after) ? $new : $old, $key));
                }
            }
        } elseif (array_key_exists('before', $metadata) || array_key_exists('after', $metadata)) {
            $details[] = 'Nilai: '.self::detailValue($before).' → '.self::detailValue($after);
        }
        foreach (($metadata['changed_fields'] ?? []) as $key => $value) {
            $field = is_int($key) ? $value : $key;
            if (! is_string($field)) {
                continue;
            }
            $label = match ($field) {
                'password' => 'Password', 'pda_pin' => 'PIN', default => self::DETAIL_FIELDS[$field] ?? null,
            };
            if ($label !== null) {
                $details[] = $label.' diubah';
            }
        }
        foreach (['password_changed' => 'Password diubah', 'pin_changed' => 'PIN diubah'] as $key => $label) {
            if (($metadata[$key] ?? false) === true) {
                $details[] = $label;
            }
        }

        return $details;
    }

    private static function detailValue(mixed $value, ?string $field = null): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }
        if ($field === 'role') {
            return UserRole::tryFrom((string) $value)?->label() ?? (string) $value;
        }
        if (is_array($value)) {
            if (array_is_list($value)) {
                return implode('; ', array_map(fn ($item): string => self::detailValue($item), $value)) ?: '—';
            }
            $parts = [];
            foreach (self::DETAIL_FIELDS as $key => $label) {
                if (array_key_exists($key, $value) && is_scalar($value[$key])) {
                    $parts[] = $label.' '.self::detailValue($value[$key], $key);
                }
            }

            return implode(', ', $parts) ?: '—';
        }

        return is_scalar($value) ? (string) $value : '—';
    }
}

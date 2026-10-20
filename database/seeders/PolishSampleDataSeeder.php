<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\User;
use App\Services\ActivityLogger;
use App\UserRole;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Cosmetic cleanup of the two explicitly seeded datasets, never real business records. */
class PolishSampleDataSeeder extends Seeder
{
    public const MARKER = 'maintenance.sample_labels.v1';

    public function run(): void
    {
        $previousUser = Auth::guard('web')->user();
        try {
            DB::transaction(function () {
                if (DB::getDriverName() === 'pgsql') {
                    DB::select('SELECT pg_advisory_xact_lock(20261020, 8100)');
                    DB::select('SELECT pg_advisory_xact_lock(20261020, 8101)');
                }
                if (ActivityLog::where('aksi', self::MARKER)->exists()) {
                    $this->command?->info('Nama data contoh sudah dirapikan.');

                    return;
                }
                $customerIds = [];
                $showcase = ActivityLog::where('aksi', ShowcaseSeeder::MARKER)->where('tabel', 'customers')->first();
                if ($showcase && Customer::whereKey($showcase->record_id)->where('kode', 'DMO-01')->exists()) {
                    $customerIds = Customer::whereIn('kode', ['DMO-01', 'DMO-02', 'DMO-03', 'DMO-04', 'DMO-05', 'DMO-06'])->pluck('id')->all();
                }
                $mapOrder = InboundOrder::where('asn_no', RoomMapDemoSeeder::ASN)
                    ->whereHas('customer', fn ($query) => $query->where('kode', RoomMapDemoSeeder::CUSTOMER_CODE))->first();
                if ($mapOrder) {
                    $customerIds[] = $mapOrder->customer_id;
                }
                if ($customerIds === []) {
                    throw new RuntimeException('Tidak ada dataset contoh terverifikasi untuk dirapikan.');
                }
                Customer::whereIn('id', $customerIds)->orderBy('id')->lockForUpdate()->get();
                Auth::guard('web')->setUser(User::where('role', UserRole::SUPERVISOR)->where('is_active', true)->firstOrFail());

                $this->clean(DB::table('customers')->whereIn('id', $customerIds), ['nama', 'alamat', 'pic']);
                $this->clean(DB::table('products')->whereIn('customer_id', $customerIds), ['deskripsi', 'brand']);
                $this->clean(DB::table('inbound_orders')->whereIn('customer_id', $customerIds), ['supplier']);
                $this->clean(DB::table('outbound_orders')->whereIn('customer_id', $customerIds), ['tujuan']);
                $cages = DB::table('cages')->whereIn('customer_id', $customerIds);
                $palletIds = (clone $cages)->pluck('pallet_type_id')->unique();
                $this->clean(DB::table('pallet_types')->whereIn('id', $palletIds)->where('nama', 'like', '[DEMO%'), ['nama']);
                $rateIds = DB::table('rate_cards')->whereIn('customer_id', $customerIds)->pluck('pricing_type_id');
                $this->clean(DB::table('pricing_types')->whereIn('id', $rateIds)->where('nama', 'like', '[DEMO%'), ['nama']);
                $invoiceIds = DB::table('invoices')->whereIn('customer_id', $customerIds)->pluck('id');
                // Only descriptive text changes; invoice identities, amounts and ledger keys stay frozen.
                $this->clean(DB::table('invoice_lines')->whereIn('invoice_id', $invoiceIds), ['deskripsi']);
                $cageIds = (clone $cages)->pluck('id');
                $this->clean(DB::table('pick_issues')->whereIn('cage_id', $cageIds), ['reason', 'resolution']);
                $this->clean(DB::table('cage_location_movements')->whereIn('cage_id', $cageIds), ['reason']);

                if ($mapOrder) {
                    $this->update('customers', $mapOrder->customer_id, [
                        'nama' => 'PT Sentra Pangan Sejahtera', 'alamat' => 'Jakarta Utara', 'pic' => 'Andi Pratama',
                    ]);
                    $product = DB::table('products')->where('customer_id', $mapOrder->customer_id)->where('kode', 'DEMO-PETA-SKU')->first();
                    if ($product) {
                        if (DB::table('products')->where('customer_id', $mapOrder->customer_id)->where('kode', 'FLT-001')->exists()) {
                            throw new RuntimeException('SKU FLT-001 sudah dipakai; perubahan dibatalkan.');
                        }
                        // These nine sample cages have no billing history; never rewrite a billed cage code.
                        $mapCages = DB::table('cages')->where('product_id', $product->id)->get();
                        if (DB::table('invoice_lines')->whereIn('cage_id', $mapCages->pluck('id'))->exists()) {
                            throw new RuntimeException('Stok peta contoh sudah ditagih; Code tidak diubah otomatis.');
                        }
                        $this->update('products', $product->id, ['kode' => 'FLT-001', 'brand' => 'Sentra Frozen']);
                        foreach ($mapCages as $cage) {
                            $this->update('cages', $cage->id, [
                                'nomor_code' => $cage->nomor_code === null ? null : str_replace('DEMO-PETA-SKU', 'FLT-001', $cage->nomor_code),
                                'lot_no' => str_replace('DEMO-PETA-LOT-', 'LOT-'.date('ymd', strtotime($cage->tgl_masuk)).'-', $cage->lot_no),
                            ]);
                        }
                    }
                }
                ActivityLogger::record(self::MARKER, 'customers', $customerIds[0]);
                $this->command?->info('Nama pelanggan, produk, palet, tarif dan keterangan data contoh sudah dirapikan.');
            });
        } finally {
            $previousUser ? Auth::guard('web')->setUser($previousUser) : Auth::guard('web')->forgetUser();
        }
    }

    private function clean(Builder $query, array $fields): void
    {
        foreach ($query->get() as $row) {
            $changes = [];
            foreach ($fields as $field) {
                if (! is_string($row->{$field})) {
                    continue;
                }
                $value = trim(preg_replace('/\[DEMO(?:\s+PETA)?\]\s*/iu', '', $row->{$field}));
                $value = str_replace([
                    'Alamat simulasi gudang Jakarta — bukan alamat pelanggan nyata', 'PIC Demo ',
                    'Demo Kent', 'Demo Peta', 'Palet Simulasi', 'Pemasok Simulasi',
                ], ['Kawasan Industri Jakarta', 'PIC Operasional ', 'Kent Frozen', 'Sentra Frozen', 'Palet Standar', 'PT Sumber Pangan Utama'], $value);
                if ($value !== $row->{$field}) {
                    $changes[$field] = $value;
                }
            }
            if ($changes !== []) {
                $this->update($query->from, $row->id, $changes);
            }
        }
    }

    private function update(string $table, int $id, array $changes): void
    {
        DB::table($table)->where('id', $id)->update($changes + ['updated_at' => now()]);
    }
}

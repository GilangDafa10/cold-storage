<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Billing C2 (spek 9.6): baris invoice terstruktur. Semua kolom NULLABLE dan
// aditif -- kolom lama (deskripsi, qty, satuan, tarif, jumlah) tetap. Baris
// lama di-backfill sejauh bisa ditelusuri (cage/movement/order); yang tidak
// punya sumber ditandai manual.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->date('tanggal')->nullable();
            $table->string('referensi')->nullable();
            $table->string('pallet_no')->nullable();
            $table->string('tipe')->nullable();
            $table->string('lokasi')->nullable();
            $table->string('uom')->nullable();
            $table->decimal('kg', 12, 2)->nullable();
            $table->string('code')->nullable();
            $table->foreignId('pricing_type_id')->nullable()->constrained('pricing_types')->nullOnDelete();
            $table->string('basis')->nullable();
            $table->unsignedInteger('hari')->nullable();
            $table->foreignId('cage_id')->nullable()->constrained('cages')->nullOnDelete();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->string('jenis_baris')->nullable();
            $table->date('periode_awal')->nullable();
            $table->date('periode_akhir')->nullable();
            $table->boolean('manual')->default(false);
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pricing_type_id');
            $table->dropConstrainedForeignId('cage_id');
            $table->dropConstrainedForeignId('stock_movement_id');
            $table->dropColumn(['tanggal', 'referensi', 'pallet_no', 'tipe', 'lokasi', 'uom', 'kg', 'code', 'basis', 'hari', 'jenis_baris', 'periode_awal', 'periode_akhir', 'manual']);
        });
    }

    private function backfill(): void
    {
        foreach (DB::table('invoice_lines')->orderBy('id')->get() as $line) {
            $update = [];
            $cageId = null;

            $period = DB::table('billing_periods')->where('invoice_line_id', $line->id)->first();
            $sewaMove = DB::table('stock_movements')->where('invoice_line_id', $line->id)->first();
            $handlingMove = DB::table('stock_movements')->where('handling_invoice_line_id', $line->id)->first();

            if ($period) {
                $cageId = $period->cage_id;
                $update += [
                    'jenis_baris' => str_contains((string) $line->deskripsi, 'sisa') ? 'sewa_sisa_hari' : 'sewa_bulan_penuh',
                    'periode_awal' => $period->tgl_mulai,
                    'periode_akhir' => $period->tgl_selesai,
                    'tanggal' => $period->tgl_selesai,
                ];
            } elseif ($sewaMove) {
                $cageId = $sewaMove->cage_id;
                $update += ['jenis_baris' => 'sewa_harian', 'stock_movement_id' => $sewaMove->id, 'tanggal' => $sewaMove->tanggal, 'kg' => $sewaMove->net_kg];
            } elseif ($handlingMove) {
                $cageId = $handlingMove->cage_id;
                $update += [
                    'jenis_baris' => $handlingMove->tipe === 'IN' ? 'handling_masuk' : 'handling_keluar',
                    'stock_movement_id' => $handlingMove->id, 'tanggal' => $handlingMove->tanggal, 'kg' => $handlingMove->net_kg,
                ];
            } else {
                $jenis = null;
                foreach (['inbound_orders', 'outbound_orders'] as $tabel) {
                    foreach (['plugin_invoice_line_id' => 'plugin', 'overtime_invoice_line_id' => 'overtime'] as $kolom => $j) {
                        if (Schema::hasColumn($tabel, $kolom)) {
                            $order = DB::table($tabel)->where($kolom, $line->id)->first();
                            if ($order) {
                                $jenis = $j;
                                $update += ['tanggal' => $order->tanggal, 'referensi' => $order->no];
                            }
                        }
                    }
                }
                $update['jenis_baris'] = $jenis ?? 'manual';
                $update['manual'] = $jenis === null;
            }

            if ($cageId) {
                $cage = DB::table('cages')->where('id', $cageId)->first();
                $asset = $cage ? DB::table('cage_assets')->where('id', $cage->cage_asset_id)->first() : null;
                $product = $cage ? DB::table('products')->where('id', $cage->product_id)->first() : null;
                $location = $cage && $cage->location_id ? DB::table('locations')->where('id', $cage->location_id)->first() : null;

                $update += [
                    'cage_id' => $cageId,
                    'pallet_no' => $asset->kode ?? null,
                    'tipe' => $product->kode ?? null,
                    'uom' => $product->uom ?? null,
                    'lokasi' => $location->kode ?? null,
                    'code' => $cage->nomor_code ?? null,
                    'kg' => $update['kg'] ?? $cage->net_kg ?? null,
                ];
            }

            if ($update) {
                DB::table('invoice_lines')->where('id', $line->id)->update($update);
            }
        }
    }
};

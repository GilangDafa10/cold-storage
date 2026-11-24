<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi P0 Item 4 (2026-09-22) lanjutan dari create_pricing_types_table:
 * pindahkan rate_cards.metode (string enum-value) ke FK pricing_type_id.
 * Nullable dulu supaya backfill baris existing tidak gagal kena NOT NULL,
 * lalu dikunci NOT NULL setelah backfill selesai -- aman dipakai lagi kalau
 * migrasi ini jalan di database yang sudah ada data rate_cards riil, bukan
 * cuma database kosong/demo.
 */
return new class extends Migration
{
    public function up(): void
    {
        // MySQL commits DDL independently; allow retry after the old index swap failed.
        if (! Schema::hasColumn('rate_cards', 'pricing_type_id')) {
            Schema::table('rate_cards', function (Blueprint $table) {
                $table->foreignId('pricing_type_id')->nullable()->after('product_id')->constrained()->restrictOnDelete();
            });
        }

        $mapping = [
            'per_palet_periode' => DB::table('pricing_types')->where('nama', 'Per Palet / Periode 30 Hari')->value('id'),
            'per_kg_hari' => DB::table('pricing_types')->where('nama', 'Per Kg / Hari')->value('id'),
            'per_kg_periode' => DB::table('pricing_types')->where('nama', 'Per Kg / Periode 30 Hari')->value('id'),
        ];

        foreach ($mapping as $metode => $pricingTypeId) {
            DB::table('rate_cards')->where('metode', $metode)->update(['pricing_type_id' => $pricingTypeId]);
        }

        Schema::table('rate_cards', function (Blueprint $table) {
            $table->foreignId('pricing_type_id')->nullable(false)->change();
            // Index lama menunjuk ke kolom `metode` -- harus di-drop dulu
            // sebelum kolomnya sendiri bisa dihapus (SQLite menolak DROP
            // COLUMN kalau masih dipakai index, MySQL/Postgres lebih
            // longgar tapi tetap lebih bersih didrop eksplisit di sini).
            // Keep a customer-leading index available for InnoDB's foreign key.
            $table->index(['customer_id', 'product_id', 'pricing_type_id']);
            $table->dropIndex('rate_cards_customer_id_product_id_metode_index');
            $table->dropColumn('metode');
        });
    }

    public function down(): void
    {
        Schema::table('rate_cards', function (Blueprint $table) {
            $table->string('metode')->nullable()->after('product_id');
        });

        $reverse = [
            'Per Palet / Periode 30 Hari' => 'per_palet_periode',
            'Per Kg / Hari' => 'per_kg_hari',
            'Per Kg / Periode 30 Hari' => 'per_kg_periode',
        ];

        foreach ($reverse as $nama => $metode) {
            $pricingTypeId = DB::table('pricing_types')->where('nama', $nama)->value('id');
            DB::table('rate_cards')->where('pricing_type_id', $pricingTypeId)->update(['metode' => $metode]);
        }

        Schema::table('rate_cards', function (Blueprint $table) {
            $table->string('metode')->nullable(false)->change();
            $table->index(['customer_id', 'product_id', 'metode']);
            $table->dropIndex(['customer_id', 'product_id', 'pricing_type_id']);
            $table->dropConstrainedForeignId('pricing_type_id');
        });
    }
};

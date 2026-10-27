<?php

use App\Services\MasterDataIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('can_create_operational_master')->default(false);
        });
        Schema::table('cages', function (Blueprint $table) {
            $table->unsignedInteger('jumlah_dus_awal')->nullable()->change();
            $table->unsignedInteger('jumlah_dus_sisa')->nullable()->change();
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unsignedInteger('dus')->nullable()->change();
        });
        Schema::table('picks', function (Blueprint $table) {
            $table->unsignedInteger('dus_rencana')->nullable()->change();
            $table->decimal('net_kg_rencana', 10, 2)->nullable();
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->string('name_identity', 64)->nullable()->unique();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->string('sku_identity', 64)->nullable();
            $table->unique(['customer_id', 'sku_identity']);
        });

        // Preserve historical duplicates and every business value. The oldest
        // representative reserves the key; model validation checks all aliases.
        $seen = [];
        foreach (DB::table('customers')->orderBy('id')->get(['id', 'nama']) as $customer) {
            $key = MasterDataIdentity::customer($customer->nama);
            if (! isset($seen[$key])) {
                DB::table('customers')->where('id', $customer->id)->update(['name_identity' => $key]);
                $seen[$key] = true;
            }
        }
        $seen = [];
        foreach (DB::table('products')->orderBy('id')->get(['id', 'customer_id', 'kode']) as $product) {
            $key = MasterDataIdentity::sku($product->kode);
            $scoped = $product->customer_id.':'.$key;
            if (! isset($seen[$scoped])) {
                DB::table('products')->where('id', $product->id)->update(['sku_identity' => $key]);
                $seen[$scoped] = true;
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Never invent cartons to force a rollback after kg stock was recorded.
        if (DB::table('cages')->whereNull('jumlah_dus_awal')->orWhereNull('jumlah_dus_sisa')->exists()
            || DB::table('picks')->whereNull('dus_rencana')->exists()
            || DB::table('stock_movements')->whereNull('dus')->exists()) {
            throw new RuntimeException('Rollback ditolak: masih ada transaksi stok tanpa dus.');
        }
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['customer_id', 'sku_identity']);
            $table->dropColumn('sku_identity');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['name_identity']);
            $table->dropColumn('name_identity');
        });
        Schema::table('picks', function (Blueprint $table) {
            $table->dropColumn('net_kg_rencana');
            $table->unsignedInteger('dus_rencana')->nullable(false)->change();
        });
        Schema::table('stock_movements', fn (Blueprint $table) => $table->unsignedInteger('dus')->nullable(false)->change());
        Schema::table('cages', function (Blueprint $table) {
            $table->unsignedInteger('jumlah_dus_awal')->nullable(false)->change();
            $table->unsignedInteger('jumlah_dus_sisa')->nullable(false)->change();
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('can_create_operational_master'));
    }
};

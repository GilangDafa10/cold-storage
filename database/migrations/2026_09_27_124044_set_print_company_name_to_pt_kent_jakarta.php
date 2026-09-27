<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $now = now();
        $existing = DB::table('settings')->where('id', 1)->exists();

        if ($existing) {
            DB::table('settings')->where('id', 1)->update([
                'company_name' => 'PT KENT JAKARTA',
                'updated_at' => $now,
            ]);

            return;
        }

        DB::table('settings')->insert([
            'id' => 1,
            'company_name' => 'PT KENT JAKARTA',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        DB::table('settings')
            ->where('id', 1)
            ->where('company_name', 'PT KENT JAKARTA')
            ->update([
                'company_name' => null,
                'updated_at' => now(),
            ]);
    }
};

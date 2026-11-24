<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL commits DDL before the stock check. A retry after clearing a conflict is safe.
        if (! Schema::hasColumn('settings', 'max_stack_height')) {
            Schema::table('settings', fn (Blueprint $table) => $table->unsignedInteger('max_stack_height')->default(8));
        }

        DB::transaction(function (): void {
            DB::table('settings')->insertOrIgnore(['id' => 1]);
            $height = DB::table('settings')->where('id', 1)->lockForUpdate()->value('max_stack_height');
            Setting::syncFloorCapacity((int) $height);
        });
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('max_stack_height'));
    }
};

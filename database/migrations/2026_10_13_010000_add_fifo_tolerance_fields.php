<?php

use App\CageStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('fifo_mode')->nullable()->after('pallet_denomination');
        });
        Schema::table('cages', function (Blueprint $table) {
            $table->timestamp('placed_at')->nullable()->after('tgl_masuk');
        });
        Schema::table('picks', function (Blueprint $table) {
            $table->string('fifo_mode_snapshot')->nullable()->after('alasan_override');
            $table->string('fifo_group_key')->nullable()->after('fifo_mode_snapshot');
            $table->string('fifo_group_label')->nullable()->after('fifo_group_key');
        });

        DB::table('customers')->where('fifo_mode', 'fifo')->update(['fifo_mode' => 'calendar_week']);
        DB::table('cages')->where('status', '!=', CageStatus::PENDING->value)->whereNull('placed_at')->update(['placed_at' => DB::raw('created_at')]);

        Schema::table('customers', function (Blueprint $table) {
            $table->string('fifo_mode')->default('calendar_week')->change();
        });
    }

    public function down(): void
    {
        DB::table('customers')->whereIn('fifo_mode', ['strict', 'inbound_order', 'calendar_week', 'calendar_month'])->update(['fifo_mode' => 'fifo']);
        Schema::table('customers', function (Blueprint $table) {
            $table->string('fifo_mode')->default('fifo')->change();
        });
        Schema::table('picks', fn (Blueprint $table) => $table->dropColumn(['fifo_mode_snapshot', 'fifo_group_key', 'fifo_group_label']));
        Schema::table('cages', fn (Blueprint $table) => $table->dropColumn('placed_at'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('fifo_mode'));
    }
};

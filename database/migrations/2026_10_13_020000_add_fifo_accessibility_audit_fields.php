<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbound_lines', function (Blueprint $table) {
            $table->text('fifo_warning')->nullable()->after('uom');
        });

        Schema::table('picks', function (Blueprint $table) {
            $table->text('fifo_selection_reason')->nullable()->after('fifo_group_label');
        });
    }

    public function down(): void
    {
        Schema::table('picks', fn (Blueprint $table) => $table->dropColumn('fifo_selection_reason'));
        Schema::table('outbound_lines', fn (Blueprint $table) => $table->dropColumn('fifo_warning'));
    }
};

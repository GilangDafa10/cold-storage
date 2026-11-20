<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbound_number_sequences', function (Blueprint $table) {
            $table->string('series')->primary();
            $table->unsignedBigInteger('last_number')->default(0);
        });

        // Keep the highest existing number, including gaps and sequences over 9999.
        $highest = [];
        foreach (DB::table('outbound_orders')->select('no')->orderBy('id')->cursor() as $order) {
            if (preg_match('/^(.+-[0-9]{6}-)([0-9]{4,})$/D', $order->no, $matches)) {
                $highest[$matches[1]] = max($highest[$matches[1]] ?? 0, (int) $matches[2]);
            }
        }
        foreach ($highest as $series => $number) {
            DB::table('outbound_number_sequences')->insert(['series' => $series, 'last_number' => $number]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('outbound_number_sequences');
    }
};

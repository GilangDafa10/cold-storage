<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_speed_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedInteger('history_days');
            $table->unsignedInteger('outbound_count');
            $table->decimal('outbounds_per_month', 12, 4);
            $table->decimal('average_storage_days', 12, 4)->nullable();
            $table->string('baseline_speed', 20)->nullable();
            $table->string('suggested_speed', 20)->nullable();
            $table->json('thresholds');
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['customer_id', 'period_end']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_speed_reviews');
    }
};

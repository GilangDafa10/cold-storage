<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_temporary')->default(false);
        });
        Schema::table('cages', function (Blueprint $table) {
            $table->timestamp('return_pending_at')->nullable()->index();
        });
        Schema::table('picks', function (Blueprint $table) {
            $table->timestamp('admin_weighed_at')->nullable();
            $table->text('weight_variance_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('picks', fn (Blueprint $table) => $table->dropColumn(['admin_weighed_at', 'weight_variance_reason']));
        Schema::table('cages', fn (Blueprint $table) => $table->dropColumn('return_pending_at'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('is_temporary'));
    }
};

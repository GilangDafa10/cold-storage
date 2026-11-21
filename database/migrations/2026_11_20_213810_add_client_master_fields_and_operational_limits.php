<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->decimal('partial_weight_tolerance_percent', 5, 2)->default(10);
            $table->unsignedInteger('sku_completion_hours')->default(24);
            $table->unsignedInteger('default_payment_terms_days')->default(0);
            $table->decimal('pph23_rate', 5, 2)->default(2);
            $table->string('coretax_code', 2)->default('04');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->string('billing_email')->nullable();
            $table->unsignedInteger('payment_terms_days')->nullable();
            $table->boolean('withholds_pph23')->default(false);
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('billing_email')->nullable();
            $table->unsignedInteger('payment_terms_days')->nullable();
            $table->boolean('withholds_pph23')->nullable();
            $table->decimal('pph23_rate', 5, 2)->nullable();
            $table->string('coretax_code', 2)->nullable();
        });
        Schema::table('products', fn (Blueprint $table) => $table->unsignedInteger('shelf_life_days')->nullable());
        Schema::table('pallet_types', function (Blueprint $table) {
            $table->string('kode')->nullable()->unique();
            $table->string('dimensions_cm')->nullable();
            $table->unsignedInteger('physical_quantity')->nullable();
            $table->text('notes')->nullable();
        });
        Schema::table('cage_assets', fn (Blueprint $table) => $table->text('notes')->nullable());
        Schema::table('pricing_types', fn (Blueprint $table) => $table->string('kode')->nullable()->unique());
    }

    public function down(): void
    {
        Schema::table('pricing_types', fn (Blueprint $table) => $table->dropColumn('kode'));
        Schema::table('cage_assets', fn (Blueprint $table) => $table->dropColumn('notes'));
        Schema::table('pallet_types', fn (Blueprint $table) => $table->dropColumn(['kode', 'dimensions_cm', 'physical_quantity', 'notes']));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('shelf_life_days'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['billing_email', 'payment_terms_days', 'withholds_pph23', 'pph23_rate', 'coretax_code']));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['billing_email', 'payment_terms_days', 'withholds_pph23']));
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn(['partial_weight_tolerance_percent', 'sku_completion_hours', 'default_payment_terms_days', 'pph23_rate', 'coretax_code']));
    }
};

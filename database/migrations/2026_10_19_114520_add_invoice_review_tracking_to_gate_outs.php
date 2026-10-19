<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('gate_outs', function (Blueprint $table) {
            Schema::table('picks', function (Blueprint $table) {
                $table->boolean('gateout_invoice_review')->default(false);
                $table->timestamp('gateout_invoice_reviewed_at')->nullable();
                $table->foreignId('gateout_invoice_reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->text('gateout_invoice_review_note')->nullable();
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('gate_outs', function (Blueprint $table) {
            Schema::table('picks', function (Blueprint $table) {
                $table->dropConstrainedForeignId('gateout_invoice_reviewed_by');
                $table->dropColumn(['gateout_invoice_review', 'gateout_invoice_reviewed_at', 'gateout_invoice_review_note']);
            });
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sundry_charges', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_token')->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('inbound_id')->nullable()->constrained('inbound_orders')->restrictOnDelete();
            $table->foreignId('outbound_id')->nullable()->constrained('outbound_orders')->restrictOnDelete();
            $table->foreignId('pricing_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('rate_card_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->string('unit', 30);
            $table->decimal('quantity', 12, 2);
            $table->decimal('rate', 15, 2);
            $table->decimal('amount', 15, 2);
            $table->date('occurred_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('invoice_line_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'occurred_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sundry_charges');
    }
};

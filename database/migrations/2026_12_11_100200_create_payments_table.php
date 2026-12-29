<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F8: every attempt to pay for a booking, online or in cash.
     * A booking can have several attempts but only one that ends Paid.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('provider_profile_id')->constrained()->cascadeOnDelete();
            $table->string('method', 20);
            $table->string('gateway', 30)->nullable();
            $table->string('status', 20)->default('pending');
            $table->decimal('amount', 10, 2);
            $table->decimal('commission_rate', 5, 2);
            $table->decimal('commission', 10, 2);
            // Our own id for this attempt; the gateway sends it back (SSLCommerz "tran_id").
            $table->string('transaction_reference', 40)->unique();
            // The gateway's id for the money movement (SSLCommerz "val_id").
            $table->string('gateway_reference', 100)->nullable();
            $table->string('receipt_number', 30)->nullable()->unique();
            $table->string('receipt_path')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};

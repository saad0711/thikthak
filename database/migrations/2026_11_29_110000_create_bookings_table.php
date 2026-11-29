<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('provider_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('scheduled_start')->nullable();
            $table->dateTime('scheduled_end')->nullable();
            $table->decimal('agreed_price', 10, 2);
            $table->decimal('discount', 10, 2)->default(0);
            $table->enum('status', ['accepted', 'on_the_way', 'arrived', 'in_progress', 'completed', 'cancelled'])->default('accepted');
            $table->string('start_code_hash')->nullable();
            $table->timestamp('customer_confirmed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['provider_profile_id', 'status']);
        });
    }

    public function down(): void { Schema::dropIfExists('bookings'); }
};

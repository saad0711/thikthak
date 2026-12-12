<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Class diagram: ServiceRequest 1 --- 0..* Conversation (a request can be discussed in many chats),
// Customer 1 --- 0..* Conversation, Provider 1 --- 0..* Conversation,
// Conversation 0..1 --- 0..1 Booking ("continues in").
// In the code, Customer and Provider are rows of the users table.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('provider_id')->constrained('users')->cascadeOnDelete();

            // The booking this chat continues in. It stays empty until a booking exists.
            // F7 (Booking) fills it in. There is no foreign key here on purpose:
            // the bookings table does not exist yet. F7 can add the key in its own migration.
            $table->unsignedBigInteger('booking_id')->nullable()->index();

            // created_at = "createdAt" in the class diagram.
            // updated_at is touched on every new message, so the inbox can sort by latest activity.
            $table->timestamps();

            // One chat per provider per request.
            $table->unique(['service_request_id', 'provider_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F10: one review per booking, with three scores and one provider reply.
     */
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('provider_profile_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('quality_score');
            $table->unsignedTinyInteger('punctuality_score');
            $table->unsignedTinyInteger('value_score');
            $table->text('comment')->nullable();
            $table->text('provider_reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->string('moderation_status', 20)->default('visible');
            $table->timestamps();

            $table->index(['provider_profile_id', 'moderation_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};

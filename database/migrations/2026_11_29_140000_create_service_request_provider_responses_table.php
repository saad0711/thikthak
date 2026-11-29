<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_request_provider_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('provider_profile_id')->constrained()->cascadeOnDelete();
            $table->timestamp('made_available_at');
            $table->timestamp('first_responded_at')->nullable();
            $table->timestamps();

            $table->unique(['service_request_id', 'provider_profile_id']);
            $table->index(['provider_profile_id', 'first_responded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_request_provider_responses');
    }
};

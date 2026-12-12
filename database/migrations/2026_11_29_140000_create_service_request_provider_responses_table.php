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

            // Short names: the generated ones are over MySQL's 64-character limit.
            $table->unique(['service_request_id', 'provider_profile_id'], 'srpr_request_provider_unique');
            $table->index(['provider_profile_id', 'first_responded_at'], 'srpr_provider_responded_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_request_provider_responses');
    }
};

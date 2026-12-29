<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F18: Link each dispatch offer to the MatchingWeights snapshot that ranked it.
     */
    public function up(): void
    {
        Schema::table('dispatch_offers', function (Blueprint $table) {
            $table->foreignId('matching_weights_id')
                ->nullable()
                ->after('provider_profile_id')
                ->constrained('matching_weights')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('dispatch_offers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('matching_weights_id');
        });
    }
};

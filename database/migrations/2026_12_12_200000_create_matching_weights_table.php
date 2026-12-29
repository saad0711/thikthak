<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F18: Configurable weights for ranking providers across 6 criteria.
     */
    public function up(): void
    {
        Schema::create('matching_weights', function (Blueprint $table) {
            $table->id();
            $table->decimal('distance_weight', 5, 4)->default(0.3000);
            $table->decimal('rating_weight', 5, 4)->default(0.2000);
            $table->decimal('acceptance_weight', 5, 4)->default(0.1500);
            $table->decimal('response_weight', 5, 4)->default(0.1500);
            $table->decimal('reliability_weight', 5, 4)->default(0.1000);
            $table->decimal('workload_weight', 5, 4)->default(0.1000);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matching_weights');
    }
};

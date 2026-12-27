<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F10: decisions about reviews go in the F20 moderation log too, with the
     * review they were about. user_id is then the customer who wrote it.
     */
    public function up(): void
    {
        Schema::table('moderation_actions', function (Blueprint $table) {
            $table->foreignId('review_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('moderation_actions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('review_id');
        });
    }
};

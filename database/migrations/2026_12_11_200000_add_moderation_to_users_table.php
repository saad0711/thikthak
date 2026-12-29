<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F20: an admin can suspend a user until a date, or ban them for good.
     * The reason is shown to the user when they try to log in.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_until')->nullable()->after('is_active');
            $table->timestamp('banned_at')->nullable()->after('suspended_until');
            $table->string('moderation_reason', 500)->nullable()->after('banned_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['suspended_until', 'banned_at', 'moderation_reason']);
        });
    }
};

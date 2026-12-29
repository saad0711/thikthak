<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F11: the page a notification is about, so it can be opened from the list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_notifications', fn (Blueprint $table) => $table->string('url')->nullable()->after('body'));
    }

    public function down(): void
    {
        Schema::table('app_notifications', fn (Blueprint $table) => $table->dropColumn('url'));
    }
};

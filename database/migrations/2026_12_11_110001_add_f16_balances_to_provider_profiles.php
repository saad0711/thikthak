<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('provider_profiles')) {
            throw new RuntimeException('F16 requires the provider_profiles table from the earlier provider-profile feature.');
        }

        Schema::table('provider_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('provider_profiles', 'pending_balance')) {
                $table->decimal('pending_balance', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('provider_profiles', 'available_balance')) {
                $table->decimal('available_balance', 12, 2)->default(0);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('provider_profiles')) return;

        Schema::table('provider_profiles', function (Blueprint $table) {
            if (Schema::hasColumn('provider_profiles', 'pending_balance')) $table->dropColumn('pending_balance');
            if (Schema::hasColumn('provider_profiles', 'available_balance')) $table->dropColumn('available_balance');
        });
    }
};

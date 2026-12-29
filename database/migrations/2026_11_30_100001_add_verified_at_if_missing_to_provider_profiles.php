<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add verified_at to provider_profiles if F17 has not added it yet.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('provider_profiles', 'verified_at')) {
            Schema::table('provider_profiles', function (Blueprint $table) {
                $table->timestamp('verified_at')->nullable()->after('is_online');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('provider_profiles', 'verified_at')) {
            Schema::table('provider_profiles', function (Blueprint $table) {
                $table->dropColumn('verified_at');
            });
        }
    }
};

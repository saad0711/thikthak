<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F17: when the provider was verified. F5 has a matching "add if missing"
     * migration, so whichever runs first adds the column and the other skips it.
     */
    public function up(): void
    {
        if (Schema::hasColumn('provider_profiles', 'verified_at')) {
            return;
        }

        Schema::table('provider_profiles', function (Blueprint $table) {
            $table->timestamp('verified_at')->nullable()->after('slot_minutes')->index();
        });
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

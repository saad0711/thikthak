<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F16: balances are now worked out from payments and payouts, so the stored
 * copies go. A payout request has no request time while it is a draft.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_profiles', fn (Blueprint $table) => $table->dropColumn(['pending_balance', 'available_balance']));
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn(['f16_earning_state', 'f16_earning_credited_at']));
        Schema::table('payout_requests', fn (Blueprint $table) => $table->timestamp('requested_at')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('payout_requests', fn (Blueprint $table) => $table->timestamp('requested_at')->nullable(false)->change());
        Schema::table('payments', function (Blueprint $table) {
            $table->string('f16_earning_state', 20)->nullable();
            $table->timestamp('f16_earning_credited_at')->nullable();
        });
        Schema::table('provider_profiles', function (Blueprint $table) {
            $table->decimal('pending_balance', 12, 2)->default(0);
            $table->decimal('available_balance', 12, 2)->default(0);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F7 on top of F5's bookings table: the reason given when a booking is
     * cancelled, and an index for the double-booking check and the provider's
     * calendar, which both look bookings up by provider and start time.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('cancel_reason', 500)->nullable()->after('cancelled_by');
            $table->index(['provider_profile_id', 'scheduled_start']);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['provider_profile_id', 'scheduled_start']);
            $table->dropColumn('cancel_reason');
        });
    }
};

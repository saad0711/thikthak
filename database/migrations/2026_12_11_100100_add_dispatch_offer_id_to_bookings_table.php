<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F6: the instant-job offer a booking came from (class diagram:
     * DispatchOffer "becomes" Booking). Null for F5 and F7 bookings.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('dispatch_offer_id')->nullable()->unique()->after('quotation_id')
                ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dispatch_offer_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use App\Models\Booking;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F15 Job Status Tracking.
     *
     * The start code is stored encrypted (not hashed) because the customer has to
     * be able to see it on their booking page until the provider arrives. The
     * provider never sees it; they type what the customer tells them.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->text('start_code')->nullable()->after('status');
            $table->timestamp('completed_at')->nullable()->after('start_code');
            $table->timestamp('customer_confirmed_at')->nullable()->after('completed_at');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('start_code_hash');
        });

        // Bookings that already exist: completed ones get a completion time, and
        // active ones get a start code, so both work with the new rules.
        DB::table('bookings')->where('status', 'completed')->whereNull('completed_at')
            ->update(['completed_at' => DB::raw('updated_at')]);

        DB::table('bookings')->whereNull('start_code')->whereNotIn('status', ['completed', 'cancelled'])
            ->orderBy('id')->each(function (object $booking) {
                DB::table('bookings')->where('id', $booking->id)
                    ->update(['start_code' => Crypt::encryptString(Booking::newStartCode())]);
            });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('start_code_hash')->nullable();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['start_code', 'completed_at', 'customer_confirmed_at']);
        });
    }
};

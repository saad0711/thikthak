<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Console\Command;

/**
 * F15: a completed job confirms itself if the customer hasn't confirmed it
 * within 24 hours. Runs hourly (routes/console.php) and is safe to run twice.
 */
class AutoConfirmCompletedBookings extends Command
{
    protected $signature = 'bookings:auto-confirm';

    protected $description = 'Confirm completed jobs the customer has not confirmed within 24 hours';

    public function handle(): int
    {
        $count = Booking::query()
            ->where('status', BookingStatus::Completed->value)
            ->whereNull('customer_confirmed_at')
            ->where('completed_at', '<=', now()->subHours(Booking::AUTO_CONFIRM_HOURS))
            ->update(['customer_confirmed_at' => now()]);

        $this->info("Auto-confirmed {$count} job(s).");

        return self::SUCCESS;
    }
}

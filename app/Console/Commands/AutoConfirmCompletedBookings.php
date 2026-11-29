<?php

namespace App\Console\Commands;

use App\Models\Booking;
use Illuminate\Console\Command;

class AutoConfirmCompletedBookings extends Command
{
    protected $signature = 'bookings:auto-confirm';
    protected $description = 'Confirm completed bookings after 24 hours when the customer has not responded';

    public function handle(): int
    {
        $count = 0;
        Booking::query()->where('status', 'completed')->whereNull('customer_confirmed_at')
            ->where('completed_at', '<=', now()->subDay())->chunkById(100, function ($bookings) use (&$count) {
                foreach ($bookings as $booking) {
                    $booking->update(['customer_confirmed_at' => now()]);
                    $count++;
                }
            });
        $this->info("Auto-confirmed {$count} booking(s).");
        return self::SUCCESS;
    }
}

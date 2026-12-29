<?php

use Illuminate\Support\Facades\Schedule;

// F4: close requests whose deadline has passed. Locally, run `php artisan schedule:work`
// to keep the scheduler going, or run `php artisan requests:expire` by hand.
Schedule::command('requests:expire')->hourly();

// F6: move waiting instant jobs on to the next batch of providers.
Schedule::command('instant:advance')->everyMinute();

// F15: confirm completed jobs the customer hasn't confirmed within 24 hours.
Schedule::command('bookings:auto-confirm')->hourly();

<?php

namespace App\Console\Commands;

use App\Services\InstantDispatcher;
use Illuminate\Console\Command;

/**
 * F6: sends waiting instant jobs on to the next providers once each batch's
 * time is up. Scheduled every minute in routes/console.php. Run it by hand
 * with `php artisan instant:advance`.
 */
class AdvanceInstantJobs extends Command
{
    protected $signature = 'instant:advance';

    protected $description = 'Send waiting instant jobs to the next batch of providers';

    public function handle(InstantDispatcher $dispatcher): int
    {
        $count = $dispatcher->advanceAll();
        $this->info("Checked {$count} waiting instant ".str('job')->plural($count).'.');

        return self::SUCCESS;
    }
}

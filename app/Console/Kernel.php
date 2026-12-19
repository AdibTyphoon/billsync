<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('billsync:sync-emails')
            ->dailyAt('07:30')
            ->timezone(config('app.timezone'))
            ->withoutOverlapping();

        $schedule->command('billsync:check-due')
            ->dailyAt('08:00')
            ->timezone(config('app.timezone'));
    }


    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

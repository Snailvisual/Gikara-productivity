<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Definisikan jadwal command aplikasi.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Jalankan command sapaan pagi setiap hari jam 7:00
        $schedule->command('app:send-morning-greetings')->dailyAt('07:00');

        // Jalankan command cek siang setiap hari jam 13:00
        $schedule->command('app:send-afternoon-checkins')->dailyAt('13:00');

        // Jalankan command rangkuman malam setiap hari jam 21:00
        $schedule->command('app:send-evening-summaries')->dailyAt('21:00');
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
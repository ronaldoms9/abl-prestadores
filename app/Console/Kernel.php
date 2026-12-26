<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Conciliação diária com o UAU (fatia 6). No servidor, o cron roda schedule:run a cada minuto.
        $schedule->command('uau:sincronizar')
            ->dailyAt(config('uau.sincronizacao.horario'))
            ->onOneServer()
            ->withoutOverlapping();

        // Rateio com data futura troca a obra principal no dia em que passa a valer (fatia 7d).
        $schedule->command('colaboradores:atualizar-obra-principal')
            ->dailyAt('00:10')
            ->onOneServer()
            ->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

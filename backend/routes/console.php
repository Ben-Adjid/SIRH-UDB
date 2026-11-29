<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Conformité et pilotage : tâches planifiées (à lancer par `php artisan schedule:run` via cron)
Schedule::command('sirh:absenteeism-alerts')->weeklyOn(1, '07:00');
Schedule::command('sirh:purge-recruitment')->monthlyOn(1, '02:00');

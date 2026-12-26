<?php

use App\Jobs\CalculateEvasionRiskJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Score de evasão contínuo: recalcula todos os alunos a cada 6 horas.
// Requer o scheduler rodando (`php artisan schedule:work` no serviço
// `scheduler` do docker-compose, ou cron chamando `schedule:run`).
Schedule::job(new CalculateEvasionRiskJob)
    ->everySixHours()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('recalculo-score-evasao');

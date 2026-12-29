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

// Fase 11 — rede de segurança: emite certificados de quem já concluiu e
// ainda não recebeu (ex.: quiz aprovado antes do gatilho existir).
Artisan::command('certificates:reconcile', function (\App\Services\CertificateService $service) {
    $result = $service->reconcileEligible();
    $this->info("Certificados emitidos: {$result['issued']} · ignorados: {$result['skipped']}");
    foreach ($result['errors'] as $error) {
        $this->warn($error);
    }
})->purpose('Emitir certificados pendentes de alunos elegíveis');

Schedule::command('certificates:reconcile')
    ->dailyAt('03:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->name('reconciliacao-certificados');

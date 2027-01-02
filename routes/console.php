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

// Fase 12 — retenção: score detalhado por 180 dias; depois 1 por dia/matrícula.
Artisan::command('evasion:prune-scores', function () {
    $cutoff = now()->subDays(180);
    $keepIds = \App\Models\RiskScore::withoutGlobalScopes()
        ->where('calculated_at', '<', $cutoff)
        ->selectRaw('MAX(id) as id')
        ->groupBy('enrollment_id')
        ->groupByRaw('DATE(calculated_at)')
        ->pluck('id');
    $deleted = \App\Models\RiskScore::withoutGlobalScopes()
        ->where('calculated_at', '<', $cutoff)
        ->whereNotIn('id', $keepIds)
        ->delete();
    $this->info("Scores antigos agregados: {$deleted} registros detalhados removidos.");
})->purpose('Agregar scores de evasão com mais de 180 dias');

Schedule::command('evasion:prune-scores')
    ->weekly()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('retencao-scores-evasao');

// Fase 13 — batimento do scheduler: se parar de atualizar, o scheduler
// morreu (conferir com `php artisan alvora:ops-status`).
Schedule::call(function () {
    \Illuminate\Support\Facades\Cache::put(
        'alvora:scheduler-heartbeat',
        now()->toIso8601String(),
        now()->addMinutes(10)
    );
})->everyMinute()->name('batimento-scheduler')->withoutOverlapping();

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 13 — sinal mínimo de operação sem observabilidade paga:
 * jobs falhados, jobs aguardando e batimento do scheduler.
 * Sai com código 1 quando algo precisa de atenção (cron/monitor pode alertar).
 */
class OpsStatusCommand extends Command
{
    protected $signature = 'alvora:ops-status';

    protected $description = 'Mostra failed_jobs, fila pendente e último batimento do scheduler';

    public function handle(): int
    {
        $failed = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;
        $pending = Schema::hasTable('jobs') ? (int) DB::table('jobs')->count() : 0;
        $heartbeat = Cache::get('alvora:scheduler-heartbeat');

        $this->table(['Sinal', 'Valor'], [
            ['Jobs falhados (failed_jobs)', (string) $failed],
            ['Jobs aguardando (jobs)', (string) $pending],
            ['Último batimento do scheduler', $heartbeat ?: 'nunca registrado'],
        ]);

        if ($failed > 0) {
            $this->warn("Há {$failed} job(s) falhado(s): php artisan queue:failed");

            return self::FAILURE;
        }

        $this->info('Operação sem falha registrada.');

        return self::SUCCESS;
    }
}

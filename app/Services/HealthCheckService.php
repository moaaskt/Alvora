<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Fase 13 — health público enxuto: status ok/degradado/erro por checagem,
 * sem versão, ambiente, memória nem mensagem crua de erro (detalhe vai pro
 * log). A contagem de jobs falhados fica visível pra falha não sumir em
 * silêncio; o healthcheck do compose continua funcionando pelo status.
 */
class HealthCheckService
{
    /**
     * @return array<string, mixed>
     */
    public function check(): array
    {
        $database = $this->checkDatabase();
        $cache = $this->checkCache();
        $storage = $this->checkStorage();
        $failedJobs = $this->failedJobsCount();

        $overallStatus = 'ok';

        if ($database['status'] !== 'healthy') {
            $overallStatus = 'error';
        } elseif ($cache['status'] !== 'healthy' || $storage['status'] !== 'healthy' || $failedJobs > 0) {
            $overallStatus = 'degraded';
        }

        return [
            'status' => $overallStatus,
            'timestamp' => now()->toIso8601String(),
            'database' => $database,
            'cache' => $cache,
            'storage' => $storage,
            'failed_jobs' => $failedJobs,
        ];
    }

    protected function failedJobsCount(): int
    {
        try {
            if (! Schema::hasTable('failed_jobs')) {
                return 0;
            }

            $count = (int) DB::table('failed_jobs')->count();

            if ($count > 0) {
                Log::warning('Health: jobs falhados aguardando atenção', ['failed_jobs' => $count]);
            }

            return $count;
        } catch (\Throwable $e) {
            Log::warning('Health: não foi possível contar failed_jobs', ['error' => $e->getMessage()]);

            return 0;
        }
    }

    protected function checkDatabase(): array
    {
        try {
            $start = microtime(true);
            DB::select('SELECT 1');
            $latency = round((microtime(true) - $start) * 1000, 2);

            return [
                'status' => 'healthy',
                'latency_ms' => $latency,
            ];
        } catch (\Throwable $e) {
            Log::error('Health: banco indisponível', ['error' => $e->getMessage()]);

            return ['status' => 'unhealthy'];
        }
    }

    protected function checkCache(): array
    {
        try {
            $start = microtime(true);
            $key = 'health_check_ping_'.uniqid();
            Cache::put($key, 'pong', 10);
            $retrieved = Cache::get($key);
            Cache::forget($key);
            $latency = round((microtime(true) - $start) * 1000, 2);

            return [
                'status' => $retrieved === 'pong' ? 'healthy' : 'unhealthy',
                'latency_ms' => $latency,
            ];
        } catch (\Throwable $e) {
            Log::error('Health: cache indisponível', ['error' => $e->getMessage()]);

            return ['status' => 'unhealthy'];
        }
    }

    protected function checkStorage(): array
    {
        try {
            $filename = 'health_storage_check_'.uniqid().'.txt';
            Storage::disk('local')->put($filename, 'healthy');
            $content = Storage::disk('local')->get($filename);
            Storage::disk('local')->delete($filename);

            return [
                'status' => $content === 'healthy' ? 'healthy' : 'unhealthy',
            ];
        } catch (\Throwable $e) {
            Log::error('Health: storage indisponível', ['error' => $e->getMessage()]);

            return ['status' => 'unhealthy'];
        }
    }
}

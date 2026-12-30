<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\EvasionRiskCalculatorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Fase 12 — recálculo por matrícula/contexto, resiliente e idempotente.
 * Um aluno com problema não derruba o lote; rodar de novo na mesma janela
 * não duplica score nem intervenção (dedupe no banco).
 */
class CalculateEvasionRiskJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $uniqueFor = 3600;

    public function __construct(
        public ?int $companyId = null,
        public ?int $userId = null
    ) {}

    public function uniqueId(): string
    {
        return 'evasion:' . ($this->companyId ?? 'all') . ':' . ($this->userId ?? 'all');
    }

    public function handle(EvasionRiskCalculatorService $calculator): void
    {
        Log::info('Iniciando cálculo de risco de evasão...', [
            'company_id' => $this->companyId,
            'user_id' => $this->userId,
        ]);

        if ($this->userId) {
            $user = User::find($this->userId);
            if ($user && $user->isStudent()) {
                $calculator->calculateForUser($user);
            }
            return;
        }

        if ($this->companyId) {
            $company = Company::find($this->companyId);
            if ($company) {
                $calculator->calculateForCompany($company);
            }
            return;
        }

        $calculated = 0;
        $failures = 0;

        Enrollment::withoutGlobalScopes()
            ->where('status', 'active')
            ->where('progress_percent', '<', 100)
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->chunkById(100, function ($enrollments) use ($calculator, &$calculated, &$failures) {
                foreach ($enrollments as $enrollment) {
                    try {
                        $calculator->calculateForEnrollment($enrollment);
                        $calculated++;
                    } catch (\Throwable $e) {
                        $failures++;
                        Log::warning('Falha ao calcular score de matrícula no job', [
                            'enrollment_id' => $enrollment->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        Log::info('Cálculo de risco de evasão finalizado.', [
            'calculated' => $calculated,
            'failures' => $failures,
        ]);
    }
}

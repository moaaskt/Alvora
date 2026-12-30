<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Enrollment;
use App\Models\LessonProgress;
use App\Models\QuizAttempt;
use App\Models\RiskScore;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Fase 12 — score de evasão por matrícula/contexto.
 *
 * O contexto vem da matrícula (corporativo quando ela tem empresa,
 * independente quando é compra/curso de instrutor), nunca de
 * `users.company_id`. Fatores só olham a própria matrícula/curso, pares só
 * no mesmo curso com turma mínima, e a gravação é idempotente por janela
 * de cálculo via `dedupe_key` único no banco.
 */
class EvasionRiskCalculatorService
{
    public const WINDOW_HOURS = 6;
    public const PEER_MINIMUM = 10;
    public const GRACE_DAYS_INDEPENDENT = 3;

    /**
     * Compatibilidade: calcula todas as matrículas ativas do aluno e
     * devolve o score mais alto (ou um score legado sem matrícula).
     */
    public function calculateForUser(User $user): RiskScore
    {
        $enrollments = $this->activeEnrollments()
            ->where('user_id', $user->id)
            ->get();

        if ($enrollments->isEmpty()) {
            return $this->calculateLegacyForUser($user);
        }

        return $enrollments
            ->map(fn (Enrollment $enrollment) => $this->calculateForEnrollment($enrollment))
            ->sortByDesc('score')
            ->first();
    }

    public function calculateForCompany(Company $company): Collection
    {
        $results = collect();

        $this->activeEnrollments()
            ->where('company_id', $company->id)
            ->chunkById(100, function ($enrollments) use ($results) {
                foreach ($enrollments as $enrollment) {
                    try {
                        $results->push($this->calculateForEnrollment($enrollment));
                    } catch (\Throwable $e) {
                        Log::warning('Falha ao calcular score de matrícula', [
                            'enrollment_id' => $enrollment->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        return $results;
    }

    public function calculateForEnrollment(Enrollment $enrollment): RiskScore
    {
        $enrollment->loadMissing(['user', 'course']);
        $user = $enrollment->user;
        $course = $enrollment->course;
        $contextType = ! empty($enrollment->company_id)
            ? RiskScore::CONTEXT_CORPORATE
            : RiskScore::CONTEXT_INDEPENDENT;
        $instructorId = $contextType === RiskScore::CONTEXT_INDEPENDENT
            ? $course?->instructor_id
            : null;

        $this->measureReturns($enrollment);

        $lessonIds = $course ? $course->lessons()->withoutGlobalScopes()->pluck('id') : collect();
        $activityAt = $this->lastActivityAt($enrollment, $lessonIds, includeQuiz: false);
        $enrolledAt = Carbon::parse($enrollment->enrolled_at ?? $enrollment->created_at);
        $inGrace = $contextType === RiskScore::CONTEXT_INDEPENDENT
            && $enrolledAt->gt(now()->subDays(self::GRACE_DAYS_INDEPENDENT));

        $inactivity = $this->inactivityFactor($activityAt ?? $enrolledAt);
        $stagnation = $inGrace ? 0 : $this->stagnationFactor($enrollment, $lessonIds, $enrolledAt);
        $quiz = $inGrace ? 0 : $this->quizFactor($enrollment);
        $peer = $this->peerFactor($enrollment);

        // Sem turma mínima comparável, o peso dos pares é redistribuído.
        $weights = $peer === null
            ? ['inactivity' => 43.75, 'stagnation' => 31.25, 'quiz' => 25.0, 'peer_deviation' => 0.0]
            : ['inactivity' => 35.0, 'stagnation' => 25.0, 'quiz' => 20.0, 'peer_deviation' => 20.0];

        $factors = [
            'inactivity' => $inactivity,
            'stagnation' => $stagnation,
            'quiz' => $quiz,
            'peer_deviation' => $peer ?? 0,
        ];

        $finalScore = (int) round(collect($factors)
            ->map(fn ($score, $key) => $score * $weights[$key] / 100)
            ->sum());
        $finalScore = max(0, min(100, $finalScore));

        $breakdown = collect($factors)->map(fn ($score, $key) => [
            'score' => $score,
            'weight' => $weights[$key],
            'weighted' => round($score * $weights[$key] / 100, 1),
        ])->all();
        $breakdown['context'] = [
            'type' => $contextType,
            'course_id' => $enrollment->course_id,
            'grace' => $inGrace,
            'peer_comparable' => $peer !== null,
        ];

        $dedupeKey = 'enrollment:' . $enrollment->id . ':' . $this->windowKey();

        $existing = RiskScore::withoutGlobalScopes()->where('dedupe_key', $dedupeKey)->first();
        if ($existing) {
            return $existing;
        }

        try {
            $riskScore = RiskScore::withoutGlobalScopes()->create([
                'company_id' => $enrollment->company_id,
                'user_id' => $user->id,
                'enrollment_id' => $enrollment->id,
                'instructor_id' => $instructorId,
                'context_type' => $contextType,
                'dedupe_key' => $dedupeKey,
                'score' => $finalScore,
                'level' => $this->level($finalScore),
                'breakdown' => $breakdown,
                'calculated_at' => now(),
            ]);
        } catch (QueryException $e) {
            // Concorrência: outra execução gravou a mesma janela primeiro.
            $winner = RiskScore::withoutGlobalScopes()->where('dedupe_key', $dedupeKey)->first();
            if ($winner) {
                return $winner;
            }
            throw $e;
        }

        if ($finalScore >= 70 && ! $inGrace) {
            $this->alertIfDue($riskScore);
            try {
                app(EvasionInterventionService::class)->triggerForRiskScore($riskScore);
            } catch (\Throwable $e) {
                Log::warning('Falha ao disparar intervenção automática: ' . $e->getMessage());
            }
        }

        return $riskScore;
    }

    /** Aluno sem matrícula ativa: score legado, sem quebrar o lote B2C. */
    protected function calculateLegacyForUser(User $user): RiskScore
    {
        $contextType = ! empty($user->company_id)
            ? RiskScore::CONTEXT_CORPORATE
            : RiskScore::CONTEXT_INDEPENDENT;
        $dedupeKey = 'user:' . $user->id . ':' . $this->windowKey();

        $existing = RiskScore::withoutGlobalScopes()->where('dedupe_key', $dedupeKey)->first();
        if ($existing) {
            return $existing;
        }

        $inactivity = $this->inactivityFactor(Carbon::parse($user->updated_at ?? $user->created_at));
        $score = (int) round($inactivity * 0.35 + 30 * 0.25 + 20 * 0.20);

        try {
            return RiskScore::withoutGlobalScopes()->create([
                'company_id' => $user->company_id,
                'user_id' => $user->id,
                'enrollment_id' => null,
                'instructor_id' => null,
                'context_type' => $contextType,
                'dedupe_key' => $dedupeKey,
                'score' => $score,
                'level' => $this->level($score),
                'breakdown' => [
                    'inactivity' => ['score' => $inactivity, 'weight' => 35, 'weighted' => round($inactivity * 0.35, 1)],
                    'stagnation' => ['score' => 30, 'weight' => 25, 'weighted' => 7.5],
                    'quiz' => ['score' => 20, 'weight' => 20, 'weighted' => 4.0],
                    'peer_deviation' => ['score' => 0, 'weight' => 20, 'weighted' => 0.0],
                    'context' => ['type' => $contextType, 'legacy_no_enrollment' => true],
                ],
                'calculated_at' => now(),
            ]);
        } catch (QueryException $e) {
            $winner = RiskScore::withoutGlobalScopes()->where('dedupe_key', $dedupeKey)->first();
            if ($winner) {
                return $winner;
            }
            throw $e;
        }
    }

    protected function activeEnrollments()
    {
        return Enrollment::withoutGlobalScopes()
            ->with(['user', 'course'])
            ->where('status', 'active')
            ->where('progress_percent', '<', 100)
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    protected function windowKey(): string
    {
        $now = now();
        $windowStartHour = intdiv($now->hour, self::WINDOW_HOURS) * self::WINDOW_HOURS;

        return $now->format('Y-m-d') . '-' . str_pad((string) $windowStartHour, 2, '0', STR_PAD_LEFT);
    }

    protected function level(int $score): string
    {
        return match (true) {
            $score >= 70 => 'high',
            $score >= 40 => 'medium',
            default => 'low',
        };
    }

    /** Alerta corporativo com o mesmo cooldown da intervenção (48h). */
    protected function alertIfDue(RiskScore $riskScore): void
    {
        if ($riskScore->context_type !== RiskScore::CONTEXT_CORPORATE) {
            return;
        }

        $recentAlert = RiskScore::withoutGlobalScopes()
            ->where('enrollment_id', $riskScore->enrollment_id)
            ->where('id', '!=', $riskScore->id)
            ->whereNotNull('alerted_at')
            ->where('alerted_at', '>=', now()->subHours(48))
            ->exists();
        if ($recentAlert) {
            return;
        }

        try {
            event(new \App\Events\EvasionRiskAlertEvent($riskScore));
            $riskScore->forceFill(['alerted_at' => now()])->saveQuietly();
        } catch (\Throwable $e) {
            Log::warning('Falha ao transmitir alerta de evasão: ' . $e->getMessage());
        }
    }

    /** Atividade real na matrícula: progresso de aula ou tentativa de quiz. */
    protected function lastActivityAt(Enrollment $enrollment, Collection $lessonIds, bool $includeQuiz = true): ?Carbon
    {
        $progressAt = LessonProgress::withoutGlobalScopes()
            ->where('user_id', $enrollment->user_id)
            ->whereIn('lesson_id', $lessonIds)
            ->max('updated_at');
        $quizAt = ! $includeQuiz ? null : QuizAttempt::withoutGlobalScopes()
            ->where('user_id', $enrollment->user_id)
            ->whereHas('quiz', fn ($q) => $q->withoutGlobalScopes()->where('course_id', $enrollment->course_id))
            ->max('created_at');

        $candidates = collect([$progressAt, $quizAt])->filter()
            ->map(fn ($value) => Carbon::parse($value));

        return $candidates->isEmpty() ? null : $candidates->max();
    }

    protected function inactivityFactor(Carbon $lastActivity): int
    {
        $days = $lastActivity->diffInDays(now());

        return match (true) {
            $days >= 14 => 100,
            $days >= 7 => 70,
            $days >= 4 => 40,
            $days >= 2 => 20,
            default => 0,
        };
    }

    protected function stagnationFactor(Enrollment $enrollment, Collection $lessonIds, Carbon $enrolledAt): int
    {
        $latestCompletion = LessonProgress::withoutGlobalScopes()
            ->where('user_id', $enrollment->user_id)
            ->whereIn('lesson_id', $lessonIds)
            ->whereNotNull('completed_at')
            ->max('completed_at');

        if (! $latestCompletion) {
            return $enrolledAt->diffInDays(now()) >= 7 ? 90 : 40;
        }

        $days = Carbon::parse($latestCompletion)->diffInDays(now());

        return match (true) {
            $days >= 14 => 100,
            $days >= 7 => 75,
            $days >= 4 => 40,
            $days >= 2 => 15,
            default => 0,
        };
    }

    protected function quizFactor(Enrollment $enrollment): int
    {
        $attempts = QuizAttempt::withoutGlobalScopes()
            ->where('user_id', $enrollment->user_id)
            ->whereHas('quiz', fn ($q) => $q->withoutGlobalScopes()->where('course_id', $enrollment->course_id))
            ->get();

        if ($attempts->isEmpty()) {
            return 20;
        }

        return max(0, min(100, (int) round(100 - $attempts->avg('score'))));
    }

    /** Pares só no mesmo curso e com turma mínima; null = não comparável. */
    protected function peerFactor(Enrollment $enrollment): ?int
    {
        $peers = Enrollment::withoutGlobalScopes()
            ->where('course_id', $enrollment->course_id)
            ->where('status', 'active')
            ->where('id', '!=', $enrollment->id)
            ->pluck('progress_percent');

        if ($peers->count() + 1 < self::PEER_MINIMUM) {
            return null;
        }

        $average = $peers->avg() ?? 0;
        if ($average <= 0 || $enrollment->progress_percent >= $average) {
            return 0;
        }

        return (int) min(100, round((($average - $enrollment->progress_percent) / $average) * 100));
    }

    /** Medição: atividade em até 7 dias após a intervenção = retorno. */
    protected function measureReturns(Enrollment $enrollment): void
    {
        $pending = \App\Models\AiIntervention::withoutGlobalScopes()
            ->where('enrollment_id', $enrollment->id)
            ->whereNull('returned_at')
            ->whereNotNull('delivered_at')
            ->where('delivered_at', '>=', now()->subDays(7))
            ->get();

        if ($pending->isEmpty()) {
            return;
        }

        $lessonIds = $enrollment->course
            ? $enrollment->course->lessons()->withoutGlobalScopes()->pluck('id')
            : collect();
        $activityAt = $this->lastActivityAt($enrollment, $lessonIds);
        if (! $activityAt) {
            return;
        }

        foreach ($pending as $intervention) {
            if ($activityAt->gt($intervention->delivered_at)
                && $activityAt->lte($intervention->delivered_at->copy()->addDays(7))) {
                $intervention->forceFill(['returned_at' => $activityAt])->saveQuietly();
            }
        }
    }
}

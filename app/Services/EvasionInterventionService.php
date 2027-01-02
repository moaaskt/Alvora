<?php

namespace App\Services;

use App\Mail\InterventionMail;
use App\Models\AiIntervention;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\QuizAttempt;
use App\Models\RiskScore;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Fase 12 — intervenção que chega e respeita.
 *
 * Entrega in-app imediata (card de retomada no dashboard), e-mail só com
 * opt-in e teto semanal, opt-out valendo na hora no B2C, cooldown por
 * contexto garantido por `dedupe_key` único no banco.
 */
class EvasionInterventionService
{
    public function triggerForRiskScore(RiskScore $riskScore): ?AiIntervention
    {
        if ($riskScore->score < 70) {
            return null;
        }

        $enrollment = $riskScore->enrollment_id
            ? Enrollment::withoutGlobalScopes()->with(['user', 'course'])->find($riskScore->enrollment_id)
            : Enrollment::withoutGlobalScopes()->with(['user', 'course'])
                ->where('user_id', $riskScore->user_id)
                ->when($riskScore->company_id, fn ($q) => $q->where('company_id', $riskScore->company_id))
                ->where('status', 'active')
                ->latest('updated_at')
                ->first();

        // Score legado sem matrícula ativa: intervenção corporativa pelo
        // usuário, sem inventar matrícula. B2C sem matrícula não recebe.
        if (! $enrollment) {
            if (! $riskScore->company_id) {
                return null;
            }
            $user = User::find($riskScore->user_id);
            if (! $user || ! app(EvasionSettingsService::class)->autoEnabled(RiskScore::CONTEXT_CORPORATE)) {
                return null;
            }
            $recent = AiIntervention::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->where('created_at', '>=', now()->subHours(48))
                ->exists();
            if ($recent || $this->dailyCapReached()) {
                return null;
            }
            $bucket = intdiv(now()->timestamp, 48 * 3600);

            return $this->createAndDeliver([
                'company_id' => $riskScore->company_id,
                'user_id' => $user->id,
                'enrollment_id' => null,
                'instructor_id' => null,
                'context_type' => RiskScore::CONTEXT_CORPORATE,
                'dedupe_key' => 'auto:user:' . $user->id . ':' . $bucket,
                'kind' => 'auto',
                'sender_id' => null,
                'risk_score_id' => $riskScore->id,
                'recommended_lesson_id' => null,
                'message' => $this->generateMessage($user, new Enrollment(['course_id' => null]), null),
            ]);
        }

        if (! $enrollment->hasActiveAccess() || $enrollment->status === 'completed') {
            return null;
        }

        $contextType = $riskScore->context_type;
        if (! app(EvasionSettingsService::class)->autoEnabled($contextType)) {
            return null;
        }
        if ($this->dailyCapReached()) {
            return null;
        }

        $user = $enrollment->user;
        if ($contextType === RiskScore::CONTEXT_INDEPENDENT
            && $user->notificationPreference('intervention_opt_out')) {
            return null;
        }

        $cooldownHours = $contextType === RiskScore::CONTEXT_INDEPENDENT ? 24 * 7 : 48;
        $recent = AiIntervention::withoutGlobalScopes()
            ->where('enrollment_id', $enrollment->id)
            ->where('created_at', '>=', now()->subHours($cooldownHours))
            ->exists();
        if ($recent) {
            return null;
        }

        $lesson = $this->findRecommendedLesson($enrollment);
        $bucket = intdiv(now()->timestamp, $cooldownHours * 3600);

        return $this->createAndDeliver([
            'company_id' => $enrollment->company_id,
            'user_id' => $user->id,
            'enrollment_id' => $enrollment->id,
            'instructor_id' => $riskScore->instructor_id,
            'context_type' => $contextType,
            'dedupe_key' => 'auto:' . $enrollment->id . ':' . $bucket,
            'kind' => 'auto',
            'sender_id' => null,
            'risk_score_id' => $riskScore->id,
            'recommended_lesson_id' => $lesson?->id,
            'message' => $this->generateMessage($user, $enrollment, $lesson),
        ]);
    }

    /**
     * Intervenção manual de quem ajuda (empresa ou instrutor), sempre dentro
     * do contexto da matrícula. Sem empilhar: uma manual por matrícula/dia.
     */
    public function createManualIntervention(
        User $user,
        string $message,
        ?int $recommendedLessonId = null,
        ?Enrollment $enrollment = null,
        ?User $sender = null,
    ): AiIntervention {
        $enrollment ??= Enrollment::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->when($sender && ! empty($sender->company_id),
                fn ($q) => $q->where('company_id', $sender->company_id))
            ->latest('updated_at')
            ->first();

        $contextType = $enrollment && empty($enrollment->company_id)
            ? RiskScore::CONTEXT_INDEPENDENT
            : RiskScore::CONTEXT_CORPORATE;

        // Opt-out do comprador vale também para a manual no B2C.
        if ($contextType === RiskScore::CONTEXT_INDEPENDENT
            && $user->notificationPreference('intervention_opt_out')) {
            return AiIntervention::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->latest('id')
                ->firstOrNew(['user_id' => $user->id, 'message' => $message, 'status' => 'blocked_opt_out']);
        }

        // Aula recomendada precisa ser do curso da matrícula (sem vazar contexto).
        if ($recommendedLessonId && $enrollment) {
            $belongs = Lesson::withoutGlobalScopes()
                ->where('id', $recommendedLessonId)
                ->where('course_id', $enrollment->course_id)
                ->exists();
            if (! $belongs) {
                $recommendedLessonId = null;
            }
        }

        $dedupeKey = $enrollment
            ? 'manual:' . $enrollment->id . ':' . now()->format('Y-m-d')
            : 'manual:user:' . $user->id . ':' . now()->format('Y-m-d');

        $existing = AiIntervention::withoutGlobalScopes()->where('dedupe_key', $dedupeKey)->first();
        if ($existing) {
            return $existing;
        }

        $latestScore = $enrollment
            ? RiskScore::withoutGlobalScopes()->where('enrollment_id', $enrollment->id)
                ->latest('calculated_at')->first()
            : $user->latestCorporateRiskScore;

        return $this->createAndDeliver([
            'company_id' => $enrollment?->company_id ?? $user->company_id,
            'user_id' => $user->id,
            'enrollment_id' => $enrollment?->id,
            'instructor_id' => $contextType === RiskScore::CONTEXT_INDEPENDENT
                ? ($enrollment?->course?->instructor_id ?? $sender?->id)
                : null,
            'context_type' => $contextType,
            'dedupe_key' => $dedupeKey,
            'kind' => 'manual',
            'sender_id' => $sender?->id,
            'risk_score_id' => $latestScore?->id,
            'recommended_lesson_id' => $recommendedLessonId,
            'message' => $message,
        ]);
    }

    protected function createAndDeliver(array $attributes): AiIntervention
    {
        try {
            $intervention = AiIntervention::withoutGlobalScopes()->create(array_merge($attributes, [
                'status' => 'sent',
                'delivered_at' => now(),
            ]));
        } catch (QueryException $e) {
            $winner = AiIntervention::withoutGlobalScopes()
                ->where('dedupe_key', $attributes['dedupe_key'])->first();
            if ($winner) {
                return $winner;
            }
            throw $e;
        }

        $this->deliverEmailIfOptedIn($intervention);

        try {
            event(new \App\Events\NewInterventionDispatchedEvent($intervention));
        } catch (\Throwable $e) {
            Log::warning('Falha ao transmitir evento de intervenção: ' . $e->getMessage());
        }

        return $intervention->fresh();
    }

    /** Ponto público de entrega de e-mail (job, testes de concorrência). */
    public function deliverEmail(AiIntervention $intervention): void
    {
        $this->deliverEmailIfOptedIn($intervention);
    }

    /**
     * E-mail só com opt-in, no máximo 1 por semana por matrícula.
     *
     * Fase 13: o marcador `email_sent_at` é reivindicado atomicamente
     * ANTES do envio (mesmo padrão do certificado), sob trava na matrícula
     * pra janela semanal valer também entre intervenções diferentes.
     * Entregas simultâneas mandam um e-mail só; se o envio falhar, o
     * marcador é liberado pra uma próxima tentativa poder enviar.
     */
    protected function deliverEmailIfOptedIn(AiIntervention $intervention): void
    {
        $user = $intervention->user;
        if (! $user || ! $user->notificationPreference('email_interventions')) {
            return;
        }
        if ($user->notificationPreference('intervention_opt_out')) {
            return;
        }

        $claimed = DB::transaction(function () use ($intervention) {
            if ($intervention->enrollment_id) {
                Enrollment::withoutGlobalScopes()
                    ->whereKey($intervention->enrollment_id)
                    ->lockForUpdate()->first();
            }

            $recentEmail = AiIntervention::withoutGlobalScopes()
                ->where('enrollment_id', $intervention->enrollment_id)
                ->where('id', '!=', $intervention->id)
                ->whereNotNull('email_sent_at')
                ->where('email_sent_at', '>=', now()->subDays(7))
                ->exists();
            if ($recentEmail) {
                return false;
            }

            return AiIntervention::withoutGlobalScopes()
                ->whereKey($intervention->id)
                ->whereNull('email_sent_at')
                ->update(['email_sent_at' => now()]) === 1;
        }, 3);

        if (! $claimed) {
            return;
        }

        try {
            Mail::to($user->email)->send(new InterventionMail($intervention->fresh()));
        } catch (\Throwable $e) {
            AiIntervention::withoutGlobalScopes()
                ->whereKey($intervention->id)
                ->update(['email_sent_at' => null]);
            Log::warning('Falha ao enviar e-mail de intervenção: ' . $e->getMessage());
        }
    }

    protected function dailyCapReached(): bool
    {
        $cap = app(EvasionSettingsService::class)->dailyCap();
        if ($cap <= 0) {
            return true;
        }

        return AiIntervention::withoutGlobalScopes()
            ->where('kind', 'auto')
            ->where('created_at', '>=', now()->startOfDay())
            ->count() >= $cap;
    }

    protected function findRecommendedLesson(Enrollment $enrollment): ?Lesson
    {
        $failedAttempt = QuizAttempt::withoutGlobalScopes()
            ->where('user_id', $enrollment->user_id)
            ->where('passed', false)
            ->whereHas('quiz', fn ($q) => $q->withoutGlobalScopes()
                ->where('course_id', $enrollment->course_id))
            ->latest()
            ->first();
        if ($failedAttempt && $failedAttempt->quiz?->lesson) {
            return $failedAttempt->quiz->lesson;
        }

        $completedLessonIds = LessonProgress::withoutGlobalScopes()
            ->where('user_id', $enrollment->user_id)
            ->whereNotNull('completed_at')
            ->pluck('lesson_id');

        return Lesson::withoutGlobalScopes()
            ->where('course_id', $enrollment->course_id)
            ->whereNotIn('id', $completedLessonIds)
            ->orderBy('order')
            ->first();
    }

    protected function generateMessage(User $user, Enrollment $enrollment, ?Lesson $lesson): string
    {
        $firstName = explode(' ', $user->name)[0];
        $courseTitle = $enrollment->course?->title;

        if ($lesson) {
            return "Olá, {$firstName}! Que tal retomar \"{$courseTitle}\" com leveza? "
                . "O próximo passo é a aula \"{$lesson->title}\" — um passo pequeno já recoloca você no ritmo.";
        }

        return $courseTitle ? "Olá, {$firstName}! Sentimos sua falta em \"{$courseTitle}\". " : "Olá, {$firstName}! Sentimos sua falta nos seus estudos. "
            . 'Quando quiser, é só continuar de onde parou — sem pressa e sem culpa.';
    }
}

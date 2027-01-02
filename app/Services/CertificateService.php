<?php

namespace App\Services;

use App\Mail\CertificateIssuedMail;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseOrder;
use App\Models\Enrollment;
use App\Models\LearningTrack;
use App\Models\LessonProgress;
use App\Models\TrackEnrollment;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Fase 11 — certificados híbridos fáceis de usar.
 *
 * Emissão automática e idempotente ao cumprir os requisitos, um certificado
 * válido por matrícula/conclusão, revogação por reembolso e reemissão
 * auditada preservando o histórico (snapshot nunca é editado).
 */
class CertificateService
{
    /**
     * Requisitos acionáveis do aluno num curso: o que já cumpriu, o que
     * falta e qual é o próximo passo — nunca só um bool.
     *
     * @return array{eligible:bool, enrollment:?Enrollment, certificate:?Certificate,
     *   lessons_total:int, lessons_done:int, quizzes_total:int, quizzes_passed:int,
     *   pending_quiz:?object, missing:array<int,string>, next_step:string,
     *   next_url:?string, progress_percent:int}
     */
    public function requirements(User $user, Course $course): array
    {
        $enrollment = Enrollment::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->first();

        $lessonIds = $course->lessons()->pluck('id');
        $lessonsTotal = $lessonIds->count();
        $lessonsDone = $lessonsTotal === 0 ? 0 : LessonProgress::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->whereNotNull('completed_at')
            ->count();

        // Progresso consolidado em 100% também prova conclusão das aulas
        // (matrículas legadas podem não ter LessonProgress por aula).
        if ($enrollment && $enrollment->progress_percent >= 100) {
            $lessonsDone = $lessonsTotal;
        }

        $quizzes = $course->quizzes()->get();
        $pendingQuiz = $quizzes->first(fn ($quiz) => ! $quiz->hasUserPassed($user->id));
        $quizzesPassed = $quizzes->count() - $quizzes->filter(fn ($quiz) => ! $quiz->hasUserPassed($user->id))->count();

        $certificate = $enrollment
            ? Certificate::withoutGlobalScopes()
                ->where('enrollment_id', $enrollment->id)
                ->where('status', Certificate::STATUS_ISSUED)
                ->latest('id')->first()
            : null;

        $missing = [];
        if (! $enrollment) {
            $missing[] = 'Matricule-se no curso para começar.';
        } elseif (! $enrollment->hasActiveAccess()) {
            $missing[] = $enrollment->status === 'refunded'
                ? 'Esta matrícula foi reembolsada. Compre novamente para voltar a estudar e emitir um novo certificado.'
                : 'Sua matrícula não está ativa no momento.';
        }
        if (! ($course->certificate_enabled ?? true)) {
            $missing[] = 'Este curso não emite certificado.';
        }
        if ($lessonsTotal > 0 && $lessonsDone < $lessonsTotal) {
            $restam = $lessonsTotal - $lessonsDone;
            $missing[] = $restam === 1 ? 'Falta concluir 1 aula.' : "Faltam concluir {$restam} aulas.";
        }
        if ($pendingQuiz) {
            $missing[] = "Falta passar no quiz \"{$pendingQuiz->title}\".";
        }
        if (blank($user->name)) {
            $missing[] = 'Complete seu nome no perfil para o certificado sair certinho.';
        }

        $eligible = $missing === [] && $enrollment !== null
            && ($lessonsTotal > 0 || ($enrollment->progress_percent ?? 0) >= 100);

        [$nextStep, $nextUrl] = match (true) {
            $certificate !== null => ['Ver meu certificado', route('student.certificates')],
            $eligible => ['Receber meu certificado', route('student.certificates')],
            $pendingQuiz !== null && $lessonsDone >= $lessonsTotal => ["Fazer o quiz \"{$pendingQuiz->title}\"", route('student.quiz', $pendingQuiz->id)],
            $enrollment !== null => ['Continuar estudando', route('student.player', $course->slug)],
            default => ['Ver o curso', route('courses.public.show', $course->slug)],
        };

        return [
            'eligible' => $eligible,
            'certificate_enabled' => (bool) ($course->certificate_enabled ?? true),
            'enrollment' => $enrollment,
            'certificate' => $certificate,
            'lessons_total' => $lessonsTotal,
            'lessons_done' => $lessonsDone,
            'quizzes_total' => $quizzes->count(),
            'quizzes_passed' => $quizzesPassed,
            'pending_quiz' => $pendingQuiz,
            'missing' => $missing,
            'next_step' => $nextStep,
            'next_url' => $nextUrl,
            'progress_percent' => $enrollment?->progress_percent ?? 0,
        ];
    }

    public function isEligible(User $user, Course $course): bool
    {
        return $this->requirements($user, $course)['eligible'];
    }

    /**
     * Emite se elegível (idempotente); devolve o válido existente ou null.
     * É o caminho automático: conclusão de aula, aprovação em quiz e
     * reconciliação chamam aqui sem depender de download.
     */
    public function issueIfEligible(User $user, Course $course): ?Certificate
    {
        $requirements = $this->requirements($user, $course);

        if ($requirements['certificate']) {
            return $requirements['certificate'];
        }

        if (! $requirements['eligible']) {
            return null;
        }

        return $this->issueForEnrollment($requirements['enrollment']);
    }

    /** Compatível com a rota antiga de download: emite se elegível. */
    public function getOrCreateCertificate(User $user, Course $course): Certificate
    {
        $certificate = $this->issueIfEligible($user, $course);

        if (! $certificate) {
            $missing = $this->requirements($user, $course)['missing'];
            throw new DomainException($missing[0] ?? 'Você ainda não cumpriu os requisitos do certificado.');
        }

        return $certificate;
    }

    public function issueForEnrollment(Enrollment $enrollment, ?string $studentNameOverride = null): Certificate
    {
        $issue = function () use ($enrollment, $studentNameOverride) {
            $lockedEnrollment = Enrollment::withoutGlobalScopes()
                ->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $course = Course::withoutGlobalScopes()
                ->whereKey($lockedEnrollment->course_id)->lockForUpdate()->firstOrFail();
            $user = User::withoutGlobalScopes()->whereKey($lockedEnrollment->user_id)->firstOrFail();

            $existing = Certificate::withoutGlobalScopes()
                ->where('status', Certificate::STATUS_ISSUED)
                ->where(fn ($q) => $q->where('enrollment_id', $lockedEnrollment->id)
                    ->orWhere(fn ($sub) => $sub->where('user_id', $user->id)->where('course_id', $course->id)))
                ->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            if (! $this->requirements($user, $course)['eligible']) {
                throw new DomainException('Os requisitos do certificado ainda não foram cumpridos.');
            }

            [$issuerType, $issuerName] = $this->issuerForCourse($course);
            $workload = (int) ($course->certificate_workload_minutes
                ?: $course->lessons()->sum('duration_minutes'));
            $issuedAt = now();
            $studentName = $studentNameOverride ?: $user->name;

            $snapshot = [
                'mode' => 'original',
                'student_name' => $studentName,
                'course_title' => $course->title,
                'company_name' => $course->company_id ? $issuerName : null,
                'issuer_type' => $issuerType,
                'issuer_name' => $issuerName,
                'workload_minutes' => $workload,
                'captured_at' => $issuedAt->toIso8601String(),
            ];

            $version = app(CertificateTemplateResolver::class)->resolveForCourse($course);

            try {
                $certificate = Certificate::withoutGlobalScopes()->create([
                    'company_id' => $course->company_id,
                    'user_id' => $user->id,
                    'course_id' => $course->id,
                    'enrollment_id' => $lockedEnrollment->id,
                    'course_order_id' => $lockedEnrollment->course_order_id,
                    'template_version_id' => $version?->id,
                    'status' => Certificate::STATUS_ISSUED,
                    'active_key' => 1,
                    'issuer_type' => $issuerType,
                    'issuer_name' => $issuerName,
                    'total_hours_minutes' => $workload,
                    'snapshot' => $snapshot,
                    'issued_at' => $issuedAt,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                if (! $this->isUniqueConstraintViolation($e)) {
                    throw $e;
                }
                $certificate = Certificate::withoutGlobalScopes()
                    ->where('status', Certificate::STATUS_ISSUED)
                    ->where(fn ($q) => $q->where('enrollment_id', $lockedEnrollment->id)
                        ->orWhere(fn ($sub) => $sub->where('user_id', $user->id)->where('course_id', $course->id)))
                    ->firstOrFail();
            }

            $this->notifyIssued($certificate);

            return $certificate;
        };

        return DB::transactionLevel() > 0 ? $issue() : DB::transaction($issue, 3);
    }

    /** Certificado final da trilha quando todos os cursos foram concluídos. */
    public function issueTrackIfEligible(TrackEnrollment $trackEnrollment): ?Certificate
    {
        $track = LearningTrack::withoutGlobalScopes()->find($trackEnrollment->track_id);
        if (! $track || ! ($track->certificate_enabled ?? true)) {
            return null;
        }

        $courses = $track->publishedCourses;
        if ($courses->isEmpty() || $track->calculateUserProgress($trackEnrollment->user_id) < 100) {
            return null;
        }

        // Todos os cursos da trilha precisam de matrícula com acesso válido.
        foreach ($courses as $course) {
            $enrollment = Enrollment::withoutGlobalScopes()
                ->where('user_id', $trackEnrollment->user_id)
                ->where('course_id', $course->id)->first();
            if (! $enrollment || ! $enrollment->hasActiveAccess() || $enrollment->progress_percent < 100) {
                return null;
            }
        }

        // Fase 13: mesmo padrão do certificado de curso — transação com
        // trava na matrícula da trilha e recuperação de colisão da unique.
        // Dois gatilhos simultâneos (listener + carteira) emitem um só
        // certificado e nenhum dos dois devolve exceção pro aluno.
        $issue = function () use ($trackEnrollment, $track, $courses) {
            TrackEnrollment::withoutGlobalScopes()
                ->whereKey($trackEnrollment->id)->lockForUpdate()->firstOrFail();

            $existing = Certificate::withoutGlobalScopes()
                ->where('track_enrollment_id', $trackEnrollment->id)
                ->where('status', Certificate::STATUS_ISSUED)
                ->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            $user = User::withoutGlobalScopes()->findOrFail($trackEnrollment->user_id);
            $workload = (int) $courses->sum(fn (Course $course) => $course->lessons()->sum('duration_minutes'));
            $issuedAt = now();
            $issuerName = $track->company?->name ?? 'Alvora';

            try {
                $certificate = Certificate::withoutGlobalScopes()->create([
                    'company_id' => $track->company_id,
                    'user_id' => $user->id,
                    'course_id' => null,
                    'learning_track_id' => $track->id,
                    'track_enrollment_id' => $trackEnrollment->id,
                    'template_version_id' => app(CertificateTemplateResolver::class)
                        ->resolveForTrack($track)?->id,
                    'status' => Certificate::STATUS_ISSUED,
                    'active_key' => 1,
                    'issuer_type' => $track->company_id ? 'company' : 'platform',
                    'issuer_name' => $issuerName,
                    'total_hours_minutes' => $workload,
                    'snapshot' => [
                        'mode' => 'original',
                        'student_name' => $user->name,
                        'course_title' => $track->title,
                        'track_title' => $track->title,
                        'company_name' => $track->company_id ? $issuerName : null,
                        'issuer_type' => $track->company_id ? 'company' : 'platform',
                        'issuer_name' => $issuerName,
                        'workload_minutes' => $workload,
                        'captured_at' => $issuedAt->toIso8601String(),
                    ],
                    'issued_at' => $issuedAt,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                if (! $this->isUniqueConstraintViolation($e)) {
                    throw $e;
                }
                $certificate = Certificate::withoutGlobalScopes()
                    ->where('track_enrollment_id', $trackEnrollment->id)
                    ->where('status', Certificate::STATUS_ISSUED)
                    ->firstOrFail();
            }

            $this->notifyIssued($certificate);

            return $certificate;
        };

        return DB::transactionLevel() > 0 ? $issue() : DB::transaction($issue, 3);
    }

    /** Revoga com auditoria, sem apagar histórico nem reutilizar o código. */
    public function revoke(Certificate $certificate, string $reason, ?User $actor = null): Certificate
    {
        if ($certificate->status !== Certificate::STATUS_ISSUED) {
            return $certificate;
        }

        $certificate->forceFill([
            'status' => Certificate::STATUS_REVOKED,
            'active_key' => null,
            'revoked_at' => now(),
            'revoked_by_id' => $actor?->id,
            'revocation_reason' => $reason,
        ])->save();

        return $certificate->fresh();
    }

    /** Reembolso/chargeback: revoga só o certificado daquela compra. */
    public function revokeForOrder(CourseOrder $order, string $reason = 'Compra reembolsada'): int
    {
        $certificates = Certificate::withoutGlobalScopes()
            ->where('status', Certificate::STATUS_ISSUED)
            ->where(function ($query) use ($order) {
                $query->where('course_order_id', $order->id)
                    ->when($order->enrollment_id, fn ($q) => $q->orWhere('enrollment_id', $order->enrollment_id));
            })
            ->get();

        foreach ($certificates as $certificate) {
            $this->revoke($certificate, $reason);
        }

        return $certificates->count();
    }

    /**
     * Reemissão auditada (ex.: correção de nome): o antigo vira substituído,
     * nasce um novo com código novo e snapshot corrigido.
     */
    public function reissue(Certificate $certificate, ?string $studentName = null, ?User $actor = null, string $reason = 'Reemissão solicitada'): Certificate
    {
        if (! $certificate->enrollment_id) {
            throw new DomainException('Este certificado não tem matrícula vinculada para reemitir.');
        }

        return DB::transaction(function () use ($certificate, $studentName, $actor, $reason) {
            $locked = Certificate::withoutGlobalScopes()->whereKey($certificate->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === Certificate::STATUS_ISSUED) {
                $locked->forceFill([
                    'status' => Certificate::STATUS_SUPERSEDED,
                    'active_key' => null,
                    'revoked_at' => now(),
                    'revoked_by_id' => $actor?->id,
                    'revocation_reason' => $reason,
                ])->save();
            }

            $enrollment = Enrollment::withoutGlobalScopes()->findOrFail($locked->enrollment_id);
            $new = $this->issueForEnrollment($enrollment, $studentName);

            $locked->forceFill(['superseded_by_id' => $new->id])->save();

            return $new;
        });
    }

    /**
     * Reconciliação idempotente: emite pra quem já era elegível antes da
     * fase (ou cujo gatilho falhou). Um aluno com problema não derruba o lote.
     *
     * @return array{issued:int, skipped:int, errors:array<int,string>}
     */
    public function reconcileEligible(?int $courseId = null, ?int $companyId = null, ?int $instructorId = null): array
    {
        $query = Enrollment::withoutGlobalScopes()
            ->whereIn('status', ['active', 'completed'])
            ->where('progress_percent', '>=', 100)
            ->when($courseId, fn ($q) => $q->where('course_id', $courseId))
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->when($instructorId, fn ($q) => $q->whereHas('course', fn ($c) => $c->withoutGlobalScopes()->where('instructor_id', $instructorId)->whereNull('company_id')));

        $issued = 0;
        $skipped = 0;
        $errors = [];

        foreach ($query->with(['user', 'course'])->cursor() as $enrollment) {
            try {
                if (! $enrollment->user || ! $enrollment->course || ! $enrollment->hasActiveAccess()) {
                    $skipped++;
                    continue;
                }
                $before = Certificate::withoutGlobalScopes()
                    ->where('enrollment_id', $enrollment->id)
                    ->where('status', Certificate::STATUS_ISSUED)->exists();
                $certificate = $this->issueIfEligible($enrollment->user, $enrollment->course);
                if ($certificate && ! $before) {
                    $issued++;
                } else {
                    $skipped++;
                }
            } catch (\Throwable $e) {
                $errors[] = "Matrícula {$enrollment->id}: {$e->getMessage()}";
            }
        }

        return ['issued' => $issued, 'skipped' => $skipped, 'errors' => $errors];
    }

    /** @return array{0:string,1:string} tipo e nome do emissor */
    public function issuerForCourse(Course $course): array
    {
        if (filled($course->certificate_issuer_name)) {
            return [$course->isIndependent() ? 'instructor' : 'company', $course->certificate_issuer_name];
        }

        if ($course->isIndependent()) {
            $name = $course->instructor?->name ?? 'Instrutor Alvora';

            return ['instructor', $name];
        }

        return ['company', $course->company?->name ?? 'Alvora'];
    }

    /**
     * Fase 12: e-mail de conquista após o commit e uma vez só, com
     * marcador de envio reivindicado atomicamente no banco.
     */
    protected function notifyIssued(Certificate $certificate): void
    {
        $send = function () use ($certificate) {
            try {
                $claimed = Certificate::withoutGlobalScopes()
                    ->where('id', $certificate->id)
                    ->whereNull('email_sent_at')
                    ->update(['email_sent_at' => now()]);
                if (! $claimed) {
                    return;
                }
                $user = $certificate->user;
                if ($user && filled($user->email)
                    && $user->notificationPreference('email_assessments')) {
                    Mail::to($user->email)->send(new CertificateIssuedMail($certificate->fresh()));
                }
            } catch (\Throwable $e) {
                // E-mail nunca invalida a emissão.
                Log::warning('Falha ao enviar e-mail de certificado', [
                    'certificate_id' => $certificate->id,
                    'error' => $e->getMessage(),
                ]);
            }
        };

        // Transação própria da emissão (nível 1): espera o commit de verdade.
        // Dentro de transação externa (ex.: testes), envia já com o marcador.
        if (DB::transactionLevel() === 1) {
            DB::afterCommit($send);
        } else {
            $send();
        }
    }

    protected function isUniqueConstraintViolation(\Illuminate\Database\QueryException $e): bool
    {
        $message = $e->getMessage();
        $driverCode = $e->errorInfo[1] ?? null;

        return $driverCode === 1062 || $driverCode === 19 || $driverCode === 2067
            || (string) $e->getCode() === '23505'
            || str_contains($message, 'Duplicate entry')
            || str_contains($message, 'UNIQUE constraint failed')
            || str_contains($message, 'unique constraint');
    }

    /**
     * Ponto único de renderização do PDF: versionado quando há template,
     * legado caso contrário. QR Code real entra nos dois caminhos.
     */
    public function generatePdf(Certificate $certificate)
    {
        $certificate->loadMissing(['user', 'course', 'company', 'templateVersion', 'learningTrack']);

        if ($certificate->template_version_id && $certificate->templateVersion) {
            return app(VersionedCertificateRenderer::class)->render($certificate, $certificate->templateVersion);
        }

        return Pdf::loadView('certificates.template', [
            'certificate' => $certificate,
            'qrCodeSvg' => app(QrCodeService::class)->svg($certificate->verificationUrl(), 110),
        ])->setPaper('a4', 'landscape');
    }
}

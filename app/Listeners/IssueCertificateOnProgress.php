<?php

namespace App\Listeners;

use App\Events\CourseProgressUpdated;
use App\Models\Course;
use App\Models\User;
use App\Services\CertificateService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;

/**
 * Fase 11: ao concluir a última aula, o certificado nasce sozinho —
 * o aluno não precisa baixar para "criar" nem pedir para ninguém.
 */
class IssueCertificateOnProgress implements ShouldHandleEventsAfterCommit
{
    public function handle(CourseProgressUpdated $event): void
    {
        $enrollment = $event->enrollment;

        if ($enrollment->progress_percent < 100) {
            return;
        }

        try {
            $user = User::withoutGlobalScopes()->find($enrollment->user_id);
            $course = Course::withoutGlobalScopes()->find($enrollment->course_id);

            if ($user && $course) {
                app(CertificateService::class)->issueIfEligible($user, $course);
            }
        } catch (\Throwable $e) {
            Log::warning('Emissão automática de certificado falhou', [
                'enrollment_id' => $enrollment->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

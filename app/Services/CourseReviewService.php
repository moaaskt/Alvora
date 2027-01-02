<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\User;
use DomainException;

/**
 * Avaliação de curso (Onda 1 pós-roadmap): só aluno com matrícula de acesso
 * ativo (ativa/concluída, não expirada, não reembolsada) avalia, uma por
 * matrícula, editável. Editar não desoculta avaliação moderada pelo admin.
 */
class CourseReviewService
{
    public function enrollmentFor(User $user, Course $course): ?Enrollment
    {
        return Enrollment::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->first();
    }

    public function canReview(User $user, Course $course): bool
    {
        if ((int) $user->id === (int) $course->instructor_id) {
            return false;
        }

        $enrollment = $this->enrollmentFor($user, $course);

        return $enrollment !== null && $enrollment->hasActiveAccess();
    }

    public function ownReview(User $user, Course $course): ?CourseReview
    {
        $enrollment = $this->enrollmentFor($user, $course);

        return $enrollment
            ? CourseReview::where('enrollment_id', $enrollment->id)->first()
            : null;
    }

    public function submit(User $user, Course $course, int $rating, ?string $comment): CourseReview
    {
        if ($rating < 1 || $rating > 5) {
            throw new DomainException('A nota precisa ser de 1 a 5 estrelas.');
        }

        if ((int) $user->id === (int) $course->instructor_id) {
            throw new DomainException('Você não pode avaliar o seu próprio curso.');
        }

        $enrollment = $this->enrollmentFor($user, $course);

        if (! $enrollment || ! $enrollment->hasActiveAccess()) {
            throw new DomainException('Só quem está matriculado neste curso pode avaliá-lo.');
        }

        $comment = trim((string) $comment);

        // updateOrCreate pela matrícula: uma avaliação por matrícula,
        // reenviar edita a mesma. is_hidden não é tocado — moderação não
        // se contorna editando o comentário.
        return CourseReview::updateOrCreate(
            ['enrollment_id' => $enrollment->id],
            [
                'course_id' => $course->id,
                'user_id' => $user->id,
                'rating' => $rating,
                'comment' => $comment !== '' ? mb_substr($comment, 0, 1000) : null,
            ]
        );
    }
}

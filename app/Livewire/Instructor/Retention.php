<?php

namespace App\Livewire\Instructor;

use App\Models\AiIntervention;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LessonProgress;
use App\Models\RiskScore;
use App\Services\EvasionInterventionService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Fase 12 — Retenção do instrutor independente.
 *
 * Só alunos dos cursos dele, agrupados por momento, sem e-mail do aluno,
 * sem nota detalhada e sem qualquer dado de outro contexto.
 */
class Retention extends Component
{
    public ?int $selectedEnrollmentId = null;
    public string $message = '';
    public ?string $feedback = null;

    public function mount(): void
    {
        abort_unless(Auth::user()?->isApprovedIndependentInstructor(), 403);
    }

    public function openMessage(int $enrollmentId): void
    {
        $enrollment = $this->ownEnrollment($enrollmentId);
        $this->selectedEnrollmentId = $enrollment->id;
        $firstName = explode(' ', $enrollment->user->name)[0];
        $this->message = "Olá, {$firstName}! Vi que você está no curso \"{$enrollment->course->title}\" "
            . 'e queria te incentivar a continuar — qualquer dúvida, estou por aqui. Bons estudos!';
        $this->feedback = null;
    }

    public function sendMessage(): void
    {
        $this->validate(['message' => 'required|string|min:10|max:1000']);
        $enrollment = $this->ownEnrollment((int) $this->selectedEnrollmentId);

        $intervention = app(EvasionInterventionService::class)->createManualIntervention(
            $enrollment->user,
            $this->message,
            null,
            $enrollment,
            Auth::user(),
        );

        $this->feedback = $intervention->status === 'blocked_opt_out'
            ? 'Este aluno desativou mensagens de incentivo, então nada foi enviado.'
            : 'Mensagem enviada. Ela aparece no painel do aluno.';
        $this->selectedEnrollmentId = null;
        $this->message = '';
    }

    protected function ownEnrollment(int $enrollmentId): Enrollment
    {
        return Enrollment::withoutGlobalScopes()
            ->with(['user', 'course'])
            ->where('id', $enrollmentId)
            ->whereNull('company_id')
            ->whereHas('course', fn ($q) => $q->withoutGlobalScopes()
                ->where('instructor_id', Auth::id()))
            ->firstOrFail();
    }

    public function render()
    {
        $instructorId = Auth::id();
        $courseIds = Course::withoutGlobalScopes()
            ->where('instructor_id', $instructorId)
            ->whereNull('company_id')
            ->pluck('id');

        $enrollments = Enrollment::withoutGlobalScopes()
            ->with(['user:id,name', 'course:id,title,slug'])
            ->whereIn('course_id', $courseIds)
            ->whereNull('company_id')
            ->latest('updated_at')
            ->get();

        $latestScores = RiskScore::withoutGlobalScopes()
            ->where('instructor_id', $instructorId)
            ->where('context_type', RiskScore::CONTEXT_INDEPENDENT)
            ->whereIn('id', function ($query) use ($instructorId) {
                $query->selectRaw('MAX(id)')->from('risk_scores')
                    ->where('instructor_id', $instructorId)
                    ->where('context_type', RiskScore::CONTEXT_INDEPENDENT)
                    ->groupBy('enrollment_id');
            })
            ->get()
            ->keyBy('enrollment_id');

        $lastActivity = LessonProgress::withoutGlobalScopes()
            ->whereIn('lesson_id', function ($query) use ($courseIds) {
                $query->select('id')->from('lessons')->whereIn('course_id', $courseIds);
            })
            ->selectRaw('user_id, MAX(updated_at) as last_at')
            ->groupBy('user_id')
            ->pluck('last_at', 'user_id');

        $interventions = AiIntervention::withoutGlobalScopes()
            ->where('instructor_id', $instructorId)
            ->where('context_type', RiskScore::CONTEXT_INDEPENDENT)
            ->latest('id')
            ->limit(20)
            ->get();

        $groups = [
            'not_started' => ['label' => 'Ainda não começou', 'items' => collect()],
            'cooling' => ['label' => 'Esfriando', 'items' => collect()],
            'returned' => ['label' => 'Retomou', 'items' => collect()],
            'completed' => ['label' => 'Concluiu', 'items' => collect()],
        ];

        foreach ($enrollments as $enrollment) {
            $score = $latestScores->get($enrollment->id);
            $returned = $interventions->first(fn ($i) => $i->enrollment_id === $enrollment->id && $i->returned_at);
            $moment = match (true) {
                $enrollment->status === 'completed' || $enrollment->progress_percent >= 100 => 'completed',
                (bool) $returned => 'returned',
                $enrollment->progress_percent <= 0 => 'not_started',
                ($score?->score ?? 0) >= 40 => 'cooling',
                default => 'cooling',
            };
            if ($moment === 'cooling' && ($score?->score ?? 0) < 40 && $enrollment->progress_percent > 0) {
                continue; // em ritmo: não precisa de atenção agora
            }
            $groups[$moment]['items']->push([
                'enrollment' => $enrollment,
                'score' => $score,
                'last_activity_at' => $lastActivity[$enrollment->user_id] ?? null,
            ]);
        }

        $funnel = [
            'enrolled' => $enrollments->count(),
            'started' => $enrollments->where('progress_percent', '>', 0)->count(),
            'completed' => $enrollments->filter(fn ($e) => $e->status === 'completed' || $e->progress_percent >= 100)->count(),
        ];

        return view('livewire.instructor.retention', [
            'groups' => $groups,
            'funnel' => $funnel,
            'interventions' => $interventions,
        ])->layout('layouts.instructor', [
            'title' => 'Retenção — ALVORA',
            'breadcrumb' => 'Retenção',
        ]);
    }
}

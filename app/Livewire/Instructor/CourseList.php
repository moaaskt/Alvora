<?php

namespace App\Livewire\Instructor;

use App\Models\Course;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class CourseList extends Component
{
    use WithPagination;

    public string $search = '';

    public function mount(): mixed
    {
        if (Auth::user()?->isAlvoraAdmin()) {
            return redirect()->route('admin.courses.index');
        }
        return null;
    }
    public string $statusFilter = 'all';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function togglePublish(int $courseId): void
    {
        $course = Course::findOrFail($courseId);
        $this->authorize('update', $course);

        if ($course->isIndependent() && $course->status !== 'published' && $course->review_status !== Course::REVIEW_APPROVED) {
            $course->update([
                'status' => 'draft',
                'review_status' => Course::REVIEW_PENDING,
            ]);
            $this->dispatch('toast', message: "Curso '{$course->title}' enviado para revisão da Alvora.", type: 'success');
            return;
        }

        $newStatus = $course->status === 'published' ? 'draft' : 'published';
        $course->update(['status' => $newStatus]);

        $message = $newStatus === 'published'
            ? "Curso '{$course->title}' publicado com sucesso!"
            : "Curso '{$course->title}' revertido para rascunho.";

        $this->dispatch('toast', message: $message, type: 'success');
    }

    public function deleteCourse(int $courseId): void
    {
        $user = auth()->user();
        if (!$user) {
            $this->dispatch('toast', message: 'Acesso não autorizado.', type: 'error');
            return;
        }

        $deletionService = app(\App\Services\CourseDeletionService::class);
        $course = Course::findOrFail($courseId);
        $title = $course->title;

        try {
            $deletionService->deleteCourse($course, $user);
            $this->dispatch('toast', message: "Curso '{$title}' removido com sucesso.", type: 'info');
        } catch (\DomainException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function render()
    {
        $baseQuery = Course::where('instructor_id', Auth::id());
        $totalCount = (clone $baseQuery)->count();
        $publishedCount = (clone $baseQuery)->where('status', 'published')->count();
        $draftCount = (clone $baseQuery)->where('status', 'draft')->count();

        $query = (clone $baseQuery)->with(['instructor', 'category', 'company'])
            ->withCount(['modules', 'lessons', 'enrollments'])
            ->when(!empty($this->search), function ($q) {
                $q->where(function ($sub) {
                    $sub->where('title', 'like', "%{$this->search}%")
                        ->orWhere('description', 'like', "%{$this->search}%");
                });
            })
            ->when($this->statusFilter !== 'all', function ($q) {
                $q->where('status', $this->statusFilter);
            })
            ->orderByDesc('created_at');

        $courses = $query->paginate(10);

        return view('livewire.instructor.course-list', [
            'courses' => $courses,
            'totalCount' => $totalCount,
            'publishedCount' => $publishedCount,
            'draftCount' => $draftCount,
        ])->layout('layouts.instructor', [
            'title' => 'Meus Cursos — Catálogo do Instrutor — ALVORA',
            'breadcrumb' => 'Meus Cursos',
        ]);
    }
}

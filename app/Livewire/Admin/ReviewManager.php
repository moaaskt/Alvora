<?php

namespace App\Livewire\Admin;

use App\Models\CourseReview;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Moderação simples de avaliações (Onda 1 pós-roadmap): ocultar/reexibir
 * sem apagar, com registro de quem ocultou. Oculta sai da média pública.
 */
class ReviewManager extends Component
{
    use WithPagination;

    public string $filter = 'all'; // all | visible | hidden
    public ?string $feedback = null;

    public function updatingFilter(): void
    {
        $this->resetPage();
    }

    public function hide(int $reviewId): void
    {
        CourseReview::whereKey($reviewId)->update([
            'is_hidden' => true,
            'hidden_by_id' => Auth::id(),
            'hidden_at' => now(),
        ]);
        $this->feedback = 'Avaliação ocultada. Ela saiu da página do curso e da média.';
    }

    public function unhide(int $reviewId): void
    {
        CourseReview::whereKey($reviewId)->update([
            'is_hidden' => false,
            'hidden_by_id' => null,
            'hidden_at' => null,
        ]);
        $this->feedback = 'Avaliação reexibida na página do curso.';
    }

    public function render()
    {
        $query = CourseReview::with([
            'course:id,title,slug,instructor_id',
            'user:id,name,email',
            'hiddenBy:id,name',
        ])->latest('id');

        match ($this->filter) {
            'visible' => $query->where('is_hidden', false),
            'hidden' => $query->where('is_hidden', true),
            default => null,
        };

        return view('livewire.admin.review-manager', [
            'reviews' => $query->paginate(15),
            'totalCount' => CourseReview::count(),
            'visibleCount' => CourseReview::where('is_hidden', false)->count(),
            'hiddenCount' => CourseReview::where('is_hidden', true)->count(),
            'averageRating' => CourseReview::where('is_hidden', false)->avg('rating'),
        ])->layout('layouts.admin', [
            'title' => 'Avaliações de Cursos — ALVORA',
            'breadcrumb' => 'Avaliações',
        ]);
    }
}

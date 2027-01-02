<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Services\CourseReviewService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Avaliação do aluno na página do curso (Onda 1 pós-roadmap). */
class CourseReviewController extends Controller
{
    public function store(Request $request, string $slug, CourseReviewService $reviews): RedirectResponse
    {
        $course = Course::withoutGlobalScopes()->where('slug', $slug)->firstOrFail();

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ], [
            'rating.required' => 'Escolha uma nota de 1 a 5 estrelas.',
            'rating.between' => 'A nota precisa ser de 1 a 5 estrelas.',
            'comment.max' => 'O comentário pode ter no máximo 1000 caracteres.',
        ]);

        try {
            $reviews->submit($request->user(), $course, (int) $validated['rating'], $validated['comment'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return back()->with('success', 'Avaliação publicada. Obrigado por compartilhar!');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseFavorite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Favoritar/desfavoritar curso do catálogo (Onda 1 pós-roadmap). */
class CourseFavoriteController extends Controller
{
    public function toggle(Request $request, string $slug): RedirectResponse
    {
        $course = Course::withoutGlobalScopes()
            ->where('slug', $slug)
            ->where('ownership_type', Course::OWNERSHIP_INDEPENDENT)
            ->whereNull('company_id')
            ->where('status', 'published')
            ->where('review_status', Course::REVIEW_APPROVED)
            ->firstOrFail();

        $favorite = CourseFavorite::where('user_id', $request->user()->id)
            ->where('course_id', $course->id)
            ->first();

        if ($favorite) {
            $favorite->delete();

            return back()->with('success', 'Curso removido dos seus favoritos.');
        }

        // firstOrCreate + unique: clique duplo não duplica nem quebra.
        CourseFavorite::firstOrCreate([
            'user_id' => $request->user()->id,
            'course_id' => $course->id,
        ]);

        return back()->with('success', 'Curso salvo nos seus favoritos.');
    }
}

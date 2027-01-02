<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Course;
use App\Models\InstructorProfile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PublicCatalogController extends Controller
{
    /** Catálogo público: só curso independente publicado e aprovado. */
    public function index(Request $request): View
    {
        $query = Course::withoutGlobalScopes()
            ->where('ownership_type', Course::OWNERSHIP_INDEPENDENT)
            ->whereNull('company_id')
            ->where('status', 'published')
            ->where('review_status', Course::REVIEW_APPROVED)
            ->with([
                'instructor:id,name,avatar',
                'instructor.instructorProfile:id,user_id,slug,headline,onboarding_status',
                'category:id,name,slug',
            ])
            ->withCount(['lessons', 'modules', 'visibleReviews'])
            ->withAvg('visibleReviews', 'rating')
            ->withSum('lessons as total_duration_minutes', 'duration_minutes');

        if ($search = trim((string) $request->query('busca'))) {
            $query->where(fn ($q) => $q
                ->where('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%"));
        }

        if ($category = $request->query('categoria')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $category));
        }

        match ($request->query('preco')) {
            'gratis' => $query->where('price_cents', 0),
            'pago' => $query->where('price_cents', '>', 0),
            default => null,
        };

        match ($request->query('ordem')) {
            'preco-menor' => $query->orderBy('price_cents'),
            'preco-maior' => $query->orderByDesc('price_cents'),
            'titulo' => $query->orderBy('title'),
            default => $query->latest('id'),
        };

        return view('courses.catalog', [
            'courses' => $query->paginate(12)->withQueryString(),
            'categories' => Category::orderBy('name')->get(['id', 'name', 'slug']),
            'favoriteCourseIds' => $request->user()
                ? \App\Models\CourseFavorite::where('user_id', $request->user()->id)->pluck('course_id')->all()
                : [],
        ]);
    }

    public function instructor(string $slug): View
    {
        $profile = InstructorProfile::where('slug', $slug)
            ->where('onboarding_status', InstructorProfile::STATUS_APPROVED)
            ->with('user:id,name,avatar,bio,job_title')
            ->firstOrFail();

        $courses = Course::withoutGlobalScopes()
            ->where('instructor_id', $profile->user_id)
            ->where('ownership_type', Course::OWNERSHIP_INDEPENDENT)
            ->whereNull('company_id')
            ->where('status', 'published')
            ->where('review_status', Course::REVIEW_APPROVED)
            ->with('category:id,name,slug')
            ->withCount(['lessons', 'modules', 'visibleReviews'])
            ->withAvg('visibleReviews', 'rating')
            ->withSum('lessons as total_duration_minutes', 'duration_minutes')
            ->latest('id')
            ->get();

        return view('courses.instructor', [
            'profile' => $profile,
            'courses' => $courses,
        ]);
    }
}

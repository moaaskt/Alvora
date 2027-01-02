<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Course;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PublicCourseController extends Controller
{
    /**
     * Display the public course details page.
     * Supports both tenant demo courses and published courses from accessible tenants.
     */
    public function show(string $slug): View|RedirectResponse
    {
        $user = Auth::user();

        // 1. Resolve course by slug without global tenant scope (public showcase)
        $course = Course::withoutGlobalScopes()
            ->where('slug', $slug)
            // Slug é único por contexto. Em colisão corporativo/independente,
            // a página pública prefere o curso independente publicado e
            // aprovado; depois o corporativo publicado.
            ->orderByRaw("CASE WHEN ownership_type = 'independent' AND status = 'published' AND review_status = 'approved' THEN 0 WHEN status = 'published' THEN 1 ELSE 2 END")
            ->orderBy('id')
            ->with([
                'instructor:id,company_id,name,role,avatar,bio',
                'instructor.instructorProfile:id,user_id,slug,headline,specialties,onboarding_status',
                'category:id,name,slug',
                'modules' => fn ($query) => $query->orderBy('order')->with([
                    'lessons' => fn ($lQuery) => $lQuery->orderBy('order'),
                ]),
                'quizzes' => fn ($query) => $query->select(['id', 'course_id', 'title']),
            ])
            ->withCount(['lessons', 'modules', 'quizzes'])
            ->withSum('lessons as total_duration_minutes', 'duration_minutes')
            ->firstOrFail();

        // Allow previewing draft courses for admins and course instructors
        $canPreviewDraft = $user && (
            $user->isAlvoraAdmin() ||
            $user->id === $course->instructor_id ||
            ($user->isCompanyAdmin() && $user->company_id === $course->company_id)
        );

        $publiclyVisible = $course->status === 'published'
            && (!$course->isIndependent() || $course->review_status === Course::REVIEW_APPROVED);
        if (!$publiclyVisible && !$canPreviewDraft) {
            abort(404);
        }

        $isPreviewMode = !$publiclyVisible || request()->boolean('preview');

        // 2. Fetch related published courses from the same tenant or category (excluding current)
        $relatedCourses = Course::withoutGlobalScopes()
            ->when($course->company_id,
                fn ($query) => $query->where('company_id', $course->company_id),
                fn ($query) => $query->whereNull('company_id')
                    ->where('ownership_type', Course::OWNERSHIP_INDEPENDENT)
                    ->where('review_status', Course::REVIEW_APPROVED))
            ->where('status', 'published')
            ->where('id', '!=', $course->id)
            ->select(['id', 'company_id', 'instructor_id', 'category_id', 'title', 'slug', 'description', 'thumbnail', 'status'])
            ->with(['instructor:id,company_id,name,role,avatar,bio',
                'instructor.instructorProfile:id,user_id,slug,headline,specialties,onboarding_status', 'category:id,name,slug'])
            ->withCount('lessons')
            ->withSum('lessons as total_duration_minutes', 'duration_minutes')
            ->take(3)
            ->get();

        // Fallback: If not enough related courses in same company, fetch other published demo courses
        if ($relatedCourses->count() < 3) {
            $demoCnpj = config('app.demo_tenant_cnpj');
            $demoCompany = $demoCnpj
                ? Company::where('cnpj', $demoCnpj)->first()
                : null;
            if ($demoCompany && $demoCompany->id !== $course->company_id) {
                $additional = Course::withoutGlobalScopes()
                    ->where('company_id', $demoCompany->id)
                    ->where('status', 'published')
                    ->where('id', '!=', $course->id)
                    ->whereNotIn('id', $relatedCourses->pluck('id'))
                    ->select(['id', 'company_id', 'instructor_id', 'category_id', 'title', 'slug', 'description', 'thumbnail', 'status'])
                    ->with(['instructor:id,company_id,name,role,avatar,bio',
                'instructor.instructorProfile:id,user_id,slug,headline,specialties,onboarding_status', 'category:id,name,slug'])
                    ->withCount('lessons')
                    ->withSum('lessons as total_duration_minutes', 'duration_minutes')
                    ->take(3 - $relatedCourses->count())
                    ->get();
                $relatedCourses = $relatedCourses->concat($additional);
            }
        }

        // 3. Check if user is logged in and already enrolled in this course
        $isEnrolled = false;
        $user = Auth::user();
        if ($user) {
            $enrollment = \App\Models\Enrollment::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->first();
            $isEnrolled = (bool) ($enrollment && $enrollment->hasActiveAccess());
        }

        $payoutReady = ! $course->isIndependent() || $course->isFree()
            || \App\Models\InstructorPayoutProfile::where('user_id', $course->instructor_id)
                ->where('status', 'active')
                ->exists();

        // Onda 1: avaliações reais (só visíveis), favorito e prévia de cupom.
        $ratingSummary = $course->ratingSummary();
        $reviews = $course->visibleReviews()
            ->with('user:id,name,avatar')
            ->latest('id')
            ->take(20)
            ->get();

        $reviewService = app(\App\Services\CourseReviewService::class);
        $canReview = $user ? $reviewService->canReview($user, $course) : false;
        $ownReview = $user ? $reviewService->ownReview($user, $course) : null;
        $isFavorite = $user
            ? \App\Models\CourseFavorite::where('user_id', $user->id)->where('course_id', $course->id)->exists()
            : false;

        // Prévia honesta do cupom (?cupom=CODIGO): valida sem reservar uso;
        // a validação que vale é refeita ao criar o pedido.
        $couponPreview = null;
        $couponError = null;
        $couponCode = trim((string) request()->query('cupom', ''));
        if ($couponCode !== '' && $user && $course->isIndependent() && ! $course->isFree() && ! $isEnrolled) {
            try {
                $couponPreview = app(\App\Services\CouponService::class)
                    ->preview($couponCode, $user, $course);
            } catch (\DomainException $e) {
                $couponError = $e->getMessage();
            }
        }

        // 4. Identify free preview lesson (if any)
        $firstLesson = $course->modules->flatMap->lessons->first();
        $previewLesson = $course->modules->flatMap->lessons->firstWhere('is_free_preview', true) ?? $firstLesson;

        return view('courses.public-show', [
            'course' => $course,
            'relatedCourses' => $relatedCourses,
            'isEnrolled' => $isEnrolled,
            'previewLesson' => $previewLesson,
            'isPreviewMode' => $isPreviewMode,
            'payoutReady' => $payoutReady,
            'ratingSummary' => $ratingSummary,
            'reviews' => $reviews,
            'canReview' => $canReview,
            'ownReview' => $ownReview,
            'isFavorite' => $isFavorite,
            'couponPreview' => $couponPreview,
            'couponError' => $couponError,
            'couponCode' => $couponCode,
        ]);
    }
}

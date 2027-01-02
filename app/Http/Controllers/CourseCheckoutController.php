<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Services\CourseOrderService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CourseCheckoutController extends Controller
{
    public function __construct(
        protected CourseOrderService $orders,
    ) {}

    /** Compra (pago) ou matrícula direta (gratuito) de curso independente. */
    public function store(Request $request, string $slug): RedirectResponse
    {
        $course = Course::withoutGlobalScopes()
            ->where('slug', $slug)
            ->where('ownership_type', Course::OWNERSHIP_INDEPENDENT)
            ->whereNull('company_id')
            ->firstOrFail();

        try {
            if ($course->isFree()) {
                $this->orders->enrollFree($request->user(), $course);

                return redirect()
                    ->route('student.player', $course->slug)
                    ->with('success', 'Matrícula realizada. Bom estudo!');
            }

            $validated = $request->validate([
                'coupon_code' => ['nullable', 'string', 'max:40'],
            ]);

            ['checkout_url' => $url] = $this->orders->startCheckout(
                $request->user(),
                $course,
                $validated['coupon_code'] ?? null
            );

            return redirect()->away($url);
        } catch (DomainException|\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}

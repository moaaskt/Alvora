<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Admin\OrderManager;
use App\Livewire\Auth\RegisterStudent;
use App\Livewire\Instructor\Sales;
use App\Livewire\Student\Purchases;
use App\Models\Company;
use App\Models\Course;
use App\Models\CourseOrder;
use App\Models\Enrollment;
use App\Models\InstructorPayoutProfile;
use App\Models\InstructorProfile;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class Phase10CatalogAndEnrollmentsTest extends TestCase
{
    use RefreshDatabase;

    private function instructor(bool $withPayout = true): User
    {
        $user = User::create([
            'name' => 'Marina Professora',
            'email' => 'marina'.uniqid().'@alvora.test',
            'password' => bcrypt('password'),
            'company_id' => null,
            'role' => UserRole::INSTRUCTOR,
            'is_active' => true,
        ]);

        $profile = InstructorProfile::create([
            'user_id' => $user->id,
            'headline' => 'Especialista em liderança',
            'onboarding_status' => InstructorProfile::STATUS_APPROVED,
            'commission_rate_bps' => 3000,
            'is_public' => true,
        ]);

        if ($withPayout) {
            InstructorPayoutProfile::create([
                'instructor_profile_id' => $profile->id,
                'user_id' => $user->id,
                'pix_key_type' => 'email',
                'pix_key' => 'marina@pix.exemplo.com',
                'pix_key_masked' => InstructorPayoutProfile::maskPixKey('email', 'marina@pix.exemplo.com'),
                'holder_name' => 'Marina Professora',
                'status' => 'active',
            ]);
        }

        return $user->fresh();
    }

    private function student(?int $companyId = null): User
    {
        return User::create([
            'name' => 'Aluno '.uniqid(),
            'email' => 'aluno'.uniqid().'@exemplo.com',
            'password' => bcrypt('password'),
            'company_id' => $companyId,
            'role' => UserRole::STUDENT,
            'is_active' => true,
        ]);
    }

    private function independentCourse(User $instructor, int $priceCents = 19900, array $overrides = []): Course
    {
        $course = Course::create(array_merge([
            'company_id' => null,
            'instructor_id' => $instructor->id,
            'title' => 'Liderança na Prática '.uniqid(),
            'description' => 'Curso completo de liderança aplicada.',
            'status' => 'published',
            'ownership_type' => Course::OWNERSHIP_INDEPENDENT,
            'price_cents' => $priceCents,
            'currency' => 'BRL',
            'commission_rate_bps' => 3000,
            'review_status' => Course::REVIEW_APPROVED,
        ], $overrides));

        $module = Module::create([
            'company_id' => null,
            'course_id' => $course->id,
            'title' => 'Módulo 1',
            'order' => 1,
        ]);

        Lesson::create([
            'company_id' => null,
            'course_id' => $course->id,
            'module_id' => $module->id,
            'title' => 'Aula inaugural',
            'order' => 1,
            'duration_minutes' => 20,
        ]);

        return $course->fresh();
    }

    private function fakePreference(): void
    {
        config(['services.mercadopago.access_token' => 'test-token']);
        Http::fake([
            'api.mercadopago.com/checkout/preferences' => Http::response([
                'id' => 'pref-123',
                'init_point' => 'https://mercadopago.exemplo/checkout/pref-123',
            ], 201),
        ]);
    }

    private function webhookPayment(array $payment): void
    {
        $dataId = (string) $payment['id'];
        $ts = (string) time();
        $requestId = 'req-'.uniqid();
        $manifest = "id:{$dataId};request-id:{$requestId};ts:{$ts};";
        $signature = 'ts='.$ts.',v1='.hash_hmac('sha256', $manifest, 'test-webhook-secret');

        Http::fake([
            "api.mercadopago.com/v1/payments/{$dataId}" => Http::response($payment, 200),
        ]);

        $this->withHeaders([
            'x-signature' => $signature,
            'x-request-id' => $requestId,
        ])->postJson('/api/webhooks/mercadopago', [
            'type' => 'payment',
            'data' => ['id' => $dataId],
        ])->assertOk();
    }

    public function test_public_catalog_only_lists_published_approved_independent_courses(): void
    {
        $instructor = $this->instructor();
        $visible = $this->independentCourse($instructor, 19900, ['title' => 'Curso Visível Alvora']);
        $this->independentCourse($instructor, 9900, [
            'title' => 'Curso Pendente Oculto',
            'review_status' => Course::REVIEW_PENDING,
        ]);
        $this->independentCourse($instructor, 9900, [
            'title' => 'Curso Rascunho Oculto',
            'status' => 'draft',
        ]);

        $company = Company::create(['name' => 'Empresa X', 'cnpj' => '11.111.111/0001-11']);
        Course::create([
            'company_id' => $company->id,
            'instructor_id' => $instructor->id,
            'title' => 'Curso Corporativo Oculto',
            'status' => 'published',
            'ownership_type' => Course::OWNERSHIP_CORPORATE,
            'review_status' => Course::REVIEW_NOT_REQUIRED,
        ]);

        $this->get(route('catalog.index'))
            ->assertOk()
            ->assertSee('Curso Visível Alvora')
            ->assertSee('R$ 199,00')
            ->assertDontSee('Curso Pendente Oculto')
            ->assertDontSee('Curso Rascunho Oculto')
            ->assertDontSee('Curso Corporativo Oculto');

        $this->get(route('catalog.index', ['busca' => 'Visível']))
            ->assertOk()
            ->assertSee('Curso Visível Alvora');

        $this->get(route('instructors.public.show', $instructor->instructorProfile->slug))
            ->assertOk()
            ->assertSee('Marina Professora')
            ->assertSee('Curso Visível Alvora');
    }

    public function test_student_can_register_without_company(): void
    {
        Livewire::test(RegisterStudent::class)
            ->set('name', 'João Aluno')
            ->set('email', 'joao@exemplo.com')
            ->set('password', 'senha-segura')
            ->set('password_confirmation', 'senha-segura')
            ->set('accept_terms', true)
            ->call('register')
            ->assertHasNoErrors();

        $user = User::where('email', 'joao@exemplo.com')->firstOrFail();
        $this->assertNull($user->company_id);
        $this->assertSame(UserRole::STUDENT, $user->role);
        $this->assertAuthenticatedAs($user);
    }

    public function test_free_course_enrolls_directly_and_player_opens(): void
    {
        $course = $this->independentCourse($this->instructor(), 0);
        $student = $this->student();

        $this->actingAs($student)
            ->post(route('courses.checkout', $course->slug))
            ->assertRedirect(route('student.player', $course->slug));

        $enrollment = Enrollment::withoutGlobalScopes()
            ->where('user_id', $student->id)
            ->where('course_id', $course->id)
            ->firstOrFail();
        $this->assertSame('free', $enrollment->source);
        $this->assertNull($enrollment->expires_at);
        $this->assertTrue($enrollment->hasActiveAccess());

        $this->actingAs($student)
            ->get(route('student.player', $course->slug))
            ->assertOk();
    }

    public function test_paid_course_player_is_blocked_without_enrollment(): void
    {
        $course = $this->independentCourse($this->instructor(), 19900);
        $student = $this->student();

        $this->actingAs($student)
            ->get(route('student.player', $course->slug))
            ->assertForbidden();

        $this->assertDatabaseMissing('enrollments', [
            'user_id' => $student->id,
            'course_id' => $course->id,
        ]);
    }

    public function test_checkout_creates_order_with_commission_snapshot_and_reuses_pending(): void
    {
        $this->fakePreference();
        $course = $this->independentCourse($this->instructor(), 20000);
        $student = $this->student();

        $this->actingAs($student)
            ->post(route('courses.checkout', $course->slug))
            ->assertRedirect('https://mercadopago.exemplo/checkout/pref-123');

        $order = CourseOrder::firstOrFail();
        $this->assertSame(20000, $order->amount_cents);
        $this->assertSame(3000, $order->commission_rate_bps);
        $this->assertSame(6000, $order->commission_cents);
        $this->assertSame(14000, $order->instructor_net_cents);
        $this->assertSame('pref-123', $order->mp_preference_id);
        $this->assertStringStartsWith('course_order_', $order->external_reference);

        $this->actingAs($student)->post(route('courses.checkout', $course->slug));
        $this->assertSame(1, CourseOrder::count());
    }

    public function test_paid_checkout_is_blocked_until_instructor_configures_payout(): void
    {
        $this->fakePreference();
        $course = $this->independentCourse($this->instructor(withPayout: false), 19900);
        $student = $this->student();

        $this->actingAs($student)
            ->from(route('courses.public.show', $course->slug))
            ->post(route('courses.checkout', $course->slug))
            ->assertSessionHas('error');

        $this->assertSame(0, CourseOrder::count());
    }

    public function test_approved_webhook_enrolls_once_and_amount_mismatch_does_not(): void
    {
        $this->fakePreference();
        $course = $this->independentCourse($this->instructor(), 19900);
        $student = $this->student();
        $this->actingAs($student)->post(route('courses.checkout', $course->slug));
        $order = CourseOrder::firstOrFail();

        // Valor divergente: não libera matrícula.
        $this->webhookPayment([
            'id' => 9001,
            'status' => 'approved',
            'transaction_amount' => 10.00,
            'currency_id' => 'BRL',
            'payment_method_id' => 'pix',
            'external_reference' => $order->external_reference,
        ]);
        $this->assertSame(CourseOrder::STATUS_PENDING, $order->fresh()->status);
        $this->assertDatabaseMissing('enrollments', ['user_id' => $student->id, 'course_id' => $course->id]);

        $payment = [
            'id' => 9002,
            'status' => 'approved',
            'transaction_amount' => 199.00,
            'currency_id' => 'BRL',
            'payment_method_id' => 'pix',
            'external_reference' => $order->external_reference,
        ];
        $this->webhookPayment($payment);
        $this->webhookPayment($payment); // repetido: idempotente

        $order->refresh();
        $this->assertSame(CourseOrder::STATUS_PAID, $order->status);
        $this->assertSame('9002', $order->mp_payment_id);
        $this->assertSame(1, Enrollment::withoutGlobalScopes()
            ->where('user_id', $student->id)
            ->where('course_id', $course->id)
            ->count());

        $enrollment = Enrollment::withoutGlobalScopes()->findOrFail($order->enrollment_id);
        $this->assertSame('purchase', $enrollment->source);
        $this->assertNull($enrollment->company_id);
        $this->assertNull($enrollment->expires_at);

        $this->actingAs($student)
            ->get(route('student.player', $course->slug))
            ->assertOk();
    }

    public function test_refund_within_seven_days_revokes_access_and_after_window_is_refused(): void
    {
        $instructor = $this->instructor();
        $course = $this->independentCourse($instructor, 19900);
        $student = $this->student();

        $enrollment = Enrollment::create([
            'company_id' => null,
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'active',
            'enrolled_at' => now(),
            'source' => 'purchase',
        ]);
        $order = CourseOrder::create([
            'buyer_id' => $student->id,
            'course_id' => $course->id,
            'instructor_id' => $instructor->id,
            'enrollment_id' => $enrollment->id,
            'status' => CourseOrder::STATUS_PAID,
            'amount_cents' => 19900,
            'commission_rate_bps' => 3000,
            'commission_cents' => 5970,
            'instructor_net_cents' => 13930,
            'mp_payment_id' => 'pay-refund-1',
            'external_reference' => 'course_order_refund_test',
            'paid_at' => now()->subDays(2),
            'payout_status' => CourseOrder::PAYOUT_PENDING,
        ]);
        $enrollment->update(['course_order_id' => $order->id]);

        config(['services.mercadopago.access_token' => 'test-token']);
        Http::fake([
            'api.mercadopago.com/v1/payments/pay-refund-1/refunds' => Http::response(['id' => 'refund-1'], 201),
        ]);

        Livewire::actingAs($student)
            ->test(Purchases::class)
            ->call('requestRefund', $order->id)
            ->assertSet('error', null);

        $this->assertSame(CourseOrder::STATUS_REFUNDED, $order->fresh()->status);
        $this->assertSame('refunded', $enrollment->fresh()->status);
        $this->assertFalse($enrollment->fresh()->hasActiveAccess());

        // Fora da janela: recusa sem chamar reembolso de novo.
        $order->refresh()->update(['status' => CourseOrder::STATUS_PAID, 'paid_at' => now()->subDays(8)]);
        Livewire::actingAs($student)
            ->test(Purchases::class)
            ->call('requestRefund', $order->id)
            ->assertSet('error', 'O prazo de reembolso de 7 dias já passou.');
    }

    public function test_chargeback_webhook_revokes_access(): void
    {
        $instructor = $this->instructor();
        $course = $this->independentCourse($instructor, 19900);
        $student = $this->student();
        $enrollment = Enrollment::create([
            'company_id' => null,
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'active',
            'enrolled_at' => now(),
            'source' => 'purchase',
        ]);
        $order = CourseOrder::create([
            'buyer_id' => $student->id,
            'course_id' => $course->id,
            'instructor_id' => $instructor->id,
            'enrollment_id' => $enrollment->id,
            'status' => CourseOrder::STATUS_PAID,
            'amount_cents' => 19900,
            'commission_rate_bps' => 3000,
            'commission_cents' => 5970,
            'instructor_net_cents' => 13930,
            'mp_payment_id' => '9100',
            'external_reference' => 'course_order_chargeback_test',
            'paid_at' => now()->subDays(20),
            'payout_status' => CourseOrder::PAYOUT_PENDING,
        ]);

        $this->webhookPayment([
            'id' => 9100,
            'status' => 'charged_back',
            'transaction_amount' => 199.00,
            'currency_id' => 'BRL',
            'payment_method_id' => 'visa',
            'external_reference' => $order->external_reference,
        ]);

        $this->assertSame(CourseOrder::STATUS_REFUNDED, $order->fresh()->status);
        $this->assertSame('refunded', $enrollment->fresh()->status);
    }

    public function test_pix_key_is_encrypted_at_rest_and_masked_in_sales(): void
    {
        $instructor = $this->instructor(withPayout: false);

        Livewire::actingAs($instructor)
            ->test(Sales::class)
            ->set('pix_key_type', 'email')
            ->set('pix_key', 'segredo@pix.exemplo.com')
            ->set('holder_name', 'Marina Professora')
            ->call('savePayout')
            ->assertHasNoErrors()
            ->assertSee('se•••••@pix.exemplo.com')
            ->assertDontSee('segredo@pix.exemplo.com');

        $raw = DB::table('instructor_payout_profiles')->value('pix_key');
        $this->assertNotSame('segredo@pix.exemplo.com', $raw);
        $this->assertStringNotContainsString('segredo@pix.exemplo.com', (string) $raw);
        $this->assertSame('segredo@pix.exemplo.com', InstructorPayoutProfile::firstOrFail()->pix_key);
    }

    public function test_admin_marks_payout_paid_with_reference(): void
    {
        $instructor = $this->instructor();
        $course = $this->independentCourse($instructor, 10000);
        $student = $this->student();
        $order = CourseOrder::create([
            'buyer_id' => $student->id,
            'course_id' => $course->id,
            'instructor_id' => $instructor->id,
            'status' => CourseOrder::STATUS_PAID,
            'amount_cents' => 10000,
            'commission_rate_bps' => 3000,
            'commission_cents' => 3000,
            'instructor_net_cents' => 7000,
            'mp_payment_id' => 'pay-admin-1',
            'external_reference' => 'course_order_admin_test',
            'paid_at' => now(),
            'payout_status' => CourseOrder::PAYOUT_PENDING,
        ]);

        $admin = User::create([
            'name' => 'Admin Alvora',
            'email' => 'admin'.uniqid().'@alvora.test',
            'password' => bcrypt('password'),
            'company_id' => null,
            'role' => UserRole::ADMIN_ALVORA,
            'is_active' => true,
        ]);

        Livewire::actingAs($admin)
            ->test(OrderManager::class)
            ->set('payingOrderId', $order->id)
            ->set('payoutReference', 'pix-2026-001')
            ->call('markPayoutPaid', $order->id)
            ->assertHasNoErrors();

        $order->refresh();
        $this->assertSame(CourseOrder::PAYOUT_PAID, $order->payout_status);
        $this->assertSame('pix-2026-001', $order->payout_reference);
        $this->assertNotNull($order->payout_paid_at);
    }

    public function test_b2c_student_does_not_leak_into_corporate_tenant(): void
    {
        $company = Company::create(['name' => 'Empresa Y', 'cnpj' => '22.222.222/0001-22']);
        $corporateInstructor = User::create([
            'name' => 'Instrutor Corp',
            'email' => 'corp'.uniqid().'@empresa.test',
            'password' => bcrypt('password'),
            'company_id' => $company->id,
            'role' => UserRole::INSTRUCTOR,
            'is_active' => true,
        ]);
        $corporateCourse = Course::create([
            'company_id' => $company->id,
            'instructor_id' => $corporateInstructor->id,
            'title' => 'Treinamento Interno Secreto',
            'status' => 'published',
            'ownership_type' => Course::OWNERSHIP_CORPORATE,
            'review_status' => Course::REVIEW_NOT_REQUIRED,
        ]);
        $module = Module::create([
            'company_id' => $company->id,
            'course_id' => $corporateCourse->id,
            'title' => 'Módulo interno',
            'order' => 1,
        ]);
        Lesson::create([
            'company_id' => $company->id,
            'course_id' => $corporateCourse->id,
            'module_id' => $module->id,
            'title' => 'Aula interna',
            'order' => 1,
        ]);

        $b2cStudent = $this->student();

        $this->actingAs($b2cStudent)
            ->get(route('student.catalog'))
            ->assertRedirect(route('catalog.index'));

        $this->actingAs($b2cStudent)
            ->get(route('student.player', $corporateCourse->slug))
            ->assertNotFound();

        $this->actingAs($b2cStudent)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertDontSee('Treinamento Interno Secreto');
    }
}

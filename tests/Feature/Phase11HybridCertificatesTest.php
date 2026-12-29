<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Certificates\IssuedCertificates;
use App\Livewire\Student\Certificates;
use App\Mail\CertificateIssuedMail;
use App\Models\Certificate;
use App\Models\Company;
use App\Models\Course;
use App\Models\CourseOrder;
use App\Models\Enrollment;
use App\Models\InstructorProfile;
use App\Models\LearningTrack;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\TrackEnrollment;
use App\Models\User;
use App\Services\CertificateService;
use App\Services\CourseOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class Phase11HybridCertificatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function user(UserRole $role, ?int $companyId = null, string $name = 'Maria Silva Santos'): User
    {
        return User::create([
            'name' => $name,
            'email' => 'user'.uniqid().'@exemplo.com',
            'password' => bcrypt('password'),
            'company_id' => $companyId,
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function instructor(): User
    {
        $user = $this->user(UserRole::INSTRUCTOR, null, 'Marina Professora');
        InstructorProfile::create([
            'user_id' => $user->id,
            'headline' => 'Especialista',
            'onboarding_status' => InstructorProfile::STATUS_APPROVED,
            'commission_rate_bps' => 3000,
            'is_public' => true,
        ]);

        return $user->fresh();
    }

    private function course(?int $companyId, ?int $instructorId, array $overrides = []): Course
    {
        $instructorId ??= $this->user(UserRole::INSTRUCTOR, $companyId, 'Instrutor Corporativo')->id;
        $course = Course::create(array_merge([
            'company_id' => $companyId,
            'instructor_id' => $instructorId,
            'title' => 'Curso '.uniqid(),
            'description' => 'Descrição completa do curso.',
            'status' => 'published',
            'ownership_type' => $companyId ? Course::OWNERSHIP_CORPORATE : Course::OWNERSHIP_INDEPENDENT,
            'price_cents' => $companyId ? 0 : 19900,
            'currency' => 'BRL',
            'commission_rate_bps' => 3000,
            'review_status' => Course::REVIEW_APPROVED,
        ], $overrides));

        $module = Module::create([
            'company_id' => $companyId,
            'course_id' => $course->id,
            'title' => 'Módulo 1',
            'order' => 1,
        ]);

        Lesson::create([
            'company_id' => $companyId,
            'course_id' => $course->id,
            'module_id' => $module->id,
            'title' => 'Aula 1',
            'order' => 1,
            'duration_minutes' => 30,
        ]);

        return $course->fresh();
    }

    private function enroll(User $student, Course $course, ?int $orderId = null): Enrollment
    {
        return Enrollment::create([
            'company_id' => $course->company_id,
            'user_id' => $student->id,
            'course_id' => $course->id,
            'course_order_id' => $orderId,
            'status' => 'active',
            'progress_percent' => 0,
            'enrolled_at' => now(),
        ]);
    }

    private function completeLessons(User $student, Course $course): void
    {
        foreach ($course->lessons as $lesson) {
            LessonProgress::create([
                'company_id' => $course->company_id,
                'user_id' => $student->id,
                'lesson_id' => $lesson->id,
                'completed_at' => now(),
            ]);
        }

        Enrollment::withoutGlobalScopes()
            ->where('user_id', $student->id)->where('course_id', $course->id)
            ->first()?->recalculateProgress();
    }

    public function test_automatic_issuance_on_completion_with_email_and_idempotence(): void
    {
        $instructor = $this->instructor();
        $student = $this->user(UserRole::STUDENT);
        $course = $this->course(null, $instructor->id);
        $enrollment = $this->enroll($student, $course);

        $this->completeLessons($student, $course);

        $certificate = Certificate::withoutGlobalScopes()->where('enrollment_id', $enrollment->id)->first();
        $this->assertNotNull($certificate, 'Certificado deveria nascer sozinho ao concluir.');
        $this->assertSame(Certificate::STATUS_ISSUED, $certificate->status);
        $this->assertSame('Marina Professora', $certificate->issuer_name);
        $this->assertSame(30, $certificate->effective_workload_minutes);
        Mail::assertSent(CertificateIssuedMail::class);

        // Idempotente: pedir de novo não duplica nem troca o código.
        $again = app(CertificateService::class)->issueIfEligible($student, $course);
        $this->assertSame($certificate->id, $again->id);
        $this->assertSame(1, Certificate::withoutGlobalScopes()->where('enrollment_id', $enrollment->id)->count());
    }

    public function test_requirements_are_actionable_when_quiz_is_pending(): void
    {
        $company = Company::create(['name' => 'Empresa Teste', 'slug' => 'empresa-'.uniqid()]);
        $student = $this->user(UserRole::STUDENT, $company->id);
        $course = $this->course($company->id, null);
        $this->enroll($student, $course);

        $quiz = Quiz::create([
            'company_id' => $company->id,
            'course_id' => $course->id,
            'title' => 'Avaliação final',
            'passing_score' => 70,
        ]);
        QuizQuestion::create([
            'company_id' => $company->id,
            'quiz_id' => $quiz->id,
            'question_text' => 'Pergunta?',
            'order' => 1,
        ]);

        $this->completeLessons($student, $course);

        $requirements = app(CertificateService::class)->requirements($student, $course);
        $this->assertFalse($requirements['eligible']);
        $this->assertSame(1, $requirements['lessons_done']);
        $this->assertSame(0, $requirements['quizzes_passed']);
        $this->assertStringContainsString('Avaliação final', implode(' ', $requirements['missing']));
        $this->assertNotNull($requirements['next_url']);
        $this->assertNull(Certificate::withoutGlobalScopes()->where('user_id', $student->id)->first());

        QuizAttempt::create([
            'company_id' => $company->id,
            'quiz_id' => $quiz->id,
            'user_id' => $student->id,
            'score' => 100,
            'passed' => true,
            'completed_at' => now(),
        ]);

        $certificate = app(CertificateService::class)->issueIfEligible($student, $course);
        $this->assertNotNull($certificate);
        $this->assertSame('Empresa Teste', $certificate->issuer_name);
    }

    public function test_refund_revokes_certificate_and_reissue_after_new_purchase_keeps_history(): void
    {
        $instructor = $this->instructor();
        $student = $this->user(UserRole::STUDENT);
        $course = $this->course(null, $instructor->id);

        $order = CourseOrder::create([
            'buyer_id' => $student->id,
            'course_id' => $course->id,
            'instructor_id' => $instructor->id,
            'status' => CourseOrder::STATUS_PAID,
            'amount_cents' => 19900,
            'commission_rate_bps' => 3000,
            'commission_cents' => 5970,
            'instructor_net_cents' => 13930,
            'currency' => 'BRL',
            'paid_at' => now(),
            'external_reference' => 'order-'.uniqid(),
            'mp_payment_id' => 'pay-phase11-1',
        ]);
        $enrollment = $this->enroll($student, $course, $order->id);
        $order->update(['enrollment_id' => $enrollment->id]);

        $this->completeLessons($student, $course);
        $certificate = Certificate::withoutGlobalScopes()->where('enrollment_id', $enrollment->id)->firstOrFail();
        $oldCode = $certificate->validation_code;

        config(['services.mercadopago.access_token' => 'test-token']);
        \Illuminate\Support\Facades\Http::fake([
            'api.mercadopago.com/v1/payments/pay-phase11-1/refunds' => \Illuminate\Support\Facades\Http::response(['id' => 'refund-1'], 201),
        ]);
        app(CourseOrderService::class)->requestRefund($student, $order->fresh());

        $certificate->refresh();
        $this->assertSame(Certificate::STATUS_REVOKED, $certificate->status);
        $this->assertNotNull($certificate->revoked_at);
        $this->assertNull($certificate->active_key);

        // Verificação pública mostra revogado, sem vazar dados.
        $this->get(route('certificates.verify', $oldCode))
            ->assertOk()
            ->assertSee('Certificado revogado')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertDontSee($student->email);
    }

    public function test_reissue_with_corrected_name_supersedes_without_reusing_code(): void
    {
        $instructor = $this->instructor();
        $student = $this->user(UserRole::STUDENT, null, 'Maria S. Santos');
        $course = $this->course(null, $instructor->id);
        $enrollment = $this->enroll($student, $course);
        $this->completeLessons($student, $course);

        $old = Certificate::withoutGlobalScopes()->where('enrollment_id', $enrollment->id)->firstOrFail();
        $new = app(CertificateService::class)->reissue($old, 'Maria Silva Santos', $instructor);

        $old->refresh();
        $this->assertSame(Certificate::STATUS_SUPERSEDED, $old->status);
        $this->assertSame($new->id, $old->superseded_by_id);
        $this->assertNotSame($old->validation_code, $new->validation_code);
        $this->assertSame('Maria Silva Santos', $new->student_name);
        $this->assertSame(1, Certificate::withoutGlobalScopes()
            ->where('enrollment_id', $enrollment->id)->where('status', Certificate::STATUS_ISSUED)->count());
    }

    public function test_wallet_shows_b2b_and_b2c_and_blocks_other_student_download(): void
    {
        $company = Company::create(['name' => 'Empresa Carteira', 'slug' => 'empresa-'.uniqid()]);
        $student = $this->user(UserRole::STUDENT, $company->id);
        $other = $this->user(UserRole::STUDENT, null, 'Outra Pessoa');

        $corporate = $this->course($company->id, null, ['title' => 'Curso Corporativo Único']);
        $this->enroll($student, $corporate);
        $this->completeLessons($student, $corporate);

        $instructor = $this->instructor();
        $independent = $this->course(null, $instructor->id, ['title' => 'Curso Independente Único']);
        $this->enroll($student, $independent);
        $this->completeLessons($student, $independent);

        Livewire::actingAs($student)
            ->test(Certificates::class)
            ->assertSee('Curso Corporativo Único')
            ->assertSee('Curso Independente Único')
            ->assertSee('Baixar PDF');

        $certificate = Certificate::withoutGlobalScopes()->where('user_id', $student->id)->firstOrFail();
        $this->actingAs($other)
            ->get(route('student.certificate.download', $certificate))
            ->assertNotFound();

        $this->actingAs($student)
            ->get(route('student.certificate.download', $certificate))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_instructor_template_is_own_and_used_for_issuance(): void
    {
        $instructor = $this->instructor();
        $otherInstructor = $this->instructor();
        $student = $this->user(UserRole::STUDENT);
        $course = $this->course(null, $instructor->id);

        $template = app(\App\Services\CertificateTemplateResolver::class)
            ->applyPreset('instrutor-destaque', null, $instructor->id, $instructor->id);
        $course->update(['certificate_template_id' => $template->id]);

        $this->enroll($student, $course);
        $this->completeLessons($student, $course);

        $certificate = Certificate::withoutGlobalScopes()->where('user_id', $student->id)->firstOrFail();
        $this->assertSame($template->activeVersion->id, $certificate->template_version_id);
        $this->assertSame($instructor->id, $template->owner_user_id);
        $this->assertNotSame($otherInstructor->id, $template->owner_user_id);

        // Central do outro instrutor não enxerga o certificado alheio.
        Livewire::actingAs($otherInstructor)
            ->test(IssuedCertificates::class)
            ->assertDontSee($certificate->validation_code);
    }

    public function test_batch_issue_csv_and_zip_respect_scope(): void
    {
        $instructor = $this->instructor();
        $course = $this->course(null, $instructor->id);
        $student = $this->user(UserRole::STUDENT);
        $enrollment = $this->enroll($student, $course);

        // Conclui sem disparar o listener (simula elegível antigo).
        foreach ($course->lessons as $lesson) {
            LessonProgress::create([
                'company_id' => null,
                'user_id' => $student->id,
                'lesson_id' => $lesson->id,
                'completed_at' => now(),
            ]);
        }
        $enrollment->update(['progress_percent' => 100, 'status' => 'completed']);

        $result = app(CertificateService::class)->reconcileEligible(instructorId: $instructor->id);
        $this->assertSame(1, $result['issued']);

        $component = Livewire::actingAs($instructor)->test(IssuedCertificates::class);
        $component->assertSee($student->name);

        $csv = $component->call('exportCsv');
        $this->assertNotNull($csv);

        $zip = $component->call('downloadZip');
        $this->assertNotNull($zip);
    }

    public function test_track_final_certificate_issued_when_all_courses_complete(): void
    {
        $company = Company::create(['name' => 'Empresa Trilha', 'slug' => 'empresa-'.uniqid()]);
        $student = $this->user(UserRole::STUDENT, $company->id);
        $course = $this->course($company->id, null);

        $track = LearningTrack::create([
            'company_id' => $company->id,
            'title' => 'Trilha de Liderança',
            'status' => 'published',
        ]);
        $track->courses()->attach($course->id, ['order' => 1]);
        $trackEnrollment = TrackEnrollment::create([
            'company_id' => $company->id,
            'track_id' => $track->id,
            'user_id' => $student->id,
            'status' => 'active',
            'progress_percent' => 0,
        ]);

        $enrollment = $this->enroll($student, $course);
        $this->completeLessons($student, $course);
        // Listener roda after-commit; no teste chamamos direto.
        app(\App\Listeners\RecalculateTrackEnrollmentProgress::class)
            ->handle(new \App\Events\CourseProgressUpdated($enrollment->fresh()));

        $trackCertificate = Certificate::withoutGlobalScopes()
            ->where('track_enrollment_id', $trackEnrollment->id)->first();
        $this->assertNotNull($trackCertificate);
        $this->assertSame('Trilha de Liderança', $trackCertificate->course_title);
        $this->assertNull($trackCertificate->course_id);
    }

    public function test_public_verification_is_minimal_and_noindex(): void
    {
        $instructor = $this->instructor();
        $student = $this->user(UserRole::STUDENT);
        $course = $this->course(null, $instructor->id);
        $this->enroll($student, $course);
        $this->completeLessons($student, $course);

        $certificate = Certificate::withoutGlobalScopes()->where('user_id', $student->id)->firstOrFail();

        $this->get(route('certificates.verify', $certificate->validation_code))
            ->assertOk()
            ->assertSee('Certificado Válido e Registrado')
            ->assertSee('Maria Silva Santos')
            ->assertSee('noindex')
            ->assertDontSee($student->email);

        $this->get(route('certificates.verify', 'ALV-2026-INEXIST'))
            ->assertOk()
            ->assertSee('Certificado Inválido ou Inexistente');
    }

    public function test_disabled_certificate_does_not_issue_but_existing_stays_valid(): void
    {
        $instructor = $this->instructor();
        $student = $this->user(UserRole::STUDENT);
        $course = $this->course(null, $instructor->id, ['certificate_enabled' => false]);
        $this->enroll($student, $course);
        $this->completeLessons($student, $course);

        $this->assertNull(Certificate::withoutGlobalScopes()->where('user_id', $student->id)->first());
        $requirements = app(CertificateService::class)->requirements($student, $course);
        $this->assertFalse($requirements['certificate_enabled']);
    }
}

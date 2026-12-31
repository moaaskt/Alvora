<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Jobs\CalculateEvasionRiskJob;
use App\Livewire\Admin\EvasionPanel;
use App\Livewire\Instructor\Retention;
use App\Livewire\Settings\Notifications;
use App\Mail\InterventionMail;
use App\Models\AiIntervention;
use App\Models\Company;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\InstructorProfile;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\RiskScore;
use App\Models\User;
use App\Services\EvasionInterventionService;
use App\Services\EvasionRiskCalculatorService;
use App\Services\EvasionSettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class Phase12EvasionMultiContextTest extends TestCase
{
    use DatabaseTransactions;

    private int $seq = 0;

    private function user(?int $companyId, UserRole $role = UserRole::STUDENT, array $extra = []): User
    {
        $this->seq++;
        $unique = uniqid() . $this->seq;

        return User::create(array_merge([
            'name' => "Pessoa {$unique}",
            'email' => "pessoa_{$unique}@example.com",
            'password' => bcrypt('password'),
            'company_id' => $companyId,
            'role' => $role,
        ], $extra));
    }

    private function courseWithLesson(?int $companyId, int $instructorId, bool $independent = false): array
    {
        $unique = uniqid() . (++$this->seq);
        $course = Course::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'instructor_id' => $instructorId,
            'ownership_type' => $independent ? Course::OWNERSHIP_INDEPENDENT : Course::OWNERSHIP_CORPORATE,
            'title' => "Curso {$unique}",
            'slug' => "curso-{$unique}",
            'status' => 'published',
            'review_status' => Course::REVIEW_APPROVED,
            'price_cents' => $independent ? 9900 : 0,
        ]);
        $module = Module::withoutGlobalScopes()->create([
            'company_id' => $companyId, 'course_id' => $course->id, 'title' => 'Módulo 1', 'order' => 1,
        ]);
        $lesson = Lesson::withoutGlobalScopes()->create([
            'company_id' => $companyId, 'course_id' => $course->id, 'module_id' => $module->id,
            'title' => 'Aula 1', 'order' => 1, 'duration_minutes' => 15,
        ]);

        return [$course, $lesson];
    }

    private function enroll(User $student, Course $course, ?int $companyId, int $daysAgo = 20): Enrollment
    {
        $enrollment = Enrollment::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'active',
            'progress_percent' => 0,
            'enrolled_at' => now()->subDays($daysAgo),
            'source' => $companyId ? 'corporate' : 'purchase',
        ]);
        $enrollment->created_at = now()->subDays($daysAgo);
        $enrollment->saveQuietly();

        return $enrollment;
    }

    private function independentInstructor(): User
    {
        $instructor = $this->user(null, UserRole::INSTRUCTOR);
        InstructorProfile::create([
            'user_id' => $instructor->id,
            'slug' => 'instrutor-' . uniqid(),
            'onboarding_status' => InstructorProfile::STATUS_APPROVED,
        ]);

        return $instructor->fresh();
    }

    public function test_job_completes_with_b2c_and_corporate_mixed_and_is_idempotent(): void
    {
        $company = Company::create(['name' => 'Empresa ' . uniqid(), 'status' => 'active']);
        $corpStudent = $this->user($company->id);
        [$corpCourse] = $this->courseWithLesson($company->id, $corpStudent->id);
        $corpEnrollment = $this->enroll($corpStudent, $corpCourse, $company->id);

        $instructor = $this->independentInstructor();
        $buyer = $this->user(null);
        [$indCourse] = $this->courseWithLesson(null, $instructor->id, true);
        $indEnrollment = $this->enroll($buyer, $indCourse, null);

        $job = new CalculateEvasionRiskJob;
        app()->call([$job, 'handle']);
        $scoresAfterFirst = RiskScore::withoutGlobalScopes()
            ->whereIn('enrollment_id', [$corpEnrollment->id, $indEnrollment->id])->count();
        $interventionsAfterFirst = AiIntervention::withoutGlobalScopes()
            ->whereIn('enrollment_id', [$corpEnrollment->id, $indEnrollment->id])->count();

        // Rodar de novo na mesma janela: 0 duplicados.
        app()->call([$job, 'handle']);

        $this->assertSame(2, $scoresAfterFirst);
        $this->assertSame($scoresAfterFirst, RiskScore::withoutGlobalScopes()
            ->whereIn('enrollment_id', [$corpEnrollment->id, $indEnrollment->id])->count());
        $this->assertSame($interventionsAfterFirst, AiIntervention::withoutGlobalScopes()
            ->whereIn('enrollment_id', [$corpEnrollment->id, $indEnrollment->id])->count());

        $b2cScore = RiskScore::withoutGlobalScopes()->where('enrollment_id', $indEnrollment->id)->first();
        $this->assertNull($b2cScore->company_id);
        $this->assertSame('independent', $b2cScore->context_type);
        $this->assertSame($instructor->id, $b2cScore->instructor_id);
    }

    public function test_contexts_do_not_mix_for_same_person(): void
    {
        $company = Company::create(['name' => 'Empresa ' . uniqid(), 'status' => 'active']);
        $person = $this->user($company->id);
        [$corpCourse, $corpLesson] = $this->courseWithLesson($company->id, $person->id);
        $corpEnrollment = $this->enroll($person, $corpCourse, $company->id);

        $instructor = $this->independentInstructor();
        [$indCourse, $indLesson] = $this->courseWithLesson(null, $instructor->id, true);
        $indEnrollment = $this->enroll($person, $indCourse, null);

        // Ativo no corporativo hoje; parado no curso pessoal há 20 dias.
        LessonProgress::withoutGlobalScopes()->create([
            'company_id' => $company->id, 'user_id' => $person->id,
            'lesson_id' => $corpLesson->id, 'completed_at' => now(),
        ]);
        $corpEnrollment->update(['progress_percent' => 50]);

        $calculator = app(EvasionRiskCalculatorService::class);
        $corpScore = $calculator->calculateForEnrollment($corpEnrollment->fresh());
        $indScore = $calculator->calculateForEnrollment($indEnrollment->fresh());

        $this->assertLessThan($indScore->score, $corpScore->score);
        $this->assertSame('corporate', $corpScore->context_type);
        $this->assertSame('independent', $indScore->context_type);

        // Empresa não enxerga o score independente; instrutor não vê o corporativo.
        $manager = $this->user($company->id, UserRole::COMPANY_ADMIN);
        $this->actingAs($manager);
        $visible = RiskScore::query()->where('user_id', $person->id)->pluck('context_type');
        $this->assertTrue($visible->contains('corporate'));
        $this->assertFalse($visible->contains('independent'));

        $this->actingAs($instructor);
        $visible = RiskScore::query()->where('user_id', $person->id)->pluck('context_type');
        $this->assertTrue($visible->contains('independent'));
        $this->assertFalse($visible->contains('corporate'));
    }

    public function test_grace_period_and_opt_out_block_b2c_intervention(): void
    {
        $instructor = $this->independentInstructor();
        [$course] = $this->courseWithLesson(null, $instructor->id, true);

        // Comprou ontem: graça de 3 dias, sem intervenção mesmo com score alto.
        $newBuyer = $this->user(null);
        $newEnrollment = $this->enroll($newBuyer, $course, null, daysAgo: 1);
        app(EvasionRiskCalculatorService::class)->calculateForEnrollment($newEnrollment);
        $this->assertSame(0, AiIntervention::withoutGlobalScopes()
            ->where('enrollment_id', $newEnrollment->id)->count());

        // Opt-out: nem automática nem manual do instrutor.
        $optOut = $this->user(null, UserRole::STUDENT, [
            'notification_preferences' => ['intervention_opt_out' => true],
        ]);
        $enrollment = $this->enroll($optOut, $course, null);
        $score = app(EvasionRiskCalculatorService::class)->calculateForEnrollment($enrollment);
        $this->assertGreaterThanOrEqual(70, $score->score);
        $this->assertSame(0, AiIntervention::withoutGlobalScopes()
            ->where('enrollment_id', $enrollment->id)->count());

        $manual = app(EvasionInterventionService::class)
            ->createManualIntervention($optOut, 'Mensagem de incentivo manual.', null, $enrollment, $instructor);
        $this->assertSame('blocked_opt_out', $manual->status);
        $this->assertSame(0, AiIntervention::withoutGlobalScopes()
            ->where('enrollment_id', $enrollment->id)->count());
    }

    public function test_email_only_with_opt_in_and_delivered_state(): void
    {
        Mail::fake();
        $instructor = $this->independentInstructor();
        [$course] = $this->courseWithLesson(null, $instructor->id, true);

        $noOptIn = $this->user(null);
        $enrollmentA = $this->enroll($noOptIn, $course, null);
        app(EvasionRiskCalculatorService::class)->calculateForEnrollment($enrollmentA);
        Mail::assertNothingSent();
        $interventionA = AiIntervention::withoutGlobalScopes()
            ->where('enrollment_id', $enrollmentA->id)->first();
        $this->assertNotNull($interventionA);
        $this->assertNotNull($interventionA->delivered_at);
        $this->assertNull($interventionA->email_sent_at);

        $optIn = $this->user(null, UserRole::STUDENT, [
            'notification_preferences' => ['email_interventions' => true],
        ]);
        $enrollmentB = $this->enroll($optIn, $course, null);
        app(EvasionRiskCalculatorService::class)->calculateForEnrollment($enrollmentB);
        Mail::assertSent(InterventionMail::class, 1);
        $this->assertNotNull(AiIntervention::withoutGlobalScopes()
            ->where('enrollment_id', $enrollmentB->id)->first()->email_sent_at);
    }

    public function test_return_is_measured_after_intervention(): void
    {
        $instructor = $this->independentInstructor();
        [$course, $lesson] = $this->courseWithLesson(null, $instructor->id, true);
        $buyer = $this->user(null);
        $enrollment = $this->enroll($buyer, $course, null);

        app(EvasionRiskCalculatorService::class)->calculateForEnrollment($enrollment);
        $intervention = AiIntervention::withoutGlobalScopes()
            ->where('enrollment_id', $enrollment->id)->first();
        $this->assertNotNull($intervention);
        $this->assertNull($intervention->returned_at);

        // Aluno volta a estudar depois da intervenção.
        $progress = LessonProgress::withoutGlobalScopes()->create([
            'company_id' => null, 'user_id' => $buyer->id,
            'lesson_id' => $lesson->id, 'completed_at' => now()->addHour(),
        ]);
        $progress->updated_at = now()->addHour();
        $progress->saveQuietly();

        // Próxima janela de cálculo mede o retorno.
        $this->travel(7)->hours();
        app(EvasionRiskCalculatorService::class)->calculateForEnrollment($enrollment->fresh());

        $this->assertNotNull($intervention->fresh()->returned_at);
    }

    public function test_notification_preferences_persist(): void
    {
        $student = $this->user(null);
        Livewire::actingAs($student)
            ->test(Notifications::class)
            ->set('email_interventions', true)
            ->set('intervention_opt_out', false)
            ->call('savePreferences');

        $this->assertTrue($student->fresh()->notificationPreference('email_interventions'));
    }

    public function test_instructor_retention_and_admin_panel_render_scoped(): void
    {
        $instructor = $this->independentInstructor();
        [$course] = $this->courseWithLesson(null, $instructor->id, true);
        $buyer = $this->user(null);
        $enrollment = $this->enroll($buyer, $course, null);
        app(EvasionRiskCalculatorService::class)->calculateForEnrollment($enrollment);

        Livewire::actingAs($instructor)
            ->test(Retention::class)
            ->assertSee('Retenção')
            ->assertSee($buyer->name)
            ->assertDontSee($buyer->email);

        $admin = $this->user(null, UserRole::ADMIN_ALVORA);
        Livewire::actingAs($admin)
            ->test(EvasionPanel::class)
            ->assertSee('Motor de Evasão')
            ->set('auto_independent', false)
            ->call('saveSettings');
        $this->assertFalse(app(EvasionSettingsService::class)->autoEnabled('independent'));
    }

    public function test_executive_insights_have_no_invented_numbers(): void
    {
        $source = file_get_contents(app_path('Livewire/Company/AiExecutiveInsights.php'));
        $view = file_get_contents(resource_path('views/livewire/company/ai-executive-insights.blade.php'));

        foreach (['40 colaboradores', '48.000', '78.4', '?? 248', '?? 36000', '?? 15480'] as $invented) {
            $this->assertStringNotContainsString($invented, $source . $view);
        }
    }
}

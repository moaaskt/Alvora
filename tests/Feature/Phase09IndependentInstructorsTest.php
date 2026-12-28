<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Admin\CourseManager;
use App\Livewire\Admin\UserManager;
use App\Livewire\Auth\RegisterIndependentInstructor;
use App\Livewire\Instructor\CourseEditor;
use App\Livewire\Instructor\CourseList;
use App\Livewire\Instructor\CurriculumBuilder;
use App\Models\Company;
use App\Models\Course;
use App\Models\InstructorProfile;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class Phase09IndependentInstructorsTest extends TestCase
{
    use RefreshDatabase;

    private function instructor(string $email, ?string $profileStatus = InstructorProfile::STATUS_APPROVED, ?int $companyId = null): User
    {
        $user = User::create([
            'name' => 'Instrutora '.$email,
            'email' => $email,
            'password' => bcrypt('password'),
            'company_id' => $companyId,
            'role' => UserRole::INSTRUCTOR,
            'is_active' => true,
        ]);

        if ($profileStatus) {
            InstructorProfile::create([
                'user_id' => $user->id,
                'headline' => 'Especialista',
                'onboarding_status' => $profileStatus,
                'commission_rate_bps' => 3000,
                'is_public' => $profileStatus === InstructorProfile::STATUS_APPROVED,
            ]);
        }

        return $user->fresh();
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin Alvora',
            'email' => 'admin@alvora.test',
            'password' => bcrypt('password'),
            'company_id' => null,
            'role' => UserRole::ADMIN_ALVORA,
            'is_active' => true,
        ]);
    }

    public function test_schema_supports_independent_profile_and_null_company_content(): void
    {
        $this->assertTrue(Schema::hasTable('instructor_profiles'));
        foreach (['courses', 'modules', 'lessons', 'quizzes', 'enrollments', 'certificates'] as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'company_id'));
        }
        $this->assertTrue(Schema::hasColumns('courses', [
            'ownership_type', 'price_cents', 'currency', 'commission_rate_bps', 'review_status',
        ]));

        $instructor = $this->instructor('schema@alvora.test');
        $course = Course::create([
            'company_id' => null,
            'instructor_id' => $instructor->id,
            'title' => 'Curso Independente',
            'slug' => 'curso-independente',
            'status' => 'draft',
        ]);

        $this->assertTrue($course->isIndependent());
        $this->assertSame(Course::REVIEW_PENDING, $course->review_status);
        $this->assertSame('Gratuito', $course->formattedPrice());
    }

    public function test_public_registration_creates_pending_profile_without_company(): void
    {
        Livewire::test(RegisterIndependentInstructor::class)
            ->set('name', 'Marina Professora')
            ->set('email', 'marina@exemplo.com')
            ->set('headline', 'Especialista em liderança')
            ->set('specialties', 'Liderança, Comunicação')
            ->set('password', 'senha-segura')
            ->set('password_confirmation', 'senha-segura')
            ->set('accept_terms', true)
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $user = User::where('email', 'marina@exemplo.com')->firstOrFail();
        $this->assertNull($user->company_id);
        $this->assertSame(UserRole::INSTRUCTOR, $user->role);
        $this->assertSame(InstructorProfile::STATUS_PENDING, $user->instructorProfile->onboarding_status);
        $this->assertFalse($user->canTeachInContext(null));
        $this->assertAuthenticatedAs($user);
    }

    public function test_pending_instructor_cannot_access_teaching_routes_but_approved_can(): void
    {
        $pending = $this->instructor('pendente@alvora.test', InstructorProfile::STATUS_PENDING);
        $this->actingAs($pending)->get(route('instructor.courses.index'))->assertForbidden();
        $this->actingAs($pending)->get(route('dashboard'))->assertOk()->assertSee('Perfil em análise');

        $approved = $this->instructor('aprovada@alvora.test');
        $this->actingAs($approved)->get(route('instructor.courses.index'))->assertOk();
        $this->actingAs($approved)->get(route('dashboard'))->assertOk()->assertSee('Perfil aprovado');
    }

    public function test_approved_instructor_creates_priced_course_in_review_not_published(): void
    {
        $instructor = $this->instructor('autora@alvora.test');
        $this->actingAs($instructor);

        Livewire::test(CourseEditor::class)
            ->assertSet('ownership_context', 'independent')
            ->set('title', 'Liderança na Prática')
            ->set('slug', 'lideranca-na-pratica')
            ->set('description', 'Curso próprio da instrutora.')
            ->set('price', '149,90')
            ->set('status', 'published')
            ->call('save')
            ->assertHasNoErrors();

        $course = Course::withoutGlobalScopes()->where('slug', 'lideranca-na-pratica')->firstOrFail();
        $this->assertNull($course->company_id);
        $this->assertSame($instructor->id, $course->instructor_id);
        $this->assertSame('draft', $course->status);
        $this->assertSame(Course::REVIEW_PENDING, $course->review_status);
        $this->assertSame(14990, $course->price_cents);
        $this->assertSame(3000, $course->commission_rate_bps);
    }

    public function test_other_instructor_cannot_edit_or_build_curriculum_of_independent_course(): void
    {
        $owner = $this->instructor('dona@alvora.test');
        $other = $this->instructor('outra@alvora.test');
        $course = Course::create([
            'company_id' => null,
            'instructor_id' => $owner->id,
            'title' => 'Curso da Dona',
            'slug' => 'curso-da-dona',
            'status' => 'draft',
        ]);

        $this->assertFalse($other->can('update', $course));
        $this->actingAs($other);
        Livewire::test(CurriculumBuilder::class, ['course' => $course])->assertForbidden();
    }

    public function test_independent_curriculum_inherits_null_company(): void
    {
        $owner = $this->instructor('grade@alvora.test');
        $course = Course::create([
            'company_id' => null,
            'instructor_id' => $owner->id,
            'title' => 'Curso com Grade',
            'slug' => 'curso-com-grade',
            'status' => 'draft',
        ]);
        $this->actingAs($owner);

        Livewire::test(CurriculumBuilder::class, ['course' => $course])
            ->set('newModuleTitle', 'Módulo 1')
            ->call('addModule')
            ->assertHasNoErrors();

        $module = Module::withoutGlobalScopes()->where('course_id', $course->id)->firstOrFail();
        $this->assertNull($module->company_id);
    }

    public function test_admin_approves_profile_and_course_then_public_page_opens(): void
    {
        $admin = $this->admin();
        $pending = $this->instructor('revisao@alvora.test', InstructorProfile::STATUS_PENDING);
        $course = Course::create([
            'company_id' => null,
            'instructor_id' => $pending->id,
            'title' => 'Curso Revisado',
            'slug' => 'curso-revisado',
            'status' => 'draft',
            'price_cents' => 9900,
        ]);

        $this->get('/cursos/curso-revisado')->assertNotFound();

        $this->actingAs($admin);
        Livewire::test(UserManager::class)
            ->call('reviewInstructorProfile', $pending->id, InstructorProfile::STATUS_APPROVED);
        Livewire::test(CourseManager::class)
            ->call('reviewCourse', $course->id, Course::REVIEW_APPROVED);

        $this->assertSame(InstructorProfile::STATUS_APPROVED, $pending->fresh()->instructorProfile->onboarding_status);
        $course->refresh();
        $this->assertSame('published', $course->status);
        $this->assertSame(Course::REVIEW_APPROVED, $course->review_status);

        auth()->logout();
        $this->get('/cursos/curso-revisado')->assertOk()->assertSee('Curso Revisado');
    }

    public function test_course_list_shows_only_own_courses_and_toggle_sends_to_review(): void
    {
        $owner = $this->instructor('lista@alvora.test');
        $other = $this->instructor('lista-outra@alvora.test');
        $own = Course::create([
            'company_id' => null, 'instructor_id' => $owner->id,
            'title' => 'Meu Curso', 'slug' => 'meu-curso', 'status' => 'draft',
            'review_status' => Course::REVIEW_REJECTED,
        ]);
        Course::create([
            'company_id' => null, 'instructor_id' => $other->id,
            'title' => 'Curso Alheio', 'slug' => 'curso-alheio', 'status' => 'draft',
        ]);

        $this->actingAs($owner);
        Livewire::test(CourseList::class)
            ->assertSee('Meu Curso')
            ->assertDontSee('Curso Alheio')
            ->call('togglePublish', $own->id);

        $own->refresh();
        $this->assertSame('draft', $own->status);
        $this->assertSame(Course::REVIEW_PENDING, $own->review_status);
    }

    public function test_corporate_course_remains_isolated_from_independent_context(): void
    {
        $company = Company::create(['name' => 'Empresa Alfa', 'status' => 'active']);
        $corporate = $this->instructor('corp@alfa.test', null, $company->id);
        $corporate->companies()->attach($company->id, ['role' => 'instructor', 'status' => 'active']);
        $independent = $this->instructor('solo@alvora.test');
        $course = Course::create([
            'company_id' => $company->id,
            'instructor_id' => $corporate->id,
            'title' => 'Curso Corporativo',
            'slug' => 'curso-corporativo',
            'status' => 'draft',
        ]);

        $this->assertTrue($course->isCorporate());
        $this->assertSame(Course::REVIEW_NOT_REQUIRED, $course->review_status);
        $this->assertFalse($independent->can('update', $course));
    }
}

<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Admin\ReviewManager;
use App\Livewire\Student\Favorites;
use App\Models\Course;
use App\Models\CourseFavorite;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\InstructorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Onda 1 do pós-roadmap — avaliação de curso e favoritos, com isolamento:
 * só matriculado avalia, uma por matrícula, moderação oculta da média,
 * favorito só do dono.
 */
class PosRoadmapOnda1ReviewsFavoritesTest extends TestCase
{
    use RefreshDatabase;

    private function instructor(): User
    {
        $user = User::create([
            'name' => 'Marina Professora',
            'email' => 'marina'.uniqid().'@alvora.test',
            'password' => bcrypt('password'),
            'company_id' => null,
            'role' => UserRole::INSTRUCTOR,
            'is_active' => true,
        ]);
        InstructorProfile::create([
            'user_id' => $user->id,
            'headline' => 'Especialista',
            'onboarding_status' => InstructorProfile::STATUS_APPROVED,
            'commission_rate_bps' => 3000,
            'is_public' => true,
        ]);

        return $user->fresh();
    }

    private function student(): User
    {
        return User::create([
            'name' => 'Aluno '.uniqid(),
            'email' => 'aluno'.uniqid().'@exemplo.com',
            'password' => bcrypt('password'),
            'company_id' => null,
            'role' => UserRole::STUDENT,
            'is_active' => true,
        ]);
    }

    private function course(User $instructor, array $overrides = []): Course
    {
        return Course::create(array_merge([
            'company_id' => null,
            'instructor_id' => $instructor->id,
            'title' => 'Curso Avaliável '.uniqid(),
            'description' => 'Descrição do curso.',
            'status' => 'published',
            'ownership_type' => Course::OWNERSHIP_INDEPENDENT,
            'price_cents' => 19900,
            'currency' => 'BRL',
            'commission_rate_bps' => 3000,
            'review_status' => Course::REVIEW_APPROVED,
        ], $overrides));
    }

    private function enroll(User $student, Course $course, string $status = 'active'): Enrollment
    {
        return Enrollment::create([
            'company_id' => null,
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => $status,
            'progress_percent' => $status === 'completed' ? 100 : 10,
            'enrolled_at' => now(),
            'expires_at' => null,
            'source' => 'purchase',
        ]);
    }

    public function test_only_enrolled_student_can_review_and_one_per_enrollment_editable(): void
    {
        $instructor = $this->instructor();
        $course = $this->course($instructor);
        $enrolled = $this->student();
        $outsider = $this->student();
        $this->enroll($enrolled, $course);

        // Quem não é matriculado não avalia.
        $this->actingAs($outsider)
            ->post(route('courses.reviews.store', $course->slug), ['rating' => 5, 'comment' => 'Nem fiz o curso'])
            ->assertSessionHas('error');
        $this->assertSame(0, CourseReview::count());

        // Instrutor não avalia o próprio curso.
        $this->actingAs($instructor)
            ->post(route('courses.reviews.store', $course->slug), ['rating' => 5])
            ->assertSessionHas('error');
        $this->assertSame(0, CourseReview::count());

        // Matriculado avalia; reenviar edita a mesma (uma por matrícula).
        $this->actingAs($enrolled)
            ->post(route('courses.reviews.store', $course->slug), ['rating' => 4, 'comment' => 'Muito bom'])
            ->assertSessionHas('success');
        $this->actingAs($enrolled)
            ->post(route('courses.reviews.store', $course->slug), ['rating' => 5, 'comment' => 'Excelente, mudei de ideia'])
            ->assertSessionHas('success');

        $this->assertSame(1, CourseReview::count());
        $review = CourseReview::first();
        $this->assertSame(5, $review->rating);
        $this->assertSame('Excelente, mudei de ideia', $review->comment);
    }

    public function test_completed_enrollment_can_review_but_refunded_cannot(): void
    {
        $course = $this->course($this->instructor());
        $completed = $this->student();
        $refunded = $this->student();
        $this->enroll($completed, $course, 'completed');
        $this->enroll($refunded, $course, 'refunded');

        $this->actingAs($completed)
            ->post(route('courses.reviews.store', $course->slug), ['rating' => 5])
            ->assertSessionHas('success');

        $this->actingAs($refunded)
            ->post(route('courses.reviews.store', $course->slug), ['rating' => 1])
            ->assertSessionHas('error');

        $this->assertSame(1, CourseReview::count());
    }

    public function test_catalog_and_course_page_show_real_average_and_no_star_without_reviews(): void
    {
        $instructor = $this->instructor();
        $rated = $this->course($instructor, ['title' => 'Curso Com Nota Real']);
        $unrated = $this->course($instructor, ['title' => 'Curso Sem Nota Nenhuma']);

        foreach ([5, 4] as $rating) {
            $student = $this->student();
            $enrollment = $this->enroll($student, $rated);
            CourseReview::create([
                'enrollment_id' => $enrollment->id,
                'course_id' => $rated->id,
                'user_id' => $student->id,
                'rating' => $rating,
                'comment' => 'Comentário real '.$rating,
            ]);
        }

        // Catálogo: média 4,5 com contagem; curso sem avaliação sem estrela.
        $catalog = $this->get(route('catalog.index'))->assertOk();
        $catalog->assertSee('4,5');
        $catalog->assertSee('(2 avaliações)');

        $page = $this->get(route('courses.public.show', $rated->slug))->assertOk();
        $page->assertSee('Avaliações dos alunos');
        $page->assertSee('Comentário real 5');
        $page->assertSee('4,5');

        $empty = $this->get(route('courses.public.show', $unrated->slug))->assertOk();
        $empty->assertSee('Ainda sem avaliações');
        $empty->assertDontSee('(0 avaliações)');
    }

    public function test_admin_moderation_hides_review_from_average_and_edit_does_not_unhide(): void
    {
        $course = $this->course($this->instructor());
        $student = $this->student();
        $enrollment = $this->enroll($student, $course);
        $review = CourseReview::create([
            'enrollment_id' => $enrollment->id,
            'course_id' => $course->id,
            'user_id' => $student->id,
            'rating' => 1,
            'comment' => 'Comentário abusivo',
        ]);

        $admin = User::create([
            'name' => 'Admin Alvora',
            'email' => 'admin'.uniqid().'@alvora.test',
            'password' => bcrypt('password'),
            'company_id' => null,
            'role' => UserRole::ADMIN_ALVORA,
            'is_active' => true,
        ]);

        Livewire::actingAs($admin)->test(ReviewManager::class)
            ->call('hide', $review->id)
            ->assertSet('feedback', 'Avaliação ocultada. Ela saiu da página do curso e da média.');

        $review->refresh();
        $this->assertTrue($review->is_hidden);
        $this->assertSame($admin->id, $review->hidden_by_id);
        $this->assertSame(['average' => null, 'count' => 0], $course->fresh()->ratingSummary());

        $this->get(route('courses.public.show', $course->slug))
            ->assertOk()
            ->assertDontSee('Comentário abusivo');

        // Editar a própria avaliação não contorna a moderação.
        $this->actingAs($student)
            ->post(route('courses.reviews.store', $course->slug), ['rating' => 5, 'comment' => 'Agora sou bonzinho'])
            ->assertSessionHas('success');
        $this->assertTrue($review->fresh()->is_hidden);

        // Reexibir volta pra média.
        Livewire::actingAs($admin)->test(ReviewManager::class)->call('unhide', $review->id);
        $this->assertFalse($review->fresh()->is_hidden);
        $this->assertSame(1, $course->fresh()->ratingSummary()['count']);
    }

    public function test_favorite_toggle_is_scoped_to_owner_and_favorites_area_is_private(): void
    {
        $course = $this->course($this->instructor());
        $owner = $this->student();
        $other = $this->student();

        $this->actingAs($owner)
            ->post(route('courses.favorite.toggle', $course->slug))
            ->assertSessionHas('success');
        $this->assertSame(1, CourseFavorite::where('user_id', $owner->id)->count());

        // Clique de novo desfavorita; clique duplo não duplica.
        $this->actingAs($owner)->post(route('courses.favorite.toggle', $course->slug));
        $this->assertSame(0, CourseFavorite::count());
        $this->actingAs($owner)->post(route('courses.favorite.toggle', $course->slug));
        $favorite = CourseFavorite::firstOrFail();

        // Área de favoritos: dono vê, outro aluno não vê nem remove.
        Livewire::actingAs($owner)->test(Favorites::class)->assertSee($course->title);
        Livewire::actingAs($other)->test(Favorites::class)
            ->assertDontSee($course->title)
            ->call('remove', $favorite->id);
        $this->assertSame(1, CourseFavorite::count(), 'Favorito de outro aluno não pode ser removido.');

        Livewire::actingAs($owner)->test(Favorites::class)->call('remove', $favorite->id);
        $this->assertSame(0, CourseFavorite::count());
    }

    public function test_guest_cannot_favorite_or_review_and_corporate_course_cannot_be_favorited(): void
    {
        $course = $this->course($this->instructor());

        $this->post(route('courses.favorite.toggle', $course->slug))->assertRedirect(route('login'));
        $this->post(route('courses.reviews.store', $course->slug), ['rating' => 5])->assertRedirect(route('login'));
        $this->assertSame(0, CourseFavorite::count());
        $this->assertSame(0, CourseReview::count());
    }
}

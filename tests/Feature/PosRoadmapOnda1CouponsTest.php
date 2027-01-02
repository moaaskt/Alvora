<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Admin\CouponManager;
use App\Livewire\Instructor\Coupons as InstructorCoupons;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\CourseOrder;
use App\Models\InstructorPayoutProfile;
use App\Models\InstructorProfile;
use App\Models\User;
use App\Services\CourseOrderService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Onda 1 do pós-roadmap — cupons: plataforma × instrutor (isolamento),
 * validade/limite/um-por-aluno, snapshot no pedido, comissão sobre o pago
 * e webhook/reembolso/idempotência da Fase 13 intactos.
 */
class PosRoadmapOnda1CouponsTest extends TestCase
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
            'headline' => 'Especialista',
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

    private function course(User $instructor, int $priceCents = 20000): Course
    {
        return Course::create([
            'company_id' => null,
            'instructor_id' => $instructor->id,
            'title' => 'Curso Com Cupom '.uniqid(),
            'description' => 'Descrição.',
            'status' => 'published',
            'ownership_type' => Course::OWNERSHIP_INDEPENDENT,
            'price_cents' => $priceCents,
            'currency' => 'BRL',
            'commission_rate_bps' => 3000,
            'review_status' => Course::REVIEW_APPROVED,
        ]);
    }

    private function fakePreference(): void
    {
        config(['services.mercadopago.access_token' => 'test-token']);
        Http::fake([
            'api.mercadopago.com/checkout/preferences' => Http::response([
                'id' => 'pref-'.uniqid(),
                'init_point' => 'https://mercadopago.exemplo/checkout/pref',
            ], 201),
        ]);
    }

    private function checkout(User $buyer, Course $course, ?string $coupon = null): CourseOrder
    {
        $this->fakePreference();

        return app(CourseOrderService::class)->startCheckout($buyer, $course, $coupon)['order'];
    }

    public function test_platform_percent_coupon_snapshots_and_commission_on_paid_amount(): void
    {
        $course = $this->course($this->instructor(), 20000);
        Coupon::create([
            'code' => 'bemvindo10',
            'instructor_id' => null,
            'discount_type' => Coupon::TYPE_PERCENT,
            'discount_value' => 10,
        ]);

        $order = $this->checkout($this->student(), $course, ' BEMVINDO10 ');

        $this->assertSame(18000, $order->amount_cents);
        $this->assertSame(2000, $order->discount_cents);
        $this->assertSame(20000, $order->original_amount_cents);
        $this->assertSame('BEMVINDO10', $order->coupon_code_snapshot);
        // Comissão de 30% sobre o efetivamente pago (180,00), não sobre 200.
        $this->assertSame(5400, $order->commission_cents);
        $this->assertSame(12600, $order->instructor_net_cents);
        $this->assertSame(1, Coupon::first()->used_count);
    }

    public function test_instructor_coupon_only_applies_to_own_courses(): void
    {
        $owner = $this->instructor();
        $other = $this->instructor();
        $ownCourse = $this->course($owner);
        $otherCourse = $this->course($other);

        Coupon::create([
            'code' => 'MARINA20',
            'instructor_id' => $owner->id,
            'discount_type' => Coupon::TYPE_PERCENT,
            'discount_value' => 20,
        ]);

        // Cupom de outro instrutor não aplica.
        try {
            $this->checkout($this->student(), $otherCourse, 'MARINA20');
            $this->fail('Cupom de outro instrutor deveria ser recusado.');
        } catch (DomainException $e) {
            $this->assertSame('Este cupom não vale para este curso.', $e->getMessage());
        }
        $this->assertSame(0, CourseOrder::count());
        $this->assertSame(0, Coupon::first()->used_count);

        $order = $this->checkout($this->student(), $ownCourse, 'MARINA20');
        $this->assertSame(16000, $order->amount_cents);
    }

    public function test_expired_not_started_inactive_and_unknown_coupons_are_refused(): void
    {
        $course = $this->course($this->instructor());
        Coupon::create(['code' => 'VENCIDO', 'discount_type' => 'percent', 'discount_value' => 10, 'expires_at' => now()->subDay()]);
        Coupon::create(['code' => 'FUTURO', 'discount_type' => 'percent', 'discount_value' => 10, 'starts_at' => now()->addDay()]);
        Coupon::create(['code' => 'DESLIGADO', 'discount_type' => 'percent', 'discount_value' => 10, 'is_active' => false]);

        foreach (['VENCIDO' => 'já venceu', 'FUTURO' => 'ainda não está valendo', 'DESLIGADO' => 'não encontrado ou desativado', 'NAOEXISTE' => 'não encontrado ou desativado'] as $code => $fragment) {
            try {
                $this->checkout($this->student(), $course, $code);
                $this->fail("Cupom {$code} deveria ser recusado.");
            } catch (DomainException $e) {
                $this->assertStringContainsString($fragment, $e->getMessage());
            }
        }
        $this->assertSame(0, CourseOrder::count());
    }

    public function test_total_limit_and_one_use_per_student(): void
    {
        $instructor = $this->instructor();
        $courseA = $this->course($instructor);
        $courseB = $this->course($instructor);
        Coupon::create([
            'code' => 'SOUM',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'max_uses' => 1,
        ]);

        $first = $this->student();
        $this->checkout($first, $courseA, 'SOUM');

        // Limite total atingido pra outro aluno.
        try {
            $this->checkout($this->student(), $courseB, 'SOUM');
            $this->fail('Limite total deveria barrar o segundo uso.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('limite de usos', $e->getMessage());
        }

        // Um uso por aluno mesmo com limite total folgado.
        Coupon::create(['code' => 'UMVEZ', 'discount_type' => 'fixed', 'discount_value' => 3000]);
        $buyer = $this->student();
        $this->checkout($buyer, $courseA, 'UMVEZ');
        try {
            $this->checkout($buyer, $courseB, 'UMVEZ');
            $this->fail('Segundo uso pelo mesmo aluno deveria ser recusado.');
        } catch (DomainException $e) {
            $this->assertSame('Você já usou este cupom.', $e->getMessage());
        }
    }

    public function test_fixed_coupon_never_zeroes_order_and_free_course_rejects_coupon(): void
    {
        $instructor = $this->instructor();
        $cheap = $this->course($instructor, 5000);
        Coupon::create(['code' => 'CINQUENTAO', 'discount_type' => 'fixed', 'discount_value' => 99900]);

        $order = $this->checkout($this->student(), $cheap, 'CINQUENTAO');
        $this->assertSame(Coupon::MIN_FINAL_CENTS, $order->amount_cents);
        $this->assertSame(4900, $order->discount_cents);

        $free = $this->course($instructor, 0);
        try {
            app(\App\Services\CouponService::class)->preview('CINQUENTAO', $this->student(), $free);
            $this->fail('Curso gratuito deveria recusar cupom.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('gratuito', $e->getMessage());
        }
    }

    public function test_pending_order_reuse_and_coupon_swap_moves_reservation(): void
    {
        $course = $this->course($this->instructor(), 20000);
        $couponA = Coupon::create(['code' => 'DEZ', 'discount_type' => 'percent', 'discount_value' => 10]);
        $couponB = Coupon::create(['code' => 'VINTE', 'discount_type' => 'percent', 'discount_value' => 20]);
        $buyer = $this->student();

        $order = $this->checkout($buyer, $course, 'DEZ');
        $this->assertSame(18000, $order->amount_cents);

        // Mesmo cupom de novo: reaproveita pedido e reserva (não conta 2x).
        $again = $this->checkout($buyer, $course, 'DEZ');
        $this->assertSame($order->id, $again->id);
        $this->assertSame(1, $couponA->fresh()->used_count);
        $this->assertSame(1, CourseOrder::count());

        // Trocar de cupom atualiza o mesmo pedido e move a reserva.
        $swapped = $this->checkout($buyer, $course, 'VINTE');
        $this->assertSame($order->id, $swapped->id);
        $this->assertSame(16000, $swapped->amount_cents);
        $this->assertSame('VINTE', $swapped->coupon_code_snapshot);
        $this->assertSame(0, $couponA->fresh()->used_count);
        $this->assertSame(1, $couponB->fresh()->used_count);

        // Remover o cupom volta ao preço cheio e libera a reserva.
        $full = $this->checkout($buyer, $course, null);
        $this->assertSame(20000, $full->amount_cents);
        $this->assertNull($full->coupon_id);
        $this->assertSame(0, $couponB->fresh()->used_count);
    }

    public function test_webhook_approved_is_idempotent_and_rejected_releases_reservation(): void
    {
        $course = $this->course($this->instructor(), 20000);
        $coupon = Coupon::create(['code' => 'DEZ', 'discount_type' => 'percent', 'discount_value' => 10, 'max_uses' => 5]);
        $buyer = $this->student();
        $order = $this->checkout($buyer, $course, 'DEZ');

        $service = app(CourseOrderService::class);
        $payment = [
            'id' => 'pay-123',
            'external_reference' => $order->external_reference,
            'status' => 'approved',
            'transaction_amount' => 180.00,
            'currency_id' => 'BRL',
            'payment_method_id' => 'pix',
        ];
        $service->processPaymentNotification($payment);
        $service->processPaymentNotification($payment); // repetido: nada duplica

        $order->refresh();
        $this->assertSame(CourseOrder::STATUS_PAID, $order->status);
        $this->assertSame(1, $coupon->fresh()->used_count);
        $this->assertDatabaseHas('enrollments', ['user_id' => $buyer->id, 'course_id' => $course->id, 'status' => 'active']);

        // Valor divergente (preço cheio) não aprova pedido com desconto.
        $order2 = $this->checkout($this->student(), $course, 'DEZ');
        $service->processPaymentNotification([
            'id' => 'pay-124',
            'external_reference' => $order2->external_reference,
            'status' => 'approved',
            'transaction_amount' => 200.00,
            'currency_id' => 'BRL',
        ]);
        $this->assertSame(CourseOrder::STATUS_PENDING, $order2->fresh()->status);

        // Recusado libera a reserva uma vez só, mesmo com webhook repetido.
        $rejected = [
            'id' => 'pay-125',
            'external_reference' => $order2->external_reference,
            'status' => 'rejected',
            'transaction_amount' => 180.00,
            'currency_id' => 'BRL',
        ];
        $service->processPaymentNotification($rejected);
        $service->processPaymentNotification($rejected);
        $this->assertSame(CourseOrder::STATUS_FAILED, $order2->fresh()->status);
        $this->assertSame(1, $coupon->fresh()->used_count, 'Só o pedido pago continua contando.');
    }

    public function test_refund_does_not_return_coupon(): void
    {
        $course = $this->course($this->instructor(), 20000);
        $coupon = Coupon::create(['code' => 'DEZ', 'discount_type' => 'percent', 'discount_value' => 10]);
        $buyer = $this->student();
        $order = $this->checkout($buyer, $course, 'DEZ');

        $service = app(CourseOrderService::class);
        $service->processPaymentNotification([
            'id' => 'pay-200',
            'external_reference' => $order->external_reference,
            'status' => 'approved',
            'transaction_amount' => 180.00,
            'currency_id' => 'BRL',
            'payment_method_id' => 'pix',
        ]);

        Http::fake(['api.mercadopago.com/*' => Http::response(['id' => 'refund-1'], 201)]);
        config(['services.mercadopago.access_token' => 'test-token']);
        $service->requestRefund($buyer, $order->fresh());

        $this->assertSame(CourseOrder::STATUS_REFUNDED, $order->fresh()->status);
        $this->assertSame(1, $coupon->fresh()->used_count, 'Reembolso não devolve o cupom (anti-abuso).');
    }

    public function test_coupon_preview_on_course_page_and_checkout_via_http(): void
    {
        $course = $this->course($this->instructor(), 20000);
        Coupon::create(['code' => 'DEZ', 'discount_type' => 'percent', 'discount_value' => 10]);
        $buyer = $this->student();

        $this->actingAs($buyer)
            ->get(route('courses.public.show', $course->slug).'?cupom=DEZ')
            ->assertOk()
            ->assertSee('Cupom DEZ aplicado')
            ->assertSee('R$ 180,00');

        $this->actingAs($buyer)
            ->get(route('courses.public.show', $course->slug).'?cupom=ERRADO')
            ->assertOk()
            ->assertSee('Cupom não encontrado ou desativado.');

        $this->fakePreference();
        $this->actingAs($buyer)
            ->post(route('courses.checkout', $course->slug), ['coupon_code' => 'DEZ'])
            ->assertRedirect('https://mercadopago.exemplo/checkout/pref');
        $this->assertSame(18000, CourseOrder::first()->amount_cents);
    }

    public function test_admin_creates_platform_coupon_and_instructor_only_own(): void
    {
        $admin = User::create([
            'name' => 'Admin Alvora',
            'email' => 'admin'.uniqid().'@alvora.test',
            'password' => bcrypt('password'),
            'company_id' => null,
            'role' => UserRole::ADMIN_ALVORA,
            'is_active' => true,
        ]);
        $instructor = $this->instructor();
        $other = $this->instructor();

        Livewire::actingAs($admin)->test(CouponManager::class)
            ->set('code', 'plataforma15')
            ->set('discount_type', 'percent')
            ->set('discount_value', '15')
            ->call('createCoupon')
            ->assertHasNoErrors();
        $platform = Coupon::where('code', 'PLATAFORMA15')->firstOrFail();
        $this->assertNull($platform->instructor_id);

        Livewire::actingAs($instructor)->test(InstructorCoupons::class)
            ->set('code', 'MINHA10')
            ->set('discount_type', 'fixed')
            ->set('discount_value', '30,00')
            ->call('createCoupon')
            ->assertHasNoErrors();
        $own = Coupon::where('code', 'MINHA10')->firstOrFail();
        $this->assertSame($instructor->id, $own->instructor_id);
        $this->assertSame(3000, $own->discount_value);

        // Instrutor não alterna cupom da plataforma nem de outro instrutor.
        Livewire::actingAs($other)->test(InstructorCoupons::class)
            ->assertDontSee('MINHA10');
        // firstOrFail escopado: cupom alheio responde 404 e nada muda.
        Livewire::actingAs($other)->test(InstructorCoupons::class)
            ->call('toggleCoupon', $own->id)
            ->assertStatus(404);
        $this->assertTrue($own->fresh()->is_active);

        // Percentual fora de 1–90 é recusado.
        Livewire::actingAs($admin)->test(CouponManager::class)
            ->set('code', 'QUASEGRATIS')
            ->set('discount_type', 'percent')
            ->set('discount_value', '95')
            ->call('createCoupon')
            ->assertHasErrors(['discount_value']);
        $this->assertDatabaseMissing('coupons', ['code' => 'QUASEGRATIS']);
    }
}

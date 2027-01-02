<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseOrder;
use App\Models\Enrollment;
use App\Models\InstructorPayoutProfile;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Ciclo de vida da compra B2C: pedido → checkout → webhook → matrícula.
 * A matrícula só nasce com pagamento aprovado e valor conferido; reembolso
 * e chargeback revogam o acesso. Tudo idempotente por external_reference e
 * mp_payment_id.
 */
class CourseOrderService
{
    public function __construct(
        protected MercadoPagoService $mercadoPago,
        protected CouponService $coupons = new CouponService,
    ) {}

    public function assertSellable(Course $course): void
    {
        if (! $course->isSellable()) {
            throw new DomainException('Este curso não está disponível para compra.');
        }
    }

    public function activeEnrollment(User $buyer, Course $course): ?Enrollment
    {
        return Enrollment::withoutGlobalScopes()
            ->where('user_id', $buyer->id)
            ->where('course_id', $course->id)
            ->first()
            ?->hasActiveAccess()
                ? Enrollment::withoutGlobalScopes()
                    ->where('user_id', $buyer->id)
                    ->where('course_id', $course->id)
                    ->first()
                : null;
    }

    /** Matrícula direta de curso gratuito, vitalícia. */
    public function enrollFree(User $buyer, Course $course): Enrollment
    {
        $this->assertSellable($course);

        if (! $course->isFree()) {
            throw new DomainException('Este curso é pago e precisa passar pelo checkout.');
        }

        return DB::transaction(function () use ($buyer, $course) {
            $enrollment = Enrollment::withoutGlobalScopes()
                ->where('user_id', $buyer->id)
                ->where('course_id', $course->id)
                ->lockForUpdate()
                ->first();

            if ($enrollment) {
                if (! $enrollment->hasActiveAccess()) {
                    $enrollment->update([
                        'company_id' => null,
                        'status' => 'active',
                        'source' => 'free',
                        'expires_at' => null,
                        'enrolled_at' => now(),
                    ]);
                }

                return $enrollment->fresh();
            }

            try {
                return Enrollment::create([
                    'company_id' => null,
                    'user_id' => $buyer->id,
                    'course_id' => $course->id,
                    'status' => 'active',
                    'progress_percent' => 0,
                    'enrolled_at' => now(),
                    'expires_at' => null,
                    'source' => 'free',
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                // Fase 13: clique duplo simultâneo — a unique
                // enrollments(user_id, course_id) escolhe o vencedor e o
                // perdedor recebe a matrícula dele, sem exceção pro aluno.
                if (! $this->isUniqueViolation($e)) {
                    throw $e;
                }

                return Enrollment::withoutGlobalScopes()
                    ->where('user_id', $buyer->id)
                    ->where('course_id', $course->id)
                    ->firstOrFail();
            }
        }, 3);
    }

    /**
     * Cria (ou reaproveita/atualiza) o pedido pendente e devolve a URL do
     * checkout. Com cupom (Onda 1): desconto e snapshot no pedido, comissão
     * sobre o valor efetivamente pago e reserva atômica do uso — pedido
     * pendente com cupom diferente é atualizado, nunca duplicado.
     *
     * @return array{order: CourseOrder, checkout_url: string}
     */
    public function startCheckout(User $buyer, Course $course, ?string $couponCode = null): array
    {
        $this->assertSellable($course);

        if ($course->isFree()) {
            throw new DomainException('Curso gratuito não passa por checkout.');
        }

        if ((int) $buyer->id === (int) $course->instructor_id) {
            throw new DomainException('Você é o instrutor deste curso.');
        }

        if ($this->activeEnrollment($buyer, $course)) {
            throw new DomainException('Você já tem acesso a este curso.');
        }

        $payoutReady = InstructorPayoutProfile::where('user_id', $course->instructor_id)
            ->where('status', 'active')
            ->exists();

        if (! $payoutReady) {
            throw new DomainException('Este curso ainda não está liberado para venda: o instrutor precisa configurar o recebimento.');
        }

        $couponCode = $couponCode !== null && trim($couponCode) !== '' ? trim($couponCode) : null;

        $order = DB::transaction(function () use ($buyer, $course, $couponCode) {
            $pending = CourseOrder::where('buyer_id', $buyer->id)
                ->where('course_id', $course->id)
                ->where('status', CourseOrder::STATUS_PENDING)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            // Valida o cupom já sabendo qual pedido pendente pode ser
            // atualizado (o uso dele não conta contra o próprio aluno).
            $preview = $couponCode
                ? $this->coupons->preview($couponCode, $buyer, $course, $pending?->id)
                : null;

            $price = (int) $course->price_cents;
            $discount = $preview['discount_cents'] ?? 0;
            $amount = $price - $discount;
            $coupon = $preview['coupon'] ?? null;

            $commissionBps = (int) ($course->commission_rate_bps
                ?? $course->instructor?->instructorProfile?->commission_rate_bps
                ?? 3000);
            // Comissão sobre o valor efetivamente pago (com desconto).
            $commission = (int) round($amount * $commissionBps / 10000);

            $attributes = [
                'amount_cents' => $amount,
                'commission_rate_bps' => $commissionBps,
                'commission_cents' => $commission,
                'instructor_net_cents' => $amount - $commission,
                'coupon_id' => $coupon?->id,
                'coupon_code_snapshot' => $coupon?->code,
                'discount_cents' => $discount,
                'original_amount_cents' => $price,
            ];

            if ($pending) {
                $sameCoupon = (int) ($pending->coupon_id ?? 0) === (int) ($coupon?->id ?? 0);

                if ($sameCoupon && (int) $pending->amount_cents === $amount) {
                    return $pending; // reaproveita: mesma reserva, mesmo checkout
                }

                // Troca de cupom/preço no pedido pendente: libera a reserva
                // antiga e reserva a nova, tudo na mesma transação.
                if (! $sameCoupon) {
                    if ($coupon && ! $this->coupons->reserve($coupon)) {
                        throw new DomainException('Este cupom atingiu o limite de usos.');
                    }
                    $this->coupons->release($pending->coupon_id);
                }

                $pending->update($attributes);

                return $pending->fresh();
            }

            if ($coupon && ! $this->coupons->reserve($coupon)) {
                throw new DomainException('Este cupom atingiu o limite de usos.');
            }

            try {
                return CourseOrder::create(array_merge($attributes, [
                    'buyer_id' => $buyer->id,
                    'course_id' => $course->id,
                    'instructor_id' => $course->instructor_id,
                    'status' => CourseOrder::STATUS_PENDING,
                    'currency' => $course->currency ?: 'BRL',
                    'external_reference' => 'course_order_'.Str::uuid(),
                    'payout_status' => CourseOrder::PAYOUT_PENDING,
                ]));
            } catch (\Illuminate\Database\QueryException $e) {
                // Fase 13: checkout duplo simultâneo — a unique em
                // pending_key garante um só pedido pendente; o perdedor
                // reaproveita o pedido do vencedor (mesmo checkout) e
                // devolve a reserva de cupom que tinha feito.
                if (! $this->isUniqueViolation($e)) {
                    throw $e;
                }

                $this->coupons->release($coupon?->id);

                return CourseOrder::where('pending_key', $buyer->id.':'.$course->id)
                    ->firstOrFail();
            }
        }, 3);

        $preference = $this->mercadoPago->createCourseCheckoutPreference($order, $course, $buyer);

        $order->update(['mp_preference_id' => $preference['id'] ?? null]);

        $checkoutUrl = $preference['init_point'] ?? $preference['sandbox_init_point'] ?? null;

        if (! $checkoutUrl) {
            throw new DomainException('O Mercado Pago não devolveu a URL de pagamento. Tente novamente.');
        }

        return ['order' => $order->fresh(), 'checkout_url' => $checkoutUrl];
    }

    /**
     * Processa a notificação de pagamento de um pedido de curso.
     * Retorna true se o pagamento pertencia a um pedido de curso.
     */
    public function processPaymentNotification(array $paymentData): bool
    {
        $externalReference = (string) ($paymentData['external_reference'] ?? '');
        $paymentId = (string) ($paymentData['id'] ?? '');

        $order = null;
        if (str_starts_with($externalReference, 'course_order_')) {
            $order = CourseOrder::where('external_reference', $externalReference)->first();
        }
        if (! $order && $paymentId !== '') {
            $order = CourseOrder::where('mp_payment_id', $paymentId)->first();
        }
        if (! $order) {
            return false;
        }

        $status = (string) ($paymentData['status'] ?? 'pending');
        $paidCents = (int) round(((float) ($paymentData['transaction_amount'] ?? 0)) * 100);
        $currency = (string) ($paymentData['currency_id'] ?? 'BRL');

        DB::transaction(function () use ($order, $status, $paidCents, $currency, $paymentId, $paymentData) {
            $order = CourseOrder::whereKey($order->id)->lockForUpdate()->first();

            if ($status === 'approved') {
                if ($order->isPaid()) {
                    return; // idempotente: webhook repetido não duplica nada
                }

                if ($paidCents !== (int) $order->amount_cents || strtoupper($currency) !== strtoupper($order->currency)) {
                    Log::warning('Course order amount mismatch', [
                        'order_id' => $order->id,
                        'expected_cents' => $order->amount_cents,
                        'paid_cents' => $paidCents,
                        'currency' => $currency,
                    ]);

                    return;
                }

                $enrollment = Enrollment::withoutGlobalScopes()
                    ->where('user_id', $order->buyer_id)
                    ->where('course_id', $order->course_id)
                    ->lockForUpdate()
                    ->first();

                if ($enrollment) {
                    $enrollment->update([
                        'company_id' => null,
                        'status' => $enrollment->status === 'completed' ? 'completed' : 'active',
                        'source' => 'purchase',
                        'course_order_id' => $order->id,
                        'expires_at' => null,
                        'enrolled_at' => $enrollment->enrolled_at ?? now(),
                    ]);
                } else {
                    $enrollment = Enrollment::create([
                        'company_id' => null,
                        'user_id' => $order->buyer_id,
                        'course_id' => $order->course_id,
                        'status' => 'active',
                        'progress_percent' => 0,
                        'enrolled_at' => now(),
                        'expires_at' => null,
                        'source' => 'purchase',
                        'course_order_id' => $order->id,
                    ]);
                }

                $order->update([
                    'status' => CourseOrder::STATUS_PAID,
                    'mp_payment_id' => $paymentId ?: $order->mp_payment_id,
                    'payment_method' => $paymentData['payment_method_id'] ?? $order->payment_method,
                    'paid_at' => now(),
                    'enrollment_id' => $enrollment->id,
                    'payout_status' => CourseOrder::PAYOUT_PENDING,
                ]);

                return;
            }

            if (in_array($status, ['refunded', 'charged_back'], true)) {
                $this->revokeOrderAccess($order, $paymentId);

                return;
            }

            if (in_array($status, ['rejected', 'cancelled'], true) && ! $order->isPaid()) {
                // Onda 1: pagamento que não aconteceu libera a reserva do
                // cupom — só na transição (webhook repetido não libera 2x).
                if ($order->status === CourseOrder::STATUS_PENDING) {
                    $this->coupons->release($order->coupon_id);
                }

                $order->update([
                    'status' => $status === 'cancelled'
                        ? CourseOrder::STATUS_CANCELLED
                        : CourseOrder::STATUS_FAILED,
                    'mp_payment_id' => $paymentId ?: $order->mp_payment_id,
                    'payment_method' => $paymentData['payment_method_id'] ?? $order->payment_method,
                ]);
            }
            // pending/in_process: pedido continua pendente, sem matrícula.
        }, 3);

        return true;
    }

    /** Reembolso solicitado pelo aluno dentro da janela de 7 dias. */
    public function requestRefund(User $buyer, CourseOrder $order): CourseOrder
    {
        if ((int) $order->buyer_id !== (int) $buyer->id) {
            throw new DomainException('Pedido não encontrado.');
        }

        if (! $order->isPaid() || ! $order->mp_payment_id) {
            throw new DomainException('Este pedido não tem pagamento confirmado para reembolsar.');
        }

        if (! $order->isWithinRefundWindow()) {
            throw new DomainException('O prazo de reembolso de 7 dias já passou.');
        }

        // Fase 13: trava a linha ANTES de chamar o provedor. Clique duplo
        // simultâneo espera na trava e, ao entrar, encontra o pedido já
        // reembolsado — uma só chamada de reembolso sai daqui. Se o
        // provedor falhar, a transação volta e nada muda localmente.
        return DB::transaction(function () use ($order) {
            $locked = CourseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === CourseOrder::STATUS_REFUNDED) {
                return $locked;
            }

            if (! $locked->isPaid() || ! $locked->mp_payment_id) {
                throw new DomainException('Este pedido não tem pagamento confirmado para reembolsar.');
            }

            $this->mercadoPago->refundPayment($locked->mp_payment_id);
            $this->revokeOrderAccess($locked, (string) $locked->mp_payment_id);

            return $locked->fresh();
        }, 3);
    }

    /**
     * Baixa manual de repasse (Pix ao instrutor), atômica: o update
     * condicional só acerta quem ainda está pendente. Clique duplo ou dois
     * admins — a primeira baixa vale, a segunda não sobrescreve referência
     * nem data. Retorna true se esta chamada registrou a baixa.
     */
    public function markPayoutPaid(int $orderId, string $reference): bool
    {
        $affected = CourseOrder::whereKey($orderId)
            ->where('status', CourseOrder::STATUS_PAID)
            ->where('payout_status', CourseOrder::PAYOUT_PENDING)
            ->update([
                'payout_status' => CourseOrder::PAYOUT_PAID,
                'payout_paid_at' => now(),
                'payout_reference' => trim($reference),
                'updated_at' => now(),
            ]);

        return $affected === 1;
    }

    protected function isUniqueViolation(\Illuminate\Database\QueryException $e): bool
    {
        return in_array((string) $e->getCode(), ['23000', '23505'], true)
            || str_contains($e->getMessage(), 'UNIQUE constraint failed')
            || str_contains($e->getMessage(), 'Duplicate entry');
    }

    protected function revokeOrderAccess(CourseOrder $order, string $paymentId): void
    {
        if ($order->status === CourseOrder::STATUS_REFUNDED) {
            return;
        }

        $order->update([
            'status' => CourseOrder::STATUS_REFUNDED,
            'mp_payment_id' => $paymentId ?: $order->mp_payment_id,
            'refunded_at' => now(),
            'payout_status' => $order->payout_status === CourseOrder::PAYOUT_PAID
                ? CourseOrder::PAYOUT_PAID
                : CourseOrder::PAYOUT_NOT_APPLICABLE,
        ]);

        if ($order->enrollment_id) {
            Enrollment::withoutGlobalScopes()
                ->whereKey($order->enrollment_id)
                ->update(['status' => 'refunded']);
        }

        // Fase 11: reembolso/chargeback revoga o certificado daquela compra.
        app(CertificateService::class)->revokeForOrder($order);
    }
}

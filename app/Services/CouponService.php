<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Course;
use App\Models\CourseOrder;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Cupom de desconto (Onda 1 pós-roadmap).
 *
 * Regras: plataforma vale em qualquer curso independente; instrutor só nos
 * cursos dele; janela de validade; limite total de usos; um uso por aluno.
 * O uso é RESERVADO na criação do pedido com incremento condicional atômico
 * (padrão Fase 13) — checkout simultâneo não fura o limite. Pagamento
 * recusado/cancelado libera a reserva; reembolso não devolve o cupom.
 */
class CouponService
{
    /**
     * Valida o cupom pra este aluno/curso SEM reservar (prévia do checkout
     * e primeira checagem). A reserva de verdade é o reserve().
     *
     * @return array{coupon: Coupon, discount_cents: int, final_cents: int}
     */
    public function preview(string $code, User $buyer, Course $course, ?int $excludeOrderId = null): array
    {
        $coupon = $this->resolve($code, $buyer, $course, $excludeOrderId);

        $price = (int) $course->price_cents;
        $discount = $coupon->discountFor($price);

        if ($discount <= 0) {
            throw new DomainException('Este cupom não gera desconto neste curso.');
        }

        return [
            'coupon' => $coupon,
            'discount_cents' => $discount,
            'final_cents' => $price - $discount,
        ];
    }

    /**
     * Reserva um uso do cupom atomicamente. Retorna false se o limite total
     * já foi atingido (corrida perdida) — quem chama decide a mensagem.
     * Deve rodar dentro da transação que cria/atualiza o pedido.
     */
    public function reserve(Coupon $coupon): bool
    {
        $affected = Coupon::whereKey($coupon->id)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'))
            ->update([
                'used_count' => DB::raw('used_count + 1'),
                'updated_at' => now(),
            ]);

        if ($affected === 1) {
            $coupon->used_count++;
        }

        return $affected === 1;
    }

    /** Libera uma reserva (pedido recusado/cancelado ou troca de cupom). */
    public function release(?int $couponId): void
    {
        if (! $couponId) {
            return;
        }

        Coupon::whereKey($couponId)
            ->where('used_count', '>', 0)
            ->update([
                'used_count' => DB::raw('used_count - 1'),
                'updated_at' => now(),
            ]);
    }

    protected function resolve(string $code, User $buyer, Course $course, ?int $excludeOrderId = null): Coupon
    {
        $normalized = Coupon::normalizeCode($code);

        if ($normalized === '') {
            throw new DomainException('Informe o código do cupom.');
        }

        if ($course->isFree()) {
            throw new DomainException('Este curso é gratuito, não precisa de cupom.');
        }

        $coupon = Coupon::where('code', $normalized)->first();

        if (! $coupon || ! $coupon->is_active) {
            throw new DomainException('Cupom não encontrado ou desativado.');
        }

        if ($coupon->starts_at && $coupon->starts_at->isFuture()) {
            throw new DomainException('Este cupom ainda não está valendo.');
        }

        if ($coupon->expires_at && $coupon->expires_at->isPast()) {
            throw new DomainException('Este cupom já venceu.');
        }

        if (! $coupon->isPlatform() && (int) $coupon->instructor_id !== (int) $course->instructor_id) {
            throw new DomainException('Este cupom não vale para este curso.');
        }

        // O pedido pendente sendo atualizado já segura a reserva dele:
        // reaproveitar o mesmo cupom não bate no limite que ele mesmo ocupa.
        $ownReservation = $excludeOrderId
            && CourseOrder::whereKey($excludeOrderId)->where('coupon_id', $coupon->id)->exists();

        if (! $ownReservation && ! $coupon->hasUsesLeft()) {
            throw new DomainException('Este cupom atingiu o limite de usos.');
        }

        // Um uso por aluno: pedido pago ou pendente com este cupom já conta
        // (exceto o próprio pedido pendente sendo atualizado).
        $alreadyUsed = CourseOrder::where('buyer_id', $buyer->id)
            ->where('coupon_id', $coupon->id)
            ->whereIn('status', [CourseOrder::STATUS_PAID, CourseOrder::STATUS_PENDING])
            ->when($excludeOrderId, fn ($q) => $q->whereKeyNot($excludeOrderId))
            ->exists();

        if ($alreadyUsed) {
            throw new DomainException('Você já usou este cupom.');
        }

        return $coupon;
    }
}

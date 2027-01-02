<?php

namespace App\Livewire\Concerns;

use App\Models\Coupon;
use Illuminate\Validation\Rule;

/**
 * Formulário de cupom compartilhado entre admin (plataforma) e instrutor
 * (só os dele). Quem usa define couponOwnerId() e couponQuery().
 */
trait ManagesCoupons
{
    public string $code = '';
    public string $discount_type = Coupon::TYPE_PERCENT;
    public string $discount_value = '';
    public string $starts_at = '';
    public string $expires_at = '';
    public string $max_uses = '';
    public ?string $feedback = null;

    abstract protected function couponOwnerId(): ?int;

    abstract protected function couponQuery();

    public function createCoupon(): void
    {
        $this->feedback = null;
        $this->code = Coupon::normalizeCode($this->code);
        // Valor fixo aceita vírgula brasileira (30,00) e ponto de milhar.
        $this->discount_value = str_replace(',', '.', str_replace('.', '', trim($this->discount_value)));

        $validated = $this->validate([
            'code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('coupons', 'code')],
            'discount_type' => ['required', Rule::in([Coupon::TYPE_PERCENT, Coupon::TYPE_FIXED])],
            'discount_value' => ['required', 'numeric', 'gt:0'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:starts_at'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
        ], [
            'code.required' => 'Informe o código do cupom.',
            'code.regex' => 'Use só letras, números, hífen e underline, sem espaços.',
            'code.unique' => 'Já existe um cupom com este código.',
            'discount_value.required' => 'Informe o valor do desconto.',
            'discount_value.gt' => 'O desconto precisa ser maior que zero.',
            'expires_at.after' => 'A validade precisa terminar depois do início.',
            'max_uses.min' => 'O limite de usos precisa ser pelo menos 1.',
        ]);

        if ($this->discount_type === Coupon::TYPE_PERCENT) {
            $value = (int) round((float) $validated['discount_value']);
            if ($value < 1 || $value > 90) {
                $this->addError('discount_value', 'Desconto percentual vai de 1% a 90%.');

                return;
            }
        } else {
            // Fixo: o formulário recebe em reais, o banco guarda centavos.
            $value = (int) round(((float) $validated['discount_value']) * 100);
            if ($value < 100) {
                $this->addError('discount_value', 'Desconto fixo mínimo é R$ 1,00.');

                return;
            }
        }

        Coupon::create([
            'code' => $validated['code'],
            'instructor_id' => $this->couponOwnerId(),
            'discount_type' => $validated['discount_type'],
            'discount_value' => $value,
            'starts_at' => $validated['starts_at'] ?: null,
            'expires_at' => $validated['expires_at'] ?: null,
            'max_uses' => $validated['max_uses'] ?: null,
            'is_active' => true,
        ]);

        $this->reset(['code', 'discount_value', 'starts_at', 'expires_at', 'max_uses']);
        $this->discount_type = Coupon::TYPE_PERCENT;
        $this->feedback = 'Cupom criado e já valendo no checkout.';
    }

    public function toggleCoupon(int $couponId): void
    {
        $coupon = $this->couponQuery()->whereKey($couponId)->firstOrFail();
        $coupon->update(['is_active' => ! $coupon->is_active]);
        $this->feedback = $coupon->is_active
            ? "Cupom {$coupon->code} reativado."
            : "Cupom {$coupon->code} desativado. Pedidos já criados não mudam.";
    }
}

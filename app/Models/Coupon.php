<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cupom de desconto (Onda 1 pós-roadmap).
 * Plataforma: instructor_id nulo, vale em qualquer curso independente.
 * Instrutor: só vale nos cursos dele. Regras de aplicação e reserva
 * atômica de uso ficam no CouponService.
 */
class Coupon extends Model
{
    use HasFactory;

    public const TYPE_PERCENT = 'percent';
    public const TYPE_FIXED = 'fixed';

    /** Pedido com cupom nunca zera: sobra pelo menos R$ 1,00 pra pagar. */
    public const MIN_FINAL_CENTS = 100;

    protected $fillable = [
        'code', 'instructor_id', 'discount_type', 'discount_value',
        'starts_at', 'expires_at', 'max_uses', 'used_count', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Coupon $coupon) {
            $coupon->code = self::normalizeCode((string) $coupon->code);
        });
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($code)));
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(CourseOrder::class);
    }

    public function isPlatform(): bool
    {
        return $this->instructor_id === null;
    }

    public function isWithinWindow(): bool
    {
        $now = now();

        return (! $this->starts_at || $this->starts_at->lte($now))
            && (! $this->expires_at || $this->expires_at->gte($now));
    }

    public function hasUsesLeft(): bool
    {
        return $this->max_uses === null || $this->used_count < $this->max_uses;
    }

    /** Desconto em centavos sobre um preço, com o teto do mínimo pagável. */
    public function discountFor(int $priceCents): int
    {
        $discount = $this->discount_type === self::TYPE_PERCENT
            ? (int) round($priceCents * $this->discount_value / 100)
            : (int) $this->discount_value;

        return max(0, min($discount, $priceCents - self::MIN_FINAL_CENTS));
    }

    public function describe(): string
    {
        return $this->discount_type === self::TYPE_PERCENT
            ? $this->discount_value.'% de desconto'
            : CourseOrder::formatCents((int) $this->discount_value).' de desconto';
    }
}

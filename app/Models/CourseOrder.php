<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseOrder extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REFUNDED = 'refunded';

    public const PAYOUT_PENDING = 'pending';
    public const PAYOUT_PAID = 'paid';
    public const PAYOUT_NOT_APPLICABLE = 'not_applicable';

    public const REFUND_WINDOW_DAYS = 7;

    protected $fillable = [
        'buyer_id', 'course_id', 'instructor_id', 'enrollment_id', 'status',
        'amount_cents', 'commission_rate_bps', 'commission_cents',
        'instructor_net_cents', 'currency', 'payment_provider',
        'mp_preference_id', 'mp_payment_id', 'payment_method',
        'external_reference', 'paid_at', 'refunded_at', 'payout_status',
        'payout_paid_at', 'payout_reference', 'metadata', 'pending_key',
        'coupon_id', 'coupon_code_snapshot', 'discount_cents',
        'original_amount_cents',
    ];

    /**
     * Fase 13 — `pending_key` é a trava de unicidade do pedido pendente:
     * "buyer:course" enquanto pendente, nulo em qualquer outro estado.
     * Mantida aqui pra nenhum caminho de escrita esquecer de limpar.
     */
    protected static function booted(): void
    {
        static::saving(function (CourseOrder $order) {
            $order->pending_key = $order->status === self::STATUS_PENDING
                ? $order->buyer_id.':'.$order->course_id
                : null;
        });
    }

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'commission_rate_bps' => 'integer',
            'commission_cents' => 'integer',
            'instructor_net_cents' => 'integer',
            'discount_cents' => 'integer',
            'original_amount_cents' => 'integer',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
            'payout_paid_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class)
            ->withoutGlobalScopes();
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class)->withoutGlobalScopes();
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isWithinRefundWindow(): bool
    {
        return $this->isPaid()
            && $this->paid_at
            && $this->paid_at->copy()->addDays(self::REFUND_WINDOW_DAYS)->isFuture();
    }

    public static function formatCents(int $cents): string
    {
        return 'R$ '.number_format($cents / 100, 2, ',', '.');
    }
}

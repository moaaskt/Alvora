<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiIntervention extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'company_id',
        'user_id',
        'enrollment_id',
        'instructor_id',
        'context_type',
        'dedupe_key',
        'kind',
        'sender_id',
        'risk_score_id',
        'recommended_lesson_id',
        'message',
        'status',
        'read_at',
        'delivered_at',
        'email_sent_at',
        'returned_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
        'delivered_at' => 'datetime',
        'email_sent_at' => 'datetime',
        'returned_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function riskScore(): BelongsTo
    {
        return $this->belongsTo(RiskScore::class);
    }

    public function recommendedLesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class, 'recommended_lesson_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class)->withoutGlobalScopes();
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function markAsRead(): void
    {
        if ($this->read_at) {
            return;
        }
        $this->update([
            'status' => 'viewed',
            'read_at' => now(),
            'delivered_at' => $this->delivered_at ?? now(),
        ]);
    }
}

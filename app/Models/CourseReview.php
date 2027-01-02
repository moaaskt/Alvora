<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Avaliação de curso pelo aluno (Onda 1 pós-roadmap).
 * Uma por matrícula; só matrícula com acesso ativo avalia (regra no
 * CourseReviewService). Moderação do admin oculta sem apagar.
 */
class CourseReview extends Model
{
    use HasFactory;

    protected $fillable = [
        'enrollment_id', 'course_id', 'user_id', 'rating', 'comment',
        'is_hidden', 'hidden_by_id', 'hidden_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_hidden' => 'boolean',
            'hidden_at' => 'datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class)->withoutGlobalScopes();
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class)->withoutGlobalScopes();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hiddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hidden_by_id');
    }

    /** Só o que o público pode ver (entra na média/contagem). */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_hidden', false);
    }
}

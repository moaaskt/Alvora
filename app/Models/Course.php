<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Course extends Model
{
    use HasFactory, BelongsToTenant;

    public const OWNERSHIP_CORPORATE = 'corporate';
    public const OWNERSHIP_INDEPENDENT = 'independent';
    public const REVIEW_NOT_REQUIRED = 'not_required';
    public const REVIEW_PENDING = 'pending';
    public const REVIEW_APPROVED = 'approved';
    public const REVIEW_REJECTED = 'rejected';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'instructor_id',
        'category_id',
        'title',
        'slug',
        'description',
        'thumbnail',
        'status',
        'ownership_type',
        'price_cents',
        'currency',
        'commission_rate_bps',
        'review_status',
        'reviewed_by_id',
        'reviewed_at',
        'review_notes',
        'certificate_enabled',
        'certificate_template_id',
        'certificate_workload_minutes',
        'certificate_issuer_name',
    ];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'commission_rate_bps' => 'integer',
            'reviewed_at' => 'datetime',
            'certificate_enabled' => 'boolean',
            'certificate_workload_minutes' => 'integer',
        ];
    }

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'thumbnail_url',
    ];

    /**
     * Boot model events for automatic slug generation if not provided.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope(new \App\Models\Scopes\CourseAccessScope);

        static::creating(function (Course $course) {
            if (empty($course->ownership_type)) {
                $course->ownership_type = empty($course->company_id)
                    ? self::OWNERSHIP_INDEPENDENT
                    : self::OWNERSHIP_CORPORATE;
            }

            if (empty($course->review_status)) {
                $course->review_status = $course->isIndependent()
                    ? self::REVIEW_PENDING
                    : self::REVIEW_NOT_REQUIRED;
            }

            if (empty($course->slug) && !empty($course->title)) {
                $baseSlug = Str::slug($course->title);
                $course->slug = static::generateUniqueSlug($baseSlug, $course->company_id);
            }
        });

        static::deleting(function (Course $course) {
            $verifyAndLock = function () use ($course) {
                $locked = Course::withoutGlobalScopes()->where('id', $course->id)->lockForUpdate()->first();
                if ($locked && $locked->certificates()->exists()) {
                    throw new \DomainException("Não é possível excluir o curso '{$locked->title}' pois ele possui certificados emitidos.");
                }
            };

            if (\Illuminate\Support\Facades\DB::transactionLevel() > 0) {
                $verifyAndLock();
            } else {
                \Illuminate\Support\Facades\DB::transaction($verifyAndLock);
            }
        });
    }

    /**
     * Generate unique slug scoped to tenant.
     */
    public static function generateUniqueSlug(string $baseSlug, ?int $companyId = null): string
    {
        $slug = $baseSlug;
        $counter = 1;

        while (static::withoutGlobalScopes()
            ->where('slug', $slug)
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId), fn ($q) => $q->whereNull('company_id'))
            ->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    /**
     * Execute a query callback inside the server-authorized public demo showcase context.
     */
    public static function runAsPublicShowcase(callable $callback): mixed
    {
        return \App\Models\Scopes\CourseAccessScope::runAsPublicShowcase($callback);
    }

    public function isIndependent(): bool
    {
        return $this->ownership_type === self::OWNERSHIP_INDEPENDENT || empty($this->company_id);
    }

    public function isCorporate(): bool
    {
        return !$this->isIndependent();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    /** Curso independente à venda no catálogo público. */
    public function isSellable(): bool
    {
        return $this->isIndependent()
            && $this->status === 'published'
            && $this->review_status === self::REVIEW_APPROVED;
    }

    public function isFree(): bool
    {
        return (int) $this->price_cents === 0;
    }

    public function orders(): HasMany
    {
        return $this->hasMany(CourseOrder::class);
    }

    /** Avaliações dos alunos (Onda 1); pública é só a visível. */
    public function reviews(): HasMany
    {
        return $this->hasMany(CourseReview::class);
    }

    public function visibleReviews(): HasMany
    {
        return $this->hasMany(CourseReview::class)->where('is_hidden', false);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(CourseFavorite::class);
    }

    /**
     * Média/contagem reais das avaliações visíveis.
     * Sem avaliação: average null — a tela não mostra estrela nenhuma.
     * Usa os agregados eager-loaded (visible_reviews_avg_rating /
     * visible_reviews_count) quando presentes, senão consulta.
     *
     * @return array{average: ?float, count: int}
     */
    public function ratingSummary(): array
    {
        if (array_key_exists('visible_reviews_count', $this->attributes)) {
            $count = (int) $this->attributes['visible_reviews_count'];
            $avg = $this->attributes['visible_reviews_avg_rating'] ?? null;
        } else {
            $count = $this->visibleReviews()->count();
            $avg = $count > 0 ? $this->visibleReviews()->avg('rating') : null;
        }

        return [
            'average' => $count > 0 && $avg !== null ? round((float) $avg, 1) : null,
            'count' => $count,
        ];
    }

    public function formattedPrice(): string
    {
        if ((int) $this->price_cents === 0) {
            return 'Gratuito';
        }

        return 'R$ '.number_format($this->price_cents / 100, 2, ',', '.');
    }

    /**
     * Categoria vinculada ao curso.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * Course instructor.
     */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    /**
     * Modules of the course.
     */
    public function modules(): HasMany
    {
        return $this->hasMany(Module::class)->orderBy('order');
    }

    /**
     * Lessons belonging to this course through modules.
     */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    /**
     * Enrollments of this course.
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * Quizzes of this course.
     */
    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class);
    }

    /**
     * Certificates issued for this course.
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function certificateTemplate(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'certificate_template_id')
            ->withoutGlobalScopes();
    }

    /** Carga horária do certificado: configurada ou soma das aulas. */
    public function certificateWorkloadMinutes(): int
    {
        return (int) ($this->certificate_workload_minutes
            ?: $this->lessons()->sum('duration_minutes'));
    }

    /**
     * Check if course is published.
     */
    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    /**
     * Check if course is draft.
     */
    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /**
     * Check if course is archived.
     */
    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }

    /**
     * Get the resolved thumbnail URL.
     * Supports external URLs, absolute paths, and storage-relative paths.
     */
    public function getThumbnailUrlAttribute(): ?string
    {
        if (empty($this->thumbnail)) {
            return null;
        }

        if (str_starts_with($this->thumbnail, 'http://') || 
            str_starts_with($this->thumbnail, 'https://') || 
            str_starts_with($this->thumbnail, '//') || 
            str_starts_with($this->thumbnail, '/')) {
            return $this->thumbnail;
        }

        return asset('storage/' . $this->thumbnail);
    }
}

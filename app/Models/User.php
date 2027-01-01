<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'avatar',
        'bio',
        'job_title',
        'department',
        'linkedin_url',
        'facebook_url',
        'twitter_url',
        'password',
        'company_id',
        'role',
        'is_active',
        'notification_preferences',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'notification_preferences' => 'array',
        ];
    }

    /**
     * Boot model events.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::deleting(function (User $user) {
            if ($user->certificates()->exists()) {
                throw new \DomainException("Não é possível excluir o usuário '{$user->name}' pois ele possui certificados emitidos.");
            }
        });
    }

    /**
     * Get avatar full URL or null.
     */
    public function getAvatarUrlAttribute(): ?string
    {
        if (!$this->avatar) {
            return null;
        }

        if (str_starts_with($this->avatar, 'http://') || str_starts_with($this->avatar, 'https://')) {
            return $this->avatar;
        }

        return asset('storage/' . $this->avatar);
    }

    /**
     * Get two-letter initials for fallback display.
     */
    public function getInitialsAttribute(): string
    {
        $parts = preg_split('/\s+/', trim($this->name ?? ''));
        if (count($parts) >= 2) {
            return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr(end($parts), 0, 1));
        }
        return strtoupper(mb_substr($this->name ?? 'U', 0, 2));
    }

    /**
     * Get the company that owns the user (D-02: 1 user belongs strictly to 1 company).
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Get companies associated with this user through company_users.
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_users')
            ->withPivot('role', 'status')
            ->withTimestamps();
    }

    /**
     * Check if user has administrative management authority over a specific company.
     * Enforces company_users with status = 'active' as the single source of truth.
     * Note: users.company_id alone NEVER grants management authority.
     */
    public function canManageCompany(int $companyId): bool
    {
        if ($this->isAlvoraAdmin()) {
            return true;
        }

        return $this->companies()
            ->where('companies.id', $companyId)
            ->wherePivot('role', 'company_admin')
            ->wherePivot('status', 'active')
            ->exists();
    }

    /**
     * Check if user is authorized to teach/create content in a given context:
     * - Independent context ($companyId === null): requires global instructor or admin_alvora role.
     * - Corporate context ($companyId !== null): requires active instructor membership in company_users.
     */
    public function canTeachInContext(?int $companyId = null): bool
    {
        if ($this->isAlvoraAdmin()) {
            return true;
        }

        if ($companyId === null) {
            return $this->isApprovedIndependentInstructor();
        }

        // Compatibilidade B2B: instrutor corporativo legado tem a empresa
        // primária em users.company_id, mesmo sem pivot contextual.
        if ($this->role === UserRole::INSTRUCTOR
            && $this->is_active !== false
            && (int) $this->company_id === $companyId) {
            return true;
        }

        return $this->companies()
            ->where('companies.id', $companyId)
            ->wherePivot('role', 'instructor')
            ->wherePivot('status', 'active')
            ->exists();
    }

    public function instructorProfile(): HasOne
    {
        return $this->hasOne(InstructorProfile::class);
    }

    public function isApprovedIndependentInstructor(): bool
    {
        return $this->role === UserRole::INSTRUCTOR
            && $this->is_active !== false
            && $this->instructorProfile()->where('onboarding_status', InstructorProfile::STATUS_APPROVED)->exists();
    }

    public function hasPendingIndependentInstructorProfile(): bool
    {
        return $this->instructorProfile()
            ->whereIn('onboarding_status', [InstructorProfile::STATUS_PENDING, InstructorProfile::STATUS_REJECTED, InstructorProfile::STATUS_SUSPENDED])
            ->exists();
    }

    /**
     * Check if user is an Alvora platform admin (D-03).
     */
    public function isAlvoraAdmin(): bool
    {
        return $this->role === UserRole::ADMIN_ALVORA;
    }

    /**
     * Check if user is a Company Admin (RH).
     */
    public function isCompanyAdmin(): bool
    {
        return $this->role === UserRole::COMPANY_ADMIN;
    }

    /**
     * Check if user is an Instructor.
     */
    public function isInstructor(): bool
    {
        return $this->role === UserRole::INSTRUCTOR;
    }

    /**
     * Check if user is a Student / Employee.
     */
    public function isStudent(): bool
    {
        return $this->role === UserRole::STUDENT;
    }

    /**
     * Check if user has specific role or roles.
     *
     * @param UserRole|string|array<UserRole|string> $roles
     */
    public function hasRole(UserRole|string|array $roles): bool
    {
        if (is_array($roles)) {
            foreach ($roles as $role) {
                if ($this->hasRole($role)) {
                    return true;
                }
            }
            return false;
        }

        $roleValue = $roles instanceof UserRole ? $roles->value : $roles;
        $userRoleValue = $this->role instanceof UserRole ? $this->role->value : $this->role;

        return $userRoleValue === $roleValue;
    }

    /**
     * User course enrollments.
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * User track enrollments.
     */
    public function trackEnrollments(): HasMany
    {
        return $this->hasMany(TrackEnrollment::class);
    }

    /**
     * Courses taught by instructor.
     */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'instructor_id');
    }

    /**
     * User lessons progress.
     */
    public function lessonProgress(): HasMany
    {
        return $this->hasMany(LessonProgress::class);
    }

    /**
     * User lessons notes.
     */
    public function lessonNotes(): HasMany
    {
        return $this->hasMany(LessonNote::class);
    }

    /**
     * Certificates earned by user.
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    /**
     * Risk scores history for user.
     */
    public function riskScores(): HasMany
    {
        return $this->hasMany(RiskScore::class);
    }

    /**
     * Latest calculated risk score for user (relation).
     */
    /**
     * Último score corporativo — as superfícies que usam esta relação são
     * todas da empresa (Sala de Situação, colaboradores, dashboard).
     * Curso pessoal nunca entra aqui (Fase 12).
     */
    public function latestRiskScore(): HasOne
    {
        return $this->latestCorporateRiskScore();
    }

    /** Fase 12: último score só do contexto corporativo (Sala de Situação). */
    public function latestCorporateRiskScore(): HasOne
    {
        return $this->hasOne(RiskScore::class)
            ->where('context_type', RiskScore::CONTEXT_CORPORATE)
            ->latestOfMany('calculated_at');
    }

    /** Fase 12: preferências de notificação com padrões seguros. */
    public function notificationPreference(string $key, mixed $default = null): mixed
    {
        $defaults = [
            'email_announcements' => true,
            'email_course_updates' => true,
            'email_assessments' => true,
            'email_interventions' => false, // opt-in explícito
            'intervention_opt_out' => false,
        ];

        return ($this->notification_preferences ?? [])[$key] ?? $defaults[$key] ?? $default;
    }

    /**
     * AI interventions sent to user.
     */
    public function interventions(): HasMany
    {
        return $this->hasMany(AiIntervention::class);
    }
}

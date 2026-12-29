<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class InstructorProfile extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'user_id',
        'slug',
        'headline',
        'specialties',
        'website_url',
        'onboarding_status',
        'commission_rate_bps',
        'is_public',
        'reviewed_by_id',
        'reviewed_at',
        'review_notes',
    ];

    protected function casts(): array
    {
        return [
            'specialties' => 'array',
            'commission_rate_bps' => 'integer',
            'is_public' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (InstructorProfile $profile) {
            if (empty($profile->slug)) {
                $base = Str::slug($profile->user?->name ?: 'instrutor');
                $profile->slug = static::generateUniqueSlug($base ?: 'instrutor');
            }
        });
    }

    public static function generateUniqueSlug(string $baseSlug): string
    {
        $slug = $baseSlug;
        $counter = 1;

        while (static::where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payoutProfile(): HasOne
    {
        return $this->hasOne(InstructorPayoutProfile::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    public function isApproved(): bool
    {
        return $this->onboarding_status === self::STATUS_APPROVED;
    }

    public function commissionPercent(): float
    {
        return $this->commission_rate_bps / 100;
    }
}

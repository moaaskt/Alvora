<?php

namespace Database\Factories;

use App\Models\InstructorProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<InstructorProfile> */
class InstructorProfileFactory extends Factory
{
    protected $model = InstructorProfile::class;

    public function definition(): array
    {
        $name = fake()->name();

        return [
            'user_id' => User::factory()->state(['name' => $name, 'role' => 'instructor', 'company_id' => null]),
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1000, 999999),
            'headline' => fake()->sentence(6),
            'specialties' => [fake()->word()],
            'onboarding_status' => InstructorProfile::STATUS_PENDING,
            'commission_rate_bps' => 3000,
            'is_public' => false,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'onboarding_status' => InstructorProfile::STATUS_APPROVED,
            'is_public' => true,
            'reviewed_at' => now(),
        ]);
    }
}

<?php

namespace Database\Factories;

use App\Enums\CompanyVerificationStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

class CompanyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'slug' => fake()->unique()->slug(),
            'description' => fake()->paragraph(),
            'website' => fake()->url(),
            'industry' => fake()->randomElement([
                'Technology',
                'Healthcare',
                'Finance',
                'Education',
                'Marketing',
            ]),
            'verification_status' => CompanyVerificationStatus::PENDING,
        ];
    }
}

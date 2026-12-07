<?php

namespace Database\Factories;

use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\WorkplaceType;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class JobFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'created_by' => User::factory(),
            'title' => fake()->jobTitle(),
            'slug' => fake()->unique()->slug(),
            'description' => fake()->paragraphs(3, true),
            'requirements' => fake()->paragraphs(2, true),
            'location' => fake()->city(),
            'employment_type' => fake()->randomElement(EmploymentType::cases()),
            'workplace_type' => fake()->randomElement(WorkplaceType::cases()),
            'salary_min' => fake()->numberBetween(500, 1000),
            'salary_max' => fake()->numberBetween(1001, 2000),
            'salary_currency' => 'USD',
            'status' => JobStatus::DRAFT,
            'published_at' => null,
            'expires_at' => null,
        ];
    }
}

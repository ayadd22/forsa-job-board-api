<?php

namespace Database\Factories;

use App\Enums\ApplicationStatus;
use App\Models\Job;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ApplicationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'job_id' => Job::factory(),
            'cover_letter' => fake()->paragraph(),
            'status' => ApplicationStatus::SUBMITTED,
            'applied_at' => now(),
        ];
    }
}

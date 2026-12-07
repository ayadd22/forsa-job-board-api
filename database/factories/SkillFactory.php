<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class SkillFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->randomElement([
            'PHP',
            'Laravel',
            'MySQL',
            'JavaScript',
            'Python',
            'Java',
            'Docker',
            'Git',
            'REST API',
            'Vue.js',
        ]);

        return [
            'name' => $name,
            'slug' => fake()->unique()->slug(),
        ];
    }
}

<?php

namespace Database\Seeders;

use App\Models\Skill;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SkillSeeder extends Seeder
{
    public function run(): void
    {
        $skills = [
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
        ];

        foreach ($skills as $skill) {
            Skill::updateOrCreate(
                ['name' => $skill],
                ['slug' => Str::slug($skill)]
            );
        }
    }
}

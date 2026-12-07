<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'name' => 'Admin',
                'slug' => 'admin',
                'description' => 'System administrator',
            ],
            [
                'name' => 'Employer',
                'slug' => 'employer',
                'description' => 'Company representative who manages jobs',
            ],
            [
                'name' => 'Candidate',
                'slug' => 'candidate',
                'description' => 'User who applies for jobs',
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(
                ['slug' => $role['slug']],
                $role
            );
        }
    }
}

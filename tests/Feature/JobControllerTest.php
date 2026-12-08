<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JobControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_search_is_rate_limited_after_sixty_requests(): void
    {
        $candidateRole = Role::create([
            'name' => 'Candidate',
            'slug' => 'candidate',
        ]);

        $candidate = User::factory()->create();
        $candidate->roles()->attach($candidateRole);

        Sanctum::actingAs($candidate);

        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/jobs')->assertOk();
        }

        $response = $this->getJson('/api/jobs');

        $response->assertTooManyRequests()
            ->assertJson([
                'message' => 'Too many search requests. Please try again later.',
            ]);
    }









    public function test_admin_operations_are_rate_limited_after_thirty_requests(): void
    {
        $candidateRole = Role::create([
            'name' => 'Candidate',
            'slug' => 'candidate',
        ]);

        $candidate = User::factory()->create();
        $candidate->roles()->attach($candidateRole);

        Sanctum::actingAs($candidate);

        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/jobs')->assertUnprocessable();
        }

        $response = $this->postJson('/api/jobs');

        $response->assertTooManyRequests()
            ->assertJson([
                'message' => 'Too many administrative requests. Please try again later.',
            ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create([
            'name' => 'Candidate',
            'slug' => 'candidate',
            'description' => 'Candidate role',
        ]);

        Role::create([
            'name' => 'Admin',
            'slug' => 'admin',
            'description' => 'Administrator role',
        ]);
    }

    public function test_registration_always_assigns_candidate_role(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'role' => 'admin',
            'is_admin' => true,
        ]);

        $response->assertCreated();

        $user = User::where('email', 'test@example.com')->firstOrFail();

        $this->assertTrue($user->hasRole('candidate'));
        $this->assertFalse($user->hasRole('admin'));
    }


    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', [
                'email' => 'unknown@example.com',
                'password' => 'WrongPassword@123',
            ]);
        }

        $response = $this->postJson('/api/login', [
            'email' => 'unknown@example.com',
            'password' => 'WrongPassword@123',
        ]);

        $response->assertTooManyRequests()
            ->assertJson([
                'message' => 'Too many login attempts. Please try again later.',
            ]);
    }

    public function test_registration_is_rate_limited_after_three_attempts(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/register', [
                'name' => 'Test User',
                'email' => "test{$i}@example.com",
                'password' => 'Password@123',
                'password_confirmation' => 'Password@123',
            ]);
        }

        $response = $this->postJson('/api/register', [
            'name' => 'Another User',
            'email' => 'another@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
        ]);

        $response->assertTooManyRequests()
            ->assertJson([
                'message' => 'Too many registration attempts. Please try again later.',
            ]);
    }
}

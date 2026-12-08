<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Models\Application;
use App\Models\Company;
use App\Models\Job;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApplicationControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $candidate;
    private User $employer;
    private Job $job;
    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();

        $candidateRole = Role::create([
            'name' => 'Candidate',
            'slug' => 'candidate',
        ]);

        $employerRole = Role::create([
            'name' => 'Employer',
            'slug' => 'employer',
        ]);

        $this->candidate = User::factory()->create();
        $this->candidate->roles()->attach($candidateRole);

        $this->employer = User::factory()->create();
        $this->employer->roles()->attach($employerRole);

        $company = Company::create([
            'name' => 'Test Company',
            'slug' => 'test-company',
            'verification_status' => 'verified',
        ]);

        $company->users()->attach($this->employer->id, [
            'role' => 'owner',
        ]);

        $this->job = Job::create([
            'company_id' => $company->id,
            'created_by' => $this->employer->id,
            'title' => 'Laravel Developer',
            'slug' => 'laravel-developer',
            'description' => 'Laravel backend position.',
            'employment_type' => 'full_time',
            'workplace_type' => 'remote',
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
        ]);

        $this->application = Application::create([
            'user_id' => $this->candidate->id,
            'job_id' => $this->job->id,
            'status' => 'submitted',
            'applied_at' => now(),
        ]);
    }

    public function test_candidate_can_apply_for_published_job(): void
    {
        $anotherCandidate = User::factory()->create();
        $anotherCandidate->roles()->attach(
            Role::where('slug', 'candidate')->first()
        );

        Sanctum::actingAs($anotherCandidate);

        $response = $this->postJson(
            "/api/jobs/{$this->job->id}/applications",
            ['cover_letter' => 'I am interested in this position.']
        );

        $response->assertCreated()
            ->assertJsonPath('data.status', 'submitted');
    }

    public function test_candidate_cannot_apply_twice_for_same_job(): void
    {
        Sanctum::actingAs($this->candidate);

        $response = $this->postJson(
            "/api/jobs/{$this->job->id}/applications"
        );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('job_id');
    }

    public function test_candidate_cannot_apply_for_closed_job(): void
    {
        $this->job->update(['status' => JobStatus::CLOSED]);

        $anotherCandidate = User::factory()->create();
        $anotherCandidate->roles()->attach(
            Role::where('slug', 'candidate')->first()
        );

        Sanctum::actingAs($anotherCandidate);

        $response = $this->postJson(
            "/api/jobs/{$this->job->id}/applications"
        );

        $response->assertForbidden();
    }

    public function test_employer_cannot_apply_as_candidate(): void
    {
        Sanctum::actingAs($this->employer);

        $response = $this->postJson(
            "/api/jobs/{$this->job->id}/applications"
        );

        $response->assertForbidden();
    }

    public function test_employer_can_update_application_status(): void
    {
        Sanctum::actingAs($this->employer);

        $response = $this->patchJson(
            "/api/applications/{$this->application->id}/status",
            ['status' => 'under_review']
        );

        $response->assertOk()
            ->assertJsonPath('application.status', 'under_review');
    }

    public function test_candidate_cannot_update_application_status(): void
    {
        Sanctum::actingAs($this->candidate);

        $response = $this->patchJson(
            "/api/applications/{$this->application->id}/status",
            ['status' => 'under_review']
        );

        $response->assertForbidden();
    }

    public function test_application_status_cannot_move_backwards(): void
    {
        $this->application->update([
            'status' => 'interview',
        ]);

        Sanctum::actingAs($this->employer);

        $response = $this->patchJson(
            "/api/applications/{$this->application->id}/status",
            ['status' => 'under_review']
        );

        $response->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Cannot change application status from interview to under_review.'
            );
    }

    public function test_candidate_can_withdraw_submitted_application(): void
    {
        Sanctum::actingAs($this->candidate);

        $response = $this->patchJson(
            "/api/candidate/applications/{$this->application->id}/withdraw"
        );

        $response->assertOk()
            ->assertJsonPath('application.status', 'withdrawn');

        $this->assertDatabaseHas('applications', [
            'id' => $this->application->id,
            'status' => 'withdrawn',
        ]);
    }

    public function test_candidate_cannot_withdraw_application_after_interview(): void
    {
        $this->application->update([
            'status' => 'interview',
        ]);

        Sanctum::actingAs($this->candidate);

        $response = $this->patchJson(
            "/api/candidate/applications/{$this->application->id}/withdraw"
        );

        $response->assertForbidden();

        $this->assertDatabaseHas('applications', [
            'id' => $this->application->id,
            'status' => 'interview',
        ]);
    }

    public function test_candidate_cannot_apply_for_expired_job(): void
    {
        $expiredJob = Job::create([
            'company_id' => $this->job->company_id,
            'created_by' => $this->employer->id,
            'title' => 'Expired Laravel Developer',
            'slug' => 'expired-laravel-developer',
            'description' => 'Expired job.',
            'employment_type' => 'full_time',
            'workplace_type' => 'remote',
            'status' => JobStatus::PUBLISHED,
            'published_at' => now()->subDays(10),
            'expires_at' => now()->subDay(),
        ]);

        Sanctum::actingAs($this->candidate);

        $response = $this->postJson(
            "/api/jobs/{$expiredJob->id}/applications"
        );

        $response->assertUnprocessable();

        $this->assertDatabaseMissing('applications', [
            'user_id' => $this->candidate->id,
            'job_id' => $expiredJob->id,
        ]);
    }
}

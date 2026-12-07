<?php

namespace Tests\Feature\Api;

use App\Enums\JobStatus;
use App\Enums\EmploymentType;
use App\Enums\WorkplaceType;
use App\Models\Company;
use App\Models\Job;
use App\Models\Role;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JobControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $employer;
    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create([
            'name' => 'Employer',
            'slug' => 'employer',
        ]);

        $this->employer = User::factory()->create();
        $this->employer->roles()->attach($role);

        $this->company = Company::factory()->create();

        $this->company->users()->attach($this->employer->id, [
            'role' => 'owner',
        ]);

        Sanctum::actingAs($this->employer);
    }

    public function test_employer_can_create_a_job(): void
    {
        $response = $this->postJson('/api/jobs', [
            'company_id' => $this->company->id,
            'title' => 'Laravel Backend Developer',
            'description' => 'Backend development job.',
            'location' => 'Damascus',
            'employment_type' => EmploymentType::FULL_TIME->value,
            'workplace_type' => WorkplaceType::REMOTE->value,
        ]);

        $response->assertCreated()
            ->assertJsonPath('job.title', 'Laravel Backend Developer')
            ->assertJsonPath('job.status', JobStatus::DRAFT->value);

        $this->assertDatabaseHas('jobs', [
            'company_id' => $this->company->id,
            'title' => 'Laravel Backend Developer',
            'status' => JobStatus::DRAFT->value,
        ]);
    }

    public function test_employer_can_update_a_job(): void
    {
        $job = Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
        ]);

        $response = $this->putJson("/api/jobs/{$job->id}", [
            'title' => 'Updated Laravel Developer',
            'description' => 'Updated description.',
        ]);

        $response->assertOk()
            ->assertJsonPath('job.title', 'Updated Laravel Developer');
    }

    public function test_employer_can_publish_a_draft_job(): void
    {
        $job = Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::DRAFT,
        ]);

        $response = $this->patchJson("/api/jobs/{$job->id}/publish");

        $response->assertOk()
            ->assertJsonPath('job.status', JobStatus::PUBLISHED->value);
    }

    public function test_employer_can_close_a_published_job(): void
    {
        $job = Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
        ]);

        $response = $this->patchJson("/api/jobs/{$job->id}/close");

        $response->assertOk()
            ->assertJsonPath('job.status', JobStatus::CLOSED->value);
    }

    public function test_employer_can_sync_job_skills(): void
    {
        $job = Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
        ]);

        $skill = Skill::create([
            'name' => 'Laravel',
            'slug' => 'laravel',
        ]);

        $response = $this->putJson("/api/jobs/{$job->id}/skills", [
            'skills' => [
                [
                    'skill_id' => $skill->id,
                    'is_required' => true,
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('job.skills.0.id', $skill->id)
            ->assertJsonPath('job.skills.0.is_required', true);
    }

    public function test_job_listing_returns_only_published_jobs(): void
    {
        Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
        ]);

        Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::DRAFT,
        ]);

        $response = $this->getJson('/api/jobs');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', JobStatus::PUBLISHED->value);
    }

    public function test_job_listing_can_filter_by_city(): void
    {
        Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
            'location' => 'Damascus',
        ]);

        Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
            'location' => 'Aleppo',
        ]);

        $response = $this->getJson('/api/jobs?city=Damascus');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.location', 'Damascus');
    }


    public function test_job_listing_can_filter_by_salary_range(): void
    {
        Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
            'salary_min' => 500,
            'salary_max' => 1000,
        ]);

        Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
            'salary_min' => 2000,
            'salary_max' => 3000,
        ]);

        $response = $this->getJson('/api/jobs?min_salary=400&max_salary=1200');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.salary_min', '500.00');
    }

    public function test_job_listing_can_filter_by_employment_type(): void
    {
        Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
            'employment_type' => EmploymentType::FULL_TIME,
        ]);

        Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
            'employment_type' => EmploymentType::PART_TIME,
        ]);

        $response = $this->getJson('/api/jobs?employment_type=full_time');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.employment_type', 'full_time');
    }

    public function test_job_listing_can_filter_by_workplace_type(): void
    {
        Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
            'workplace_type' => WorkplaceType::REMOTE,
        ]);

        Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
            'workplace_type' => WorkplaceType::ONSITE,
        ]);

        $response = $this->getJson('/api/jobs?workplace_type=remote');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.workplace_type', 'remote');
    }

    public function test_job_listing_can_filter_by_skill(): void
    {
        $skill = Skill::create([
            'name' => 'Laravel',
            'slug' => 'laravel',
        ]);

        $jobWithSkill = Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
        ]);

        $jobWithSkill->skills()->attach($skill->id, [
            'is_required' => true,
        ]);

        Job::factory()->create([
            'company_id' => $this->company->id,
            'created_by' => $this->employer->id,
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
        ]);

        $response = $this->getJson('/api/jobs?skill=laravel');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $jobWithSkill->id);
    }
}

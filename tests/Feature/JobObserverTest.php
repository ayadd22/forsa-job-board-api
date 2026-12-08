<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;


class JobObserverTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_slug_is_generated_automatically(): void
    {
        $company = Company::factory()->create();

        $job = $company->jobs()->create([
            'created_by' => \App\Models\User::factory()->create()->id,
            'title' => 'Laravel Backend Developer',
            'description' => 'Test description',
            'employment_type' => 'full_time',
            'workplace_type' => 'remote',
            'status' => JobStatus::DRAFT,
        ]);

        $this->assertEquals(
            'laravel-backend-developer',
            $job->slug
        );
    }

    public function test_updating_job_clears_active_and_old_and_new_slug_cache(): void
    {
        $company = Company::factory()->create();

        $job = $company->jobs()->create([
            'created_by' => \App\Models\User::factory()->create()->id,
            'title' => 'Old Job Title',
            'description' => 'Test description',
            'employment_type' => 'full_time',
            'workplace_type' => 'remote',
            'status' => JobStatus::DRAFT,
        ]);

        Cache::put('jobs.active', ['cached']);
        Cache::put('jobs.old-job-title', ['cached']);
        Cache::put('jobs.new-job-title', ['cached']);

        $job->update(['title' => 'New Job Title']);

        $this->assertNull(Cache::get('jobs.active'));
        $this->assertNull(Cache::get('jobs.old-job-title'));
        $this->assertNull(Cache::get('jobs.new-job-title'));
    }

    public function test_deleting_job_clears_its_cache(): void
    {
        $company = Company::factory()->create();

        $job = $company->jobs()->create([
            'created_by' => \App\Models\User::factory()->create()->id,
            'title' => 'Job To Delete',
            'description' => 'Test description',
            'employment_type' => 'full_time',
            'workplace_type' => 'remote',
            'status' => JobStatus::DRAFT,
        ]);

        Cache::put('jobs.active', ['cached']);
        Cache::put("jobs.{$job->slug}", ['cached']);

        $job->delete();

        $this->assertNull(Cache::get('jobs.active'));
        $this->assertNull(Cache::get("jobs.{$job->slug}"));
    }
    public function test_changing_job_status_clears_active_jobs_cache(): void
    {
        $company = Company::factory()->create();

        $job = $company->jobs()->create([
            'created_by' => \App\Models\User::factory()->create()->id,
            'title' => 'Status Test Job',
            'description' => 'Test description',
            'employment_type' => 'full_time',
            'workplace_type' => 'remote',
            'status' => JobStatus::DRAFT,
        ]);

        Cache::put('jobs.active', ['cached']);

        $job->update([
            'status' => JobStatus::PUBLISHED,
        ]);

        $this->assertNull(Cache::get('jobs.active'));
    }


    public function test_show_job_caches_job_details_by_slug(): void
    {
        $company = Company::factory()->create();

        $job = $company->jobs()->create([
            'created_by' => \App\Models\User::factory()->create()->id,
            'title' => 'Cached Laravel Job',
            'description' => 'Test description',
            'employment_type' => 'full_time',
            'workplace_type' => 'remote',
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
        ]);


        /** @var User $user */
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum');

        $response = $this->getJson("/api/jobs/{$job->slug}");

        $response->assertOk()
            ->assertJsonPath('data.slug', $job->slug);

        $this->assertTrue(
            Cache::has("jobs.{$job->slug}")
        );
    }
}

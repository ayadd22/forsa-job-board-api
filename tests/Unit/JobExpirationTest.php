<?php

namespace Tests\Unit;

use App\Enums\JobStatus;
use App\Models\Job;
use App\Models\Scopes\PublishedJobScope;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;


class JobExpirationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
       
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(); // reset
        parent::tearDown();
    }

   

    #[Test]
    public function published_job_with_past_expires_at_is_excluded_by_scope(): void
    {
        $job = Job::factory()->create([
            'status'       => JobStatus::PUBLISHED,
            'published_at' => now()->subDays(10),
            'expires_at'   => now()->subSecond(), 
        ]);

        
        $this->assertDatabaseHas('jobs', ['id' => $job->id]);

      
        $this->assertNull(
            Job::query()->find($job->id),
            'A published job with a past expires_at must be hidden by PublishedJobScope.'
        );
    }

    #[Test]
    public function published_job_with_future_expires_at_is_included_by_scope(): void
    {
        $job = Job::factory()->create([
            'status'       => JobStatus::PUBLISHED,
            'published_at' => now()->subDay(),
            'expires_at'   => now()->addDays(5),
        ]);

        $this->assertNotNull(
            Job::query()->find($job->id),
            'A published job with a future expires_at must appear in normal queries.'
        );
    }

    #[Test]
    public function published_job_with_null_expires_at_is_included_by_scope(): void
    {
        $job = Job::factory()->create([
            'status'       => JobStatus::PUBLISHED,
            'published_at' => now(),
            'expires_at'   => null,
        ]);

        $this->assertNotNull(
            Job::query()->find($job->id),
            'A published job with no expires_at must always appear in normal queries.'
        );
    }

    

    #[Test]
    public function close_expired_jobs_command_marks_past_expiry_job_as_expired(): void
    {
        $job = Job::factory()->create([
            'status'       => JobStatus::PUBLISHED,
            'published_at' => now()->subDays(10),
            'expires_at'   => now()->subSecond(),
        ]);

        $this->artisan('jobs:close-expired')->assertExitCode(0);

        $this->assertSame(
            JobStatus::EXPIRED,
            Job::withoutGlobalScopes()->findOrFail($job->id)->status,
            'A published job with a past expires_at must be set to EXPIRED by the command.'
        );
    }

    #[Test]
    public function close_expired_jobs_command_leaves_future_expiry_job_published(): void
    {
        $job = Job::factory()->create([
            'status'       => JobStatus::PUBLISHED,
            'published_at' => now(),
            'expires_at'   => now()->addDays(5),
        ]);

        $this->artisan('jobs:close-expired')->assertExitCode(0);

        $this->assertSame(
            JobStatus::PUBLISHED,
            Job::withoutGlobalScopes()->findOrFail($job->id)->status,
            'A published job with a future expires_at must remain PUBLISHED after the command runs.'
        );
    }

    #[Test]
    public function close_expired_jobs_command_leaves_null_expiry_job_published(): void
    {
        $job = Job::factory()->create([
            'status'       => JobStatus::PUBLISHED,
            'published_at' => now(),
            'expires_at'   => null,
        ]);

        $this->artisan('jobs:close-expired')->assertExitCode(0);

        $this->assertSame(
            JobStatus::PUBLISHED,
            Job::withoutGlobalScopes()->findOrFail($job->id)->status,
            'A published job with no expires_at must never be touched by the command.'
        );
    }
}

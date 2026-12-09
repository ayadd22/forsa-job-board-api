<?php

namespace Tests\Unit;

use App\Enums\JobStatus;
use App\Models\Job;
use App\Models\Scopes\PublishedJobScope;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tests job expiration behavior in the actual production code.
 *
 * Two production components are exercised:
 *
 *  1. PublishedJobScope — the global scope on Job that restricts queries
 *     to published, non-expired rows:
 *       WHERE status = 'published'
 *       AND (expires_at IS NULL OR expires_at >= now())
 *
 *  2. CloseExpiredJobs artisan command — marks published jobs whose
 *     expires_at <= now() as EXPIRED:
 *       jobs:close-expired
 *
 * Carbon::setTestNow() pins the clock for every test so that the SQL
 * comparisons against now() are deterministic regardless of execution speed.
 */
class JobExpirationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Pin the clock to a fixed moment for the entire test.
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(); // reset
        parent::tearDown();
    }

    // -----------------------------------------------------------------------
    // PublishedJobScope
    //
    // Job::query() uses the global scope automatically.
    // Job::withoutGlobalScopes() bypasses it — used to confirm rows exist.
    // -----------------------------------------------------------------------

    #[Test]
    public function published_job_with_past_expires_at_is_excluded_by_scope(): void
    {
        $job = Job::factory()->create([
            'status'       => JobStatus::PUBLISHED,
            'published_at' => now()->subDays(10),
            'expires_at'   => now()->subSecond(), // one second in the past
        ]);

        // The row exists in the database.
        $this->assertDatabaseHas('jobs', ['id' => $job->id]);

        // But the global scope hides it from normal queries.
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

    // -----------------------------------------------------------------------
    // CloseExpiredJobs artisan command
    //
    // The command queries withoutGlobalScope(PublishedJobScope::class) so it
    // can see published rows that the scope would otherwise hide.
    // -----------------------------------------------------------------------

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

<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Mail\WeeklyCompanyReportMail;
use App\Models\Application;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ScheduledCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_close_expired_jobs_command_expires_only_past_deadline_jobs(): void
    {
        $expiredJob = Job::factory()->create([
            'status' => JobStatus::PUBLISHED,
            'published_at' => now()->subDays(10),
            'expires_at' => now()->subMinute(),
        ]);

        $activeJob = Job::factory()->create([
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
            'expires_at' => now()->addDays(5),
        ]);

        $this->artisan('jobs:close-expired')
            ->assertExitCode(0);

        $this->assertSame(
            JobStatus::EXPIRED,
            Job::withoutGlobalScopes()->findOrFail($expiredJob->id)->status
        );

        $this->assertSame(
            JobStatus::PUBLISHED,
            Job::withoutGlobalScopes()->findOrFail($activeJob->id)->status
        );
    }

    public function test_weekly_report_is_sent_to_company_owner_and_hr(): void
    {
        Mail::fake();

        $company = Company::factory()->create();

        $owner = User::factory()->create();
        $hr = User::factory()->create();

        $company->users()->attach($owner->id, ['role' => 'owner']);
        $company->users()->attach($hr->id, ['role' => 'hr']);

        $job = Job::factory()->create([
            'company_id' => $company->id,
            'status' => JobStatus::EXPIRED,
            'expires_at' => now()->subDay(),
        ]);

        $statuses = [
            ApplicationStatus::SUBMITTED,
            ApplicationStatus::SUBMITTED,
            ApplicationStatus::UNDER_REVIEW,
            ApplicationStatus::INTERVIEW,
            ApplicationStatus::ACCEPTED,
            ApplicationStatus::REJECTED,
        ];

        foreach ($statuses as $status) {
            Application::factory()->create([
                'job_id' => $job->id,
                'status' => $status,
                'created_at' => now()->subDays(2),
            ]);
        }

        $this->artisan('companies:weekly-report')
            ->assertExitCode(0);

        Mail::assertSent(WeeklyCompanyReportMail::class, 2);

        Mail::assertSent(
            WeeklyCompanyReportMail::class,
            fn($mail) => $mail->hasTo($owner->email)
                && $mail->companyName === $company->name
                && $mail->report['submitted'] === 2
                && $mail->report['under_review'] === 1
                && $mail->report['interview'] === 1
                && $mail->report['accepted'] === 1
                && $mail->report['rejected'] === 1
        );

        Mail::assertSent(
            WeeklyCompanyReportMail::class,
            fn($mail) => $mail->hasTo($hr->email)
        );
    }
}

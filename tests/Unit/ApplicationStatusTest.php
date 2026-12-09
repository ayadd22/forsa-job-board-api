<?php

namespace Tests\Unit;

use App\Enums\ApplicationStatus;
use App\Events\ApplicationStatusChanged;
use App\Models\Application;
use App\Services\ApplicationService;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ApplicationStatusTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    private ApplicationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ApplicationService();
        Event::fake([ApplicationStatusChanged::class]);
    }

    
    private function makeApplication(ApplicationStatus $status): Application
    {
        
        $user    = \App\Models\User::factory()->create();
        $company = \App\Models\Company::factory()->create();
        $job     = \App\Models\Job::factory()->create([
            'company_id'  => $company->id,
            'created_by'  => $user->id,
            'status'      => \App\Enums\JobStatus::PUBLISHED,
            'published_at' => now(),
        ]);

        return Application::create([
            'user_id'    => $user->id,
            'job_id'     => $job->id,
            'status'     => $status,
            'applied_at' => now(),
        ]);
    }

   

    #[Test]
    public function submitted_can_transition_to_under_review(): void
    {
        $application = $this->makeApplication(ApplicationStatus::SUBMITTED);

        $result = $this->service->updateStatus($application, 'under_review');

        $this->assertNotNull($result, 'submitted → under_review should succeed.');
        $this->assertEquals(ApplicationStatus::UNDER_REVIEW, $result->status);
    }

    #[Test]
    public function under_review_can_transition_to_interview(): void
    {
        $application = $this->makeApplication(ApplicationStatus::UNDER_REVIEW);

        $result = $this->service->updateStatus($application, 'interview');

        $this->assertNotNull($result, 'under_review → interview should succeed.');
        $this->assertEquals(ApplicationStatus::INTERVIEW, $result->status);
    }

    #[Test]
    public function interview_can_transition_to_accepted(): void
    {
        $application = $this->makeApplication(ApplicationStatus::INTERVIEW);

        $result = $this->service->updateStatus($application, 'accepted');

        $this->assertNotNull($result, 'interview → accepted should succeed.');
        $this->assertEquals(ApplicationStatus::ACCEPTED, $result->status);
    }

    #[Test]
    public function submitted_can_transition_to_rejected(): void
    {
        $application = $this->makeApplication(ApplicationStatus::SUBMITTED);

        $result = $this->service->updateStatus($application, 'rejected');

        $this->assertNotNull($result, 'submitted → rejected should succeed.');
        $this->assertEquals(ApplicationStatus::REJECTED, $result->status);
    }

   
    #[Test]
    public function interview_cannot_move_backwards_to_under_review(): void
    {
        $application = $this->makeApplication(ApplicationStatus::INTERVIEW);

        $result = $this->service->updateStatus($application, 'under_review');

        $this->assertNull(
            $result,
            'Moving from interview back to under_review must be rejected.'
        );
       
        $this->assertEquals(
            ApplicationStatus::INTERVIEW,
            $application->fresh()->status
        );
    }

    #[Test]
    public function accepted_is_a_terminal_status_and_cannot_transition(): void
    {
        foreach (['submitted', 'under_review', 'interview', 'rejected', 'withdrawn'] as $target) {
            $application = $this->makeApplication(ApplicationStatus::ACCEPTED);

            $result = $this->service->updateStatus($application, $target);

            $this->assertNull(
                $result,
                "Terminal status 'accepted' must not transition to '{$target}'."
            );
        }
    }

    #[Test]
    public function rejected_is_a_terminal_status_and_cannot_transition(): void
    {
        foreach (['submitted', 'under_review', 'interview', 'accepted', 'withdrawn'] as $target) {
            $application = $this->makeApplication(ApplicationStatus::REJECTED);

            $result = $this->service->updateStatus($application, $target);

            $this->assertNull(
                $result,
                "Terminal status 'rejected' must not transition to '{$target}'."
            );
        }
    }

    #[Test]
    public function withdrawn_is_a_terminal_status_and_cannot_transition(): void
    {
        foreach (['submitted', 'under_review', 'interview', 'accepted', 'rejected'] as $target) {
            $application = $this->makeApplication(ApplicationStatus::WITHDRAWN);

            $result = $this->service->updateStatus($application, $target);

            $this->assertNull(
                $result,
                "Terminal status 'withdrawn' must not transition to '{$target}'."
            );
        }
    }
}

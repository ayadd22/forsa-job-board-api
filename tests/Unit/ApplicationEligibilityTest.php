<?php

namespace Tests\Unit;

use App\Enums\JobStatus;
use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use App\Policies\ApplicationPolicy;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ApplicationEligibilityTest extends TestCase
{
   
    private function makeUser(array $roles): User
    {
        return new class($roles) extends User {
            public function __construct(private array $roles)
            {
             
            }

            public function hasRole(string $role): bool
            {
                return in_array($role, $this->roles, true);
            }
        };
    }

   
    private function makeJob(JobStatus $status): Job
    {
        $job = new Job();
        $job->forceFill(['status' => $status]);

        return $job;
    }

  

    #[Test]
    public function a_candidate_can_apply_to_a_published_job(): void
    {
        $policy = new ApplicationPolicy();
        $user   = $this->makeUser(['candidate']);
        $job    = $this->makeJob(JobStatus::PUBLISHED);

        $this->assertTrue(
            $policy->create($user, $job),
            'A pure-candidate user should be allowed to apply to a published job.'
        );
    }

    #[Test]
    public function a_candidate_cannot_apply_to_a_draft_job(): void
    {
        $policy = new ApplicationPolicy();
        $user   = $this->makeUser(['candidate']);
        $job    = $this->makeJob(JobStatus::DRAFT);

        $this->assertFalse(
            $policy->create($user, $job),
            'A candidate should not be allowed to apply to a draft job.'
        );
    }

    #[Test]
    public function a_candidate_cannot_apply_to_a_closed_job(): void
    {
        $policy = new ApplicationPolicy();
        $user   = $this->makeUser(['candidate']);
        $job    = $this->makeJob(JobStatus::CLOSED);

        $this->assertFalse(
            $policy->create($user, $job),
            'A candidate should not be allowed to apply to a closed job.'
        );
    }

    #[Test]
    public function an_employer_user_cannot_apply_even_to_a_published_job(): void
    {
        $policy = new ApplicationPolicy();
        
        $user = $this->makeUser(['candidate', 'employer']);
        $job  = $this->makeJob(JobStatus::PUBLISHED);

        $this->assertFalse(
            $policy->create($user, $job),
            'A user with the employer role must not be allowed to apply as a candidate.'
        );
    }

    #[Test]
    public function a_user_with_no_roles_cannot_apply(): void
    {
        $policy = new ApplicationPolicy();
        $user   = $this->makeUser([]);
        $job    = $this->makeJob(JobStatus::PUBLISHED);

        $this->assertFalse(
            $policy->create($user, $job),
            'A user with no roles should not be allowed to apply.'
        );
    }
}

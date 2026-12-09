<?php

namespace Tests\Unit;

use App\Enums\JobStatus;
use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use App\Policies\ApplicationPolicy;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests ApplicationPolicy::create() — the gate that guards who may apply.
 *
 * The rule from the codebase (ApplicationPolicy::create):
 *
 *   return $user->hasRole('admin')
 *       || (
 *           $user->hasRole('candidate')
 *           && ! $user->hasRole('employer')
 *           && $job->status === JobStatus::PUBLISHED
 *       );
 *
 * We use anonymous-class doubles so this stays a pure unit test with no
 * database or Laravel bootstrap overhead.
 */
class ApplicationEligibilityTest extends TestCase
{
    // -----------------------------------------------------------------------
    // Doubles
    // -----------------------------------------------------------------------

    /** Create a User-like object whose hasRole() answers are scripted. */
    private function makeUser(array $roles): User
    {
        return new class($roles) extends User {
            public function __construct(private array $roles)
            {
                // Skip Eloquent constructor to stay pure.
            }

            public function hasRole(string $role): bool
            {
                return in_array($role, $this->roles, true);
            }
        };
    }

    /** Create a Job stub with a fixed status (no DB). */
    private function makeJob(JobStatus $status): Job
    {
        $job = new Job();
        $job->forceFill(['status' => $status]);

        return $job;
    }

    // -----------------------------------------------------------------------
    // Tests
    // -----------------------------------------------------------------------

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
        // A user who carries the employer role (even alongside candidate) is blocked.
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

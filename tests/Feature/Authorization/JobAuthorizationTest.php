<?php

namespace Tests\Feature\Authorization;

use App\Enums\JobStatus;
use App\Enums\EmploymentType;
use App\Enums\WorkplaceType;
use App\Models\Company;
use App\Models\Job;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Tests HTTP-level job authorization rules.
 *
 * Covers scenario 6: a user who belongs to Company B cannot modify a job
 * that belongs to Company A.
 */
class JobAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function createUserWithRole(string $slug): User
    {
        $user = User::factory()->create();

        $role = Role::firstOrCreate(
            ['slug' => $slug],
            ['name' => ucfirst($slug)]
        );

        $user->roles()->attach($role);

        return $user;
    }

    private function createCompanyOwnedBy(User $owner): Company
    {
        $company = Company::factory()->create();

        $company->users()->attach($owner->id, ['role' => 'owner']);

        return $company;
    }

    private function createJobFor(Company $company, User $creator): Job
    {
        return Job::factory()->create([
            'company_id'      => $company->id,
            'created_by'      => $creator->id,
            'status'          => JobStatus::DRAFT,
            'employment_type' => EmploymentType::FULL_TIME,
            'workplace_type'  => WorkplaceType::REMOTE,
        ]);
    }

    // -----------------------------------------------------------------------
    // Scenario 6 — Cross-company job update
    // -----------------------------------------------------------------------

    /**
     * An owner/HR of Company B must receive HTTP 403 when attempting to
     * update a job that belongs to Company A.
     *
     * JobPolicy::update() checks canManageCompany(), which queries the
     * company_user pivot for the authenticated user. If the user has no
     * pivot row for the job's company, the check returns false and Laravel
     * responds with 403.
     *
     * Queue::fake() is used so that any listeners attached to model events
     * fired during setup do not trigger real queue workers.
     */
    public function test_owner_of_company_b_cannot_update_job_belonging_to_company_a(): void
    {
        Queue::fake();

        $ownerA = $this->createUserWithRole('employer');
        $ownerB = $this->createUserWithRole('employer');

        $companyA = $this->createCompanyOwnedBy($ownerA);
        $this->createCompanyOwnedBy($ownerB); // Company B exists but owns no job here

        $jobOfCompanyA = $this->createJobFor($companyA, $ownerA);

        // Authenticate as the owner of Company B.
        Sanctum::actingAs($ownerB);

        $response = $this->putJson("/api/jobs/{$jobOfCompanyA->id}", [
            'title'       => 'Injected Title',
            'description' => 'Unauthorized update attempt.',
        ]);

        $response->assertForbidden();

        // Confirm the job title was not changed.
        $this->assertDatabaseMissing('jobs', [
            'id'    => $jobOfCompanyA->id,
            'title' => 'Injected Title',
        ]);
    }

    /**
     * An HR member of Company B must also be forbidden from updating
     * Company A's job, confirming the cross-company rule applies to
     * all non-admin roles.
     */
    public function test_hr_of_company_b_cannot_update_job_belonging_to_company_a(): void
    {
        Queue::fake();

        $ownerA = $this->createUserWithRole('employer');

        $companyA = $this->createCompanyOwnedBy($ownerA);

        // Create an HR user who belongs exclusively to Company B.
        $hrB = $this->createUserWithRole('employer');
        $companyB = Company::factory()->create();
        $companyB->users()->attach($hrB->id, ['role' => 'hr']);

        $jobOfCompanyA = $this->createJobFor($companyA, $ownerA);

        Sanctum::actingAs($hrB);

        $response = $this->putJson("/api/jobs/{$jobOfCompanyA->id}", [
            'title'       => 'Injected Title From HR',
            'description' => 'Unauthorized HR update attempt.',
        ]);

        $response->assertForbidden();

        $this->assertDatabaseMissing('jobs', [
            'id'    => $jobOfCompanyA->id,
            'title' => 'Injected Title From HR',
        ]);
    }
}

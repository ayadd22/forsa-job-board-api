<?php

namespace Tests\Feature\Authorization;

use App\Enums\ApplicationStatus;
use App\Enums\CompanyVerificationStatus;
use App\Enums\JobStatus;
use App\Enums\EmploymentType;
use App\Enums\WorkplaceType;
use App\Models\Application;
use App\Models\Company;
use App\Models\Job;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class PolicyTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $role): User
    {
        $user = User::factory()->create();

        $roleModel = Role::where('slug', $role)->first();

        if (! $roleModel) {
            $roleModel = Role::create([
                'name' => ucfirst($role),
                'slug' => $role,
            ]);
        }

        $user->roles()->attach($roleModel);

        return $user;
    }

    private function createCompanyWithOwner(): array
    {
        $owner = $this->createUserWithRole('employer');

        $company = Company::factory()->create();

        $company->users()->attach($owner->id, [
            'role' => 'owner',
        ]);

        return [$owner, $company];
    }

    private function createJob(Company $company, User $creator): Job
    {
        return Job::factory()->create([
            'company_id' => $company->id,
            'created_by' => $creator->id,
            'status' => JobStatus::PUBLISHED,
            'employment_type' => EmploymentType::FULL_TIME,
            'workplace_type' => WorkplaceType::REMOTE,
        ]);
    }

    public function test_candidate_can_apply_to_published_job(): void
    {
        $candidate = $this->createUserWithRole('candidate');

        [$owner, $company] = $this->createCompanyWithOwner();

        $job = $this->createJob($company, $owner);

        $this->assertTrue(
            Gate::forUser($candidate)->allows('create', [Application::class, $job])
        );
    }

    public function test_candidate_cannot_publish_job(): void
    {
        $candidate = $this->createUserWithRole('candidate');

        [$owner, $company] = $this->createCompanyWithOwner();

        $job = $this->createJob($company, $owner);

        $this->assertFalse(
            Gate::forUser($candidate)->allows('publish', $job)
        );
    }

    public function test_hr_can_publish_job_for_own_company(): void
    {
        $hr = $this->createUserWithRole('employer');

        $company = Company::factory()->create();

        $company->users()->attach($hr->id, [
            'role' => 'hr',
        ]);

        $job = $this->createJob($company, $hr);

        $this->assertTrue(
            Gate::forUser($hr)->allows('publish', $job)
        );
    }

    public function test_hr_cannot_publish_job_for_another_company(): void
    {
        $hr = $this->createUserWithRole('employer');

        [$owner, $company] = $this->createCompanyWithOwner();

        $anotherCompany = Company::factory()->create();

        $job = $this->createJob($anotherCompany, $owner);

        $this->assertFalse(
            Gate::forUser($hr)->allows('publish', $job)
        );
    }

    public function test_only_admin_can_verify_company(): void
    {
        $admin = $this->createUserWithRole('admin');

        [$owner, $company] = $this->createCompanyWithOwner();

        $this->assertTrue(
            Gate::forUser($admin)->allows('verify', $company)
        );

        $this->assertFalse(
            Gate::forUser($owner)->allows('verify', $company)
        );
    }

    public function test_owner_can_update_own_company_but_hr_cannot(): void
    {
        [$owner, $company] = $this->createCompanyWithOwner();

        $hr = $this->createUserWithRole('employer');

        $company->users()->attach($hr->id, [
            'role' => 'hr',
        ]);

        $this->assertTrue(
            Gate::forUser($owner)->allows('update', $company)
        );

        $this->assertFalse(
            Gate::forUser($hr)->allows('update', $company)
        );
    }

    public function test_admin_can_update_another_company(): void
    {
        $admin = $this->createUserWithRole('admin');

        $company = Company::factory()->create();

        $this->assertTrue(
            Gate::forUser($admin)->allows('update', $company)
        );
    }

    public function test_candidate_can_only_view_own_application(): void
    {
        $candidate = $this->createUserWithRole('candidate');

        [$owner, $company] = $this->createCompanyWithOwner();

        $job = $this->createJob($company, $owner);

        $application = Application::factory()->create([
            'user_id' => $candidate->id,
            'job_id' => $job->id,
            'status' => ApplicationStatus::SUBMITTED,
        ]);

        $anotherCandidate = $this->createUserWithRole('candidate');

        $this->assertTrue(
            Gate::forUser($candidate)->allows('view', $application)
        );

        $this->assertFalse(
            Gate::forUser($anotherCandidate)->allows('view', $application)
        );
    }
}
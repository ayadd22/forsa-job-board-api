<?php

namespace Tests\Feature\Authorization;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompanyControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $role): User
    {
        $user = User::factory()->create();

        $roleModel = Role::firstOrCreate(
            ['slug' => $role],
            ['name' => ucfirst($role)]
        );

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

    public function test_employer_can_create_company_and_become_owner(): void
    {
        $employer = $this->createUserWithRole('employer');

        Sanctum::actingAs($employer);

        $response = $this->postJson('/api/companies', [
            'name' => 'New Technology Company',
            'description' => 'Software company',
            'website' => 'https://example.com',
            'industry' => 'Technology',
        ]);

        $response->assertCreated();

        $companyId = $response->json('company.id');

        $this->assertDatabaseHas('company_user', [
            'company_id' => $companyId,
            'user_id' => $employer->id,
            'role' => 'owner',
        ]);
    }

    public function test_candidate_cannot_create_company(): void
    {
        $candidate = $this->createUserWithRole('candidate');

        Sanctum::actingAs($candidate);

        $response = $this->postJson('/api/companies', [
            'name' => 'Candidate Company',
        ]);

        $response->assertForbidden();
    }

    public function test_owner_can_update_own_company(): void
    {
        [$owner, $company] = $this->createCompanyWithOwner();

        Sanctum::actingAs($owner);

        $response = $this->putJson(
            "/api/companies/{$company->id}",
            ['name' => 'Updated Company Name']
        );

        $response->assertOk();

        $this->assertDatabaseHas('companies', [
            'id' => $company->id,
            'name' => 'Updated Company Name',
        ]);
    }

    public function test_hr_cannot_update_company_details(): void
    {
        [$owner, $company] = $this->createCompanyWithOwner();

        $hr = $this->createUserWithRole('employer');

        $company->users()->attach($hr->id, [
            'role' => 'hr',
        ]);

        Sanctum::actingAs($hr);

        $response = $this->putJson(
            "/api/companies/{$company->id}",
            ['name' => 'Unauthorized Update']
        );

        $response->assertForbidden();
    }

    public function test_non_member_cannot_view_company(): void
    {
        [$owner, $company] = $this->createCompanyWithOwner();

        $candidate = $this->createUserWithRole('candidate');

        Sanctum::actingAs($candidate);

        $response = $this->getJson(
            "/api/companies/{$company->id}"
        );

        $response->assertForbidden();
    }

    public function test_admin_can_update_another_company(): void
    {
        $admin = $this->createUserWithRole('admin');

        $company = Company::factory()->create();

        Sanctum::actingAs($admin);

        $response = $this->putJson(
            "/api/companies/{$company->id}",
            ['name' => 'Admin Updated Company']
        );

        $response->assertOk();

        $this->assertDatabaseHas('companies', [
            'id' => $company->id,
            'name' => 'Admin Updated Company',
        ]);
    }

    /**
     * Scenario 8 — Company verification_status cannot be changed through
     * the standard Update endpoint.
     *
     * CompanyController::update() only validates and passes through the
     * fields: name, slug, description, website, industry.
     * verification_status is deliberately absent from that list, so even
     * an authorised owner cannot modify it via PUT /api/companies/{id}.
     *
     * This test confirms the field is silently ignored and the stored value
     * remains unchanged regardless of what the request payload contains.
     */
    public function test_owner_cannot_change_verification_status_through_update_endpoint(): void
    {
        [$owner, $company] = $this->createCompanyWithOwner();

        // Company starts as PENDING (the factory default).
        $this->assertDatabaseHas('companies', [
            'id'                  => $company->id,
            'verification_status' => 'pending',
        ]);

        Sanctum::actingAs($owner);

        $response = $this->putJson(
            "/api/companies/{$company->id}",
            [
                'name'                => 'Legitimate Name Change',
                'verification_status' => 'verified',   // must be ignored
            ]
        );

        $response->assertOk();

        // The name update succeeded …
        $this->assertDatabaseHas('companies', [
            'id'   => $company->id,
            'name' => 'Legitimate Name Change',
        ]);

        // … but verification_status was not touched.
        $this->assertDatabaseHas('companies', [
            'id'                  => $company->id,
            'verification_status' => 'pending',
        ]);

        $this->assertDatabaseMissing('companies', [
            'id'                  => $company->id,
            'verification_status' => 'verified',
        ]);
    }
}

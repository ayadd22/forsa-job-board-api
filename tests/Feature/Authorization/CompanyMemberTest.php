<?php

namespace Tests\Feature\Authorization;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompanyMemberTest extends TestCase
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

    public function test_owner_can_add_hr_member(): void
    {
        [$owner, $company] = $this->createCompanyWithOwner();

        $hr = User::factory()->create();

        Sanctum::actingAs($owner);

        $response = $this->postJson(
            "/api/companies/{$company->id}/members",
            [
                'user_id' => $hr->id,
                'role' => 'hr',
            ]
        );

        $response->assertCreated();

        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $hr->id,
            'role' => 'hr',
        ]);
    }

    public function test_cannot_add_duplicate_company_member(): void
    {
        [$owner, $company] = $this->createCompanyWithOwner();

        $hr = User::factory()->create();

        $company->users()->attach($hr->id, [
            'role' => 'hr',
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson(
            "/api/companies/{$company->id}/members",
            [
                'user_id' => $hr->id,
                'role' => 'hr',
            ]
        );

        $response->assertStatus(409);
    }

    public function test_hr_cannot_manage_company_members(): void
    {
        [$owner, $company] = $this->createCompanyWithOwner();

        $hr = $this->createUserWithRole('employer');

        $company->users()->attach($hr->id, [
            'role' => 'hr',
        ]);

        $newMember = User::factory()->create();

        Sanctum::actingAs($hr);

        $response = $this->postJson(
            "/api/companies/{$company->id}/members",
            [
                'user_id' => $newMember->id,
                'role' => 'hr',
            ]
        );

        $response->assertForbidden();
    }

    public function test_cannot_remove_last_company_owner(): void
    {
        [$owner, $company] = $this->createCompanyWithOwner();

        Sanctum::actingAs($owner);

        $response = $this->deleteJson(
            "/api/companies/{$company->id}/members/{$owner->id}"
        );

        $response->assertStatus(422);

        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $owner->id,
            'role' => 'owner',
        ]);
    }

    public function test_owner_can_update_member_role(): void
    {
        [$owner, $company] = $this->createCompanyWithOwner();

        $member = User::factory()->create();

        $company->users()->attach($member->id, [
            'role' => 'hr',
        ]);

        Sanctum::actingAs($owner);

        $response = $this->putJson(
            "/api/companies/{$company->id}/members/{$member->id}",
            ['role' => 'owner']
        );

        $response->assertOk();

        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $member->id,
            'role' => 'owner',
        ]);
    }

    public function test_owner_can_remove_hr_member(): void
    {
        [$owner, $company] = $this->createCompanyWithOwner();

        $hr = User::factory()->create();

        $company->users()->attach($hr->id, [
            'role' => 'hr',
        ]);

        Sanctum::actingAs($owner);

        $response = $this->deleteJson(
            "/api/companies/{$company->id}/members/{$hr->id}"
        );

        $response->assertOk();

        $this->assertDatabaseMissing('company_user', [
            'company_id' => $company->id,
            'user_id' => $hr->id,
        ]);
    }
}

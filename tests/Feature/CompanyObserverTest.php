<?php

namespace Tests\Feature;

use App\Enums\CompanyVerificationStatus;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class CompanyObserverTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_status_change_creates_audit_log(): void
    {
        $user = User::factory()->create();

        $company = Company::factory()->create([
            'verification_status' => CompanyVerificationStatus::PENDING,
        ]);

        Auth::login($user);

        $company->update([
            'verification_status' => CompanyVerificationStatus::VERIFIED,
        ]);

        $log = AuditLog::where('auditable_id', $company->id)
            ->where('action', 'verification_status_changed')
            ->first();

        $this->assertNotNull($log);
        $this->assertEquals($user->id, $log->user_id);
        $this->assertEquals(
            'pending',
            $log->old_values['verification_status']
        );
        $this->assertEquals(
            'verified',
            $log->new_values['verification_status']
        );
    }
}

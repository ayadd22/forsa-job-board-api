<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\Company;
use Illuminate\Support\Facades\Auth;

class CompanyObserver
{
    public function updated(Company $company): void
    {
        if (! $company->wasChanged('verification_status')) {
            return;
        }

        AuditLog::create([
            'user_id' => Auth::id(),
            'auditable_type' => $company->getMorphClass(),
            'auditable_id' => $company->id,
            'action' => 'verification_status_changed',
            'old_values' => [
                'verification_status' => $company->getOriginal('verification_status'),
            ],
            'new_values' => [
                'verification_status' => $company->verification_status->value,
            ],
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}

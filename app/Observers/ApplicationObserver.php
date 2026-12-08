<?php

namespace App\Observers;

use App\Models\Application;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

class ApplicationObserver
{
    public function updated(Application $application): void
    {
        if (! $application->wasChanged('status')) {
            return;
        }

        AuditLog::create([
            'user_id' => Auth::id(),
            'auditable_type' => $application->getMorphClass(),
            'auditable_id' => $application->id,
            'action' => 'status_changed',
            'old_values' => [
                'status' => $application->getOriginal('status'),
            ],
            'new_values' => [
                'status' => $application->status->value,
            ],
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}

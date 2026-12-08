<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;
use App\Enums\JobStatus;
use App\Models\Job;

class ApplicationPolicy
{
    public function viewAny(User $user): bool
    {
    return $user->hasRole('admin')
        || (
            $user->hasRole('employer')
            && $user->companies()->exists()
        );
    }

    public function view(User $user, Application $application): bool
    {
        return $user->hasRole('admin')
            || $application->user_id === $user->id
            || $this->canReviewApplications($user, $application);
    }


    public function downloadCv(User $user, Application $application): bool
    {
        return $user->hasRole('admin')
            || $this->canReviewApplications($user, $application);
    }

    
    public function updateStatus(User $user, Application $application): bool
    {
        return $user->hasRole('admin')
            || $this->canReviewApplications($user, $application);
    }

    public function withdraw(User $user, Application $application): bool
    {
        return $application->user_id === $user->id
            && $application->status->value === 'submitted';
    }

    private function canReviewApplications(
        User $user,
        Application $application
    ): bool {
        return $user->hasRole('employer')
            && $application->job->company->users()
                ->where('users.id', $user->id)
                ->whereIn('company_user.role', ['owner', 'hr'])
                ->exists();
    }


    public function create(User $user, Job $job): bool
    {
    return $user->hasRole('admin')
        || (
            $user->hasRole('candidate')
            && ! $user->hasRole('employer')
            && $job->status === JobStatus::PUBLISHED
        );
    }
}
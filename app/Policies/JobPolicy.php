<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\Job;
use App\Models\User;

class JobPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Job $job): bool
    {
        return $job->status->value === 'published'
            || $user->hasRole('admin')
            || $this->isCompanyMember($user, $job->company);
    }

    public function create(User $user, Company $company): bool
    {
        return $user->hasRole('admin')
            || $this->canManageCompany($user, $company);
    }

    public function update(User $user, Job $job): bool
    {
        return $user->hasRole('admin')
            || $this->canManageCompany($user, $job->company);
    }

    public function publish(User $user, Job $job): bool
    {
        return $user->hasRole('admin')
            || $this->canManageCompany($user, $job->company);
    }


    public function close(User $user, Job $job): bool
   {
    return $user->hasRole('admin')
        || $this->canManageCompany($user, $job->company);
   }

    public function delete(User $user, Job $job): bool
    {
        return $user->hasRole('admin')
            || $job->company->users()
                ->where('users.id', $user->id)
                ->wherePivot('role', 'owner')
                ->exists();
    }

    private function isCompanyMember(User $user, Company $company): bool
    {
        return $company->users()
            ->where('users.id', $user->id)
            ->exists();
    }

    private function canManageCompany(User $user, Company $company): bool
    {
        return $company->users()
            ->where('users.id', $user->id)
            ->whereIn('company_user.role', ['owner', 'hr'])
            ->exists();
    }
}
<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        return $user->hasRole('admin')
            || $company->users()->where('users.id', $user->id)->exists();
    }

    public function update(User $user, Company $company): bool
    {
        return $user->hasRole('admin')
            || $company->users()
                ->where('users.id', $user->id)
                ->wherePivot('role', 'owner')
                ->exists();
    }

    public function verify(User $user, Company $company): bool
    {
        return $user->hasRole('admin');
    }


    public function create(User $user): bool
    {
    return $user->hasRole('admin')
        || $user->hasRole('employer');
    }
}
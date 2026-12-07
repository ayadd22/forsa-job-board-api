<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompanyMemberController extends Controller
{
    public function store(Request $request, Company $company)
    {
        $this->authorize('update', $company);

        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'role' => ['required', Rule::in(['owner', 'hr'])],
        ]);

        $alreadyMember = $company->users()
        ->where('users.id', $validated['user_id'])
        ->exists();

        if ($alreadyMember) {
        return response()->json([
        'message' => 'This user is already a member of the company.',], 409);
        }


        $user = User::findOrFail($validated['user_id']);

       $company->users()->attach($user->id, [
       'role' => $validated['role'],
       ]);

        return response()->json([
            'message' => 'Company member added successfully.',
            'member' => $user,
        ], 201);
    }



    public function index(Company $company)
    {
    $this->authorize('view', $company);

    $members = $company->users()
        ->withPivot('role')
        ->get();

    return response()->json([
        'members' => $members,
    ]);
    }



    public function update(Request $request, Company $company, User $user)
    {
    $this->authorize('update', $company);

    $validated = $request->validate([
        'role' => ['required', Rule::in(['owner', 'hr'])],
    ]);

    $isMember = $company->users()
        ->where('users.id', $user->id)
        ->exists();

    abort_unless($isMember, 404);

    if ($validated['role'] === 'hr') {
        $ownerCount = $company->users()
            ->wherePivot('role', 'owner')
            ->count();

        $isCurrentOwner = $company->users()
            ->where('users.id', $user->id)
            ->wherePivot('role', 'owner')
            ->exists();

        if ($isCurrentOwner && $ownerCount <= 1) {
            return response()->json([
                'message' => 'A company must have at least one owner.',
            ], 422);
        }
    }

    $company->users()->updateExistingPivot($user->id, [
        'role' => $validated['role'],
    ]);

    return response()->json([
        'message' => 'Company member role updated successfully.',
      ]);
    } 


    public function destroy(Company $company, User $user)
    {
    $this->authorize('update', $company);

    $member = $company->users()
        ->where('users.id', $user->id)
        ->first();

    abort_unless($member, 404);

    if ($member->pivot->role === 'owner') {
        $ownerCount = $company->users()
            ->wherePivot('role', 'owner')
            ->count();

        if ($ownerCount <= 1) {
            return response()->json([
                'message' => 'A company must have at least one owner.',
            ], 422);
        }
    }

    $company->users()->detach($user->id);

    return response()->json([
        'message' => 'Company member removed successfully.',
     ]);
   }









}
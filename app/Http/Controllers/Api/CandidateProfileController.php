<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CandidateProfileResource;
use Illuminate\Http\Request;

class CandidateProfileController extends Controller
{
    public function show(Request $request)
    {
        $profile = $request->user()->candidateProfile;

        if (! $profile) {
            return response()->json([
                'message' => 'Candidate profile not found.',
            ], 404);
        }

        return new CandidateProfileResource($profile);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'headline' => ['nullable', 'string', 'max:255'],
            'summary' => ['nullable', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
            'years_of_experience' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        $profile = $request->user()
            ->candidateProfile()
            ->create($validated);

        return response()->json([
            'message' => 'Candidate profile created successfully.',
            'profile' => new CandidateProfileResource($profile),
        ], 201);
    }

    public function update(Request $request)
    {
        $profile = $request->user()->candidateProfile;

        if (! $profile) {
            return response()->json([
                'message' => 'Candidate profile not found.',
            ], 404);
        }

        $validated = $request->validate([
            'headline' => ['sometimes', 'nullable', 'string', 'max:255'],
            'summary' => ['sometimes', 'nullable', 'string'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'years_of_experience' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
        ]);

        $profile->update($validated);

        return response()->json([
            'message' => 'Candidate profile updated successfully.',
            'profile' => new CandidateProfileResource($profile->fresh()),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SkillResource;
use App\Models\Skill;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CandidateSkillController extends Controller
{
    public function index(Request $request)
    {
        $skills = $request->user()->skills;

        return SkillResource::collection($skills);
    }

    public function sync(Request $request)
    {
        $validated = $request->validate([
            'skills' => ['required', 'array'],
            'skills.*.skill_id' => [
                'required',
                'integer',
                'distinct',
                'exists:skills,id',
            ],
            'skills.*.proficiency_level' => [
                'nullable',
                'string',
                'in:beginner,intermediate,advanced,expert',
            ],
        ]);

        $skills = [];

        foreach ($validated['skills'] as $skill) {
            $skills[$skill['skill_id']] = [
                'proficiency_level' => $skill['proficiency_level'] ?? null,
            ];
        }

        $request->user()->skills()->sync($skills);

        return response()->json([
            'message' => 'Candidate skills updated successfully.',
            'skills' => SkillResource::collection(
                $request->user()->fresh()->skills
            ),
        ]);
    }
}

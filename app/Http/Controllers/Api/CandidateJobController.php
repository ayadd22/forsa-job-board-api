<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\JobResource;
use App\Models\Job;
use App\Models\Scopes\PublishedJobScope;
use App\Services\SkillMatchService;
use Illuminate\Http\Request;
;

class CandidateJobController extends Controller
{
    public function index(Request $request, SkillMatchService $matchService)
    {
        $candidateSkillIds = $request->user()
            ->skills()
            ->pluck('skills.id')
            ->toArray();

        $jobs = Job::with(['company', 'skills'])
            ->latest()
            ->get()
            ->map(function (Job $job) use ($candidateSkillIds, $matchService) {
                $requiredSkillIds = $job->skills
                    ->filter(fn($skill) => $skill->pivot->is_required)
                    ->pluck('id')
                    ->toArray();

                $job->match_percentage = $matchService->calculate(
                    $candidateSkillIds,
                    $requiredSkillIds
                );

                return $job;
            })
            ->sortByDesc('match_percentage')
            ->values();

        return JobResource::collection($jobs);
    }
}

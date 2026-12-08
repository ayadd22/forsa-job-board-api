<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Job;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Http\Resources\JobResource;
use Illuminate\Support\Facades\Cache;




class JobController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'company_id' => ['required', 'exists:companies,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'requirements' => ['nullable', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
            'employment_type' => [
                'required',
                Rule::enum(\App\Enums\EmploymentType::class),
            ],
            'workplace_type' => [
                'required',
                Rule::enum(\App\Enums\WorkplaceType::class),
            ],
            'salary_min' => ['nullable', 'numeric', 'min:0'],
            'salary_max' => [
                'nullable',
                'numeric',
                'gte:salary_min',
            ],
            'salary_currency' => ['nullable', 'string', 'size:3'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $company = Company::findOrFail($validated['company_id']);

        $this->authorize('create', [Job::class, $company]);



        $job = $company->jobs()->create([
            ...$validated,

            'created_by' => $request->user()->id,
            'status' => \App\Enums\JobStatus::DRAFT,
        ]);

        return response()->json([
            'message' => 'Job created successfully.',
            'job' => new JobResource(
                $job->load(['company', 'skills'])
            ),
        ], 201);
    }


    public function update(Request $request, Job $job)
    {
        $this->authorize('update', $job);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'required', 'string'],
            'requirements' => ['sometimes', 'nullable', 'string'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'employment_type' => [
                'sometimes',
                'required',
                Rule::enum(\App\Enums\EmploymentType::class),
            ],
            'workplace_type' => [
                'sometimes',
                'required',
                Rule::enum(\App\Enums\WorkplaceType::class),
            ],
            'salary_min' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'salary_max' => [
                'sometimes',
                'nullable',
                'numeric',
                'gte:salary_min',
            ],
            'salary_currency' => ['sometimes', 'nullable', 'string', 'size:3'],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:today'],
        ]);

        $job->update($validated);

        return response()->json([
            'message' => 'Job updated successfully.',
            'job' => new JobResource(
                $job->fresh()->load(['company', 'skills'])
            ),
        ]);
    }



    public function publish(Job $job)
    {
        $this->authorize('publish', $job);

        if ($job->status !== \App\Enums\JobStatus::DRAFT) {
            return response()->json([
                'message' => 'Only draft jobs can be published.',
            ], 422);
        }

        if ($job->expires_at && $job->expires_at->isPast()) {
            return response()->json([
                'message' => 'Expired jobs cannot be published.',
            ], 422);
        }

        $job->update([
            'status' => \App\Enums\JobStatus::PUBLISHED,
            'published_at' => now(),
        ]);

        return response()->json([
            'message' => 'Job published successfully.',
            'job' => new JobResource(
                $job->fresh()->load(['company', 'skills'])
            ),
        ]);
    }



    public function close(Job $job)
    {
        $this->authorize('close', $job);

        if ($job->status !== \App\Enums\JobStatus::PUBLISHED) {
            return response()->json([
                'message' => 'Only published jobs can be closed.',
            ], 422);
        }

        $job->update([
            'status' => \App\Enums\JobStatus::CLOSED,
        ]);

        return response()->json([
            'message' => 'Job closed successfully.',
            'job' => new JobResource(
                $job->fresh()->load(['company', 'skills'])
            ),
        ]);
    }


    public function syncSkills(Request $request, Job $job)
    {
        $this->authorize('update', $job);

        $validated = $request->validate([
            'skills' => ['required', 'array', 'min:1'],
            'skills.*.skill_id' => [
                'required',
                'integer',
                'exists:skills,id',
                'distinct',
            ],
            'skills.*.is_required' => ['required', 'boolean'],
        ]);

        $skills = collect($validated['skills'])->mapWithKeys(
            fn($skill) => [
                $skill['skill_id'] => [
                    'is_required' => $skill['is_required'],
                ],
            ]
        )->all();

        $job->skills()->sync($skills);

        return response()->json([
            'message' => 'Job skills updated successfully.',
            'job' => new JobResource(
                $job->fresh()->load(['company', 'skills'])
            ),
        ]);
    }




    public function index(Request $request)
    {
        $validated = $request->validate([
            'city' => ['nullable', 'string', 'max:255'],
            'min_salary' => ['nullable', 'numeric', 'min:0'],
            'max_salary' => [
                'nullable',
                'numeric',
                'min:0',
                'gte:min_salary',
            ],
            'employment_type' => [
                'nullable',
                Rule::enum(\App\Enums\EmploymentType::class),
            ],
            'workplace_type' => [
                'nullable',
                Rule::enum(\App\Enums\WorkplaceType::class),
            ],
            'skill' => ['nullable', 'string', 'exists:skills,slug'],
        ]);

        $hasFilters = collect($validated)
            ->contains(fn($value) => $value !== null);

        if (! $hasFilters && ! $request->has('page')) {
            $jobs = Cache::remember('jobs.active', 300, function () {
                return Job::query()
                    ->with(['company', 'skills'])
                    ->latest()
                    ->paginate(10);
            });

            return JobResource::collection($jobs);
        }

        $query = Job::query()->with(['company', 'skills']);

        if (isset($validated['city'])) {
            $query->filterCity($validated['city']);
        }

        if (isset($validated['min_salary']) || isset($validated['max_salary'])) {
            $query->salaryRange(
                $validated['min_salary'] ?? null,
                $validated['max_salary'] ?? null
            );
        }

        if (isset($validated['employment_type'])) {
            $query->filterEmploymentType($validated['employment_type']);
        }

        if (isset($validated['workplace_type'])) {
            $query->filterWorkplaceType($validated['workplace_type']);
        }

        if (isset($validated['skill'])) {
            $query->filterSkill($validated['skill']);
        }

        $jobs = $query->latest()->paginate(10);

        return JobResource::collection($jobs);
    }


    public function show(string $slug)
    {
        $job = Cache::remember("jobs.{$slug}", 300, function () use ($slug) {
            return Job::query()
                ->with(['company', 'skills'])
                ->where('slug', $slug)
                ->firstOrFail();
        });

        return JobResource::make($job);
    }
}

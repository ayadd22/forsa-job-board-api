<?php

namespace App\Http\Controllers\Api;

use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\WorkplaceType;
use App\Http\Controllers\Controller;
use App\Http\Resources\JobResource;
use App\Models\Company;
use App\Models\Job;
use App\Services\JobService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class JobController extends Controller
{
    public function __construct(
        private JobService $jobService
    ) {}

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
                Rule::enum(EmploymentType::class),
            ],
            'workplace_type' => [
                'required',
                Rule::enum(WorkplaceType::class),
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

        $job = $this->jobService->create(
            $company,
            $validated,
            $request->user()->id
        );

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
                Rule::enum(EmploymentType::class),
            ],
            'workplace_type' => [
                'sometimes',
                'required',
                Rule::enum(WorkplaceType::class),
            ],
            'salary_min' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'salary_max' => [
                'sometimes',
                'nullable',
                'numeric',
                'gte:salary_min',
            ],
            'salary_currency' => [
                'sometimes',
                'nullable',
                'string',
                'size:3',
            ],
            'expires_at' => [
                'sometimes',
                'nullable',
                'date',
                'after:today',
            ],
        ]);

        $job = $this->jobService->update($job, $validated);

        return response()->json([
            'message' => 'Job updated successfully.',
            'job' => new JobResource(
                $job->load(['company', 'skills'])
            ),
        ]);
    }

    public function publish(Job $job)
    {
        $this->authorize('publish', $job);

        if ($job->status !== JobStatus::DRAFT) {
            return response()->json([
                'message' => 'Only draft jobs can be published.',
            ], 422);
        }

        if ($job->expires_at && $job->expires_at->isPast()) {
            return response()->json([
                'message' => 'Expired jobs cannot be published.',
            ], 422);
        }

        $job = $this->jobService->publish($job);

        return response()->json([
            'message' => 'Job published successfully.',
            'job' => new JobResource(
                $job->load(['company', 'skills'])
            ),
        ]);
    }

    public function close(Job $job)
    {
        $this->authorize('close', $job);

        if ($job->status !== JobStatus::PUBLISHED) {
            return response()->json([
                'message' => 'Only published jobs can be closed.',
            ], 422);
        }

        $job = $this->jobService->close($job);

        return response()->json([
            'message' => 'Job closed successfully.',
            'job' => new JobResource(
                $job->load(['company', 'skills'])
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

        $job = $this->jobService->syncSkills(
            $job,
            $validated['skills']
        );

        return response()->json([
            'message' => 'Job skills updated successfully.',
            'job' => new JobResource(
                $job->load(['company', 'skills'])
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
                Rule::enum(EmploymentType::class),
            ],
            'workplace_type' => [
                'nullable',
                Rule::enum(WorkplaceType::class),
            ],
            'skill' => ['nullable', 'string', 'exists:skills,slug'],
        ]);

        $jobs = $this->jobService->getAll(
            $validated,
            $request->has('page')
        );

        return JobResource::collection($jobs);
    }

    public function show(string $slug)
    {
        $job = $this->jobService->findBySlug($slug);

        return JobResource::make($job);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationResource;
use App\Models\Application;
use App\Models\Job;
use App\Services\ApplicationService;
use Illuminate\Http\Request;

class ApplicationController extends Controller
{
    public function __construct(
        private ApplicationService $applicationService
    ) {}

    public function store(Request $request, Job $job)
    {
        $this->authorize('create', [Application::class, $job]);

        $this->applicationService->ensureNotApplied(
            $request->user(),
            $job
        );

        $validated = $request->validate([
            'cover_letter' => ['nullable', 'string', 'max:5000'],
        ]);

        if ($job->status->value !== 'published') {
            return response()->json([
                'message' => 'You can only apply to published jobs.',
            ], 422);
        }

        if ($job->expires_at && $job->expires_at->isPast()) {
            return response()->json([
                'message' => 'This job has expired.',
            ], 422);
        }

        $application = $this->applicationService->submit(
            $request->user(),
            $job,
            $validated['cover_letter'] ?? null
        );

        return (new ApplicationResource(
            $application->load('job.company')
        ))
            ->response()
            ->setStatusCode(201);
    }

    public function index(Request $request)
    {
        $applications = $request->user()
            ->applications()
            ->with('job.company')
            ->latest()
            ->paginate(10);

        return ApplicationResource::collection($applications);
    }

    public function withdraw(Application $application)
    {
        $this->authorize('withdraw', $application);

        $application = $this->applicationService->withdraw(
            $application
        );

        return response()->json([
            'message' => 'Application withdrawn successfully.',
            'application' => new ApplicationResource($application),
        ]);
    }

    public function updateStatus(
        Request $request,
        Application $application
    ) {
        $this->authorize('updateStatus', $application);

        $validated = $request->validate([
            'status' => [
                'required',
                'string',
                'in:under_review,interview,accepted,rejected',
            ],
        ]);

        $currentStatus = $application->status->value;
        $newStatus = $validated['status'];

        $updatedApplication = $this->applicationService->updateStatus(
            $application,
            $newStatus
        );

        if (! $updatedApplication) {
            return response()->json([
                'message' => "Cannot change application status from {$currentStatus} to {$newStatus}.",
            ], 422);
        }

        return response()->json([
            'message' => 'Application status updated successfully.',
            'application' => new ApplicationResource($updatedApplication),
        ], 200);
    }
}

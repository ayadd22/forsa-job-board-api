<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationResource;
use App\Models\Application;
use App\Models\Job;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Events\ApplicationSubmitted;
use App\Events\ApplicationStatusChanged;


class ApplicationController extends Controller
{
    public function store(Request $request, Job $job)
    {
        $this->authorize('create', [Application::class, $job]);
        if ($request->user()->applications()->where('job_id', $job->id)->exists()) {
            throw ValidationException::withMessages([
                'job_id' => ['You have already applied for this job.'],
            ]);
        }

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

        $application = $request->user()->applications()->create([
            'job_id' => $job->id,
            'cover_letter' => $validated['cover_letter'] ?? null,
            'status' => 'submitted',
            'applied_at' => now(),
        ]);
        ApplicationSubmitted::dispatch($application);

        return (new ApplicationResource($application->load('job.company')))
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

        $application->update([
            'status' => 'withdrawn',
        ]);

        return response()->json([
            'message' => 'Application withdrawn successfully.',
            'application' => new ApplicationResource($application->fresh()),
        ]);
    }

    public function updateStatus(Request $request, Application $application)
    {
        $this->authorize('updateStatus', $application);

        $validated = $request->validate([
            'status' => [
                'required',
                'string',
                'in:under_review,interview,accepted,rejected',
            ],
        ]);

        $allowedTransitions = [
            'submitted' => ['under_review', 'rejected'],
            'under_review' => ['interview', 'accepted', 'rejected'],
            'interview' => ['accepted', 'rejected'],
            'accepted' => [],
            'rejected' => [],
            'withdrawn' => [],
        ];

        $currentStatus = $application->status->value;
        $newStatus = $validated['status'];

        if (! in_array($newStatus, $allowedTransitions[$currentStatus], true)) {
            return response()->json([
                'message' => "Cannot change application status from {$currentStatus} to {$newStatus}.",
            ], 422);
        }

        $oldStatus = $currentStatus;

        $application->update([
            'status' => $newStatus,
        ]);

        ApplicationStatusChanged::dispatch(
            $application->fresh(),
            $oldStatus,
            $newStatus
        );
        return response()->json([
            'message' => 'Application status updated successfully.',
            'application' => new ApplicationResource($application->fresh()),
        ], 200);
    }
}

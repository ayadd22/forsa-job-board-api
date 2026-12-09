<?php

namespace App\Services;

use App\Events\ApplicationSubmitted;
use App\Events\ApplicationStatusChanged;
use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ApplicationService
{
    public function ensureNotApplied(User $user, Job $job): void
    {
        if ($user->applications()->where('job_id', $job->id)->exists()) {
            throw ValidationException::withMessages([
                'job_id' => ['You have already applied for this job.'],
            ]);
        }
    }

    public function submit(
        User $user,
        Job $job,
        ?string $coverLetter
    ): Application {
        $application = $user->applications()->create([
            'job_id' => $job->id,
            'cover_letter' => $coverLetter,
            'status' => 'submitted',
            'applied_at' => now(),
        ]);

        ApplicationSubmitted::dispatch($application);

        return $application;
    }

    public function withdraw(Application $application): Application
    {
        $application->update([
            'status' => 'withdrawn',
        ]);

        return $application->fresh();
    }

    public function updateStatus(
        Application $application,
        string $newStatus
    ): ?Application {
        $allowedTransitions = [
            'submitted' => ['under_review', 'rejected'],
            'under_review' => ['interview', 'accepted', 'rejected'],
            'interview' => ['accepted', 'rejected'],
            'accepted' => [],
            'rejected' => [],
            'withdrawn' => [],
        ];

        $oldStatus = $application->status->value;

        if (! in_array(
            $newStatus,
            $allowedTransitions[$oldStatus],
            true
        )) {
            return null;
        }

        $application->update([
            'status' => $newStatus,
        ]);

        $updatedApplication = $application->fresh();

        ApplicationStatusChanged::dispatch(
            $updatedApplication,
            $oldStatus,
            $newStatus
        );

        return $updatedApplication;
    }
}

<?php

namespace App\Listeners;

use App\Events\ApplicationSubmitted;
use App\Notifications\NewApplicationNotification;
use Illuminate\Contracts\Queue\ShouldQueue;

class NotifyCompanyAboutNewApplication implements ShouldQueue
{
    public function handle(ApplicationSubmitted $event): void
    {
        $application = $event->application;

        $application->loadMissing([
            'job.company.users',
            'user',
        ]);

        foreach ($application->job->company->users as $user) {
            if (in_array($user->pivot->role, ['owner', 'hr'], true)) {
                $user->notify(
                    new NewApplicationNotification($application)
                );
            }
        }
    }
}

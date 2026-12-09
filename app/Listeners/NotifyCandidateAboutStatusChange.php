<?php

namespace App\Listeners;

use App\Events\ApplicationStatusChanged;
use App\Notifications\ApplicationStatusNotification;
use Illuminate\Contracts\Queue\ShouldQueue;

class NotifyCandidateAboutStatusChange implements ShouldQueue
{
    public function handle(ApplicationStatusChanged $event): void
    {
        $application = $event->application;

        $application->loadMissing(['job', 'user']);

        $application->user->notify(
            new ApplicationStatusNotification(
                $application,
                $event->oldStatus,
                $event->newStatus
            )
        );
    }
}

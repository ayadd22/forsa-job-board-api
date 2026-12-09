<?php

namespace App\Notifications;

use App\Models\Application;
use Illuminate\Notifications\Notification;

class ApplicationStatusNotification extends Notification
{
    public function __construct(
        public Application $application,
        public string $oldStatus,
        public string $newStatus
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'application_status_changed',
            'application_id' => $this->application->id,
            'job_id' => $this->application->job_id,
            'job_title' => $this->application->job->title,
            'old_status' => $this->oldStatus,
            'new_status' => $this->newStatus,
            'message' => "Your application status changed to {$this->newStatus}.",
        ];
    }
}

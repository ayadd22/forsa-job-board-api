<?php

namespace App\Notifications;

use App\Models\Application;
use Illuminate\Notifications\Notification;

class NewApplicationNotification extends Notification
{
    public function __construct(
        public Application $application
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'new_application',
            'application_id' => $this->application->id,
            'job_id' => $this->application->job_id,
            'job_title' => $this->application->job->title,
            'candidate_id' => $this->application->user_id,
            'candidate_name' => $this->application->user->name,
            'message' => 'A new application has been submitted for your job.',
        ];
    }
}

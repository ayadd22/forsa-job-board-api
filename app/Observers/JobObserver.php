<?php

namespace App\Observers;

use App\Models\Job;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class JobObserver
{
    public function creating(Job $job): void
    {
        $this->generateSlug($job);
    }

    public function updating(Job $job): void
    {
        if ($job->isDirty('title')) {
            $this->generateSlug($job);
        }
    }

    public function updated(Job $job): void
    {
        Cache::forget('jobs.active');

        $oldSlug = $job->getOriginal('slug');

        if ($oldSlug) {
            Cache::forget("jobs.{$oldSlug}");
        }

        if ($job->slug) {
            Cache::forget("jobs.{$job->slug}");
        }
    }

    public function deleted(Job $job): void
    {
        Cache::forget('jobs.active');

        if ($job->slug) {
            Cache::forget("jobs.{$job->slug}");
        }
    }

    private function generateSlug(Job $job): void
    {
        $baseSlug = Str::slug($job->title);
        $slug = $baseSlug;
        $counter = 1;

        while (
            Job::where('company_id', $job->company_id)
            ->where('slug', $slug)
            ->when(
                $job->exists,
                fn($query) =>
                $query->where('id', '!=', $job->id)
            )
            ->exists()
        ) {
            $slug = $baseSlug . '-' . $counter++;
        }

        $job->slug = $slug;
    }
}

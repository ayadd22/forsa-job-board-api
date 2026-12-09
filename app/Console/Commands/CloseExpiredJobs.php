<?php

namespace App\Console\Commands;

use App\Enums\JobStatus;
use App\Models\Job;
use App\Models\Scopes\PublishedJobScope;
use Illuminate\Console\Command;

class CloseExpiredJobs extends Command
{
    protected $signature = 'jobs:close-expired';

    protected $description = 'Close published jobs whose application deadline has passed';

    public function handle(): int
    {
        $closedCount = 0;

        Job::withoutGlobalScope(PublishedJobScope::class)
            ->where('status', JobStatus::PUBLISHED)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById(100, function ($jobs) use (&$closedCount) {
                foreach ($jobs as $job) {
                    $job->update([
                        'status' => JobStatus::EXPIRED,
                    ]);

                    $closedCount++;
                }
            });

        $this->info("Successfully expired {$closedCount} job(s).");

        return self::SUCCESS;
    }
}

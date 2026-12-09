<?php

namespace App\Console\Commands;

use App\Enums\ApplicationStatus;
use App\Mail\WeeklyCompanyReportMail;
use App\Models\Application;
use App\Models\Scopes\PublishedJobScope;
use App\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;


class SendWeeklyCompanyReport extends Command
{
    protected $signature = 'companies:weekly-report';

    protected $description = 'Send weekly application reports to company owners and HR users';

    public function handle(): int
    {
        $periodEnd = now();
        $periodStart = $periodEnd->copy()->subDays(7);

        $companiesCount = 0;
        $emailsCount = 0;

        Company::with(['users' => function ($query) {
            $query->wherePivotIn('role', ['owner', 'hr']);
        }])->chunkById(100, function ($companies) use (
            $periodStart,
            $periodEnd,
            &$companiesCount,
            &$emailsCount
        ) {
            foreach ($companies as $company) {
                $report = Application::query()
                    ->whereHas('job', function ($query) use ($company) {
                        $query->withoutGlobalScope(PublishedJobScope::class)
                            ->where('company_id', $company->id);
                    })
                    ->whereBetween('created_at', [$periodStart, $periodEnd])
                    ->selectRaw('status, COUNT(*) as total')
                    ->groupBy('status')
                    ->pluck('total', 'status')
                    ->toArray();

                $statuses = [
                    ApplicationStatus::SUBMITTED->value,
                    ApplicationStatus::UNDER_REVIEW->value,
                    ApplicationStatus::INTERVIEW->value,
                    ApplicationStatus::ACCEPTED->value,
                    ApplicationStatus::REJECTED->value,
                ];

                $report = collect($statuses)
                    ->mapWithKeys(fn($status) => [
                        $status => (int) ($report[$status] ?? 0),
                    ])
                    ->all();

                $recipients = $company->users
                    ->pluck('email')
                    ->filter()
                    ->unique();

                if ($recipients->isEmpty()) {
                    continue;
                }

                $period = $periodStart->format('Y-m-d')
                    . ' to '
                    . $periodEnd->format('Y-m-d');

                foreach ($recipients as $email) {
                    Mail::to($email)->send(
                        new WeeklyCompanyReportMail(
                            $company->name,
                            $report,
                            $period
                        )
                    );

                    $emailsCount++;
                }

                $companiesCount++;
            }
        });

        $this->info("Reports sent to {$emailsCount} recipient(s) across {$companiesCount} companie(s).");

        return self::SUCCESS;
    }
}

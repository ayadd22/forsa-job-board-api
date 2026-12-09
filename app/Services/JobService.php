<?php

namespace App\Services;

use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\Job;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

class JobService
{
    public function create(
        Company $company,
        array $data,
        int $userId
    ): Job {
        return $company->jobs()->create([
            ...$data,
            'created_by' => $userId,
            'status' => JobStatus::DRAFT,
        ]);
    }

    public function update(Job $job, array $data): Job
    {
        $job->update($data);

        return $job->fresh();
    }

    public function publish(Job $job): Job
    {
        $job->update([
            'status' => JobStatus::PUBLISHED,
            'published_at' => now(),
        ]);

        return $job->fresh();
    }

    public function close(Job $job): Job
    {
        $job->update([
            'status' => JobStatus::CLOSED,
        ]);

        return $job->fresh();
    }

    public function syncSkills(Job $job, array $skills): Job
    {
        $formattedSkills = collect($skills)->mapWithKeys(
            fn($skill) => [
                $skill['skill_id'] => [
                    'is_required' => $skill['is_required'],
                ],
            ]
        )->all();

        $job->skills()->sync($formattedSkills);

        return $job->fresh();
    }

    public function getAll(
        array $filters,
        bool $hasPageParameter
    ): LengthAwarePaginator {
        $hasFilters = collect($filters)
            ->contains(fn($value) => $value !== null);

        if (! $hasFilters && ! $hasPageParameter) {
            return Cache::remember('jobs.active', 300, function () {
                return Job::query()
                    ->with(['company', 'skills'])
                    ->latest()
                    ->paginate(10);
            });
        }

        $query = Job::query()->with(['company', 'skills']);

        if (isset($filters['city'])) {
            $query->filterCity($filters['city']);
        }

        if (
            isset($filters['min_salary'])
            || isset($filters['max_salary'])
        ) {
            $query->salaryRange(
                $filters['min_salary'] ?? null,
                $filters['max_salary'] ?? null
            );
        }

        if (isset($filters['employment_type'])) {
            $query->filterEmploymentType(
                $filters['employment_type']
            );
        }

        if (isset($filters['workplace_type'])) {
            $query->filterWorkplaceType(
                $filters['workplace_type']
            );
        }

        if (isset($filters['skill'])) {
            $query->filterSkill($filters['skill']);
        }

        return $query->latest()->paginate(10);
    }

    public function findBySlug(string $slug): Job
    {
        return Cache::remember(
            "jobs.{$slug}",
            300,
            fn() => Job::query()
                ->with(['company', 'skills'])
                ->where('slug', $slug)
                ->firstOrFail()
        );
    }
}

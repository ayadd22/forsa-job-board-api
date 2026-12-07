<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use App\Enums\JobStatus;
use App\Enums\EmploymentType;
use App\Enums\WorkplaceType;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Scopes\PublishedJobScope;

class Job extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'created_by',
        'title',
        'slug',
        'description',
        'requirements',
        'location',
        'employment_type',
        'workplace_type',
        'salary_min',
        'salary_max',
        'salary_currency',
        'status',
        'published_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'salary_min' => 'decimal:2',
            'salary_max' => 'decimal:2',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'status' => JobStatus::class,
            'employment_type' => EmploymentType::class,
            'workplace_type' => WorkplaceType::class,
        ];
    }






    public function scopeFilterCity(Builder $query, string $city): Builder
    {
        return $query->where('location', 'like', "%{$city}%");
    }

    public function scopeSalaryRange(Builder $query, ?float $minSalary = null, ?float $maxSalary = null): Builder
    {
        if ($minSalary !== null) {
            $query->where(function (Builder $query) use ($minSalary) {
                $query->whereNull('salary_max')
                    ->orWhere('salary_max', '>=', $minSalary);
            });
        }

        if ($maxSalary !== null) {
            $query->where(function (Builder $query) use ($maxSalary) {
                $query->whereNull('salary_min')
                    ->orWhere('salary_min', '<=', $maxSalary);
            });
        }

        return $query;
    }

    public function scopeFilterEmploymentType(Builder $query, string $type): Builder
    {
        return $query->where('employment_type', $type);
    }

    public function scopeFilterWorkplaceType(Builder $query, string $type): Builder
    {
        return $query->where('workplace_type', $type);
    }

    public function scopeFilterSkill(Builder $query, string $skill): Builder
    {
        return $query->whereHas('skills', function (Builder $query) use ($skill) {
            $query->where('skills.slug', $skill);
        });
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new PublishedJobScope);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class)
            ->withPivot('is_required')
            ->withTimestamps();
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}

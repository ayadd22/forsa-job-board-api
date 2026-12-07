<?php

namespace App\Models\Scopes;

use App\Enums\JobStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class PublishedJobScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder
            ->where('status', JobStatus::PUBLISHED)
            ->where(function (Builder $query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', now());
            });
    }
}

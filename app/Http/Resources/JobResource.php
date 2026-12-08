<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'created_by' => $this->created_by,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'requirements' => $this->requirements,
            'location' => $this->location,

            'employment_type' => $this->employment_type?->value,
            'workplace_type' => $this->workplace_type?->value,

            'salary_min' => $this->salary_min,
            'salary_max' => $this->salary_max,
            'salary_currency' => $this->salary_currency,

            'status' => $this->status?->value,
            'published_at' => $this->published_at,
            'expires_at' => $this->expires_at,

            'company' => CompanyResource::make(
                $this->whenLoaded('company')
            ),

            'skills' => SkillResource::collection(
                $this->whenLoaded('skills')
            ),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'match_percentage' => $this->when(
                isset($this->match_percentage),
                fn() => $this->match_percentage
            ),

        ];
    }
}

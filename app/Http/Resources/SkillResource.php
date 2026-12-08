<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SkillResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,

            'is_required' => $this->whenPivotLoaded(
                'job_skill',
                fn() => (bool) $this->pivot->is_required
            ),

            'proficiency_level' => $this->whenPivotLoaded(
                'user_skill',
                fn() => $this->pivot->proficiency_level
            ),
        ];
    }
}

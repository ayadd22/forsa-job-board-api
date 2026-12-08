<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CandidateProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'headline' => $this->headline,
            'summary' => $this->summary,
            'location' => $this->location,
            'years_of_experience' => $this->years_of_experience,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

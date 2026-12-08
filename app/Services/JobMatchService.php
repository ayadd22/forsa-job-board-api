<?php

namespace App\Services;

class JobMatchService
{
    public function calculate(array $candidateSkills, array $jobSkills): float
    {
        if (count($jobSkills) === 0) {
            return 0;
        }

        $matchedSkills = array_intersect(
            $candidateSkills,
            $jobSkills
        );

        return round(
            (count($matchedSkills) / count($jobSkills)) * 100,
            2
        );
    }
}

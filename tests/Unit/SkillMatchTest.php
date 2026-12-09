<?php

namespace Tests\Unit;

use App\Services\SkillMatchService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests the SkillMatchService::calculate() percentage logic.
 *
 * The method signature is:
 *   calculate(array $candidateSkills, array $jobSkills): float
 *
 * Returns 0.0 when jobSkills is empty (no requirements to match).
 * Returns the percentage of job-required skills that the candidate holds.
 */
class SkillMatchTest extends TestCase
{
    private SkillMatchService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new SkillMatchService();
    }

    #[Test]
    public function it_returns_zero_when_job_has_no_required_skills(): void
    {
        // A job with no skill requirements cannot be matched against.
        $result = $this->service->calculate([1, 2, 3], []);

        $this->assertEquals(0.0, $result);
    }

    #[Test]
    public function it_returns_one_hundred_for_a_full_match(): void
    {
        // Candidate has every skill the job requires.
        $result = $this->service->calculate([1, 2, 3], [1, 2, 3]);

        $this->assertEquals(100.0, $result);
    }

    #[Test]
    public function it_returns_correct_percentage_for_a_partial_match(): void
    {
        // Candidate has 3 of 4 required skills → 75 %.
        $result = $this->service->calculate([1, 2, 3, 4], [1, 2, 3, 5]);

        $this->assertEquals(75.0, $result);
    }

    #[Test]
    public function it_returns_zero_when_there_is_no_overlap(): void
    {
        // Candidate skills share nothing with job requirements.
        $result = $this->service->calculate([10, 11, 12], [1, 2, 3]);

        $this->assertEquals(0.0, $result);
    }

    #[Test]
    public function it_returns_zero_when_candidate_has_no_skills(): void
    {
        // A candidate with an empty skill list cannot match anything.
        $result = $this->service->calculate([], [1, 2, 3]);

        $this->assertEquals(0.0, $result);
    }
}
